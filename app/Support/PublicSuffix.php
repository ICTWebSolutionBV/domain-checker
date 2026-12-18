<?php

namespace App\Support;

/**
 * Registrable ("organisational") domain via the bundled Public Suffix List.
 *
 * ponytail: resources/data/public_suffix_list.dat is a snapshot (no runtime fetch). Refresh it now and then with
 * `curl -o resources/data/public_suffix_list.dat https://publicsuffix.org/list/public_suffix_list.dat`;
 * it is parsed once per PHP process (a few ms), cache the parsed form if that ever shows up in a profile.
 */
class PublicSuffix
{
    /** @var array{normal: array<string, true>, wildcard: array<string, true>, exception: array<string, true>}|null */
    private static ?array $rules = null;

    /**
     * "a.b.example.co.uk" -> "example.co.uk". Null when the host is itself a public suffix (or empty).
     * Private-section rules (github.io, blogspot.com, ...) count too, so a tenant never inherits its platform's records.
     */
    public static function registrableDomain(string $host): ?string
    {
        $host = strtolower(trim(DomainName::toAscii($host), " \t\n\r\0\x0B."));

        if ($host === '' || str_contains($host, '..')) {
            return null;
        }

        $labels = explode('.', $host);
        $count = count($labels);
        $rules = self::rules();
        $suffixLength = 1; // the implicit "*" rule: an unknown TLD is a suffix of its own

        for ($i = 0; $i < $count; $i++) {
            $candidate = implode('.', array_slice($labels, $i));

            if (isset($rules['exception'][$candidate])) {
                $suffixLength = $count - $i - 1;
                break;
            }

            $length = $count - $i;
            $parent = $i + 1 < $count ? implode('.', array_slice($labels, $i + 1)) : '';

            if (($rules['normal'][$candidate] ?? false) || ($parent !== '' && ($rules['wildcard'][$parent] ?? false))) {
                $suffixLength = max($suffixLength, $length);
            }
        }

        return $count > $suffixLength ? implode('.', array_slice($labels, $count - $suffixLength - 1)) : null;
    }

    /** @return array{normal: array<string, true>, wildcard: array<string, true>, exception: array<string, true>} */
    private static function rules(): array
    {
        if (self::$rules !== null) {
            return self::$rules;
        }

        $rules = ['normal' => [], 'wildcard' => [], 'exception' => []];
        $lines = file(resource_path('data/public_suffix_list.dat'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        foreach ($lines as $line) {
            $line = trim(strtok($line, " \t") ?: '');

            if ($line === '' || str_starts_with($line, '//')) {
                continue;
            }

            $line = strtolower(DomainName::toAscii($line));

            if (str_starts_with($line, '!')) {
                $rules['exception'][substr($line, 1)] = true;
            } elseif (str_starts_with($line, '*.')) {
                $rules['wildcard'][substr($line, 2)] = true;
            } else {
                $rules['normal'][$line] = true;
            }
        }

        return self::$rules = $rules;
    }
}
