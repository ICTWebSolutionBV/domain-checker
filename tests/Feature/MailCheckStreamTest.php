<?php

namespace Tests\Feature;

use App\Services\MailCheck\CheckResult;
use App\Services\MailCheck\Dns\DnsAnswer;
use App\Services\MailCheck\Dns\DnsStatus;
use App\Services\MailCheck\Dns\Resolver;
use App\Services\PublicNetworkGuard;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Support\FakeResolver;
use Tests\TestCase;

class MailCheckStreamTest extends TestCase
{
    private FakeResolver $dns;

    protected function setUp(): void
    {
        parent::setUp();

        $key = preg_replace('/-----[^-]+-----|\s/', '', openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => 2048]))['key']);
        $this->dns = (new FakeResolver)
            ->add('voorbeeld.nl', 'MX', '0 voorbeeld-nl.mail.protection.outlook.com')
            ->add('voorbeeld-nl.mail.protection.outlook.com', 'A', '198.51.100.14')
            ->txt('voorbeeld.nl', 'v=spf1 include:spf.protection.outlook.com include:_spf.mlsend.com include:spf.onbekend.example -all')
            ->txt('spf.protection.outlook.com', 'v=spf1 ip4:40.92.0.0/15 -all')
            ->txt('_spf.mlsend.com', 'v=spf1 ip4:203.0.113.0/24 -all')
            ->txt('spf.onbekend.example', 'v=spf1 ip4:198.51.100.9 -all')
            ->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=none; rua=mailto:dmarc@voorbeeld.nl')
            ->cname('selector1._domainkey.voorbeeld.nl', 'selector1-voorbeeld-nl._domainkey.voorbeeld.onmicrosoft.com')
            ->txt('selector1-voorbeeld-nl._domainkey.voorbeeld.onmicrosoft.com', "v=DKIM1; k=rsa; p=$key")
            ->cname('k2._domainkey.voorbeeld.nl', 'dkim2.mcsv.net')
            ->txt('dkim2.mcsv.net', "v=DKIM1; k=rsa; p=$key");
        $this->app->instance(Resolver::class, $this->dns);

        // No real network: RDAP and IANA bootstrap answer nothing useful, so the registrar stays null.
        Http::fake(['*' => Http::response('', 404)]);
    }

    public function test_invalid_domain_is_rejected_before_streaming(): void
    {
        $this->getJson('/mail/check?domain=geen%20domein')->assertStatus(422)->assertJsonStructure(['message']);
        $this->getJson('/mail/check?domain=voorbeeld.nl&selectors[]=fout%20selector')->assertStatus(422);
    }

    public function test_domain_that_does_not_exist_is_rejected_before_streaming(): void
    {
        $this->getJson('/mail/check?domain=bestaat-niet.nl&lang=nl')
            ->assertStatus(422)
            ->assertJsonPath('message', 'bestaat-niet.nl bestaat niet of is niet geregistreerd. Controleer de spelling.');
    }

    public function test_route_uses_the_mail_check_throttle(): void
    {
        $this->assertContains('throttle:mail-check', Route::getRoutes()->getByName('mail-check.run')->middleware());
    }

    public function test_stream_sends_start_eight_checks_and_done(): void
    {
        $events = $this->events('/mail/check?domain=https://www.Voorbeeld.nl/contact&lang=nl&selectors[]=eigen');

        $this->assertSame(['start', ...array_fill(0, 8, 'check'), 'done'], array_column($events, 'type'));
        $this->assertSame('voorbeeld.nl', $events[0]['domain']);
        $this->assertSame(['mx', 'spf', 'dmarc', 'dkim', 'mta_sts', 'tls_rpt', 'bimi', 'dnssec'], array_column(array_slice($events, 1, 8), 'key'));

        $this->assertSame(array_fill(0, 8, false), array_column(array_slice($events, 1, 8), 'is_parked'));
        $scan = end($events)['scan'];
        $this->assertSame(['spf', 'dmarc', 'dkim', 'mx', 'mta_sts', 'tls_rpt', 'bimi', 'dnssec'], array_keys($scan['checks']));
        // SPF 25 + DMARC 17.5 (p=none) + DKIM 25 + MTA-STS 0 + BIMI 0 + DNSSEC 2.5 (off) = 70 of 100.
        $this->assertSame(7.0, (float) $scan['score']);
        $this->assertSame('attention', $scan['verdict']);
        $this->assertFalse($scan['is_parked']);
        $this->assertSame('Vervalste mail van @voorbeeld.nl wordt wel gesignaleerd, maar niet tegengehouden.', $scan['verdict_sentence']);
        $this->assertNull($scan['registrar']);
        $this->assertSame(['weight' => 35, 'points' => 17.5], array_intersect_key($scan['checks']['dmarc'], ['weight' => 1, 'points' => 1]));
        $this->assertArrayNotHasKey('weight', $scan['checks']['mx']);
        $this->assertSame('m365', $scan['mail_provider']['key']);
        $this->assertSame('warning', $scan['checks']['dmarc']['status']);
        // Sorted worst first.
        $this->assertSame(['warning', 'ok'], [$scan['findings'][0]['severity'], end($scan['findings'])['severity']]);
        $this->assertSame(count($scan['findings']), count(array_unique(array_column($scan['findings'], 'id'))));
        $this->assertSame('eigen', collect($scan['checks']['dkim']['selectors'])->firstWhere('source', 'custom')['selector']);
        $this->assertSame(['selector1', 'mx'], [$scan['checks']['dkim']['selectors'][0]['selector'], $scan['checks']['dkim']['selectors'][0]['source']]);

        $senders = collect($scan['senders'])->keyBy(fn ($s) => $s['service_key'] ?? $s['name']);
        $this->assertSame(['m365', 'mailerlite', 'spf.onbekend.example', 'mailchimp'], $senders->keys()->all());
        $this->assertSame(['MailerLite', 'ML', '#09c269', true], [$senders['mailerlite']['name'], $senders['mailerlite']['initials'], $senders['mailerlite']['color'], $senders['mailerlite']['known']]);
        $this->assertSame('dkim', $senders['mailchimp']['via']);
        $this->assertFalse($senders['spf.onbekend.example']['known']);
        $this->assertStringContainsString('spf.onbekend.example', collect($scan['findings'])->firstWhere('code', 'spf_unknown_include')['title']);

        $counts = array_count_values(array_column(array_filter($scan['findings'], fn ($f) => ! $f['is_minor']), 'severity'));
        $this->assertSame($counts['warning'] ?? 0, $scan['counts']['warning']);
    }

    public function test_texts_follow_the_language(): void
    {
        $nl = $this->events('/mail/check?domain=voorbeeld.nl&lang=nl');
        $en = $this->events('/mail/check?domain=voorbeeld.nl&lang=en');

        $this->assertSame('DMARC staat op p=none: alleen meekijken', collect(end($nl)['scan']['findings'])->firstWhere('code', 'dmarc_policy_none')['title']);
        $this->assertSame('DMARC is set to p=none: monitoring only', collect(end($en)['scan']['findings'])->firstWhere('code', 'dmarc_policy_none')['title']);
    }

    public function test_parked_domain_is_decided_before_mx_and_spf_are_sent(): void
    {
        $this->dns->add('geparkeerd.nl', 'MX', '0 .')->txt('geparkeerd.nl', 'v=spf1 -all')->txt('_dmarc.geparkeerd.nl', 'v=DMARC1; p=reject;')
            ->add('geparkeerd.nl', 'NS', 'ns1.example.net');

        $events = $this->events('/mail/check?domain=geparkeerd.nl');
        $checks = array_slice($events, 1, 8);

        $this->assertSame(['mx', 'spf', 'dmarc', 'dkim', 'mta_sts', 'tls_rpt', 'bimi', 'dnssec'], array_column($checks, 'key'));
        $this->assertSame(array_fill(0, 8, true), array_column($checks, 'is_parked'));
        $this->assertContains('parked_detected', array_column($checks[0]['findings'], 'code'));
        $this->assertSame(['not_set', 0], [$checks[3]['check']['status'], $checks[3]['check']['weight']]);

        $scan = end($events)['scan'];
        $this->assertTrue($scan['is_parked']);
        $this->assertSame('none', $scan['mail_provider']['key']);
        // SPF 25 + DMARC 35 + DNSSEC 2.5 (off) of 65.
        $this->assertSame(9.6, (float) $scan['score']);
        $this->assertSame('example.net', $scan['dns_provider']['name']);
    }

    /** A check's status always matches its worst major finding, so strip, counts and findings agree. */
    public function test_check_status_matches_its_worst_major_finding(): void
    {
        $this->dns->add('geparkeerd.nl', 'MX', '0 .')->txt('geparkeerd.nl', 'v=spf1 ~all')
            ->txt('_mta-sts.voorbeeld.nl', 'v=STSv1; id=1')->txt('default._bimi.voorbeeld.nl', 'v=BIMI1; l=http://voorbeeld.nl/logo.svg')
            ->txt('_smtp._tls.voorbeeld.nl', 'v=TLSRPTv1; rua=mailto:tls@voorbeeld.nl');
        Http::fake(['mta-sts.voorbeeld.nl/*' => Http::response("version: STSv1\nmode: testing\nmx: *.mail.protection.outlook.com\nmax_age: 86400\n")]);
        $this->mock(PublicNetworkGuard::class, fn ($mock) => $mock->shouldReceive('inspectHttpUrl')->andReturnUsing(
            fn (string $url) => ['url' => $url, 'host' => parse_url($url, PHP_URL_HOST), 'port' => 443, 'ips' => ['203.0.113.80'], 'curl_resolve' => []],
        ));

        $checked = 0;
        foreach (['voorbeeld.nl', 'geparkeerd.nl'] as $domain) {
            $events = $this->events("/mail/check?domain=$domain");
            foreach (end($events)['scan']['checks'] as $key => $check) {
                if (in_array($check['status'], ['not_set', 'not_found', 'error'], true)) {
                    continue;
                }
                $major = array_column(array_filter(end($events)['scan']['findings'], fn ($f) => $f['check'] === $key && ! $f['is_minor']), 'severity');
                $expected = in_array('critical', $major, true) ? 'critical' : (in_array('warning', $major, true) ? 'warning' : 'ok');
                $this->assertSame($expected, $check['status'], "$domain $key");
                $checked++;
            }
        }
        $this->assertGreaterThan(8, $checked);
    }

    public function test_a_status_that_follows_from_findings_cannot_be_forced(): void
    {
        $this->expectException(\LogicException::class);

        CheckResult::from([], [], 'warning');
    }

    public function test_english_is_the_default_language(): void
    {
        $events = $this->events('/mail/check?domain=voorbeeld.nl');

        $this->assertSame('DMARC is set to p=none: monitoring only', collect(end($events)['scan']['findings'])->firstWhere('code', 'dmarc_policy_none')['title']);
        $this->get('/mail')->assertInertia(fn ($page) => $page->component('MailCheck/Index', false)->where('lang', 'en'));
        $this->get('/mail?lang=nl')->assertInertia(fn ($page) => $page->component('MailCheck/Index', false)->where('lang', 'nl'));
    }

    public function test_a_failed_lookup_is_grey_not_red(): void
    {
        $this->dns->fail('_dmarc.voorbeeld.nl', 'TXT', DnsStatus::Timeout);

        $events = $this->events('/mail/check?domain=voorbeeld.nl');
        $scan = end($events)['scan'];

        $this->assertSame('error', $scan['checks']['dmarc']['status']);
    }

    public function test_a_domain_that_cannot_be_checked_at_all_claims_nothing(): void
    {
        // Like a domain with broken DNSSEC: every lookup SERVFAILs.
        $failing = $this->mock(Resolver::class);
        $failing->shouldReceive('resolve')->andReturnUsing(fn ($name, $type) => new DnsAnswer($name, $type, DnsStatus::ServFail));
        $failing->shouldReceive('resolveMany')->andReturnUsing(fn ($queries) => array_map(fn ($q) => new DnsAnswer($q[0], $q[1], DnsStatus::ServFail), $queries));

        $events = $this->events('/mail/check?domain=voorbeeld.nl');
        $scan = end($events)['scan'];

        $this->assertNull($scan['score']);
        $this->assertNull($scan['mail_provider']);
        $this->assertSame('The mail of voorbeeld.nl could not be checked. Please try again later.', $scan['verdict_sentence']);
    }

    public function test_crash_ends_with_an_error_event(): void
    {
        $this->mock(Resolver::class, function ($mock) {
            $mock->shouldReceive('resolve')->andReturn(new DnsAnswer('voorbeeld.nl', 'MX', DnsStatus::Ok, ['0 mx.voorbeeld.nl']));
            $mock->shouldReceive('resolveMany')->andThrow(new RuntimeException('boom'));
        });

        $events = $this->events('/mail/check?domain=voorbeeld.nl');

        $this->assertSame('error', end($events)['type']);
        $this->assertStringNotContainsString('boom', end($events)['message']);
    }

    public function test_index_passes_the_normalised_domain_and_language(): void
    {
        $this->get('/mail?domain=WWW.Voorbeeld.NL/&lang=en')->assertOk()->assertInertia(fn ($page) => $page
            ->component('MailCheck/Index', false)->where('domain', 'voorbeeld.nl')->where('lang', 'en'));
    }

    /** @return list<array<string, mixed>> */
    private function events(string $uri): array
    {
        $response = $this->get($uri, ['Accept' => 'text/event-stream']);
        $response->assertOk();
        preg_match_all('/^data: (.*)$/m', $response->streamedContent(), $m);

        return array_map(fn ($json) => json_decode($json, true), $m[1]);
    }
}
