<?php

namespace Tests\Feature;

use App\Services\MailCheck\Dns\DnsAnswer;
use App\Services\MailCheck\Dns\DnsStatus;
use App\Services\MailCheck\Dns\Resolver;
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

    public function test_stream_sends_start_four_checks_and_done(): void
    {
        $events = $this->events('/mail/check?domain=https://www.Voorbeeld.nl/contact&lang=nl&selectors[]=eigen');

        $this->assertSame(['start', 'check', 'check', 'check', 'check', 'done'], array_column($events, 'type'));
        $this->assertSame('voorbeeld.nl', $events[0]['domain']);
        $this->assertEqualsCanonicalizing(['mx', 'spf', 'dmarc', 'dkim'], array_column(array_slice($events, 1, 4), 'key'));

        $scan = $events[5]['scan'];
        $this->assertSame(['mx', 'spf', 'dmarc', 'dkim'], array_keys($scan['checks']));
        $this->assertNull($scan['score']);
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

        $this->assertSame('DMARC staat op p=none: alleen meekijken', collect($nl[5]['scan']['findings'])->firstWhere('code', 'dmarc_policy_none')['title']);
        $this->assertSame('DMARC is set to p=none: monitoring only', collect($en[5]['scan']['findings'])->firstWhere('code', 'dmarc_policy_none')['title']);
    }

    public function test_a_failed_lookup_is_grey_not_red(): void
    {
        $this->dns->fail('_dmarc.voorbeeld.nl', 'TXT', DnsStatus::Timeout);

        $scan = $this->events('/mail/check?domain=voorbeeld.nl')[5]['scan'];

        $this->assertSame('error', $scan['checks']['dmarc']['status']);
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
