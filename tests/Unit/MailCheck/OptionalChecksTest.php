<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\BimiCheck;
use App\Services\MailCheck\CheckResult;
use App\Services\MailCheck\DmarcCheck;
use App\Services\MailCheck\DnssecCheck;
use App\Services\MailCheck\MailPostureEvaluator;
use App\Services\MailCheck\PolicyFetcher;
use App\Services\MailCheck\TlsRptCheck;
use App\Services\PublicNetworkGuard;
use Illuminate\Support\Facades\Http;

class OptionalChecksTest extends MailCheckTestCase
{
    private const LOGO = 'https://voorbeeld.nl/bimi.svg';

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(PublicNetworkGuard::class, fn ($mock) => $mock->shouldReceive('inspectHttpUrl')->andReturnUsing(
            fn (string $url) => ['url' => $url, 'host' => parse_url($url, PHP_URL_HOST), 'port' => 443, 'ips' => ['203.0.113.80'], 'curl_resolve' => []],
        ));
        Http::fake([self::LOGO => Http::response('<svg version="1.2" baseProfile="tiny-ps" xmlns="http://www.w3.org/2000/svg"></svg>')]);
    }

    private function bimi(): CheckResult
    {
        return (new BimiCheck(app(PolicyFetcher::class)))->run('voorbeeld.nl', $this->dns);
    }

    public function test_tls_rpt_missing_valid_and_invalid(): void
    {
        $this->dns->txt('_smtp._tls.goed.nl', 'v=TLSRPTv1; rua=mailto:tls@goed.nl')
            ->txt('_smtp._tls.fout.nl', 'v=TLSRPTv1; rua=tls@fout.nl');

        $missing = (new TlsRptCheck)->run('leeg.nl', $this->dns);
        $this->assertSame('not_set', $missing->status);
        $this->assertTrue($this->finding($missing, 'tls_rpt_missing')['is_minor']);

        $this->assertSame(['ok', ['tls_rpt_ok']], [($ok = (new TlsRptCheck)->run('goed.nl', $this->dns))->status, $this->codes($ok)]);
        $this->assertSame('warning', (new TlsRptCheck)->run('fout.nl', $this->dns)->status);
    }

    public function test_bimi_missing_is_a_minor_not_set(): void
    {
        $result = $this->bimi();

        $this->assertSame('not_set', $result->status);
        $this->assertTrue($this->finding($result, 'bimi_missing')['is_minor']);
    }

    public function test_bimi_without_vmc_is_ok_with_an_info(): void
    {
        $this->dns->txt('default._bimi.voorbeeld.nl', 'v=BIMI1; l='.self::LOGO.'; a=;');

        $result = $this->bimi();

        $this->assertSame('ok', $result->status);
        $this->assertSame(['bimi_no_vmc'], $this->codes($result));
        $this->assertSame(['record' => 'v=BIMI1; l='.self::LOGO.'; a=;', 'svg_url' => self::LOGO, 'vmc' => false], $result->data);
    }

    public function test_bimi_logo_that_is_not_svg_warns(): void
    {
        $this->dns->txt('default._bimi.voorbeeld.nl', 'v=BIMI1; l=https://voorbeeld.nl/logo.png; a=https://voorbeeld.nl/vmc.pem');
        Http::fake(['https://voorbeeld.nl/logo.png' => Http::response("\x89PNG")]);

        $result = $this->bimi();

        $this->assertSame('warning', $result->status);
        $this->assertContains('bimi_not_svg', $this->codes($result));
        $this->assertTrue($result->data['vmc']);
    }

    public function test_bimi_with_dmarc_none_warns_through_the_evaluator(): void
    {
        $this->dns->txt('default._bimi.voorbeeld.nl', 'v=BIMI1; l='.self::LOGO.'; a=https://voorbeeld.nl/vmc.pem')
            ->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=none; rua=mailto:d@voorbeeld.nl');
        $dmarc = (new DmarcCheck)->run('voorbeeld.nl', $this->dns);

        $result = (new MailPostureEvaluator)->bimiAgainstDmarc($this->bimi(), $dmarc);

        $this->assertSame('warning', $result->status);
        $this->assertContains('bimi_dmarc_weak', $this->codes($result));
    }

    public function test_dnssec_on_off_and_broken(): void
    {
        $this->dns->add('aan.nl', 'DS', '2371 13 2 C4A8E91D')->add('aan.nl', 'NS', 'kate.ns.cloudflare.com', 'rob.ns.cloudflare.com')->sign('aan.nl')
            ->add('uit.nl', 'NS', 'ns0.transip.net')
            ->add('kapot.nl', 'DS', '1 8 2 AB')->add('kapot.nl', 'NS', 'ns1.hostnet.nl');

        $on = (new DnssecCheck)->run('mail.aan.nl', $this->dns);
        $this->assertSame(['ok', true, ['kate.ns.cloudflare.com', 'rob.ns.cloudflare.com']], [$on->status, $on->data['enabled'], $on->data['nameservers']]);
        $this->assertSame('cloudflare', (new MailPostureEvaluator)->dnsProvider($on)['key']);

        $off = (new DnssecCheck)->run('uit.nl', $this->dns);
        $this->assertSame(['warning', ['dnssec_off']], [$off->status, $this->codes($off)]);
        $this->assertSame('TransIP', (new MailPostureEvaluator)->dnsProvider($off)['name']);

        $broken = (new DnssecCheck)->run('kapot.nl', $this->dns);
        $this->assertSame(['warning', ['dnssec_broken']], [$broken->status, $this->codes($broken)]);
        $this->assertFalse($broken->data['enabled']);
    }
}
