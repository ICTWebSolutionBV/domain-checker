<?php

namespace App\Services\MailCheck;

use App\Support\PublicSuffix;

/**
 * The links between the checks (phase 1 part): DKIM selector hints from the MX and SPF services, the suggested SPF
 * record for the mail provider, the mail provider and the list of services that send for the domain.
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
    public function mailProvider(CheckResult $mx): array
    {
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
        if (! in_array($provider['key'], [null, 'none'], true)) {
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
}
