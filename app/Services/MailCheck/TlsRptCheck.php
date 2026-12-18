<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\Resolver;

/** Spec 2.6 / RFC 8460: the _smtp._tls TXT record. Optional, so missing is a minor info. */
final class TlsRptCheck implements Check
{
    public function run(string $domain, Resolver $dns): CheckResult
    {
        $host = "_smtp._tls.$domain";
        $data = ['record' => null];

        $txt = $dns->resolve($host, 'TXT');
        if ($txt->status->isFailure()) {
            return CheckResult::failed('tls_rpt', "$host TXT", $data);
        }

        $records = array_values(array_filter($txt->records, fn ($r) => (bool) preg_match('/^v=TLSRPTv1\s*(;|$)/i', trim($r))));
        if ($records === []) {
            return CheckResult::from($data, [Finding::make('tls_rpt', 'tls_rpt_missing', 'info', minor: true,
                suggested: ['host' => '_smtp._tls', 'type' => 'TXT', 'value' => "v=TLSRPTv1; rua=mailto:tlsrpt@$domain"])], 'not_set');
        }

        $data['record'] = implode("\n", $records);
        preg_match('/(^|;)\s*rua\s*=\s*([^;]+)/i', $records[0], $m);
        $rua = array_values(array_filter(array_map('trim', explode(',', $m[2] ?? '')), fn ($u) => (bool) preg_match('#^(mailto:[^@\s]+@[^@\s]+|https://\S+)$#i', $u)));

        if (count($records) > 1 || $rua === []) {
            return CheckResult::from($data, [Finding::make('tls_rpt', 'tls_rpt_invalid', 'warning', ['host' => $host], source: $data['record'])]);
        }

        return CheckResult::from($data, [Finding::make('tls_rpt', 'tls_rpt_ok', 'ok', ['rua' => implode(', ', array_map(fn ($u) => preg_replace('/^mailto:/i', '', $u), $rua))])]);
    }
}
