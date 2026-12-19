<?php

namespace App\Services\MailCheck;

use Illuminate\Support\Collection;

/**
 * What a nightly monitoring run mails about. An issue is a major critical/warning finding (`check|code`, without the
 * params: some hold counts that change without the domain changing) or a check that could not be checked
 * (`error|<check>`). The first run is the baseline; after
 * that an issue mails once, and again only after it went away and came back. A check error mails only once it was
 * also there the night before, so a one-off timeout never does.
 */
final class MonitorAlerts
{
    /**
     * @param  array<string, mixed>  $scan
     * @return list<string>
     */
    public static function issues(array $scan): array
    {
        $errors = array_keys(array_filter($scan['checks'], fn (array $check) => $check['status'] === 'error'));

        return [...self::findings($scan)->keys()->all(), ...array_map(fn (string $check) => "error|$check", $errors)];
    }

    /**
     * @param  array<string, mixed>  $scan
     * @return Collection<string, array<string, mixed>> the issue findings, keyed as in issues()
     */
    public static function findings(array $scan): Collection
    {
        return MailScanHistory::issues($scan)->keyBy(fn (array $f) => $f['check'].'|'.$f['code']);
    }

    /**
     * @param  list<string>  $current  this run's issues
     * @param  list<string>|null  $previous  the last run's issues; null on the first run
     * @param  list<string>  $alerted  issues already mailed about
     * @return array{issues: list<string>, alerted: list<string>, new: list<string>}
     */
    public static function evaluate(array $current, ?array $previous, array $alerted): array
    {
        if ($previous === null) {
            return ['issues' => $current, 'alerted' => $current, 'new' => []];
        }

        $new = array_values(array_filter(
            array_diff($current, $alerted),
            fn (string $key) => ! str_starts_with($key, 'error|') || in_array($key, $previous, true),
        ));

        return ['issues' => $current, 'alerted' => [...array_values(array_intersect($alerted, $current)), ...$new], 'new' => $new];
    }
}
