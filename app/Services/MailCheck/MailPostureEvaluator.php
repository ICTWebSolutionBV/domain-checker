<?php

namespace App\Services\MailCheck;

use App\Support\PublicSuffix;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * The links between the checks: DKIM selector hints from the MX and SPF services, the suggested SPF record for the
 * mail provider, the mail provider, DNS provider and sending services, parked detection (spec 2.9), BIMI against
 * DMARC, and the score, verdict and verdict sentence (spec 4, rules in resources/demo/mail-check/README.md).
 */
final class MailPostureEvaluator
{
    /**
     * Selectors to try: those of the services seen in MX and SPF first, then the visitor's own, then the common list.
     *
     * @param  list<string>  $custom
     * @return array<string, string> selector => source
     */
    public function dkimSelectors(CheckResult $mx, CheckResult $spf, array $custom = []): array
    {
        $selectors = [];
        $hints = [
            'mx' => array_column($mx->data['records'] ?? [], 'provider_key'),
            'spf' => array_column($spf->data['tree'] ?? [], 'service_key'),
        ];
        foreach ($hints as $source => $keys) {
            foreach (array_filter($keys) as $key) {
                foreach (config("mail-check.services.$key.selectors", []) as $selector) {
                    $selectors[$selector] ??= $source;
                }
            }
        }
        foreach ($custom as $selector) {
            $selectors[$selector] ??= 'custom';
        }
        foreach (config('mail-check.dkim_selectors') as $selector) {
            $selectors[$selector] ??= 'list';
        }

        return $selectors;
    }

    /** A missing SPF record gets a suggestion with the include of the mail provider, when we know one. */
    public function withSpfSuggestion(CheckResult $spf, CheckResult $mx): CheckResult
    {
        $include = config('mail-check.services.'.($this->mailProvider($mx)['key'] ?? '').'.include');
        $value = $include ? "v=spf1 include:$include -all" : 'v=spf1 mx -all';

        foreach ($spf->findings as $i => $finding) {
            if ($finding['code'] === 'spf_missing') {
                $spf->findings[$i]['suggested_record'] = ['host' => '@', 'type' => 'TXT', 'value' => $value];
            }
        }

        return $spf;
    }

    /** @return array{key: string|null, name: string, initials?: string|null, color?: string|null} */
    public function mailProvider(CheckResult $mx): ?array
    {
        if ($mx->status === 'error') {
            return null;
        }
        $first = $mx->data['records'][0] ?? null;

        return match (true) {
            $first === null || ($mx->data['null_mx'] ?? false) => ['key' => 'none', 'name' => __('mailcheck.provider_none')],
            $first['provider_key'] !== null => ['key' => $first['provider_key']] + array_diff_key(Knowledge::card($first['provider_key'], ''), ['service_key' => 1]),
            default => ['key' => null, 'name' => PublicSuffix::registrableDomain($first['host']) ?? $first['host']],
        };
    }

    /**
     * The mail provider (via MX) first, then every top-level SPF include (unknown ones keep their raw name), then
     * services whose DKIM key the domain points to with a CNAME.
     *
     * @return list<array{service_key: string|null, name: string, initials: string|null, color: string|null, via: string, include: string|null, known: bool}>
     */
    public function senders(CheckResult $mx, CheckResult $spf, CheckResult $dkim): array
    {
        $includes = [];
        foreach ($spf->data['tree'] ?? [] as $node) {
            if (str_starts_with($node['term'], 'include:')) {
                $includes[] = ['key' => $node['service_key'], 'include' => substr($node['term'], strlen('include:'))];
            }
        }

        $senders = [];
        $provider = $this->mailProvider($mx);
        if (! in_array($provider['key'] ?? null, [null, 'none'], true)) {
            $include = collect($includes)->firstWhere('key', $provider['key'])['include'] ?? null;
            $senders[$provider['key']] = Knowledge::card($provider['key'], $provider['name']) + ['via' => 'mx', 'include' => $include, 'known' => true];
        }
        foreach ($includes as $inc) {
            $id = $inc['key'] ?? 'include:'.$inc['include'];
            $senders[$id] ??= Knowledge::card($inc['key'], $inc['include'])
                + ['via' => 'spf_include', 'include' => $inc['include'], 'known' => $inc['key'] !== null];
        }

        foreach ($dkim->data['selectors'] ?? [] as $selector) {
            $target = $selector['found'] ? end($selector['cname_chain']) : false;
            $key = $target ? Knowledge::service('dkim_targets', $target) : null;
            if ($key !== null) {
                $senders[$key] ??= Knowledge::card($key, $key) + ['via' => 'dkim', 'include' => null, 'known' => true];
            }
        }

        return array_values($senders);
    }

    /** Spec 2.9: no MX (or a null MX) and no sending service in SPF. Undecidable when either check failed. */
    public function isParked(CheckResult $mx, CheckResult $spf): bool
    {
        if ($mx->status === 'error' || $spf->status === 'error') {
            return false;
        }
        foreach ($spf->data['records'] ?? [] as $record) {
            foreach (array_slice(preg_split('/\s+/', trim($record)) ?: [], 1) as $term) {
                if (! preg_match('/^([+\-~?]?all|exp=.*)$/i', $term)) {
                    return false;
                }
            }
        }

        return ($mx->data['null_mx'] ?? false) || ($mx->data['records'] ?? []) === [];
    }

    /**
     * A parked domain is judged against our policy for domains that do not mail: SPF "v=spf1 -all", DMARC
     * "v=DMARC1; p=reject;" and a null MX. Anything missing is a warning with exactly that record as the suggestion.
     */
    public function park(string $key, CheckResult $result, string $domain): CheckResult
    {
        if ($result->status === 'error' || $key === 'dnssec') {
            return $result;
        }
        $codes = array_column($result->findings, 'code');

        return match ($key) {
            'mx' => CheckResult::from($result->data, [
                $result->data['null_mx']
                    ? Finding::make('mx', 'mx_null', 'ok', source: '0 .')
                    : Finding::make('mx', 'mx_null_missing', 'warning', ['domain' => $domain], suggested: ['host' => '@', 'type' => 'MX', 'value' => '0 .']),
                Finding::make('mx', 'parked_detected', 'info'),
            ]),
            'spf' => count($result->data['records']) === 1 && $result->data['all'] === '-all'
                ? CheckResult::from($result->data, [Finding::make('spf', 'spf_parked_ok', 'ok')])
                : CheckResult::from($result->data, [Finding::make('spf', 'spf_parked_missing', 'warning', ['domain' => $domain],
                    suggested: ['host' => '@', 'type' => 'TXT', 'value' => 'v=spf1 -all'], current: implode("\n", $result->data['records']) ?: null)]),
            'dmarc' => $this->parkDmarc($result, $codes),
            default => new CheckResult('not_set', __('mailcheck.not_applicable'), self::emptyData($key, $domain), []),
        };
    }

    private function parkDmarc(CheckResult $dmarc, array $codes): CheckResult
    {
        $expected = ['host' => '_dmarc', 'type' => 'TXT', 'value' => 'v=DMARC1; p=reject;'];
        $host = $dmarc->data['host'];

        if (in_array('dmarc_missing', $codes, true)) {
            return CheckResult::from($dmarc->data, [Finding::make('dmarc', 'dmarc_missing_parked', 'warning', ['host' => $host], suggested: $expected)]);
        }
        if ($dmarc->status === 'critical') {
            return $dmarc;
        }

        // Reports and monitoring are pointless where no mail is sent: only p=reject counts.
        $keep = array_values(array_filter($dmarc->findings, fn ($f) => ! in_array($f['code'], ['dmarc_policy_none', 'dmarc_pct_partial', 'dmarc_quarantine', 'dmarc_no_rua'], true)));
        if ($this->dmarcPolicy($dmarc) !== 'reject') {
            $keep[] = Finding::make('dmarc', 'dmarc_parked_not_reject', 'warning', ['host' => $host], suggested: $expected, current: $dmarc->data['record'], source: $dmarc->data['record']);
        }

        return CheckResult::from($dmarc->data, $keep);
    }

    /** Spec 2.7: BIMI only works when DMARC is on quarantine or reject. */
    public function bimiAgainstDmarc(CheckResult $bimi, CheckResult $dmarc): CheckResult
    {
        if ($bimi->data['record'] === null || $dmarc->status === 'error' || in_array($this->dmarcPolicy($dmarc), ['quarantine', 'reject'], true)) {
            return $bimi;
        }

        $findings = [...$bimi->findings, Finding::make('bimi', 'bimi_dmarc_weak', 'warning', ['policy' => $this->dmarcPolicy($dmarc) ?? '-'])];

        return CheckResult::from($bimi->data, $findings, $bimi->status === 'error' ? 'error' : null);
    }

    /** The policy that applies to the scanned domain: sp (or p) of an inherited record, p otherwise. */
    private function dmarcPolicy(CheckResult $dmarc): ?string
    {
        $tags = array_column($dmarc->data['tags'] ?? [], 'value', 'tag');
        $policy = ($dmarc->data['via_org_domain'] ?? false) ? ($tags['sp'] ?? $tags['p'] ?? null) : ($tags['p'] ?? null);

        return $policy !== null ? strtolower($policy) : null;
    }

    /** Spec 4: weight and points per check; a parked domain scores only SPF, DMARC and DNSSEC. */
    public function weigh(string $key, CheckResult $result, bool $parked): CheckResult
    {
        $weight = config("mail-check.weights.$key");
        if ($weight === null) {
            return $result;
        }
        if ($parked && ! in_array($key, ['spf', 'dmarc', 'dnssec'], true)) {
            $weight = 0;
        }
        $points = match ($result->status) {
            'ok' => $weight,
            'warning', 'not_found' => $weight / 2,
            default => 0,
        };
        $result->data = ['weight' => $weight, 'points' => $points] + $result->data;

        return $result;
    }

    /**
     * 0-10, one decimal, half up. A check that could not be checked leaves the denominator; one that is not set
     * stays in it with 0 points.
     *
     * @param  array<string, CheckResult>  $results
     */
    public function score(array $results): ?float
    {
        $max = 0;
        $points = 0;
        foreach ($results as $result) {
            if (isset($result->data['weight']) && $result->status !== 'error') {
                $max += $result->data['weight'];
                $points += $result->data['points'];
            }
        }

        return $max > 0 ? round($points / $max * 10, 1) : null;
    }

    /**
     * From the major findings: vulnerable with any critical one; good with no warning either and DMARC on
     * quarantine or reject; attention otherwise.
     *
     * @param  list<array<string, mixed>>  $findings
     */
    public function verdict(array $findings): string
    {
        $major = array_column(array_filter($findings, fn ($f) => ! $f['is_minor']), 'severity');
        $strict = array_intersect(['dmarc_reject', 'dmarc_quarantine'], array_column($findings, 'code')) !== [];

        return match (true) {
            in_array('critical', $major, true) => 'vulnerable',
            ! in_array('warning', $major, true) && $strict => 'good',
            default => 'attention',
        };
    }

    /**
     * One sentence in customer language from a fixed template: per code of the worst finding when there is one,
     * otherwise per verdict.
     *
     * @param  list<array<string, mixed>>  $findings  sorted worst first
     * @param  bool  $checked  false when no scored check could be checked (no score)
     */
    public function sentence(array $findings, string $verdict, bool $parked, string $domain, bool $checked = true): string
    {
        if (! $checked) {
            return __('mailcheck.verdict_sentences.unchecked', ['domain' => $domain]);
        }
        $worst = collect($findings)->first(fn ($f) => ! $f['is_minor'] && in_array($f['severity'], ['critical', 'warning'], true));
        $codes = array_column($findings, 'code');

        $key = match (true) {
            $worst !== null && Lang::has("mailcheck.verdict_sentences.{$worst['code']}") => $worst['code'],
            $parked => $worst !== null ? 'parked_attention' : 'parked_good',
            $verdict === 'good' => in_array('dmarc_quarantine', $codes, true) ? 'good_quarantine' : 'good_reject',
            default => $verdict,
        };

        return __("mailcheck.verdict_sentences.$key", ['domain' => $domain]);
    }

    /** @return array{key: string|null, name: string, initials: string|null, color: string|null}|null */
    public function dnsProvider(CheckResult $dnssec): ?array
    {
        $nameservers = $dnssec->data['nameservers'] ?? [];
        foreach ($nameservers as $ns) {
            foreach (config('mail-check.dns_providers', []) as $pattern => $provider) {
                if (Str::is($pattern, $ns)) {
                    return $provider;
                }
            }
        }

        return $nameservers === [] ? null
            : ['key' => null, 'name' => PublicSuffix::registrableDomain($nameservers[0]) ?? $nameservers[0], 'initials' => null, 'color' => null];
    }

    /** The data of a check that does not apply, in the shape of the check. */
    private static function emptyData(string $key, string $domain): array
    {
        return match ($key) {
            'dkim' => ['tried' => 0, 'selectors' => []],
            'mta_sts' => ['txt' => null, 'policy' => null, 'policy_url' => "https://mta-sts.$domain/.well-known/mta-sts.txt", 'error' => null],
            'tls_rpt' => ['record' => null],
            'bimi' => ['record' => null, 'svg_url' => null, 'vmc' => false],
            default => [],
        };
    }
}
