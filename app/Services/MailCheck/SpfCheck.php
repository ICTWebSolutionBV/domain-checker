<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\DnsAnswer;
use App\Services\MailCheck\Dns\Resolver;

/**
 * Spec 2.1: the SPF record, its lookup tree (RFC 7208 4.6.4: include, a, mx, ptr, exists and redirect count, recursively)
 * and a per-term explanation of the top-level record.
 */
final class SpfCheck implements Check
{
    private const LIMIT = 10;

    // Stop following includes past these, so a hostile record cannot make us run hundreds of queries.
    private const MAX_LOOKUPS = 25;

    private const MAX_DEPTH = 10;

    private Resolver $dns;

    private int $lookups = 0;

    private int $voids = 0;

    private bool $ptr = false;

    /** @var list<string> */
    private array $failed = [];

    /** @var list<array<string, mixed>> */
    private array $findings = [];

    public function run(string $domain, Resolver $dns): CheckResult
    {
        $this->dns = $dns;
        $data = ['records' => [], 'all' => null, 'lookups' => 0, 'lookup_limit' => self::LIMIT, 'void_lookups' => 0, 'tree' => [], 'terms' => []];

        $txt = $dns->resolve($domain, 'TXT');
        if ($txt->status->isFailure()) {
            return CheckResult::failed('spf', "$domain TXT", $data);
        }

        $records = self::spfRecords($txt);
        $data['records'] = $records;

        if ($records === []) {
            return CheckResult::from($data, [Finding::make('spf', 'spf_missing', 'critical', ['domain' => $domain])]);
        }

        foreach ($records as $i => $record) {
            [$nodes, $all] = $this->evaluate($domain, $record, [$domain], null, true);
            if (count($records) > 1) {
                $nodes = array_map(fn ($n) => ['record' => $i + 1] + $n, $nodes);
            }
            $data['tree'] = array_merge($data['tree'], $nodes);
            $data['terms'] = array_merge($data['terms'], $this->terms($record));
            $data['all'] = $all;
        }

        $data['lookups'] = $this->lookups;
        $data['void_lookups'] = $this->voids;

        if ($this->failed !== []) {
            return CheckResult::failed('spf', $this->failed[0], $data);
        }

        if (count($records) > 1) {
            $data['all'] = null;

            return CheckResult::from($data, [Finding::make('spf', 'spf_multiple_records', 'critical',
                ['count' => count($records), 'domain' => $domain], source: implode("\n", $records))]);
        }

        return CheckResult::from($data, $this->judge($records[0], $data));
    }

    /** @return list<array<string, mixed>> */
    private function judge(string $record, array $data): array
    {
        $findings = $this->findings;
        $all = $data['all'];
        $withHardfail = ['host' => '@', 'type' => 'TXT', 'value' => self::withAll($record, '-all')];

        match ($all) {
            '+all', 'all' => $findings[] = Finding::make('spf', 'spf_plus_all', 'critical', ['all' => $all], suggested: $withHardfail, current: $record, source: $record),
            '?all' => $findings[] = Finding::make('spf', 'spf_neutral_all', 'warning', suggested: $withHardfail, current: $record, source: $record),
            '~all' => $findings[] = Finding::make('spf', 'spf_softfail', 'info', minor: true, suggested: $withHardfail, current: $record, source: $record),
            null => $findings[] = Finding::make('spf', 'spf_no_all', 'warning', suggested: $withHardfail, current: $record, source: $record),
            default => null,
        };

        $breakdown = implode(', ', array_map(fn ($n) => self::target($n['term']).': '.$n['lookups'], $data['tree']));
        $params = ['lookups' => $this->lookups, 'limit' => self::LIMIT, 'breakdown' => $breakdown];
        if ($this->lookups > self::LIMIT) {
            $findings[] = Finding::make('spf', 'spf_too_many_lookups', 'critical', $params, source: $record);
        } elseif ($this->lookups >= 8) {
            $findings[] = Finding::make('spf', 'spf_near_limit', 'warning', $params, source: $record);
        }

        if ($this->voids > 2) {
            $findings[] = Finding::make('spf', 'spf_void_lookups', 'warning', ['count' => $this->voids], source: $record);
        }
        if ($this->ptr) {
            $findings[] = Finding::make('spf', 'spf_ptr', 'warning', source: $record);
        }

        foreach ($data['tree'] as $node) {
            if ($node['service_key'] === null && str_starts_with($node['term'], 'include:')) {
                $include = self::target($node['term']);
                $findings[] = Finding::make('spf', 'spf_unknown_include', 'info', ['include' => $include, 'lookups' => $node['lookups']], source: $node['term']);
            }
        }

        if (! in_array('critical', array_column($findings, 'severity'), true)) {
            $findings[] = $all === '-all'
                ? Finding::make('spf', 'spf_hardfail', 'ok', ['lookups' => $this->lookups, 'limit' => self::LIMIT])
                : Finding::make('spf', 'spf_valid', 'ok', ['lookups' => $this->lookups, 'limit' => self::LIMIT]);
        }

        return $findings;
    }

    /**
     * Walks one record. Returns its lookup nodes and its effective `all` term (from a redirect when it has none).
     *
     * @param  list<string>  $stack  domains on the current include path, for loop detection
     * @param  bool  $own  the domain's own record or its redirect target, not a record pulled in by include
     * @return array{0: list<array<string, mixed>>, 1: string|null}
     */
    private function evaluate(string $domain, string $record, array $stack, ?string $service, bool $own): array
    {
        $terms = array_map(self::parse(...), array_slice(preg_split('/\s+/', trim($record)) ?: [], 1));
        $this->prefetch($domain, $terms);

        $nodes = [];
        $all = null;
        $redirect = null;

        foreach ($terms as $t) {
            if ($t['error']) {
                $this->findings[] = Finding::make('spf', 'spf_syntax', 'critical', ['term' => $t['term'], 'domain' => $domain], source: $record);

                continue;
            }

            switch ($t['name']) {
                case 'all':
                    $all ??= $t['qualifier'].'all';
                    break;
                case 'ip4':
                case 'ip6':
                    // Only the domain's own record: the ranges of a provider's include are its own business.
                    if ($own && $t['cidr'] !== null && $t['cidr'] < ($t['name'] === 'ip4' ? 16 : 32)) {
                        $this->findings[] = Finding::make('spf', 'spf_broad_range', 'warning', ['term' => $t['term']], source: $record);
                    }
                    break;
                case 'redirect':
                    $redirect = $t;
                    break;
                case 'include':
                case 'a':
                case 'mx':
                case 'ptr':
                case 'exists':
                    $nodes[] = $this->lookup($t, $t['value'] ?? $domain, $stack, $service, $own);
                    break;
            }
        }

        // RFC 7208 6.1: redirect is ignored when the record has an all mechanism.
        if ($all === null && $redirect !== null) {
            $node = $this->lookup($redirect, $redirect['value'], $stack, $service, $own);
            $all = $node['all'];
            $nodes[] = $node;
        }

        return [array_map(fn ($n) => array_diff_key($n, ['all' => 1]), $nodes), $all];
    }

    /** One DNS-lookup term as a tree node; includes and redirects recurse. */
    private function lookup(array $t, string $target, array $stack, ?string $service, bool $own): array
    {
        $this->lookups++;
        $recurses = in_array($t['name'], ['include', 'redirect'], true);
        $key = $recurses ? (Knowledge::service('spf_includes', $target) ?? $service) : $service;
        $node = ['term' => $t['term'], 'lookups' => 1, 'service_key' => $key, 'children' => [], 'all' => null];

        // Macros (%{i} ...) depend on the sending IP: counted, not resolved.
        if (str_contains($target, '%') || $this->lookups > self::MAX_LOOKUPS) {
            return $node;
        }

        if ($t['name'] === 'ptr') {
            $this->ptr = true;

            return $node;
        }

        $answers = match ($t['name']) {
            'a' => $this->dns->resolveMany([[$target, 'A'], [$target, 'AAAA']]),
            'mx' => [$this->dns->resolve($target, 'MX')],
            'exists' => [$this->dns->resolve($target, 'A')],
            default => [$this->dns->resolve($target, 'TXT')],
        };

        foreach ($answers as $answer) {
            if ($answer->status->isFailure()) {
                $this->failed[] = "$target {$answer->type}";

                return $node;
            }
        }

        if (! array_filter($answers, fn (DnsAnswer $a) => $a->exists())) {
            $this->voids++;
        }

        if (! $recurses) {
            return $node;
        }

        if (in_array($target, $stack, true)) {
            $this->findings[] = Finding::make('spf', 'spf_loop', 'critical', ['include' => $target]);

            return $node;
        }

        $records = self::spfRecords($answers[0]);
        if ($records === []) {
            $this->findings[] = Finding::make('spf', 'spf_include_missing', 'critical', ['include' => $target], source: $t['term']);

            return $node;
        }

        if (count($stack) < self::MAX_DEPTH) {
            [$children, $all] = $this->evaluate($target, $records[0], [...$stack, $target], $key, $own && $t['name'] === 'redirect');
            $node['children'] = $children;
            $node['all'] = $all;
            $node['lookups'] += array_sum(array_column($children, 'lookups'));
        }

        return $node;
    }

    /** Resolve every lookup of one record in a single concurrent round, so recursion hits the resolver cache. */
    private function prefetch(string $domain, array $terms): void
    {
        $queries = [];
        foreach ($terms as $t) {
            $target = $t['value'] ?? $domain;
            if ($t['error'] || str_contains($target, '%')) {
                continue;
            }
            $queries = [...$queries, ...match ($t['name']) {
                'include', 'redirect' => [[$target, 'TXT']],
                'a' => [[$target, 'A'], [$target, 'AAAA']],
                'mx' => [[$target, 'MX']],
                'exists' => [[$target, 'A']],
                default => [],
            }];
        }
        if ($queries !== [] && $this->lookups < self::MAX_LOOKUPS) {
            $this->dns->resolveMany($queries);
        }
    }

    /**
     * @return array{term: string, qualifier: string, name: string, value: ?string, cidr: ?int, error: bool}
     */
    private static function parse(string $term): array
    {
        $out = ['term' => $term, 'qualifier' => '', 'name' => '', 'value' => null, 'cidr' => null, 'error' => false];

        if (preg_match('/^([a-z][a-z0-9_.-]*)=(.*)$/i', $term, $m)) {
            $name = strtolower($m[1]);
            $out['name'] = $name;
            $out['value'] = strtolower($m[2]);
            $out['error'] = in_array($name, ['redirect', 'exp'], true) && ! self::isDomainSpec($m[2]);

            return $out;
        }

        if (! preg_match('/^([+\-~?]?)([a-z0-9]+)(.*)$/i', $term, $m)) {
            return ['error' => true] + $out;
        }

        [$qualifier, $name, $rest] = [$m[1], strtolower($m[2]), $m[3]];
        $out = ['qualifier' => $qualifier, 'name' => $name] + $out;
        $v = [];

        $valid = match ($name) {
            'all' => $rest === '',
            'include', 'exists' => (bool) preg_match('#^:([^/]+)$#', $rest, $v) && self::isDomainSpec($v[1]),
            'ptr' => $rest === '' || ((bool) preg_match('#^:([^/]+)$#', $rest, $v) && self::isDomainSpec($v[1])),
            'a', 'mx' => (bool) preg_match('#^(?::([^/]+))?(?:/(\d{1,2}))?(?://(\d{1,3}))?$#', $rest, $v)
                && (($v[1] ?? '') === '' || self::isDomainSpec($v[1])) && (int) ($v[2] ?? 0) <= 32 && (int) ($v[3] ?? 0) <= 128,
            'ip4' => (bool) preg_match('#^:([0-9.]+)(?:/(\d{1,2}))?$#', $rest, $v)
                && filter_var($v[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && (int) ($v[2] ?? 0) <= 32,
            'ip6' => (bool) preg_match('#^:([0-9a-f:.]+)(?:/(\d{1,3}))?$#i', $rest, $v)
                && filter_var($v[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && (int) ($v[2] ?? 0) <= 128,
            default => false,
        };

        if (! $valid) {
            return ['error' => true] + $out;
        }

        if (in_array($name, ['include', 'exists', 'ptr', 'a', 'mx'], true) && ($v[1] ?? '') !== '') {
            $out['value'] = strtolower($v[1]);
        }
        if (in_array($name, ['ip4', 'ip6'], true)) {
            $out['value'] = strtolower($v[1]);
            $out['cidr'] = isset($v[2]) && $v[2] !== '' ? (int) $v[2] : null;
        }

        return $out;
    }

    /** A domain name, or a name with SPF macros. */
    private static function isDomainSpec(string $spec): bool
    {
        return str_contains($spec, '%') || (bool) preg_match('/^[a-z0-9_]([a-z0-9_-]*[a-z0-9_])?(\.[a-z0-9_]([a-z0-9_-]*[a-z0-9_])?)+\.?$/i', $spec);
    }

    /** @return list<string> */
    private static function spfRecords(DnsAnswer $txt): array
    {
        return array_values(array_filter($txt->records, fn ($r) => (bool) preg_match('/^v=spf1(\s|$)/i', trim($r))));
    }

    /** @return list<array{term: string, explanation: string}> */
    private function terms(string $record): array
    {
        $rows = [];
        foreach (preg_split('/\s+/', trim($record)) ?: [] as $i => $term) {
            $t = self::parse($term);
            $key = match (true) {
                $i === 0 => 'version',
                $t['error'] => 'invalid',
                $t['name'] === 'all' => 'all'.($t['qualifier'] ?: '+'),
                $t['name'] === 'include' && ($service = Knowledge::service('spf_includes', (string) $t['value'])) !== null => 'include_known',
                in_array($t['name'], ['include', 'a', 'mx', 'ptr', 'exists', 'ip4', 'ip6', 'redirect', 'exp'], true) => $t['name'],
                default => 'modifier',
            };
            $value = $t['value'] ?? '';
            if ($t['cidr'] !== null) {
                $value .= '/'.$t['cidr'];
            }
            $rows[] = ['term' => $term, 'explanation' => __("mailcheck.spf_terms.$key", [
                'value' => $value,
                'domain' => $t['value'] ?? __('mailcheck.this_domain'),
                'service' => isset($service) ? Knowledge::name($service) : '',
            ])];
            unset($service);
        }

        return $rows;
    }

    private static function target(string $term): string
    {
        return preg_replace('/^[+\-~?]?[a-z0-9]+[:=]/i', '', $term) ?? $term;
    }

    private static function withAll(string $record, string $all): string
    {
        $terms = array_filter(preg_split('/\s+/', trim($record)) ?: [], fn ($t) => ! preg_match('/^[+\-~?]?all$/i', $t));

        return implode(' ', [...$terms, $all]);
    }
}
