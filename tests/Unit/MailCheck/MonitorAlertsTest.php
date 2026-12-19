<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\MonitorAlerts;
use PHPUnit\Framework\TestCase;

class MonitorAlertsTest extends TestCase
{
    public function test_the_first_run_is_a_baseline_without_alerts(): void
    {
        $this->assertSame(['issues' => ['a', 'error|dmarc'], 'alerted' => ['a', 'error|dmarc'], 'new' => []], MonitorAlerts::evaluate(['a', 'error|dmarc'], null, []));
    }

    public function test_a_new_finding_alerts_once(): void
    {
        $night = MonitorAlerts::evaluate(['a', 'b'], ['a'], ['a']);
        $this->assertSame(['issues' => ['a', 'b'], 'alerted' => ['a', 'b'], 'new' => ['b']], $night);

        $this->assertSame([], MonitorAlerts::evaluate(['a', 'b'], $night['issues'], $night['alerted'])['new']);
    }

    public function test_a_resolved_finding_alerts_again_when_it_comes_back(): void
    {
        $gone = MonitorAlerts::evaluate(['b'], ['a', 'b'], ['a', 'b']);
        $this->assertSame(['issues' => ['b'], 'alerted' => ['b'], 'new' => []], $gone);

        $this->assertSame(['a'], MonitorAlerts::evaluate(['a', 'b'], $gone['issues'], $gone['alerted'])['new']);
    }

    public function test_a_check_error_alerts_only_after_two_runs_in_a_row(): void
    {
        $first = MonitorAlerts::evaluate(['error|dmarc'], [], []);
        $this->assertSame(['issues' => ['error|dmarc'], 'alerted' => [], 'new' => []], $first);

        $second = MonitorAlerts::evaluate(['error|dmarc'], $first['issues'], $first['alerted']);
        $this->assertSame(['issues' => ['error|dmarc'], 'alerted' => ['error|dmarc'], 'new' => ['error|dmarc']], $second);

        $this->assertSame([], MonitorAlerts::evaluate(['error|dmarc'], $second['issues'], $second['alerted'])['new']);
    }

    public function test_a_one_off_check_error_never_alerts(): void
    {
        $state = ['issues' => [], 'alerted' => []];
        foreach ([['error|dmarc'], [], ['error|dmarc'], []] as $current) {
            $state = MonitorAlerts::evaluate($current, $state['issues'], $state['alerted']);
            $this->assertSame([], $state['new']);
        }
    }

    public function test_issues_are_major_critical_and_warning_findings_and_check_errors(): void
    {
        $finding = fn (string $check, string $code, string $severity, bool $minor = false, array $params = []) => compact('check', 'code', 'severity', 'params') + ['is_minor' => $minor];
        $scan = [
            'findings' => [
                $finding('dmarc', 'dmarc_policy_none', 'warning'),
                $finding('mx', 'mx_unreachable', 'critical', false, ['count' => 1]),
                $finding('spf', 'spf_soft', 'warning', true),
                $finding('dkim', 'dkim_found', 'info'),
            ],
            'checks' => ['spf' => ['status' => 'ok'], 'mta_sts' => ['status' => 'error'], 'dnssec' => ['status' => 'not_set']],
        ];

        $this->assertSame(['dmarc|dmarc_policy_none', 'mx|mx_unreachable', 'error|mta_sts'], MonitorAlerts::issues($scan));
    }
}
