<?php

namespace App\Services\MailCheck;

use Illuminate\Support\Facades\Lang;
use LogicException;

final class Finding
{
    public const SEVERITIES = ['critical', 'warning', 'info', 'ok'];

    /**
     * A finding in the fixture shape, its texts from mailcheck.findings.<code> with :placeholders filled. The params
     * stay with it so a stored finding's title can be rendered again in another language.
     * The id is set by MailCheckService once the finding is part of a scan.
     *
     * @param  array<string, string|int>  $params
     * @param  array{host: string, type: string, value: string}|null  $suggested
     * @return array<string, mixed>
     */
    public static function make(
        string $check,
        string $code,
        string $severity,
        array $params = [],
        bool $minor = false,
        ?array $suggested = null,
        ?string $current = null,
        ?string $source = null,
    ): array {
        $key = "mailcheck.findings.$code";
        if (! in_array($severity, self::SEVERITIES, true) || ! Lang::has("$key.title")) {
            throw new LogicException("Unknown finding $code ($severity)");
        }

        $text = fn (string $field) => Lang::has("$key.$field") ? __("$key.$field", $params) : null;

        return [
            'id' => null,
            'check' => $check,
            'code' => $code,
            'severity' => $severity,
            'is_minor' => $minor,
            'title' => $text('title'),
            'explanation' => $text('explanation'),
            'explanation_customer' => $text('explanation_customer'),
            'advice' => $text('advice'),
            'advice_customer' => $text('advice_customer'),
            'suggested_record' => $suggested,
            'current_record' => $current,
            'source' => $source,
            'params' => $params,
        ];
    }

    /** Sort key: severity, then major before minor, then the check order of the fixtures. */
    public static function rank(array $finding): array
    {
        $checks = ['dmarc', 'spf', 'dkim', 'mx', 'mta_sts', 'dnssec', 'bimi', 'tls_rpt'];

        return [
            array_search($finding['severity'], self::SEVERITIES, true),
            (int) $finding['is_minor'],
            array_search($finding['check'], $checks, true),
        ];
    }

    /** @param  list<array<string, mixed>>  $findings */
    public static function sort(array $findings): array
    {
        usort($findings, fn (array $a, array $b) => self::rank($a) <=> self::rank($b));

        return $findings;
    }
}
