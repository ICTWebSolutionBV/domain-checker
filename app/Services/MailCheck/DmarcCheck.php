<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\DnsAnswer;
use App\Services\MailCheck\Dns\Resolver;
use App\Support\PublicSuffix;

/** Spec 2.2: the DMARC record (falling back to the organisational domain), its tags and rua authorisation. */
final class DmarcCheck implements Check
{
    private const KNOWN = ['v', 'p', 'sp', 'np', 'pct', 'rua', 'ruf', 'adkim', 'aspf', 'fo', 'ri', 'rf', 't', 'psd'];

    private const POLICIES = ['none', 'quarantine', 'reject'];

    public function run(string $domain, Resolver $dns): CheckResult
    {
        $org = PublicSuffix::registrableDomain($domain) ?? $domain;
        $host = "_dmarc.$domain";
        $data = ['record' => null, 'host' => $host, 'via_org_domain' => false, 'cname_chain' => [], 'tags' => []];

        $answer = $dns->resolve($host, 'TXT');
        if ($answer->status->isFailure()) {
            return CheckResult::failed('dmarc', "$host TXT", $data);
        }

        if (self::candidates($answer) === [] && $org !== $domain) {
            $orgAnswer = $dns->resolve("_dmarc.$org", 'TXT');
            if ($orgAnswer->status->isFailure()) {
                return CheckResult::failed('dmarc', "_dmarc.$org TXT", $data);
            }
            if (self::candidates($orgAnswer) !== []) {
                [$answer, $host] = [$orgAnswer, "_dmarc.$org"];
                $data['host'] = $host;
                $data['via_org_domain'] = true;
            }
        }

        $data['cname_chain'] = $answer->cnameChain;
        $records = self::candidates($answer);
        $policyDomain = substr($host, strlen('_dmarc.'));
        $suggestNone = ['host' => '_dmarc', 'type' => 'TXT', 'value' => "v=DMARC1; p=none; rua=mailto:dmarc@$org"];

        if ($records === []) {
            return CheckResult::from($data, [Finding::make('dmarc', 'dmarc_missing', 'critical', ['domain' => $domain], suggested: $suggestNone)]);
        }

        if (count($records) > 1) {
            $data['record'] = implode("\n", $records);

            return CheckResult::from($data, [Finding::make('dmarc', 'dmarc_multiple', 'critical', ['count' => count($records), 'host' => $host], source: $data['record'])]);
        }

        $record = $records[0];
        $data['record'] = $record;
        $tags = self::tags($record);
        $data['tags'] = array_map(fn ($tag, $value) => ['tag' => $tag, 'value' => $value, 'explanation' => self::explain($tag, $value, $org)], array_keys($tags), $tags);

        $findings = [];
        $f = function (string $code, string $severity, array $params = [], bool $minor = false, ?array $suggested = null) use (&$findings, $host, $record): void {
            $findings[] = Finding::make('dmarc', $code, $severity, $params + ['host' => $host], $minor, $suggested, $suggested ? $record : null, $record);
        };

        if (strcasecmp(array_key_first($tags) ?? '', 'v') !== 0 || ($tags['v'] ?? '') !== 'DMARC1') {
            $f('dmarc_syntax', 'critical', ['problem' => __('mailcheck.dmarc_problems.version')]);
        }
        $p = strtolower($tags['p'] ?? '');
        if (! in_array($p, self::POLICIES, true)) {
            $f('dmarc_syntax', 'critical', ['problem' => __('mailcheck.dmarc_problems.policy', ['value' => $tags['p'] ?? '-'])], suggested: $suggestNone);
        }

        foreach ($tags as $tag => $value) {
            if (! in_array($tag, self::KNOWN, true) || ! self::validValue($tag, $value)) {
                $f('dmarc_tag_invalid', 'warning', ['tag' => $tag, 'value' => $value]);
            }
        }

        // A subdomain that inherits the organisational record gets sp (or else p).
        $policy = $data['via_org_domain'] ? strtolower($tags['sp'] ?? $p) : $p;
        $sp = strtolower($tags['sp'] ?? '');
        $pct = (int) ($tags['pct'] ?? 100);

        if ($policy === 'none') {
            $f('dmarc_policy_none', 'warning', [], suggested: ['host' => '_dmarc', 'type' => 'TXT', 'value' => self::with($record, 'p', 'quarantine')]);
        } elseif ($policy === 'quarantine' && $pct < 100) {
            $f('dmarc_pct_partial', 'warning', ['pct' => $pct], suggested: ['host' => '_dmarc', 'type' => 'TXT', 'value' => self::with($record, 'pct', '100')]);
        }
        if (! $data['via_org_domain'] && $sp === 'none' && in_array($p, ['quarantine', 'reject'], true)) {
            $f('dmarc_sp_none', 'warning', ['p' => $p], suggested: ['host' => '_dmarc', 'type' => 'TXT', 'value' => self::with($record, 'sp', $p)]);
        }

        $rua = self::mailtoHosts($tags['rua'] ?? '');
        if ($rua === []) {
            $f('dmarc_no_rua', 'info', [], minor: true);
        }
        if (isset($tags['ruf'])) {
            $f('dmarc_ruf', 'info', [], minor: true);
        }

        // RFC 7489 7.1: an external report receiver confirms with <policy domain>._report._dmarc.<receiver host>.
        $external = array_values(array_filter($rua, fn ($h) => (PublicSuffix::registrableDomain($h) ?? $h) !== $org));
        $checks = array_map(fn ($h) => ["$policyDomain._report._dmarc.$h", 'TXT'], $external);
        foreach ($checks ? $dns->resolveMany($checks) : [] as $i => $auth) {
            if ($auth->status->isFailure()) {
                return CheckResult::failed('dmarc', "{$auth->name} TXT", $data);
            }
            if (self::candidates($auth) === []) {
                $f('dmarc_rua_unauthorized', 'warning', ['receiver' => $external[$i], 'auth' => $auth->name],
                    suggested: ['host' => $auth->name, 'type' => 'TXT', 'value' => 'v=DMARC1']);
            }
        }

        if (! array_intersect(['critical', 'warning'], array_column($findings, 'severity'))) {
            $f($policy === 'reject' ? 'dmarc_reject' : 'dmarc_quarantine', 'ok', ['policy' => $policy]);
        }

        return CheckResult::from($data, $findings);
    }

    /** TXT records that are meant as DMARC: they start with v=DMARC1, or carry it later on (a syntax error). */
    private static function candidates(DnsAnswer $answer): array
    {
        return array_values(array_filter($answer->records, fn ($r) => (bool) preg_match('/(^|;)\s*v\s*=\s*DMARC1\s*(;|$)/i', trim($r))));
    }

    /** @return array<string, string> tag => value, in record order, tags lowercased */
    private static function tags(string $record): array
    {
        $tags = [];
        foreach (explode(';', $record) as $part) {
            if (trim($part) === '') {
                continue;
            }
            [$tag, $value] = array_pad(explode('=', $part, 2), 2, '');
            $tags[strtolower(trim($tag))] ??= trim($value);
        }

        return $tags;
    }

    private static function validValue(string $tag, string $value): bool
    {
        $v = strtolower($value);

        return match ($tag) {
            'p', 'sp', 'np' => in_array($v, self::POLICIES, true),
            'adkim', 'aspf' => in_array($v, ['r', 's'], true),
            'pct' => ctype_digit($v) && (int) $v <= 100,
            'ri' => ctype_digit($v),
            'fo' => (bool) preg_match('/^[01ds](:[01ds])*$/', $v),
            'rua', 'ruf' => self::mailtoHosts($value) !== [],
            't' => in_array($v, ['y', 'n'], true),
            'psd' => in_array($v, ['y', 'n', 'u'], true),
            default => true,
        };
    }

    /** Host parts of the mailto: URIs in a rua/ruf value. */
    private static function mailtoHosts(string $value): array
    {
        preg_match_all('/mailto:[^@,\s]+@([a-z0-9.-]+)/i', $value, $m);

        return array_values(array_unique(array_map(fn ($h) => rtrim(strtolower($h), '.'), $m[1])));
    }

    private static function explain(string $tag, string $value, string $org): string
    {
        $v = strtolower($value);
        $key = match ($tag) {
            'p', 'sp', 'np', 'adkim', 'aspf' => in_array($v, [...self::POLICIES, 'r', 's'], true) ? "$tag.$v" : 'invalid',
            'fo' => 'fo',
            'v', 'pct', 'ri', 'rf', 't', 'psd' => $tag,
            'rua', 'ruf' => array_filter(self::mailtoHosts($value), fn ($h) => (PublicSuffix::registrableDomain($h) ?? $h) !== $org) ? "$tag.external" : "$tag.own",
            default => 'unknown',
        };

        $fo = implode(', ', array_map(fn ($o) => __("mailcheck.dmarc_tags.fo_options.$o"), array_filter(explode(':', $v), fn ($o) => in_array($o, ['0', '1', 'd', 's'], true))));

        return __("mailcheck.dmarc_tags.$key", ['value' => $value, 'options' => $fo]);
    }

    private static function with(string $record, string $tag, string $value): string
    {
        $tags = self::tags($record);
        $tags[$tag] = $value;

        return implode('; ', array_map(fn ($t, $v) => "$t=$v", array_keys($tags), $tags));
    }
}
