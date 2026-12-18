<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\Dns\DnsStatus;
use App\Services\MailCheck\SpfCheck;

class SpfCheckTest extends MailCheckTestCase
{
    private function spf(string $domain = 'voorbeeld.nl')
    {
        return (new SpfCheck)->run($domain, $this->dns);
    }

    public function test_missing_record_is_critical(): void
    {
        $this->dns->txt('voorbeeld.nl', 'google-site-verification=abc');

        $result = $this->spf();

        $this->assertSame('critical', $result->status);
        $this->assertSame(['spf_missing'], $this->codes($result));
    }

    public function test_multiple_records_are_a_permerror(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 include:_spf.transip.email ~all', 'v=spf1 include:spf.protection.outlook.com -all')
            ->txt('_spf.transip.email', 'v=spf1 ip4:203.0.113.0/24 -all')
            ->txt('spf.protection.outlook.com', 'v=spf1 ip4:198.51.100.0/24 -all');

        $result = $this->spf();

        $this->assertSame('critical', $result->status);
        $this->assertSame(['spf_multiple_records'], $this->codes($result));
        $this->assertNull($result->data['all']);
        $this->assertSame([1, 2], array_column($result->data['tree'], 'record'));
        $this->assertSame(['transip', 'm365'], array_column($result->data['tree'], 'service_key'));
    }

    public function test_plus_all_is_critical_with_a_hardfail_suggestion(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 ip4:203.0.113.5 +all');

        $finding = $this->finding($result = $this->spf(), 'spf_plus_all');

        $this->assertSame('critical', $result->status);
        $this->assertSame('v=spf1 ip4:203.0.113.5 -all', $finding['suggested_record']['value']);
        $this->assertSame('v=spf1 ip4:203.0.113.5 +all', $finding['current_record']);
    }

    public function test_softfail_is_ok_with_a_minor_hint(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 ip4:203.0.113.5 ~all');

        $result = $this->spf();

        $this->assertSame('ok', $result->status);
        $this->assertTrue($this->finding($result, 'spf_softfail')['is_minor']);
        $this->assertContains('spf_valid', $this->codes($result));
        $this->assertSame('SPF is geldig', $result->summary);
    }

    public function test_neutral_and_missing_all_are_warnings(): void
    {
        $this->dns->txt('a.nl', 'v=spf1 ip4:203.0.113.5 ?all')->txt('b.nl', 'v=spf1 ip4:203.0.113.5');

        $this->assertContains('spf_neutral_all', $this->codes($this->spf('a.nl')));
        $this->assertContains('spf_no_all', $this->codes($b = $this->spf('b.nl')));
        $this->assertSame('warning', $b->status);
    }

    public function test_eleven_lookups_exceed_the_limit(): void
    {
        $includes = [];
        foreach (range(1, 11) as $i) {
            $this->dns->txt("i$i.voorbeeld.nl", 'v=spf1 ip4:203.0.113.'.$i.' -all');
            $includes[] = "include:i$i.voorbeeld.nl";
        }
        $this->dns->txt('voorbeeld.nl', 'v=spf1 '.implode(' ', $includes).' -all');

        $result = $this->spf();

        $this->assertSame(11, $result->data['lookups']);
        $this->assertSame('critical', $result->status);
        $this->assertStringContainsString('11/10', $this->finding($result, 'spf_too_many_lookups')['title']);
    }

    public function test_nested_includes_count_towards_the_limit(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 include:_spf.exact.com a mx -all')
            ->add('voorbeeld.nl', 'A', '203.0.113.1')
            ->add('voorbeeld.nl', 'MX', '10 mail.voorbeeld.nl')
            ->txt('_spf.exact.com', 'v=spf1 include:_spf1.exact.com include:_spf2.exact.com include:_spf3.exact.com include:_spf4.exact.com include:_spf5.exact.com -all');
        foreach (range(1, 5) as $i) {
            $this->dns->txt("_spf$i.exact.com", 'v=spf1 ip4:198.51.100.'.$i.' -all');
        }

        $result = $this->spf();

        $this->assertSame(8, $result->data['lookups']);
        $this->assertSame(6, $result->data['tree'][0]['lookups']);
        $this->assertSame('exact', $result->data['tree'][0]['children'][0]['service_key']);
        $this->assertSame('warning', $result->status);
        $this->assertStringContainsString('_spf.exact.com: 6', $this->finding($result, 'spf_near_limit')['explanation']);
    }

    public function test_include_loop_is_detected(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 include:a.voorbeeld.nl -all')
            ->txt('a.voorbeeld.nl', 'v=spf1 include:b.voorbeeld.nl -all')
            ->txt('b.voorbeeld.nl', 'v=spf1 include:a.voorbeeld.nl -all');

        $result = $this->spf();

        $this->assertSame('critical', $result->status);
        $this->assertContains('spf_loop', $this->codes($result));
    }

    public function test_redirect_is_followed_and_supplies_the_all(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 redirect=_spf.voorbeeld.nl')
            ->txt('_spf.voorbeeld.nl', 'v=spf1 ip4:203.0.113.5 -all');

        $result = $this->spf();

        $this->assertSame('ok', $result->status);
        $this->assertSame('-all', $result->data['all']);
        $this->assertSame(1, $result->data['lookups']);
        $this->assertSame('redirect=_spf.voorbeeld.nl', $result->data['tree'][0]['term']);
        $this->assertContains('spf_hardfail', $this->codes($result));
    }

    public function test_more_than_two_void_lookups_is_a_warning(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 a:weg1.voorbeeld.nl a:weg2.voorbeeld.nl mx:weg3.voorbeeld.nl -all');

        $result = $this->spf();

        $this->assertSame(3, $result->data['void_lookups']);
        $this->assertContains('spf_void_lookups', $this->codes($result));
    }

    public function test_include_of_a_domain_without_spf_is_critical(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 include:bestaat-niet.nl -all');

        $result = $this->spf();

        $this->assertSame('critical', $result->status);
        $this->assertContains('spf_include_missing', $this->codes($result));
    }

    public function test_broad_range_warns_only_for_the_domains_own_record(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 ip4:10.0.0.0/8 include:spf.protection.outlook.com -all')
            ->txt('spf.protection.outlook.com', 'v=spf1 ip4:40.92.0.0/15 ip6:2a01:111:f400::/48 -all');

        $result = $this->spf();

        $broad = collect($result->findings)->where('code', 'spf_broad_range');
        $this->assertCount(1, $broad);
        $this->assertStringContainsString('ip4:10.0.0.0/8', $broad->first()['explanation']);
        $this->assertSame('warning', $result->status);
    }

    public function test_broad_range_in_a_redirect_target_counts_as_own(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 redirect=_spf.voorbeeld.nl')
            ->txt('_spf.voorbeeld.nl', 'v=spf1 ip4:10.0.0.0/8 -all')
            ->txt('ander.nl', 'v=spf1 include:spf.protection.outlook.com -all')
            ->txt('spf.protection.outlook.com', 'v=spf1 ip4:40.92.0.0/14 -all');

        $this->assertContains('spf_broad_range', $this->codes($this->spf()));
        $this->assertSame('ok', ($included = $this->spf('ander.nl'))->status);
        $this->assertNotContains('spf_broad_range', $this->codes($included));
    }

    public function test_syntax_errors_and_ptr(): void
    {
        $this->dns->txt('a.nl', 'v=spf1 ip4:999.1.1.1 -all')->txt('b.nl', 'v=spf1 ptr -all');

        $this->assertSame('critical', ($a = $this->spf('a.nl'))->status);
        $this->assertContains('spf_syntax', $this->codes($a));
        $this->assertContains('spf_ptr', $this->codes($this->spf('b.nl')));
    }

    public function test_terms_table_explains_each_term(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 ip4:203.0.113.5 include:spf.protection.outlook.com include:spf.onbekend.nl -all')
            ->txt('spf.protection.outlook.com', 'v=spf1 -all')
            ->txt('spf.onbekend.nl', 'v=spf1 -all');

        $result = $this->spf();
        $terms = array_column($result->data['terms'], 'explanation', 'term');

        $this->assertStringContainsString('203.0.113.5', $terms['ip4:203.0.113.5']);
        $this->assertStringContainsString('Microsoft 365', $terms['include:spf.protection.outlook.com']);
        $this->assertStringContainsString('weigeren', $terms['-all']);
        $this->assertContains('spf_unknown_include', $this->codes($result));
    }

    public function test_timeout_or_servfail_means_could_not_check(): void
    {
        $this->dns->fail('a.nl', 'TXT')
            ->txt('b.nl', 'v=spf1 include:kapot.nl -all')->fail('kapot.nl', 'TXT', DnsStatus::ServFail);

        foreach (['a.nl', 'b.nl'] as $domain) {
            $result = $this->spf($domain);
            $this->assertSame('error', $result->status);
            $this->assertSame(['spf_unchecked'], $this->codes($result));
        }
    }
}
