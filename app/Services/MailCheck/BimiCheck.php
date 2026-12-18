<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\Resolver;

/**
 * Spec 2.7: the default._bimi TXT record and its SVG logo. Whether DMARC is strict enough for BIMI is a link
 * between checks and lives in MailPostureEvaluator.
 */
final class BimiCheck implements Check
{
    private const MAX_BYTES = 32768;

    public function __construct(private readonly PolicyFetcher $fetcher) {}

    public function run(string $domain, Resolver $dns): CheckResult
    {
        $host = "default._bimi.$domain";
        $data = ['record' => null, 'svg_url' => null, 'vmc' => false];

        $txt = $dns->resolve($host, 'TXT');
        if ($txt->status->isFailure()) {
            return CheckResult::failed('bimi', "$host TXT", $data);
        }

        $record = collect($txt->records)->first(fn ($r) => (bool) preg_match('/^v=BIMI1\s*(;|$)/i', trim($r)));
        $tags = $record !== null ? self::tags($record) : [];
        // l= and a= both empty is an explicit "no BIMI" record.
        if ($record === null || (($tags['l'] ?? '') === '' && ($tags['a'] ?? '') === '')) {
            return CheckResult::from($data, [Finding::make('bimi', 'bimi_missing', 'info', minor: true)], 'not_set');
        }

        $data['record'] = $record;
        $data['vmc'] = ($tags['a'] ?? '') !== '';
        $logo = $tags['l'] ?? '';
        $findings = [];

        if (! str_starts_with(strtolower($logo), 'https://')) {
            return CheckResult::from($data, [Finding::make('bimi', 'bimi_invalid', 'warning', ['value' => $logo], source: $record)]);
        }
        $data['svg_url'] = $logo;

        $fetched = $this->fetcher->get($logo, self::MAX_BYTES);
        if ($fetched['reason'] === 'timeout') {
            return CheckResult::from($data, [Finding::make('bimi', 'bimi_unchecked', 'info', ['name' => $logo])], 'error');
        }

        if (! $fetched['ok']) {
            $findings[] = Finding::make('bimi', 'bimi_svg_unreachable', 'warning', ['url' => $logo, 'reason' => PolicyFetcher::describe($fetched['reason'])]);
        } elseif (! preg_match('/<svg[\s>]/i', (string) $fetched['body'])) {
            $findings[] = Finding::make('bimi', 'bimi_not_svg', 'warning', ['url' => $logo]);
        } elseif (! preg_match('/baseProfile\s*=\s*["\']tiny-ps["\']/i', (string) $fetched['body'])) {
            $findings[] = Finding::make('bimi', 'bimi_not_tiny_ps', 'info', ['url' => $logo], minor: true);
        }

        $findings[] = $data['vmc']
            ? Finding::make('bimi', 'bimi_ok', 'ok')
            : Finding::make('bimi', 'bimi_no_vmc', 'info');

        return CheckResult::from($data, $findings);
    }

    /** @return array<string, string> */
    private static function tags(string $record): array
    {
        $tags = [];
        foreach (explode(';', $record) as $part) {
            [$tag, $value] = array_pad(explode('=', $part, 2), 2, '');
            $tags[strtolower(trim($tag))] ??= trim($value);
        }

        return $tags;
    }
}
