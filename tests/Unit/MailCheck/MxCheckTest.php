<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\Dns\DnsStatus;
use App\Services\MailCheck\MxCheck;

class MxCheckTest extends MailCheckTestCase
{
    private function mx(string $domain = 'voorbeeld.nl')
    {
        return (new MxCheck)->run($domain, $this->dns);
    }

    public function test_known_provider_with_resolving_hosts(): void
    {
        $this->dns->add('voorbeeld.nl', 'MX', '0 voorbeeld-nl.mail.protection.outlook.com')
            ->add('voorbeeld-nl.mail.protection.outlook.com', 'A', '198.51.100.14', '198.51.100.15')
            ->add('voorbeeld-nl.mail.protection.outlook.com', 'AAAA', '2001:db8::14');

        $result = $this->mx();

        $this->assertSame('ok', $result->status);
        $this->assertSame('m365', $result->data['records'][0]['provider_key']);
        $this->assertSame(['198.51.100.14', '198.51.100.15', '2001:db8::14'], $result->data['records'][0]['ips']);
        $this->assertSame('Mail komt aan bij Microsoft 365', $result->summary);
        $this->assertTrue($this->finding($result, 'mx_single')['is_minor']);
    }

    public function test_no_host_resolves_is_critical(): void
    {
        $this->dns->add('voorbeeld.nl', 'MX', '10 mx1.weg.nl', '20 mx2.weg.nl');

        $result = $this->mx();

        $this->assertSame('critical', $result->status);
        $this->assertContains('mx_none_resolve', $this->codes($result));
    }

    public function test_some_hosts_not_resolving_is_a_warning(): void
    {
        $this->dns->add('voorbeeld.nl', 'MX', '20 mx2.weg.nl', '10 mx1.voorbeeld.nl')
            ->add('mx1.voorbeeld.nl', 'A', '203.0.113.10');

        $result = $this->mx();

        $this->assertSame('warning', $result->status);
        $this->assertSame('mx1.voorbeeld.nl', $result->data['records'][0]['host']);
        $this->assertContains('mx_some_unresolved', $this->codes($result));
        $this->assertNotContains('mx_single', $this->codes($result));
    }

    public function test_cname_target_is_a_warning(): void
    {
        $this->dns->add('voorbeeld.nl', 'MX', '10 mail.voorbeeld.nl', '20 mail2.voorbeeld.nl')
            ->cname('mail.voorbeeld.nl', 'server.hosting.example')
            ->add('server.hosting.example', 'A', '203.0.113.20')
            ->add('mail2.voorbeeld.nl', 'A', '203.0.113.21');

        $result = $this->mx();

        $this->assertSame('warning', $result->status);
        $this->assertStringContainsString('server.hosting.example', $this->finding($result, 'mx_cname')['explanation']);
    }

    public function test_ip_literal_is_critical(): void
    {
        $this->dns->add('voorbeeld.nl', 'MX', '10 203.0.113.5');

        $this->assertContains('mx_ip_literal', $this->codes($result = $this->mx()));
        $this->assertSame('critical', $result->status);
    }

    public function test_null_mx_is_ok(): void
    {
        $this->dns->add('voorbeeld.nl', 'MX', '0 .');

        $result = $this->mx();

        $this->assertSame('ok', $result->status);
        $this->assertTrue($result->data['null_mx']);
        $this->assertSame(['mx_null'], $this->codes($result));
    }

    public function test_no_mx_with_an_a_record_is_implicit(): void
    {
        $this->dns->add('voorbeeld.nl', 'A', '203.0.113.30')->txt('voorbeeld.nl', 'v=spf1 -all');

        $result = $this->mx();

        $this->assertTrue($result->data['implicit']);
        $this->assertSame(['203.0.113.30'], $result->data['a_records']);
        $this->assertSame(['mx_implicit'], $this->codes($result));
        $this->assertSame('info', $result->findings[0]['severity']);
    }

    public function test_no_mx_and_no_address_cannot_receive_mail(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 -all');

        $result = $this->mx();

        $this->assertSame('warning', $result->status);
        $this->assertSame('0 .', $this->finding($result, 'mx_missing')['suggested_record']['value']);
    }

    public function test_timeout_means_could_not_check(): void
    {
        $this->dns->fail('voorbeeld.nl', 'MX', DnsStatus::Timeout);

        $result = $this->mx();

        $this->assertSame('error', $result->status);
        $this->assertSame(['mx_unchecked'], $this->codes($result));
    }
}
