<?php

namespace App\Services\MailCheck;

use Illuminate\Support\Str;

/** Lookups in the knowledge tables of config/mail-check.php. */
final class Knowledge
{
    /** Service key for a host in `mx_providers` or `spf_includes`, or null when unknown. */
    public static function service(string $table, string $host): ?string
    {
        $host = strtolower(rtrim($host, '.'));
        foreach (config("mail-check.$table", []) as $pattern => $key) {
            if (Str::is($pattern, $host)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * What the page needs to draw a service chip; null initials and colour for an unknown service.
     *
     * @return array{service_key: string|null, name: string, initials: string|null, color: string|null}
     */
    public static function card(?string $key, string $fallbackName): array
    {
        $service = $key !== null ? config("mail-check.services.$key") : null;

        return [
            'service_key' => $key,
            'name' => $service['name'] ?? $fallbackName,
            'initials' => $service['initials'] ?? null,
            'color' => $service['color'] ?? null,
        ];
    }

    public static function name(string $key): string
    {
        return config("mail-check.services.$key.name", $key);
    }
}
