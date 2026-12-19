<?php

namespace App\Services\MailCheck;

/**
 * The handover checklist (spec 7.2) from a finished scan, in the scan's language: only tasks, each with an id that
 * stays the same for the same situation on a later scan, so ticks carry over.
 */
final class HandoverChecklist
{
    // Parked domains get only the records of our policy (spec 2.9) that are still missing.
    private const PARKED = ['mx_null_missing' => 'mx', 'spf_parked_missing' => 'spf', 'dmarc_missing_parked' => 'dmarc', 'dmarc_parked_not_reject' => 'dmarc'];

    /**
     * @param  array<string, mixed>  $scan  the scan payload of MailCheckService
     * @return list<array{id: string, label: string, detail: string|null}>
     */
    public static function for(array $scan): array
    {
        $items = [];
        $add = function (string $id, string $key, array $params = [], ?string $detail = null) use (&$items): void {
            $items[$id] = ['id' => $id, 'label' => __("mailcheck.checklist.$key", $params), 'detail' => $detail];
        };
        $checks = $scan['checks'];

        if ($scan['is_parked']) {
            foreach ($scan['findings'] as $finding) {
                if (isset(self::PARKED[$finding['code']])) {
                    $record = $finding['suggested_record'];
                    $add('parked:'.self::PARKED[$finding['code']], 'parked', ['record' => "{$record['host']} {$record['type']} \"{$record['value']}\""]);
                }
            }

            return array_values($items);
        }

        $provider = $scan['mail_provider'];
        if (! in_array($provider['key'] ?? null, [null, 'none'], true)) {
            $add('provider', 'provider', ['provider' => $provider['name']], implode(', ', array_column($checks['mx']['records'], 'host')));
        }

        foreach ($scan['senders'] as $sender) {
            if ($sender['via'] === 'spf_include') {
                $sender['known']
                    ? $add("sender:{$sender['service_key']}", 'sender', ['service' => $sender['name'], 'include' => "include:{$sender['include']}"])
                    : $add("unknown:{$sender['include']}", 'unknown', ['item' => $sender['include']]);
            }
        }
        foreach ($checks['spf']['terms'] ?? [] as $term) {
            if (preg_match('/^\+?ip[46]:(\S+)$/i', $term['term'], $m)) {
                $add("unknown:$m[1]", 'unknown', ['item' => $m[1]]);
            }
        }

        $selectors = array_column(array_filter($checks['dkim']['selectors'], fn ($s) => $s['found'] && ! $s['revoked']), 'selector');
        if ($selectors !== []) {
            $add('dkim', 'dkim', ['selectors' => implode(', ', $selectors)]);
        } elseif ($checks['dkim']['status'] === 'not_found') {
            $add('dkim', 'dkim_missing');
        }

        if ($checks['dmarc']['status'] !== 'error') {
            $tags = array_column($checks['dmarc']['tags'], 'value', 'tag');
            $policy = strtolower(($checks['dmarc']['via_org_domain'] ? ($tags['sp'] ?? null) : null) ?? $tags['p'] ?? '');
            in_array($policy, ['quarantine', 'reject'], true) ? $add('dmarc', 'dmarc_keep', ['policy' => $policy]) : $add('dmarc', 'dmarc_start');
        }

        if (in_array($checks['mta_sts']['policy']['mode'] ?? null, ['testing', 'enforce'], true)) {
            $add('mta_sts', 'mta_sts');
        }
        if ($scan['dns_provider'] !== null) {
            $add('dns', 'dns', ['dns' => $scan['dns_provider']['name']]);
        }
        // The DS record matters at a DNS move even when validation is broken.
        if (($checks['dnssec']['ds'] ?? []) !== []) {
            $add('dnssec', 'dnssec');
        }
        if ($scan['registrar'] !== null) {
            $add('registrar', 'registrar', ['registrar' => $scan['registrar']]);
        }

        return array_values($items);
    }
}
