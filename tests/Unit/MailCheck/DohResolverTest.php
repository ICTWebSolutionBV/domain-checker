<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\Dns\DnsStatus;
use App\Services\MailCheck\Dns\DohResolver;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DohResolverTest extends TestCase
{
    private const CF = 'cloudflare-dns.com/*';

    private const GOOGLE = 'dns.google/*';

    private function answer(int $status, array $rr = [], array $extra = []): PromiseInterface
    {
        return Http::response(['Status' => $status, 'Answer' => $rr] + $extra);
    }

    private function rr(string $name, int $type, string $data, int $ttl = 300): array
    {
        return ['name' => $name, 'type' => $type, 'TTL' => $ttl, 'data' => $data];
    }

    public function test_txt_record_is_joined_and_authenticated_flag_is_kept(): void
    {
        Http::fake([self::CF => $this->answer(0, [$this->rr('example.com', 16, '"v=spf1 " "include:a.example -all"', 120), $this->rr('example.com', 16, '"other"', 60)], ['AD' => true])]);

        $a = (new DohResolver)->resolve('Example.com.', 'txt');

        $this->assertSame(DnsStatus::Ok, $a->status);
        $this->assertSame(['v=spf1 include:a.example -all', 'other'], $a->records);
        $this->assertSame(60, $a->ttl);
        $this->assertTrue($a->authenticated);
        $this->assertSame('example.com', $a->name);
        Http::assertSent(fn (Request $r) => $r->hasHeader('accept', 'application/dns-json') && $r['name'] === 'example.com' && $r['type'] === 'TXT');
    }

    public function test_txt_escaped_quote_and_backslash_and_decimal_escape(): void
    {
        Http::fake([self::CF => $this->answer(0, [$this->rr('x.nl', 16, '"a\\"b" "c\\\\d\\065"')])]);

        $this->assertSame(['a"bc\\dA'], (new DohResolver)->resolve('x.nl', 'TXT')->records);
    }

    public function test_nxdomain_and_servfail_do_not_use_the_fallback(): void
    {
        Http::fake([self::CF => Http::sequence()->push(['Status' => 3])->push(['Status' => 2]), self::GOOGLE => Http::response(['Status' => 0])]);
        $resolver = new DohResolver;

        $this->assertSame(DnsStatus::NxDomain, $resolver->resolve('nope.example', 'A')->status);
        $this->assertSame(DnsStatus::ServFail, $resolver->resolve('bad.example', 'A')->status);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'dns.google'));
    }

    public function test_other_rcode_is_error(): void
    {
        Http::fake([self::CF => Http::response(['Status' => 5])]);

        $this->assertSame(DnsStatus::Error, (new DohResolver)->resolve('x.example', 'A')->status);
    }

    public function test_nodata_when_no_record_of_the_type_remains(): void
    {
        Http::fake([self::CF => Http::response(['Status' => 0, 'Authority' => [['type' => 6]]])]);
        $a = (new DohResolver)->resolve('x.example', 'MX');

        $this->assertSame(DnsStatus::NoData, $a->status);
        $this->assertFalse($a->exists());
    }

    public function test_cname_chain_is_recorded_and_a_dangling_cname_is_nodata(): void
    {
        Http::fake([self::CF => Http::sequence()
            ->push(['Status' => 0, 'Answer' => [
                $this->rr('a.example.', 5, 'B.Example.', 100),
                $this->rr('b.example', 5, 'c.example.', 200),
                $this->rr('c.example', 1, '192.0.2.1', 50),
            ]])
            ->push(['Status' => 0, 'Answer' => [$this->rr('d.example', 5, 'gone.example.')]]),
        ]);
        $resolver = new DohResolver;

        $a = $resolver->resolve('a.example', 'A');
        $this->assertSame(['192.0.2.1'], $a->records);
        $this->assertSame(['a.example', 'b.example', 'c.example'], $a->cnameChain);
        $this->assertSame(50, $a->ttl);

        $b = $resolver->resolve('d.example', 'TXT');
        $this->assertSame(DnsStatus::NoData, $b->status);
        $this->assertSame(['d.example', 'gone.example'], $b->cnameChain);
    }

    public function test_querying_cname_returns_the_target_as_record(): void
    {
        Http::fake([self::CF => Http::response(['Status' => 0, 'Answer' => [$this->rr('s.example', 5, 'T.Host.Net.')]])]);
        $a = (new DohResolver)->resolve('s.example', 'CNAME');

        $this->assertSame(['t.host.net'], $a->records);
        $this->assertSame([], $a->cnameChain);
    }

    public function test_mx_is_normalised_and_null_mx_is_kept(): void
    {
        Http::fake([self::CF => Http::sequence()
            ->push(['Status' => 0, 'Answer' => [$this->rr('x.nl', 15, '10 Mail1.Example.COM.'), $this->rr('x.nl', 15, '20  mail2.example.com.')]])
            ->push(['Status' => 0, 'Answer' => [$this->rr('y.nl', 15, '0 .')]]),
        ]);
        $resolver = new DohResolver;

        $this->assertSame(['10 mail1.example.com', '20 mail2.example.com'], $resolver->resolve('x.nl', 'MX')->records);
        $this->assertSame(['0 .'], $resolver->resolve('y.nl', 'MX')->records);
    }

    public function test_aaaa_is_lowercased(): void
    {
        Http::fake([self::CF => Http::response(['Status' => 0, 'Answer' => [$this->rr('x.nl', 28, '2001:DB8::1')]])]);

        $this->assertSame(['2001:db8::1'], (new DohResolver)->resolve('x.nl', 'AAAA')->records);
    }

    public function test_falls_back_to_google_on_transport_error_and_non_200(): void
    {
        Http::fake([
            self::CF => Http::sequence()->pushFailedConnection()->push('oops', 503),
            self::GOOGLE => Http::response(['Status' => 0, 'Answer' => [$this->rr('x.nl', 1, '192.0.2.9')]]),
        ]);
        $resolver = new DohResolver;

        $this->assertSame(['192.0.2.9'], $resolver->resolve('x.nl', 'A')->records);
        $this->assertSame(['192.0.2.9'], $resolver->resolve('y.nl', 'A')->records);
        $this->assertCount(2, Http::recorded(fn (Request $r) => str_contains($r->url(), 'dns.google')));
    }

    public function test_both_down_gives_timeout(): void
    {
        Http::fake([self::CF => Http::failedConnection(), self::GOOGLE => Http::failedConnection()]);

        $status = (new DohResolver)->resolve('x.nl', 'A')->status;

        $this->assertSame(DnsStatus::Timeout, $status);
        $this->assertTrue($status->isFailure());
    }

    public function test_both_answering_badly_gives_error(): void
    {
        Http::fake([self::CF => Http::response('bad', 500), self::GOOGLE => Http::response('bad', 502)]);

        $this->assertSame(DnsStatus::Error, (new DohResolver)->resolve('x.nl', 'A')->status);
    }

    public function test_a_timeout_is_not_masked_by_a_bad_fallback_answer(): void
    {
        Http::fake([self::CF => Http::failedConnection(), self::GOOGLE => Http::response('bad', 502)]);

        $this->assertSame(DnsStatus::Timeout, (new DohResolver)->resolve('x.nl', 'A')->status);
    }

    public function test_same_name_and_type_is_never_asked_twice(): void
    {
        Http::fake([self::CF => Http::response(['Status' => 0, 'Answer' => [$this->rr('x.nl', 1, '192.0.2.1')]])]);
        $resolver = new DohResolver;

        $resolver->resolve('x.nl', 'A');
        $resolver->resolve('X.NL.', 'a');
        $resolver->resolveMany([['x.nl', 'A'], ['x.nl', 'AAAA'], ['x.nl', 'AAAA']]);

        Http::assertSentCount(2);
    }

    public function test_resolve_many_keeps_the_order_and_mixes_outcomes(): void
    {
        Http::fake(fn (Request $r) => $r['name'] === 'gone.nl'
            ? Http::response(['Status' => 3])
            : Http::response(['Status' => 0, 'Answer' => [$this->rr($r['name'], 1, '192.0.2.5')]]));

        $out = (new DohResolver)->resolveMany([['a.nl', 'A'], ['gone.nl', 'A'], ['b.nl', 'A']]);

        $this->assertSame(['a.nl', 'gone.nl', 'b.nl'], array_map(fn ($a) => $a->name, $out));
        $this->assertSame([DnsStatus::Ok, DnsStatus::NxDomain, DnsStatus::Ok], array_map(fn ($a) => $a->status, $out));
    }
}
