<?php

namespace App\Services\MailCheck;

use App\Models\MailScan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Stored scans per domain and scope: the team's (shared by every logged-in user) or one guest's, by the hash of their
 * cookie; scopes never mix. A scan with the same result as the latest one of its domain updates that row, so the
 * history is a list of distinct states, which is what before/after needs.
 */
final class MailScanHistory
{
    private const LIMIT = 20;

    /**
     * @param  array<string, mixed>  $scan  the scan of the `done` event
     * @param  string|null  $visitor  a guest's visitor hash; null for a team scan
     */
    public function record(array $scan, string $lang, ?User $user, ?string $visitor = null): MailScan
    {
        if ($visitor !== null) {
            // No scheduler runs for this site, so guest scans past a year go whenever a guest scan comes in.
            MailScan::whereNotNull('visitor_hash')->where('scanned_at', '<', now()->subYear())->limit(500)->delete();
        }

        $statuses = array_map(fn (array $check) => $check['status'], $scan['checks']);
        $fingerprint = self::fingerprint($scan, $statuses);
        $latest = self::scope($visitor)->where('domain', $scan['domain'])->latest('scanned_at')->latest('id')->first();
        // Ticks only for items this checklist still has: the PATCH accepts no others (the registrar can drop out).
        $done = array_values(array_intersect($latest->checklist_done ?? [], array_column($scan['checklist'], 'id')));
        $fresh = ['scanned_at' => $scan['scanned_at'], 'result' => $scan, 'lang' => $lang, 'checklist_done' => $done];

        if ($latest?->fingerprint === $fingerprint) {
            $latest->update($fresh);

            return $latest;
        }

        return MailScan::create($fresh + [
            'domain' => $scan['domain'],
            'score' => $scan['score'],
            'verdict' => $scan['verdict'],
            // A domain that receives no mail has no provider; its "name" is a sentence.
            'mail_provider' => ($scan['mail_provider']['key'] ?? null) === 'none' ? null : ($scan['mail_provider']['name'] ?? null),
            'dns_provider' => $scan['dns_provider']['name'] ?? null,
            'is_parked' => $scan['is_parked'],
            'statuses' => $statuses,
            'fingerprint' => $fingerprint,
            'user_id' => $user?->id,
            'visitor_hash' => $visitor,
        ]);
    }

    /**
     * The latest scans of a domain, oldest first, with what changed against the scan before each, in $locale.
     *
     * @return list<array{id: int, scanned_at: string, score: float|null, verdict: string|null, statuses: array<string, string>, changes: list<string>}>
     */
    public function summaries(string $domain, string $locale, ?string $visitor = null): array
    {
        // One extra row: the scan before the oldest shown one, to tell what that one changed.
        $rows = self::scope($visitor)->where('domain', $domain)->latest('scanned_at')->latest('id')->limit(self::LIMIT + 1)->get()->reverse()->values();
        $previous = $rows->count() > self::LIMIT ? $rows->shift() : null;

        $summaries = [];
        foreach ($rows as $row) {
            $summaries[] = [
                'id' => $row->id,
                'scanned_at' => $row->scanned_at->toIso8601String(),
                'score' => $row->score,
                'verdict' => $row->verdict,
                'statuses' => $row->statuses,
                'changes' => $previous ? self::changes($previous, $row, $locale) : [__('mailcheck.history.first', [], $locale)],
            ];
            $previous = $row;
        }

        return $summaries;
    }

    /**
     * @return list<string> "Fixed: …" for the major critical/warning findings that went away, "New: …" for those that
     *                      appeared; info findings (how DKIM was found, testing mode) show as status rows in the compare.
     */
    private static function changes(MailScan $before, MailScan $after, string $locale): array
    {
        $title = fn (array $f) => __("mailcheck.findings.{$f['code']}.title", $f['params'] ?? [], $locale);
        [$old, $new] = [self::issues($before->result), self::issues($after->result)];

        return [
            ...$old->diffKeys($new)->map(fn ($f) => __('mailcheck.history.fixed', ['title' => $title($f)], $locale))->values(),
            ...$new->diffKeys($old)->map(fn ($f) => __('mailcheck.history.new', ['title' => $title($f)], $locale))->values(),
        ];
    }

    /**
     * The major critical/warning findings of a scan, keyed `check|code|params-json`: what the history and monitoring compare.
     *
     * @param  array<string, mixed>  $scan
     * @return Collection<string, array<string, mixed>>
     */
    public static function issues(array $scan): Collection
    {
        return collect($scan['findings'])
            ->filter(fn (array $f) => ! $f['is_minor'] && in_array($f['severity'], ['critical', 'warning'], true))
            ->keyBy(fn (array $f) => $f['check'].'|'.$f['code'].'|'.json_encode($f['params'] ?? []));
    }

    /**
     * The team is visitor_hash null, not user_id set: user_id goes null when a staff user is deleted.
     *
     * @return Builder<MailScan>
     */
    private static function scope(?string $visitor): Builder
    {
        return $visitor === null ? MailScan::whereNull('visitor_hash') : MailScan::where('visitor_hash', $visitor);
    }

    /** @param  array<string, string>  $statuses */
    private static function fingerprint(array $scan, array $statuses): string
    {
        ksort($statuses);
        $findings = array_map(fn (array $f) => "{$f['check']}:{$f['code']}:{$f['severity']}:".(int) $f['is_minor'], $scan['findings']);
        sort($findings);

        return sha1((string) json_encode([$statuses, $findings, $scan['score'], $scan['verdict']]));
    }
}
