<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A domain the nightly `mail-check:monitor` run scans; see MonitorAlerts for what `issues` and `alerted` hold.
 *
 * @property int $id
 * @property string $domain
 * @property int|null $user_id who added it
 * @property int|null $last_scan_id
 * @property Carbon|null $last_checked_at null until the first run, which is the baseline
 * @property list<string> $issues the issue keys of the last run
 * @property list<string> $alerted the issue keys already mailed about (or part of the baseline)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read MailScan|null $lastScan
 */
class MailMonitor extends Model
{
    protected $fillable = ['domain', 'user_id', 'last_scan_id', 'last_checked_at', 'issues', 'alerted'];

    protected $attributes = ['issues' => '[]', 'alerted' => '[]'];

    protected function casts(): array
    {
        return [
            'last_checked_at' => 'datetime',
            'issues' => 'array',
            'alerted' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<MailScan, $this> */
    public function lastScan(): BelongsTo
    {
        return $this->belongsTo(MailScan::class, 'last_scan_id');
    }
}
