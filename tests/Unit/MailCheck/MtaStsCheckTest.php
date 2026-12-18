<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\MtaStsCheck;
use App\Services\MailCheck\PolicyFetcher;
use App\Services\PublicNetworkGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MtaStsCheckTest extends MailCheckTestCase
{
    private const URL = 'https://mta-sts.voorbeeld.nl/.well-known/mta-sts.txt';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dns->add('voorbeeld.nl', 'MX', '10 mx1.voorbeeld.nl', '20 mx2.voorbeeld.nl')
            ->txt('_mta-sts.voorbeeld.nl', 'v=STSv1; id=20261218T000000');
        $this->guardAllows(true);
    }

    private function guardAllows(bool $public): void
    {
        $this->mock(PublicNetworkGuard::class, fn ($mock) => $mock->shouldReceive('inspectHttpUrl')->andReturnUsing(
            fn (string $url) => $public ? ['url' => $url, 'host' => parse_url($url, PHP_URL_HOST), 'port' => 443, 'ips' => ['203.0.113.80'], 'curl_resolve' => []] : null,
        ));
    }

    private function mtaSts()
    {
        return (new MtaStsCheck(app(PolicyFetcher::class)))->run('voorbeeld.nl', $this->dns);
    }

    private function policy(string $mode = 'enforce', string $mx = "mx: *.voorbeeld.nl\n"): void
    {
        Http::fake([self::URL => Http::response("version: STSv1\nmode: $mode\n{$mx}max_age: 1209600\n")]);
    }

    public function test_missing_record_is_not_set(): void
    {
        $result = (new MtaStsCheck(app(PolicyFetcher::class)))->run('ander.nl', $this->dns);

        $this->assertSame('not_set', $result->status);
        $this->assertSame(['mta_sts_missing'], $this->codes($result));
        $this->assertSame('https://mta-sts.ander.nl/.well-known/mta-sts.txt', $result->data['policy_url']);
    }

    public function test_enforce_with_matching_mx_is_ok(): void
    {
        $this->policy();

        $result = $this->mtaSts();

        $this->assertSame('ok', $result->status);
        $this->assertSame(['mta_sts_enforce'], $this->codes($result));
        $this->assertSame(['version' => 'STSv1', 'mode' => 'enforce', 'mx' => ['*.voorbeeld.nl'], 'max_age' => 1209600], $result->data['policy']);
    }

    public function test_wildcard_matches_one_label_only(): void
    {
        $this->dns->add('diep.nl', 'MX', '10 a.b.voorbeeld.nl')->txt('_mta-sts.diep.nl', 'v=STSv1; id=1');
        Http::fake(['https://mta-sts.diep.nl/*' => Http::response("version: STSv1\nmode: enforce\nmx: *.voorbeeld.nl\nmax_age: 86400\n")]);

        $result = (new MtaStsCheck(app(PolicyFetcher::class)))->run('diep.nl', $this->dns);

        $this->assertSame('warning', $result->status);
        $this->assertStringContainsString('a.b.voorbeeld.nl', $this->finding($result, 'mta_sts_mx_mismatch')['explanation']);
    }

    public function test_mx_mismatch_is_a_warning(): void
    {
        $this->policy('enforce', "mx: mx1.voorbeeld.nl\n");

        $result = $this->mtaSts();

        $this->assertSame('warning', $result->status);
        $this->assertStringContainsString('mx2.voorbeeld.nl', $this->finding($result, 'mta_sts_mx_mismatch')['explanation']);
    }

    public function test_testing_is_ok_with_an_info_finding(): void
    {
        $this->policy('testing');

        $result = $this->mtaSts();

        $this->assertSame('ok', $result->status);
        $this->assertSame(['mta_sts_testing'], $this->codes($result));
        $this->assertSame('info', $result->findings[0]['severity']);
    }

    public function test_timeout_means_could_not_check(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 3001 milliseconds'));

        $result = $this->mtaSts();

        $this->assertSame('error', $result->status);
        $this->assertSame(['mta_sts_unchecked'], $this->codes($result));
        $this->assertSame('Time-out na 3 s', $result->data['error']);
    }

    public function test_a_redirect_is_not_followed(): void
    {
        Http::fake([self::URL => Http::response('', 301, ['Location' => 'https://elders.example/mta-sts.txt'])]);

        $result = $this->mtaSts();

        $this->assertSame('warning', $result->status);
        $this->assertStringContainsString('doorverwijzing', $this->finding($result, 'mta_sts_policy_unreachable')['advice']);
        Http::assertSentCount(1);
    }

    public function test_a_private_address_is_refused_without_a_request(): void
    {
        $this->guardAllows(false);
        Http::fake();

        $result = $this->mtaSts();

        $this->assertSame('warning', $result->status);
        $this->assertContains('mta_sts_policy_unreachable', $this->codes($result));
        Http::assertNothingSent();
    }

    public function test_invalid_policy_is_a_warning(): void
    {
        Http::fake([self::URL => Http::response("version: STSv1\nmode: strict\nmax_age: 86400\n")]);

        $this->assertContains('mta_sts_policy_invalid', $this->codes($this->mtaSts()));
    }
}
