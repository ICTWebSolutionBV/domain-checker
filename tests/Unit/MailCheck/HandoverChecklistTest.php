<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\Dns\Resolver;
use App\Services\MailCheck\HandoverChecklist;
use App\Services\MailCheck\MailCheckService;
use App\Services\PublicNetworkGuard;
use Illuminate\Support\Facades\Http;

class HandoverChecklistTest extends MailCheckTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Resolver::class, $this->dns);
        // The first matching fake wins; RDAP and the rest answer nothing useful.
        Http::fake([
            'mta-sts.voorbeeld.nl/*' => Http::response("version: STSv1\nmode: enforce\nmx: smtp.google.com\nmax_age: 86400\n"),
            '*' => Http::response('', 404),
        ]);
    }

    public function test_microsoft_365_with_mailchimp_and_unknown_senders(): void
    {
        $this->dns->add('voorbeeld.nl', 'MX', '0 voorbeeld-nl.mail.protection.outlook.com')
            ->add('voorbeeld-nl.mail.protection.outlook.com', 'A', '198.51.100.14')
            ->txt('voorbeeld.nl', 'v=spf1 include:spf.protection.outlook.com include:servers.mcsv.net include:spf.onbekend.example ip4:203.0.113.7 -all')
            ->txt('spf.protection.outlook.com', 'v=spf1 ip4:40.92.0.0/15 -all')
            ->txt('servers.mcsv.net', 'v=spf1 ip4:205.201.128.0/20 -all')
            ->txt('spf.onbekend.example', 'v=spf1 ip4:198.51.100.9 -all')
            ->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=none; rua=mailto:dmarc@voorbeeld.nl');

        $items = collect($this->checklist('voorbeeld.nl'))->keyBy('id');

        $this->assertSame(['provider', 'sender:mailchimp', 'unknown:spf.onbekend.example', 'unknown:203.0.113.7', 'dkim', 'dmarc'], $items->keys()->all());
        $this->assertSame('Mail loopt nu via Microsoft 365. Zet mailboxen en MX-records pas om als de nieuwe omgeving klaarstaat.', $items['provider']['label']);
        $this->assertSame('voorbeeld-nl.mail.protection.outlook.com', $items['provider']['detail']);
        $this->assertSame('Mailchimp mailt namens het domein: neem include:servers.mcsv.net mee in het nieuwe SPF-record.', $items['sender:mailchimp']['label']);
        $this->assertSame('Zoek uit wie via spf.onbekend.example mailt: meenemen of verwijderen.', $items['unknown:spf.onbekend.example']['label']);
        $this->assertSame('Zet DKIM aan bij de mailprovider en plaats de sleutels in DNS.', $items['dkim']['label']);
        $this->assertStringStartsWith('Zet DMARC op p=none', $items['dmarc']['label']);
    }

    public function test_google_with_dmarc_reject_mta_sts_dnssec_and_a_registrar(): void
    {
        $this->dns->add('voorbeeld.nl', 'MX', '1 smtp.google.com')->add('smtp.google.com', 'A', '192.0.2.25')
            ->txt('voorbeeld.nl', 'v=spf1 include:_spf.google.com -all')->txt('_spf.google.com', 'v=spf1 ip4:192.0.2.0/24 -all')
            ->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=reject; rua=mailto:dmarc@voorbeeld.nl')
            ->txt('google._domainkey.voorbeeld.nl', 'v=DKIM1; k=rsa; p='.self::rsaKey(2048))
            ->txt('_mta-sts.voorbeeld.nl', 'v=STSv1; id=1')
            ->add('voorbeeld.nl', 'NS', 'kate.ns.cloudflare.com')->add('voorbeeld.nl', 'DS', '2371 13 2 ABCDEF')->sign('voorbeeld.nl');
        $this->mock(PublicNetworkGuard::class, fn ($mock) => $mock->shouldReceive('inspectHttpUrl')->andReturnUsing(
            fn (string $url) => ['url' => $url, 'host' => parse_url($url, PHP_URL_HOST), 'port' => 443, 'ips' => ['203.0.113.80'], 'curl_resolve' => []],
        ));

        $scan = app(MailCheckService::class)->scan('voorbeeld.nl', [], fn () => null);
        $items = collect(HandoverChecklist::for(['registrar' => 'Registrar B.V.'] + $scan))->keyBy('id');

        // Google is the mail provider itself, so its SPF include is no separate sender.
        $this->assertSame(['provider', 'dkim', 'dmarc', 'mta_sts', 'dns', 'dnssec', 'registrar'], $items->keys()->all());
        $this->assertSame('Stel DKIM opnieuw in na de overstap (nu gevonden: google).', $items['dkim']['label']);
        $this->assertSame('Houd het DMARC-beleid op p=reject en controleer het rua-adres.', $items['dmarc']['label']);
        $this->assertSame('DNS staat bij Cloudflare: regel toegang voordat er records veranderen.', $items['dns']['label']);
        $this->assertSame('Registrar is Registrar B.V.: vraag de verhuiscode op als het domein meegaat.', $items['registrar']['label']);
    }

    public function test_a_parked_domain_gets_only_its_missing_records(): void
    {
        $this->dns->add('geparkeerd.nl', 'MX', '0 .')->txt('geparkeerd.nl', 'v=spf1 -all');

        $this->assertSame([['id' => 'parked:dmarc', 'label' => 'Zet _dmarc TXT "v=DMARC1; p=reject;"', 'detail' => null]], $this->checklist('geparkeerd.nl'));
    }

    public function test_with_nothing_known_only_the_tasks_remain(): void
    {
        $this->dns->add('voorbeeld.nl', 'MX', '10 mail.eigen-server.example')->add('mail.eigen-server.example', 'A', '192.0.2.10');

        $this->assertSame(['dkim', 'dmarc'], array_column($this->checklist('voorbeeld.nl'), 'id'));
    }

    /** @return list<array{id: string, label: string, detail: string|null}> */
    private function checklist(string $domain): array
    {
        return app(MailCheckService::class)->scan($domain, [], fn () => null)['checklist'];
    }
}
