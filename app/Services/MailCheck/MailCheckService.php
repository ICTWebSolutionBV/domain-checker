<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\DnsStatus;
use App\Services\MailCheck\Dns\Resolver;
use App\Services\RdapService;
use App\Support\PublicSuffix;

/**
 * Runs one mail-security scan and reports it as events (see the SSE contract in MailCheckController):
 * start, one check event per protocol as soon as it is final, then done with the full scan.
 */
final class MailCheckService
{
    public function __construct(
        private readonly Resolver $dns,
        private readonly MailPostureEvaluator $posture,
        private readonly PolicyFetcher $fetcher,
        private readonly RdapService $rdap,
    ) {}

    /** NXDOMAIN holds for the name, not the type: one lookup tells whether the domain exists; the scan reuses it. */
    public function exists(string $domain): bool
    {
        return $this->dns->resolve($domain, 'MX')->status !== DnsStatus::NxDomain;
    }

    /**
     * @param  list<string>  $selectors  extra DKIM selectors from the visitor
     * @param  callable(array<string, mixed>): void  $emit
     * @return array<string, mixed> the scan
     */
    public function scan(string $domain, array $selectors, callable $emit): array
    {
        $started = hrtime(true);
        $org = PublicSuffix::registrableDomain($domain) ?? $domain;
        $scannedAt = now()->toIso8601String();
        $emit(['type' => 'start', 'domain' => $domain, 'org_domain' => $org, 'scanned_at' => $scannedAt]);

        // One concurrent round for every first-level lookup (DKIM's common selectors too); the checks then mostly
        // read from the resolver's cache and only go out again for SPF includes, MX hosts and rua authorisations.
        $first = [[$domain, 'MX'], [$domain, 'TXT'], ["_dmarc.$domain", 'TXT'], [$domain, 'A'], [$domain, 'AAAA'],
            ["_mta-sts.$domain", 'TXT'], ["_smtp._tls.$domain", 'TXT'], ["default._bimi.$domain", 'TXT'], [$org, 'DS'], [$domain, 'NS']];
        if ($org !== $domain) {
            $first[] = ["_dmarc.$org", 'TXT'];
            $first[] = [$org, 'NS'];
        }
        foreach ([...$selectors, ...config('mail-check.dkim_selectors')] as $selector) {
            $first[] = ["$selector._domainkey.$domain", 'TXT'];
        }
        $this->dns->resolveMany($first);

        // MX and SPF decide whether the domain is parked, which changes how they (and the rest) are judged,
        // so they are published only after that decision.
        $mx = (new MxCheck)->run($domain, $this->dns);
        $spf = $this->posture->withSpfSuggestion((new SpfCheck)->run($domain, $this->dns), $mx);
        $parked = $this->posture->isParked($mx, $spf);

        $results = [];
        $n = 0;
        $publish = function (string $key, CheckResult $result) use (&$results, &$n, $parked, $emit, $domain): CheckResult {
            if ($parked) {
                $result = $this->posture->park($key, $result, $domain);
            }
            $result = $this->posture->weigh($key, $result, $parked);
            foreach ($result->findings as $i => $finding) {
                $result->findings[$i]['id'] = 'f'.++$n;
            }
            $results[$key] = $result;
            $emit(['type' => 'check', 'key' => $key, 'is_parked' => $parked, 'check' => $result->toArray(), 'findings' => $result->findings]);

            return $result;
        };

        $mx = $publish('mx', $mx);
        $spf = $publish('spf', $spf);
        $dmarc = $publish('dmarc', (new DmarcCheck)->run($domain, $this->dns));

        if ($parked) {
            // Not applicable: park() replaces each with a not_set result in the check's shape.
            foreach (['dkim', 'mta_sts', 'tls_rpt', 'bimi'] as $key) {
                $publish($key, new CheckResult('not_set', '', [], []));
            }
            $dkim = $results['dkim'];
        } else {
            $dkim = $publish('dkim', (new DkimCheck($this->posture->dkimSelectors($mx, $spf, $selectors)))->run($domain, $this->dns));
            $publish('mta_sts', (new MtaStsCheck($this->fetcher))->run($domain, $this->dns));
            $publish('tls_rpt', (new TlsRptCheck)->run($domain, $this->dns));
            $publish('bimi', $this->posture->bimiAgainstDmarc((new BimiCheck($this->fetcher))->run($domain, $this->dns), $dmarc));
        }
        $dnssec = $publish('dnssec', (new DnssecCheck)->run($domain, $this->dns));

        $findings = Finding::sort(array_merge(...array_values(array_map(fn (CheckResult $r) => $r->findings, $results))));
        $major = array_filter($findings, fn ($f) => ! $f['is_minor']);
        $counts = array_fill_keys(['critical', 'warning', 'info', 'ok'], 0);
        foreach ($major as $finding) {
            $counts[$finding['severity']]++;
        }
        $verdict = $this->posture->verdict($findings);
        $score = $this->posture->score($results);

        $scan = [
            'domain' => $domain,
            'org_domain' => $org,
            'scanned_at' => $scannedAt,
            'duration_ms' => 0,
            'score' => $score,
            'verdict' => $verdict,
            'is_parked' => $parked,
            'verdict_sentence' => $this->posture->sentence($findings, $verdict, $parked, $domain, $score !== null),
            'counts' => $counts,
            'minor_count' => count($findings) - count($major),
            'mail_provider' => $this->posture->mailProvider($mx),
            'dns_provider' => $this->posture->dnsProvider($dnssec),
            'registrar' => $this->rdap->registrar($org, (int) config('mail-check.registrar_timeout', 2)),
            'checks' => collect(['spf', 'dmarc', 'dkim', 'mx', 'mta_sts', 'tls_rpt', 'bimi', 'dnssec'])
                ->mapWithKeys(fn ($key) => [$key => $results[$key]->toArray()])->all(),
            'findings' => $findings,
            'senders' => $this->posture->senders($mx, $spf, $dkim),
        ];
        $scan['checklist'] = HandoverChecklist::for($scan);
        $scan['duration_ms'] = (int) round((hrtime(true) - $started) / 1e6);

        $emit(['type' => 'done', 'scan' => $scan]);

        return $scan;
    }
}
