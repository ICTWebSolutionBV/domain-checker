<?php

namespace App\Services\MailCheck;

/**
 * Outcome of one check: status ok|warning|critical|not_found|error, a one-line summary, the check data in the
 * fixture shape (records, tree, tags, selectors ...) and the findings.
 */
final class CheckResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $findings
     */
    public function __construct(
        public string $status,
        public string $summary,
        public array $data,
        public array $findings,
    ) {}

    /**
     * Status from the worst major finding (info and ok count as ok); the summary is the title of the first major
     * finding after sorting. Only the statuses that are not a judgement (not_set, not_found, error) can be forced,
     * so a status never disagrees with the findings.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $findings
     */
    public static function from(array $data, array $findings, ?string $status = null): self
    {
        $findings = Finding::sort($findings);
        $majors = array_values(array_filter($findings, fn ($f) => ! $f['is_minor']));
        $major = array_column($majors, 'severity');

        if (! in_array($status, [null, 'not_set', 'not_found', 'error'], true)) {
            throw new \LogicException("Status $status follows from the findings and cannot be forced.");
        }
        $status ??= match (true) {
            in_array('critical', $major, true) => 'critical',
            in_array('warning', $major, true) => 'warning',
            default => 'ok',
        };

        return new self($status, (string) (($majors[0] ?? $findings[0] ?? [])['title'] ?? ''), $data, $findings);
    }

    /** "Could not check": grey in the UI, never red, with the name that failed. */
    public static function failed(string $check, string $name, array $data): self
    {
        return self::from($data, [Finding::make($check, "{$check}_unchecked", 'info', ['name' => $name])], 'error');
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['status' => $this->status, 'summary' => $this->summary] + $this->data;
    }
}
