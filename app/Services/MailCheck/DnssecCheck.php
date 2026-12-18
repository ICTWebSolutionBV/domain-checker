<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\Resolver;
use App\Support\PublicSuffix;

/**
 * Spec 2.8: DNSSEC (a DS record at the parent, and the resolver validating the zone's answers) plus the nameservers.
 * ponytail: a fully broken chain makes validating resolvers answer SERVFAIL for everything, which the scan shows as
 * "could not check"; "DS without validated answers" only catches the softer cases. A dedicated validator would tell
 * them apart, if that ever matters.
 */
final class DnssecCheck implements Check
{
    public function run(string $domain, Resolver $dns): CheckResult
    {
        $org = PublicSuffix::registrableDomain($domain) ?? $domain;
        $data = ['enabled' => false, 'ds' => [], 'nameservers' => []];

        [$ds, $ns] = $dns->resolveMany([[$org, 'DS'], [$domain, 'NS']]);
        if (! $ns->exists() && $org !== $domain) {
            $ns = $dns->resolve($org, 'NS');
        }
        foreach ([$ds, $ns] as $answer) {
            if ($answer->status->isFailure()) {
                return CheckResult::failed('dnssec', "{$answer->name} {$answer->type}", $data);
            }
        }

        $data['ds'] = $ds->records;
        $data['nameservers'] = array_values(array_unique($ns->records));
        sort($data['nameservers']);
        $tld = substr($org, strrpos($org, '.') ?: 0);

        if ($ds->records === []) {
            return CheckResult::from($data, [Finding::make('dnssec', 'dnssec_off', 'warning', ['tld' => $tld, 'domain' => $org])]);
        }

        if (! $ns->authenticated) {
            return CheckResult::from($data, [Finding::make('dnssec', 'dnssec_broken', 'warning', ['domain' => $org], source: implode("\n", $ds->records))]);
        }

        $data['enabled'] = true;

        return CheckResult::from($data, [Finding::make('dnssec', 'dnssec_ok', 'ok', ['domain' => $org])]);
    }
}
