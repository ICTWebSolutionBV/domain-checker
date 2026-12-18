<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\Resolver;

/**
 * Spec 2.5 / RFC 8461: the _mta-sts TXT record and the policy file, with its mx patterns checked against the MX hosts.
 * Mode testing scores half (status warning, but only an info finding: it is the recommended first step and must not
 * pull the verdict down); mode none withdraws the policy and counts as not set.
 */
final class MtaStsCheck implements Check
{
    private const MAX_BYTES = 65536;

    public function __construct(private readonly PolicyFetcher $fetcher) {}

    public function run(string $domain, Resolver $dns): CheckResult
    {
        $url = "https://mta-sts.$domain/.well-known/mta-sts.txt";
        $data = ['txt' => null, 'policy' => null, 'policy_url' => $url, 'error' => null];

        [$txt, $mx] = $dns->resolveMany([["_mta-sts.$domain", 'TXT'], [$domain, 'MX']]);
        if ($txt->status->isFailure()) {
            return CheckResult::failed('mta_sts', "_mta-sts.$domain TXT", $data);
        }

        $records = array_values(array_filter($txt->records, fn ($r) => (bool) preg_match('/^v=STSv1\s*(;|$)/i', trim($r))));
        if ($records === []) {
            return CheckResult::from($data, [Finding::make('mta_sts', 'mta_sts_missing', 'info', ['domain' => $domain],
                suggested: ['host' => '_mta-sts', 'type' => 'TXT', 'value' => 'v=STSv1; id='.now()->format('YmdHis')])], 'not_set');
        }

        $data['txt'] = implode("\n", $records);
        $findings = [];
        if (count($records) > 1 || ! preg_match('/(^|;)\s*id\s*=\s*[a-z0-9]{1,32}\s*(;|$)/i', $records[0])) {
            $findings[] = Finding::make('mta_sts', 'mta_sts_txt_invalid', 'warning', ['count' => count($records)], source: $data['txt']);
        }

        $fetched = $this->fetcher->get($url, self::MAX_BYTES);
        if ($fetched['reason'] === 'timeout') {
            $data['error'] = __('mailcheck.fetch_reasons.timeout');

            return CheckResult::from($data, [Finding::make('mta_sts', 'mta_sts_unchecked', 'info', ['name' => $url])], 'error');
        }
        if (! $fetched['ok']) {
            $data['error'] = PolicyFetcher::describe($fetched['reason']);
            $findings[] = Finding::make('mta_sts', 'mta_sts_policy_unreachable', 'warning', ['url' => $url, 'reason' => $data['error']]);

            return CheckResult::from($data, $findings);
        }

        $policy = self::parse((string) $fetched['body']);
        $data['policy'] = $policy;
        $problem = match (true) {
            $policy['version'] !== 'STSv1' => 'version',
            ! in_array($policy['mode'], ['enforce', 'testing', 'none'], true) => 'mode',
            $policy['max_age'] === null || $policy['max_age'] > 31557600 => 'max_age',
            $policy['mode'] !== 'none' && $policy['mx'] === [] => 'mx',
            default => null,
        };
        if ($problem !== null) {
            $findings[] = Finding::make('mta_sts', 'mta_sts_policy_invalid', 'warning', ['problem' => __("mailcheck.mta_sts_problems.$problem")], source: $fetched['body']);

            return CheckResult::from($data, $findings);
        }

        if ($policy['mode'] === 'none') {
            $findings[] = Finding::make('mta_sts', 'mta_sts_mode_none', 'info');

            return CheckResult::from($data, $findings, 'not_set');
        }

        if ($mx->status->isFailure()) {
            return CheckResult::failed('mta_sts', "$domain MX", $data);
        }
        $hosts = array_filter(array_map(fn ($r) => rtrim(explode(' ', $r, 2)[1] ?? '', '.'), $mx->records), fn ($h) => $h !== '');
        $unmatched = array_values(array_filter($hosts, fn ($host) => ! self::matchesAny($host, $policy['mx'])));
        if ($unmatched !== []) {
            $findings[] = Finding::make('mta_sts', 'mta_sts_mx_mismatch', 'warning', ['hosts' => implode(', ', $unmatched), 'patterns' => implode(', ', $policy['mx'])]);
        }

        $days = intdiv((int) $policy['max_age'], 86400);
        if ($policy['mode'] === 'testing') {
            // Like BIMI without VMC: valid, so ok with full points; the info finding says it is not enforced yet.
            $findings[] = Finding::make('mta_sts', 'mta_sts_testing', 'info', ['days' => $days]);

            return CheckResult::from($data, $findings);
        }

        if (! array_intersect(['warning', 'critical'], array_column($findings, 'severity'))) {
            $findings[] = Finding::make('mta_sts', 'mta_sts_enforce', 'ok', ['days' => $days]);
        }

        return CheckResult::from($data, $findings);
    }

    /** @return array{version: string|null, mode: string|null, mx: list<string>, max_age: int|null} */
    private static function parse(string $body): array
    {
        $policy = ['version' => null, 'mode' => null, 'mx' => [], 'max_age' => null];
        foreach (preg_split('/\r?\n/', $body) ?: [] as $line) {
            if (! preg_match('/^\s*([a-z_]+)\s*:\s*(.*?)\s*$/i', $line, $m)) {
                continue;
            }
            $key = strtolower($m[1]);
            match ($key) {
                'version' => $policy['version'] = $m[2],
                'mode' => $policy['mode'] = strtolower($m[2]),
                'mx' => $policy['mx'][] = strtolower(rtrim($m[2], '.')),
                'max_age' => $policy['max_age'] = ctype_digit($m[2]) ? (int) $m[2] : null,
                default => null,
            };
        }

        return $policy;
    }

    /** RFC 8461 4.1: "*.example.com" matches exactly one extra label. */
    private static function matchesAny(string $host, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if ($pattern === $host) {
                return true;
            }
            if (str_starts_with($pattern, '*.')) {
                [$label, $rest] = array_pad(explode('.', $host, 2), 2, '');
                if ($label !== '' && $rest === substr($pattern, 2)) {
                    return true;
                }
            }
        }

        return false;
    }
}
