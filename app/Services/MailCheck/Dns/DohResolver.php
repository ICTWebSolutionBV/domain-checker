<?php

namespace App\Services\MailCheck\Dns;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * DNS-over-HTTPS (JSON API) resolver: Cloudflare first, Google only when Cloudflare could not be reached,
 * timed out or answered with a non-200 (never on NXDOMAIN or SERVFAIL: those are real DNS answers).
 */
class DohResolver implements Resolver
{
    private const PRIMARY = 'https://cloudflare-dns.com/dns-query';

    private const FALLBACK = 'https://dns.google/resolve';

    private const TIMEOUT = 2;

    private const TYPES = [
        'A' => 1, 'NS' => 2, 'CNAME' => 5, 'SOA' => 6, 'PTR' => 12, 'MX' => 15, 'TXT' => 16,
        'AAAA' => 28, 'SRV' => 33, 'DS' => 43, 'DNSKEY' => 48, 'TLSA' => 52, 'CAA' => 257,
    ];

    /** @var array<string, DnsAnswer> */
    private array $memo = [];

    public function resolve(string $name, string $type): DnsAnswer
    {
        return $this->resolveMany([[$name, $type]])[0];
    }

    public function resolveMany(array $queries): array
    {
        $keys = [];
        $todo = [];

        foreach ($queries as [$name, $type]) {
            $name = rtrim(strtolower(trim($name)), '.');
            $type = strtoupper($type);
            $key = $keys[] = "{$name}|{$type}";

            if (! isset($this->memo[$key])) {
                $todo[$key] = [$name, $type];
            }
        }

        $raw = $this->fetch($todo, self::PRIMARY);

        // Fallback only for lookups that never got a usable HTTP answer.
        $failed = array_filter($raw, fn ($r) => ! is_array($r));

        if ($failed !== []) {
            $retry = $this->fetch(array_intersect_key($todo, $failed), self::FALLBACK);

            foreach ($retry as $key => $result) {
                // Both down: keep a Timeout from the first attempt rather than replace it with a bare Error.
                if (is_array($result) || $raw[$key] !== DnsStatus::Timeout) {
                    $raw[$key] = $result;
                }
            }
        }

        foreach ($todo as $key => [$name, $type]) {
            $this->memo[$key] = is_array($raw[$key])
                ? $this->parse($name, $type, $raw[$key])
                : new DnsAnswer($name, $type, $raw[$key]);
        }

        return array_map(fn ($key) => $this->memo[$key], $keys);
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $todo
     * @return array<string, array<string, mixed>|DnsStatus> decoded JSON, or Timeout/Error when the transport failed
     */
    private function fetch(array $todo, string $endpoint): array
    {
        if ($todo === []) {
            return [];
        }

        $responses = Http::pool(function (Pool $pool) use ($todo, $endpoint) {
            foreach ($todo as $key => [$name, $type]) {
                $pool->as($key)->timeout(self::TIMEOUT)->withHeaders(['accept' => 'application/dns-json'])
                    ->get($endpoint, ['name' => $name, 'type' => $type]);
            }
        });

        $out = [];

        foreach ($todo as $key => $_) {
            $response = $responses[$key] ?? null;
            $json = $response instanceof Response && $response->status() === 200 ? $response->json() : null;

            $out[$key] = is_array($json) && isset($json['Status'])
                ? $json
                : ($response instanceof Response ? DnsStatus::Error : DnsStatus::Timeout);
        }

        return $out;
    }

    /** @param  array<string, mixed>  $json */
    private function parse(string $name, string $type, array $json): DnsAnswer
    {
        $authenticated = (bool) ($json['AD'] ?? false);
        $status = match ((int) $json['Status']) {
            0 => DnsStatus::Ok,
            3 => DnsStatus::NxDomain,
            2 => DnsStatus::ServFail,
            default => DnsStatus::Error,
        };

        if ($status !== DnsStatus::Ok) {
            return new DnsAnswer($name, $type, $status, authenticated: $authenticated);
        }

        $wanted = self::TYPES[$type] ?? null;
        $cnames = [];
        $records = [];
        $ttl = null;

        foreach ($json['Answer'] ?? [] as $rr) {
            $rrType = (int) ($rr['type'] ?? 0);
            $data = (string) ($rr['data'] ?? '');

            if ($rrType === 5 && $wanted !== 5) {
                $cnames[$this->host((string) ($rr['name'] ?? ''))] = $this->host($data);
            } elseif ($rrType === $wanted) {
                $records[] = $this->record($type, $data);
            } else {
                continue;
            }

            $ttl = min($ttl ?? PHP_INT_MAX, (int) ($rr['TTL'] ?? 0));
        }

        $chain = [];

        if ($cnames !== []) {
            $current = $name;
            $chain = [$name];

            while (isset($cnames[$current]) && ! in_array($cnames[$current], $chain, true)) {
                $chain[] = $current = $cnames[$current];
            }
        }

        return new DnsAnswer(
            $name,
            $type,
            $records === [] ? DnsStatus::NoData : DnsStatus::Ok,
            $records,
            $chain,
            $ttl,
            $authenticated,
        );
    }

    private function record(string $type, string $data): string
    {
        return match ($type) {
            'TXT' => $this->txt($data),
            'MX' => $this->mx($data),
            'CNAME', 'NS', 'PTR' => $this->host($data),
            'AAAA' => strtolower($data),
            default => $data,
        };
    }

    private function host(string $host): string
    {
        return rtrim(strtolower($host), '.');
    }

    /** "10 Mail.Example.com." -> "10 mail.example.com"; the null MX "0 ." stays "0 .". */
    private function mx(string $data): string
    {
        [$pref, $host] = array_pad(preg_split('/\s+/', trim($data), 2), 2, '');

        return $pref.' '.($host === '.' ? '.' : $this->host($host));
    }

    /** `"v=spf1 " "include:x"` -> `v=spf1 include:x`; resolvers escape quotes and backslashes inside a string. */
    private function txt(string $data): string
    {
        if (! preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/s', $data, $m)) {
            return $data; // some resolvers return the text unquoted
        }

        return implode('', array_map(
            fn ($part) => preg_replace_callback('/\\\\(\d{3}|.)/s', fn ($e) => ctype_digit($e[1]) ? chr((int) $e[1] & 0xFF) : $e[1], $part),
            $m[1],
        ));
    }
}
