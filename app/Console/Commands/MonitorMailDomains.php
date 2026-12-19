<?php

namespace App\Console\Commands;

use App\Mail\MailMonitorDigest;
use App\Models\MailMonitor;
use App\Models\Setting;
use App\Models\User;
use App\Services\MailCheck\MailCheckService;
use App\Services\MailCheck\MailScanHistory;
use App\Services\MailCheck\MonitorAlerts;
use App\Support\DomainName;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Scans every monitored domain one after another, stores each scan in the team history and queues one digest of the
 * new issues (see MonitorAlerts) to the `mail_monitor_email` setting, or else to whoever added each domain.
 */
class MonitorMailDomains extends Command
{
    protected $signature = 'mail-check:monitor {--domain= : Scan only this monitored domain}';

    protected $description = 'Scan the monitored domains and mail a digest of new mail-security issues';

    public function handle(MailScanHistory $history): int
    {
        App::setLocale('en');
        $monitors = MailMonitor::with('user', 'lastScan:id,score')->orderBy('domain')
            ->when($this->option('domain'), fn ($query, $domain) => $query->where('domain', DomainName::forMailCheck((string) $domain)))
            ->get();

        /** @var list<array{user: User|null, entry: array<string, mixed>}> $digest */
        $digest = [];
        foreach ($monitors as $monitor) {
            try {
                // A fresh service per domain: its resolver memoises answers for its lifetime.
                $scan = app(MailCheckService::class)->scan($monitor->domain, [], fn () => null);
                $row = $history->record($scan, 'en', null);
            } catch (Throwable $e) {
                Log::error('Mail monitor scan failed', ['domain' => $monitor->domain, 'exception' => $e]);
                $this->error("{$monitor->domain}: scan failed");

                continue;
            }

            $result = MonitorAlerts::evaluate(MonitorAlerts::issues($scan), $monitor->last_checked_at ? $monitor->issues : null, $monitor->alerted);
            $before = $monitor->lastScan?->score;
            $monitor->update(['last_scan_id' => $row->id, 'last_checked_at' => now(), 'issues' => $result['issues'], 'alerted' => $result['alerted']]);
            $this->line("{$monitor->domain}: score ".($scan['score'] ?? '-').', '.count($result['issues']).' open, '.count($result['new']).' new');

            if ($result['new'] !== []) {
                $findings = MonitorAlerts::findings($scan);
                $digest[] = ['user' => $monitor->user, 'entry' => [
                    'domain' => $monitor->domain,
                    'url' => route('mail-check', ['domain' => $monitor->domain]),
                    'score_before' => $before,
                    'score' => $scan['score'],
                    'issues' => array_map(fn (string $key) => isset($findings[$key])
                        ? ['severity' => $findings[$key]['severity'], 'title' => __("mailcheck.findings.{$findings[$key]['code']}.title", $findings[$key]['params'] ?? [], 'en')]
                        : ['severity' => 'error', 'title' => strtoupper(str_replace('_', '-', substr($key, 6))).' could not be checked on two consecutive nights'], $result['new']),
                ]];
            }
        }

        $this->send($digest);

        return self::SUCCESS;
    }

    /** @param  list<array{user: User|null, entry: array<string, mixed>}>  $digest */
    private function send(array $digest): void
    {
        if ($digest === []) {
            return;
        }

        if (($to = Setting::get('mail_monitor_email')) !== null) {
            Mail::to($to)->queue(new MailMonitorDigest(array_column($digest, 'entry')));

            return;
        }

        foreach (collect($digest)->groupBy(fn (array $item) => $item['user']?->id) as $items) {
            $entries = $items->pluck('entry')->all();
            if (($user = $items->first()['user']) === null) {
                Log::warning('Mail monitor alert has no recipient', ['domains' => array_column($entries, 'domain')]);

                continue;
            }
            Mail::to($user)->queue(new MailMonitorDigest($entries));
        }
    }
}
