<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\DmarcCheck;
use App\Services\MailCheck\Dns\DnsStatus;

class DmarcCheckTest extends MailCheckTestCase
{
    private function dmarc(string $domain = 'voorbeeld.nl')
    {
        return (new DmarcCheck)->run($domain, $this->dns);
    }

    public function test_missing_record_is_critical_with_a_monitoring_suggestion(): void
    {
        $result = $this->dmarc();

        $this->assertSame('critical', $result->status);
        $finding = $this->finding($result, 'dmarc_missing');
        $this->assertSame('v=DMARC1; p=none; rua=mailto:dmarc@voorbeeld.nl', $finding['suggested_record']['value']);
    }

    public function test_two_records_are_critical(): void
    {
        $this->dns->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=reject', 'v=DMARC1; p=none');

        $this->assertSame(['dmarc_multiple'], $this->codes($result = $this->dmarc()));
        $this->assertSame('critical', $result->status);
    }

    public function test_policy_none_warns_and_suggests_quarantine(): void
    {
        $this->dns->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=none; rua=mailto:dmarc@voorbeeld.nl');

        $result = $this->dmarc();

        $this->assertSame('warning', $result->status);
        $finding = $this->finding($result, 'dmarc_policy_none');
        $this->assertSame('v=DMARC1; p=quarantine; rua=mailto:dmarc@voorbeeld.nl', $finding['suggested_record']['value']);
        $this->assertSame(['v', 'p', 'rua'], array_column($result->data['tags'], 'tag'));
    }

    public function test_quarantine_with_pct_below_100_warns(): void
    {
        $this->dns->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=quarantine; pct=50; rua=mailto:dmarc@voorbeeld.nl');

        $result = $this->dmarc();

        $this->assertSame('warning', $result->status);
        $this->assertStringContainsString('50%', $this->finding($result, 'dmarc_pct_partial')['title']);
    }

    public function test_reject_with_reports_is_ok(): void
    {
        $this->dns->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=reject; rua=mailto:dmarc@voorbeeld.nl; adkim=s; fo=1');

        $result = $this->dmarc();

        $this->assertSame('ok', $result->status);
        $this->assertSame(['dmarc_reject'], $this->codes($result));
        $tags = array_column($result->data['tags'], 'explanation', 'tag');
        $this->assertStringContainsString('strikt', $tags['adkim']);
        $this->assertStringContainsString('SPF of DKIM', $tags['fo']);
    }

    public function test_subdomain_falls_back_to_the_organisational_domain(): void
    {
        $this->dns->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=reject; sp=none; rua=mailto:dmarc@voorbeeld.nl');

        $result = $this->dmarc('nieuwsbrief.voorbeeld.nl');

        $this->assertTrue($result->data['via_org_domain']);
        $this->assertSame('_dmarc.voorbeeld.nl', $result->data['host']);
        // The subdomain inherits sp=none, so it is only monitored.
        $this->assertContains('dmarc_policy_none', $this->codes($result));
    }

    public function test_cname_chain_is_kept(): void
    {
        $this->dns->cname('_dmarc.voorbeeld.nl', '_dmarc.voorbeeld_nl.dmarc-dienst.example')
            ->txt('_dmarc.voorbeeld_nl.dmarc-dienst.example', 'v=DMARC1; p=reject; rua=mailto:dmarc@voorbeeld.nl');

        $result = $this->dmarc();

        $this->assertSame('ok', $result->status);
        $this->assertSame(['_dmarc.voorbeeld.nl', '_dmarc.voorbeeld_nl.dmarc-dienst.example'], $result->data['cname_chain']);
    }

    public function test_ruf_and_missing_rua_are_minor(): void
    {
        $this->dns->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=reject; ruf=mailto:forensisch@voorbeeld.nl');

        $result = $this->dmarc();

        $this->assertSame('ok', $result->status);
        $this->assertTrue($this->finding($result, 'dmarc_ruf')['is_minor']);
        $this->assertTrue($this->finding($result, 'dmarc_no_rua')['is_minor']);
        $this->assertSame('DMARC op p=reject', $result->summary);
    }

    public function test_external_rua_needs_authorisation_at_the_receiver(): void
    {
        $this->dns->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=reject; rua=mailto:x@rapport.dienst.example')
            ->txt('_dmarc.ander.nl', 'v=DMARC1; p=reject; rua=mailto:x@rapport.dienst.example')
            ->txt('ander.nl._report._dmarc.rapport.dienst.example', 'v=DMARC1');

        $finding = $this->finding($result = $this->dmarc(), 'dmarc_rua_unauthorized');
        $this->assertSame('warning', $result->status);
        $this->assertSame('voorbeeld.nl._report._dmarc.rapport.dienst.example', $finding['suggested_record']['host']);

        $this->assertNotContains('dmarc_rua_unauthorized', $this->codes($this->dmarc('ander.nl')));
    }

    public function test_sp_none_under_a_strict_policy_warns(): void
    {
        $this->dns->txt('_dmarc.voorbeeld.nl', 'v=DMARC1; p=reject; sp=none; rua=mailto:dmarc@voorbeeld.nl');

        $this->assertContains('dmarc_sp_none', $this->codes($this->dmarc()));
    }

    public function test_syntax_errors(): void
    {
        $this->dns->txt('_dmarc.a.nl', 'p=reject; v=DMARC1')
            ->txt('_dmarc.b.nl', 'v=DMARC1; p=allow; rua=mailto:d@b.nl')
            ->txt('_dmarc.c.nl', 'v=DMARC1; p=reject; rua=mailto:d@c.nl; foo=bar');

        $this->assertSame('critical', ($a = $this->dmarc('a.nl'))->status);
        $this->assertContains('dmarc_syntax', $this->codes($a));
        $this->assertSame('critical', $this->dmarc('b.nl')->status);
        $this->assertSame('warning', ($c = $this->dmarc('c.nl'))->status);
        $this->assertContains('dmarc_tag_invalid', $this->codes($c));
    }

    public function test_servfail_means_could_not_check(): void
    {
        $this->dns->fail('_dmarc.voorbeeld.nl', 'TXT', DnsStatus::ServFail);

        $result = $this->dmarc();

        $this->assertSame('error', $result->status);
        $this->assertSame(['dmarc_unchecked'], $this->codes($result));
    }
}
