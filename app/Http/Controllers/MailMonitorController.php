<?php

namespace App\Http\Controllers;

use App\Models\MailMonitor;
use App\Models\Setting;
use App\Support\DomainName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The staff list of domains the nightly `mail-check:monitor` run scans. */
class MailMonitorController extends Controller
{
    private const MAX_PER_REQUEST = 100;

    private const MAX_MONITORS = 500;

    public function index(Request $request): Response
    {
        $monitors = MailMonitor::with('user:id,name', 'lastScan:id,score,verdict,statuses')->orderBy('domain')->get();

        return Inertia::render('MailCheck/Monitoring', [
            'monitors' => $monitors->map(fn (MailMonitor $monitor) => [
                'id' => $monitor->id,
                'domain' => $monitor->domain,
                'added_by' => $monitor->user?->name,
                'created_at' => $monitor->created_at?->toIso8601String(),
                'last_checked_at' => $monitor->last_checked_at?->toIso8601String(),
                'score' => $monitor->lastScan?->score,
                'verdict' => $monitor->lastScan?->verdict,
                'statuses' => $monitor->lastScan?->statuses,
                'open_issues' => $monitor->last_checked_at ? count($monitor->issues) : null,
            ]),
            'alert_to' => Setting::get('mail_monitor_email'),
            'lang' => $request->query('lang') === 'nl' ? 'nl' : 'en',
        ]);
    }

    /** POST {domains}: one per line or separated by commas or spaces; invalid ones and duplicates are skipped. */
    public function store(Request $request): RedirectResponse
    {
        $raw = preg_split('/[\s,]+/', $request->validate(['domains' => ['required', 'string', 'max:30000']])['domains'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($raw) > self::MAX_PER_REQUEST) {
            throw ValidationException::withMessages(['domains' => 'Add at most '.self::MAX_PER_REQUEST.' domains at a time.']);
        }

        $existing = MailMonitor::pluck('domain')->flip()->all();
        $new = [];
        $skipped = [];
        foreach ($raw as $line) {
            $domain = DomainName::forMailCheck($line);
            if ($domain === null || isset($existing[$domain]) || isset($new[$domain])) {
                $skipped[] = $line;
            } else {
                $new[$domain] = true;
            }
        }

        if (count($existing) + count($new) > self::MAX_MONITORS) {
            $room = max(0, self::MAX_MONITORS - count($existing));
            throw ValidationException::withMessages(['domains' => 'At most '.self::MAX_MONITORS." domains can be monitored; there is room for {$room} more."]);
        }

        foreach (array_keys($new) as $domain) {
            MailMonitor::create(['domain' => $domain, 'user_id' => $request->user()->id]);
        }

        return back()->with(['added' => count($new), 'skipped' => $skipped]);
    }

    /** Scan one domain now, through the nightly command, so the baseline, alerts and team history work the same. */
    public function scan(MailMonitor $monitor): RedirectResponse
    {
        Artisan::call('mail-check:monitor', ['--domain' => $monitor->domain]);

        return back();
    }

    public function destroy(MailMonitor $monitor): RedirectResponse
    {
        $monitor->delete();

        return back();
    }
}
