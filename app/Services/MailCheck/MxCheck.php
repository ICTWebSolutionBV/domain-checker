<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\DnsAnswer;
use App\Services\MailCheck\Dns\Resolver;

/** Spec 2.4: MX records, their resolution to A/AAAA and the mail provider. */
final class MxCheck implements Check
{
    public function run(string $domain, Resolver $dns): CheckResult
    {
        $mx = $dns->resolve($domain, 'MX');
        $data = ['records' => [], 'null_mx' => false, 'implicit' => false, 'starttls' => 'skipped'];

        if ($mx->status->isFailure()) {
            return CheckResult::failed('mx', "$domain MX", $data);
        }

        $records = [];
        foreach ($mx->records as $record) {
            [$priority, $host] = array_pad(explode(' ', $record, 2), 2, '');
            $records[] = ['priority' => (int) $priority, 'host' => rtrim(strtolower($host), '.')];
        }
        usort($records, fn ($a, $b) => $a['priority'] <=> $b['priority']);

        if ($records === []) {
            return $this->withoutMx($domain, $dns, $data);
        }

        // Null MX (RFC 7505): one record "0 .", the domain accepts no mail.
        if (count($records) === 1 && $records[0]['host'] === '') {
            $data['null_mx'] = true;

            return CheckResult::from($data, [Finding::make('mx', 'mx_null', 'ok', source: '0 .')]);
        }

        $findings = [];
        $hosts = array_values(array_filter(array_column($records, 'host'), fn ($h) => ! filter_var($h, FILTER_VALIDATE_IP)));
        $answers = $dns->resolveMany(array_merge(...array_map(fn ($h) => [[$h, 'A'], [$h, 'AAAA']], $hosts)));
        $byHost = [];
        foreach ($answers as $answer) {
            if ($answer->status->isFailure()) {
                return CheckResult::failed('mx', "{$answer->name} {$answer->type}", $data);
            }
            $byHost[$answer->name][] = $answer;
        }

        $unresolved = 0;
        foreach ($records as $record) {
            $host = $record['host'];
            $row = $record + ['ips' => [], 'provider_key' => Knowledge::service('mx_providers', $host)];

            if (filter_var($host, FILTER_VALIDATE_IP)) {
                $findings[] = Finding::make('mx', 'mx_ip_literal', 'critical', ['host' => $host], source: "{$record['priority']} $host");
                $unresolved++;
            } else {
                /** @var list<DnsAnswer> $pair */
                $pair = $byHost[$host] ?? [];
                $row['ips'] = array_merge(...array_map(fn (DnsAnswer $a) => $a->records, $pair));
                if ($row['ips'] === []) {
                    $unresolved++;
                }
                $chain = array_values(array_filter(array_map(fn (DnsAnswer $a) => $a->cnameChain, $pair)))[0] ?? [];
                if ($chain !== []) {
                    $row['cname_chain'] = $chain;
                    $findings[] = Finding::make('mx', 'mx_cname', 'warning', ['host' => $host, 'target' => end($chain)], source: "{$record['priority']} $host");
                }
            }
            $data['records'][] = $row;
        }

        $first = $data['records'][0];
        $provider = $first['provider_key'] ? Knowledge::name($first['provider_key']) : $first['host'];
        $count = count($records);

        if ($unresolved === $count) {
            $findings[] = Finding::make('mx', 'mx_none_resolve', 'critical', ['count' => $count]);
        } elseif ($unresolved > 0) {
            $findings[] = Finding::make('mx', 'mx_some_unresolved', 'warning', ['count' => $unresolved, 'total' => $count]);
        }
        if ($count === 1) {
            $findings[] = Finding::make('mx', 'mx_single', 'info', ['host' => $first['host']], minor: true);
        }
        if ($unresolved === 0) {
            $findings[] = Finding::make('mx', 'mx_ok', 'ok', ['provider' => $provider, 'count' => $count, 'host' => $first['host']]);
        }

        return CheckResult::from($data, $findings);
    }

    /** No MX: an A/AAAA record means implicit MX (RFC 5321 5.1), otherwise the domain receives no mail. */
    private function withoutMx(string $domain, Resolver $dns, array $data): CheckResult
    {
        [$a, $aaaa] = $dns->resolveMany([[$domain, 'A'], [$domain, 'AAAA']]);
        foreach ([$a, $aaaa] as $answer) {
            if ($answer->status->isFailure()) {
                return CheckResult::failed('mx', "$domain {$answer->type}", $data);
            }
        }

        $ips = array_merge($a->records, $aaaa->records);
        if ($ips === []) {
            return CheckResult::from($data, [Finding::make('mx', 'mx_missing', 'warning', ['domain' => $domain],
                suggested: ['host' => '@', 'type' => 'MX', 'value' => '0 .'])]);
        }

        $data['implicit'] = true;
        $data['a_records'] = $ips;

        return CheckResult::from($data, [Finding::make('mx', 'mx_implicit', 'info', ['domain' => $domain, 'ips' => implode(', ', $ips)])]);
    }
}
