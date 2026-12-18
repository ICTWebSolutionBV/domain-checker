<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\DnsStatus;
use App\Services\MailCheck\Dns\Resolver;
use App\Support\PublicSuffix;

/**
 * Runs one mail-security scan and reports it as events (see the SSE contract in MailCheckController):
 * start, one check event per protocol as soon as it is done, then done with the full scan.
 */
final class MailCheckService
{
    public function __construct(
        private readonly Resolver $dns,
        private readonly MailPostureEvaluator $posture,
    ) {}

    /**
     * @param  list<string>  $selectors  extra DKIM selectors from the visitor
     * @param  callable(array<string, mixed>): void  $emit
     * @return array<string, mixed> the scan
     */
    /** NXDOMAIN holds for the name, not the type: one lookup tells whether the domain exists; the scan reuses it. */
    public function exists(string $domain): bool
    {
        return $this->dns->resolve($domain, 'MX')->status !== DnsStatus::NxDomain;
    }

    public function scan(string $domain, array $selectors, callable $emit): array
    {
        $started = hrtime(true);
        $org = PublicSuffix::registrableDomain($domain) ?? $domain;
        $scannedAt = now()->toIso8601String();
        $emit(['type' => 'start', 'domain' => $domain, 'org_domain' => $org, 'scanned_at' => $scannedAt]);

        // One concurrent round for every first-level lookup (DKIM's common selectors too); the checks then mostly
        // read from the resolver's cache and only go out again for SPF includes, MX hosts and rua authorisations.
        $first = [[$domain, 'MX'], [$domain, 'TXT'], ["_dmarc.$domain", 'TXT'], [$domain, 'A'], [$domain, 'AAAA']];
        if ($org !== $domain) {
            $first[] = ["_dmarc.$org", 'TXT'];
        }
        foreach ([...$selectors, ...config('mail-check.dkim_selectors')] as $selector) {
            $first[] = ["$selector._domainkey.$domain", 'TXT'];
        }
        $this->dns->resolveMany($first);

        $results = [];
        $n = 0;
        $publish = function (string $key, CheckResult $result) use (&$results, &$n, $emit): CheckResult {
            foreach ($result->findings as $i => $finding) {
                $result->findings[$i]['id'] = 'f'.++$n;
            }
            $results[$key] = $result;
            $emit(['type' => 'check', 'key' => $key, 'check' => $result->toArray(), 'findings' => $result->findings]);

            return $result;
        };

        $mx = $publish('mx', (new MxCheck)->run($domain, $this->dns));
        $spf = $publish('spf', $this->posture->withSpfSuggestion((new SpfCheck)->run($domain, $this->dns), $mx));
        $publish('dmarc', (new DmarcCheck)->run($domain, $this->dns));
        $dkim = $publish('dkim', (new DkimCheck($this->posture->dkimSelectors($mx, $spf, $selectors)))->run($domain, $this->dns));

        $findings = Finding::sort(array_merge(...array_values(array_map(fn (CheckResult $r) => $r->findings, $results))));
        $major = array_filter($findings, fn ($f) => ! $f['is_minor']);
        $counts = array_fill_keys(['critical', 'warning', 'info', 'ok'], 0);
        foreach ($major as $finding) {
            $counts[$finding['severity']]++;
        }

        $scan = [
            'domain' => $domain,
            'org_domain' => $org,
            'scanned_at' => $scannedAt,
            'duration_ms' => (int) round((hrtime(true) - $started) / 1e6),
            // Phase 2: score, verdict, parked detection, DNS provider and registrar.
            'score' => null,
            'verdict' => null,
            'verdict_sentence' => null,
            'counts' => $counts,
            'minor_count' => count($findings) - count($major),
            'mail_provider' => $this->posture->mailProvider($mx),
            'dns_provider' => null,
            'registrar' => null,
            'checks' => array_map(fn (CheckResult $r) => $r->toArray(), $results),
            'findings' => $findings,
            'senders' => $this->posture->senders($mx, $spf, $dkim),
        ];

        $emit(['type' => 'done', 'scan' => $scan]);

        return $scan;
    }
}
