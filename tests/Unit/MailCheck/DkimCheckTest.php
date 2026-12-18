<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\DkimCheck;

class DkimCheckTest extends MailCheckTestCase
{
    private function dkim(array $selectors = ['selector1' => 'mx', 'selector2' => 'mx', 'google' => 'list', 'k1' => 'list'])
    {
        return (new DkimCheck($selectors))->run('voorbeeld.nl', $this->dns);
    }

    private function selector(array $data, string $name): array
    {
        return collect($data['selectors'])->firstWhere('selector', $name);
    }

    public function test_m365_cname_is_followed(): void
    {
        $this->dns->cname('selector1._domainkey.voorbeeld.nl', 'selector1-voorbeeld-nl._domainkey.voorbeeld.onmicrosoft.com')
            ->txt('selector1-voorbeeld-nl._domainkey.voorbeeld.onmicrosoft.com', 'v=DKIM1; k=rsa; p='.self::rsaKey(2048));

        $result = $this->dkim();
        $row = $this->selector($result->data, 'selector1');

        $this->assertSame('ok', $result->status);
        $this->assertSame(4, $result->data['tried']);
        $this->assertEquals(['found' => true, 'key_type' => 'rsa', 'key_bits' => 2048, 'source' => 'mx'], array_intersect_key($row, array_flip(['found', 'key_type', 'key_bits', 'source'])));
        $this->assertCount(2, $row['cname_chain']);
        $this->assertContains('dkim_guessed', $this->codes($result));
        $this->assertContains('dkim_ok', $this->codes($result));
    }

    public function test_1024_bit_key_is_a_minor_hint(): void
    {
        $this->dns->txt('google._domainkey.voorbeeld.nl', 'v=DKIM1; k=rsa; p='.self::rsaKey(1024));

        $result = $this->dkim();

        $this->assertSame('ok', $result->status);
        $finding = $this->finding($result, 'dkim_rsa_1024');
        $this->assertTrue($finding['is_minor']);
        $this->assertSame('google gebruikt een 1024-bit sleutel', $finding['title']);
    }

    public function test_revoked_key_alone_is_not_found(): void
    {
        $this->dns->txt('k1._domainkey.voorbeeld.nl', 'v=DKIM1; p=');

        $result = $this->dkim();

        $this->assertSame('not_found', $result->status);
        $this->assertTrue($this->selector($result->data, 'k1')['revoked']);
        $this->assertContains('dkim_revoked', $this->codes($result));
    }

    public function test_nothing_found_is_not_found_not_missing(): void
    {
        $this->dns->txt('voorbeeld.nl', 'v=spf1 -all');

        $result = $this->dkim();

        $this->assertSame('not_found', $result->status);
        $this->assertSame(['dkim_not_found'], $this->codes($result));
        $this->assertSame('warning', $result->findings[0]['severity']);
    }

    public function test_testing_flag_and_invalid_key(): void
    {
        $this->dns->txt('selector1._domainkey.voorbeeld.nl', 'v=DKIM1; t=y; p='.self::rsaKey(2048))
            ->txt('selector2._domainkey.voorbeeld.nl', 'v=DKIM1; p=bm90LWEta2V5');

        $result = $this->dkim();

        $this->assertSame('critical', $result->status);
        $this->assertContains('dkim_testing', $this->codes($result));
        $this->assertContains('dkim_invalid_key', $this->codes($result));
    }

    public function test_ed25519_key(): void
    {
        $this->dns->txt('k1._domainkey.voorbeeld.nl', 'v=DKIM1; k=ed25519; p='.base64_encode(random_bytes(32)));

        $row = $this->selector($this->dkim()->data, 'k1');

        $this->assertSame(['ed25519', 256], [$row['key_type'], $row['key_bits']]);
    }

    public function test_a_custom_selector_needs_no_guessing_note(): void
    {
        $this->dns->txt('eigen._domainkey.voorbeeld.nl', 'v=DKIM1; p='.self::rsaKey(2048));

        $result = $this->dkim(['eigen' => 'custom', 'google' => 'list']);

        $this->assertNotContains('dkim_guessed', $this->codes($result));
        $this->assertSame('ok', $result->status);
    }

    public function test_wildcard_txt_without_a_key_is_ignored(): void
    {
        $this->dns->txt('selector1._domainkey.voorbeeld.nl', 'v=spf1 -all');

        $this->assertSame('not_found', $this->dkim()->status);
    }

    public function test_a_failed_lookup_without_any_key_means_could_not_check(): void
    {
        $this->dns->fail('selector1._domainkey.voorbeeld.nl', 'TXT');

        $result = $this->dkim();

        $this->assertSame('error', $result->status);
        $this->assertSame(['dkim_unchecked'], $this->codes($result));
    }
}
