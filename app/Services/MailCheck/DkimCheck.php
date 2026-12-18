<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\Resolver;

/**
 * Spec 2.3: DKIM keys under the hinted, custom and common selectors. Nothing found is "not found", never "missing":
 * the domain may sign with a selector we do not know.
 */
final class DkimCheck implements Check
{
    /** @param  array<string, string>  $selectors  selector => source (mx|spf|custom|list), in the order to show them */
    public function __construct(private readonly array $selectors) {}

    public function run(string $domain, Resolver $dns): CheckResult
    {
        $names = array_map('strval', array_keys($this->selectors));
        $answers = $names ? $dns->resolveMany(array_map(fn ($s) => ["$s._domainkey.$domain", 'TXT'], $names)) : [];
        $rows = [];
        $findings = [];
        $failed = null;

        foreach ($answers as $i => $answer) {
            $selector = $names[$i];
            $row = ['selector' => $selector, 'found' => false, 'source' => $this->selectors[$selector], 'cname_chain' => [],
                'key_type' => null, 'key_bits' => null, 'testing' => false, 'revoked' => false];

            // Only a record with a p= tag is a key: wildcard TXT records (an SPF record, say) are not.
            $record = $answer->status->isFailure() ? null
                : collect($answer->records)->first(fn ($r) => (bool) preg_match('/(^|;)\s*p\s*=/i', $r));
            $failed ??= $answer->status->isFailure() ? "{$answer->name} TXT" : null;

            if ($record !== null) {
                $tags = self::tags($record);
                $type = strtolower($tags['k'] ?? 'rsa');
                $key = preg_replace('/\s+/', '', $tags['p'] ?? '') ?? '';
                $params = ['selector' => $selector, 'host' => $answer->name];
                $row = array_replace($row, ['found' => true, 'cname_chain' => $answer->cnameChain, 'key_type' => $type,
                    'testing' => in_array('y', explode(':', strtolower($tags['t'] ?? '')), true)]);

                if ($key === '') {
                    $row['revoked'] = true;
                    $findings[] = Finding::make('dkim', 'dkim_revoked', 'info', $params, source: $record);
                } elseif (($bits = self::keyBits($type, $key)) === null) {
                    $findings[] = Finding::make('dkim', 'dkim_invalid_key', 'critical', $params + ['type' => $type], source: $record);
                } else {
                    $row['key_bits'] = $bits;
                    if ($type === 'rsa' && $bits < 2048) {
                        $findings[] = Finding::make('dkim', 'dkim_rsa_1024', 'info', $params + ['bits' => $bits], minor: true, source: $record);
                    }
                }
                if ($row['testing']) {
                    $findings[] = Finding::make('dkim', 'dkim_testing', 'warning', $params, source: $record);
                }
            }
            $rows[] = $row;
        }

        $data = ['tried' => count($rows), 'selectors' => $rows];
        $active = array_values(array_filter($rows, fn ($r) => $r['found'] && ! $r['revoked']));

        if ($active === []) {
            if ($failed !== null) {
                return CheckResult::failed('dkim', $failed, $data);
            }
            $findings[] = Finding::make('dkim', 'dkim_not_found', 'warning', ['tried' => count($rows)]);

            return CheckResult::from($data, $findings, 'not_found');
        }

        $list = implode(', ', array_column($active, 'selector'));
        if (! in_array('custom', array_column($active, 'source'), true)) {
            $findings[] = Finding::make('dkim', 'dkim_guessed', 'info', ['selectors' => $list]);
        }
        if (! array_intersect(['critical', 'warning'], array_column($findings, 'severity'))) {
            $findings[] = Finding::make('dkim', 'dkim_ok', 'ok', ['selectors' => $list, 'count' => count($active)]);
        }

        return CheckResult::from($data, $findings);
    }

    /** Key length in bits, or null when p= is not a valid key of type k=. */
    public static function keyBits(string $type, string $base64): ?int
    {
        $raw = base64_decode($base64, true);
        if ($raw === false || $raw === '') {
            return null;
        }

        if ($type === 'ed25519') {
            return strlen($raw) === 32 ? 256 : null;
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($raw), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = $type === 'rsa' ? @openssl_pkey_get_public($pem) : false;
        $details = $key ? openssl_pkey_get_details($key) : false;

        return $details && $details['type'] === OPENSSL_KEYTYPE_RSA ? (int) $details['bits'] : null;
    }

    /** @return array<string, string> */
    private static function tags(string $record): array
    {
        $tags = [];
        foreach (explode(';', $record) as $part) {
            [$tag, $value] = array_pad(explode('=', $part, 2), 2, '');
            if (trim($tag) !== '') {
                $tags[strtolower(trim($tag))] ??= trim($value);
            }
        }

        return $tags;
    }
}
