<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A stored mail-security scan: the team's (visitor_hash null, shared per domain by every logged-in user) or one
 * guest's (visitor_hash of their mail_visitor cookie).
 *
 * @property int $id
 * @property string $domain
 * @property string $lang
 * @property Carbon $scanned_at
 * @property float|null $score
 * @property string|null $verdict
 * @property string|null $mail_provider
 * @property string|null $dns_provider
 * @property bool $is_parked
 * @property array<string, string> $statuses
 * @property string $fingerprint
 * @property array<string, mixed> $result the full scan of the `done` event
 * @property list<string> $checklist_done
 * @property int|null $user_id who made it
 * @property string|null $visitor_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MailScan extends Model
{
    protected $fillable = [
        'domain',
        'lang',
        'scanned_at',
        'score',
        'verdict',
        'mail_provider',
        'dns_provider',
        'is_parked',
        'statuses',
        'fingerprint',
        'result',
        'checklist_done',
        'user_id',
        'visitor_hash',
    ];

    protected $attributes = ['checklist_done' => '[]'];

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
            'score' => 'float',
            'is_parked' => 'boolean',
            'statuses' => 'array',
            'result' => 'array',
            'checklist_done' => 'array',
        ];
    }
}
