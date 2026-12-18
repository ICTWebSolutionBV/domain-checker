<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\CheckResult;
use App\Services\MailCheck\DmarcCheck;
use App\Services\MailCheck\MailPostureEvaluator;
use App\Services\MailCheck\MxCheck;
use App\Services\MailCheck\SpfCheck;
use PHPUnit\Framework\Attributes\DataProvider;

class MailPostureEvaluatorTest extends MailCheckTestCase
{
    private MailPostureEvaluator $posture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->posture = new MailPostureEvaluator;
    }

    public static function fixtures(): array
    {
        return [['rood', 1.8, 'vulnerable'], ['oranje', 6.2, 'attention'], ['groen', 10.0, 'good'], ['parked', 7.3, 'attention']];
    }

    #[DataProvider('fixtures')]
    public function test_the_fixture_statuses_reproduce_score_and_verdict(string $name, float $score, string $verdict): void
    {
        $scan = json_decode(file_get_contents(resource_path("demo/mail-check/$name.json")), true)['scan'];

        $results = [];
        foreach ($scan['checks'] as $key => $check) {
            $results[$key] = $this->posture->weigh($key, new CheckResult($check['status'], '', [], []), $scan['is_parked']);
            if (isset($check['points'])) {
                $this->assertEquals($check['points'], $results[$key]->data['points'], "$name $key points");
            }
        }

        $this->assertSame($score, $this->posture->score($results));
        $this->assertSame($verdict, $this->posture->verdict($scan['findings']));
    }

    public function test_verdict_sentence_follows_the_worst_finding(): void
    {
        $scan = json_decode(file_get_contents(resource_path('demo/mail-check/oranje.json')), true)['scan'];

        $this->assertSame($scan['verdict_sentence'], $this->posture->sentence($scan['findings'], 'attention', false, $scan['domain']));

        $groen = json_decode(file_get_contents(resource_path('demo/mail-check/groen.json')), true)['scan'];
        $this->assertSame($groen['verdict_sentence'], $this->posture->sentence($groen['findings'], 'good', false, $groen['domain']));
    }

    /** @return array{0: CheckResult, 1: CheckResult, 2: CheckResult} */
    private function parkedChecks(string $domain): array
    {
        $mx = (new MxCheck)->run($domain, $this->dns);
        $spf = (new SpfCheck)->run($domain, $this->dns);
        $dmarc = (new DmarcCheck)->run($domain, $this->dns);
        $this->assertTrue($this->posture->isParked($mx, $spf));

        return [$this->posture->park('mx', $mx, $domain), $this->posture->park('spf', $spf, $domain), $this->posture->park('dmarc', $dmarc, $domain)];
    }

    public function test_parked_domain_without_the_right_records(): void
    {
        $this->dns->add('oud.nl', 'A', '203.0.113.40')->txt('oud.nl', 'v=spf1 ~all');

        [$mx, $spf, $dmarc] = $this->parkedChecks('oud.nl');

        $this->assertSame(['warning', ['mx_null_missing', 'parked_detected']], [$mx->status, $this->codes($mx)]);
        $this->assertSame('0 .', $mx->findings[0]['suggested_record']['value']);
        $this->assertSame(['warning', 'v=spf1 -all'], [$spf->status, $this->finding($spf, 'spf_parked_missing')['suggested_record']['value']]);
        $this->assertSame(['warning', 'v=DMARC1; p=reject;'], [$dmarc->status, $this->finding($dmarc, 'dmarc_missing_parked')['suggested_record']['value']]);
        $this->assertSame('not_set', $this->posture->park('dkim', new CheckResult('not_set', '', [], []), 'oud.nl')->status);
    }

    public function test_parked_domain_with_the_right_records(): void
    {
        $this->dns->add('dicht.nl', 'MX', '0 .')->txt('dicht.nl', 'v=spf1 -all')->txt('_dmarc.dicht.nl', 'v=DMARC1; p=reject;');

        [$mx, $spf, $dmarc] = $this->parkedChecks('dicht.nl');

        $this->assertSame(['ok', 'ok', 'ok'], [$mx->status, $spf->status, $dmarc->status]);
        $this->assertSame(['spf_parked_ok'], $this->codes($spf));
        $this->assertNotContains('dmarc_no_rua', $this->codes($dmarc));
        $findings = [...$mx->findings, ...$spf->findings, ...$dmarc->findings];
        $this->assertSame('good', $verdict = $this->posture->verdict($findings));
        $this->assertStringContainsString('afgesloten', $this->posture->sentence($findings, $verdict, true, 'dicht.nl'));
    }

    public function test_a_domain_with_senders_is_not_parked(): void
    {
        $this->dns->txt('stuurt.nl', 'v=spf1 include:_spf.google.com -all')->txt('_spf.google.com', 'v=spf1 -all');

        $this->assertFalse($this->posture->isParked((new MxCheck)->run('stuurt.nl', $this->dns), (new SpfCheck)->run('stuurt.nl', $this->dns)));
    }
}
