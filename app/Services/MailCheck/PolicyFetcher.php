<?php

namespace App\Services\MailCheck;

use App\Services\PublicNetworkGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Fetches a small file from a URL built from a scanned domain (MTA-STS policy, BIMI logo): HTTPS only, public
 * addresses only (pinned, so DNS cannot change between the check and the connection), certificate verified,
 * no redirects (RFC 8461 3.3), a short timeout and a size cap.
 */
final class PolicyFetcher
{
    public const TIMEOUT = 3;

    public function __construct(private readonly PublicNetworkGuard $guard) {}

    /**
     * @return array{ok: bool, body: string|null, reason: string|null, content_type: string|null}
     *                                                                                            reason: timeout | blocked | tls | http_<code> | redirect | too_large | connection
     */
    public function get(string $url, int $maxBytes): array
    {
        $target = str_starts_with($url, 'https://') ? $this->guard->inspectHttpUrl($url) : null;
        if ($target === null) {
            return self::fail('blocked');
        }

        try {
            $response = Http::timeout(self::TIMEOUT)->connectTimeout(self::TIMEOUT)
                ->withOptions([
                    'allow_redirects' => false,
                    'verify' => true,
                    'curl' => [CURLOPT_RESOLVE => $target['curl_resolve']],
                    // Guzzle does not allow CURLOPT_MAXFILESIZE: stop the transfer once the body passes the cap.
                    'progress' => function ($total, $received) use ($maxBytes) {
                        if ($total > $maxBytes || $received > $maxBytes) {
                            throw new \LengthException('too_large');
                        }
                    },
                ])
                ->get($target['url']);
        } catch (ConnectionException $e) {
            // Guzzle wraps the exception from the progress callback; find it in the chain.
            for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof \LengthException) {
                    return self::fail('too_large');
                }
            }
            $message = $e->getMessage();

            return self::fail(match (true) {
                str_contains($message, 'cURL error 28') => 'timeout',
                (bool) preg_match('/cURL error (35|51|58|60)\b|SSL|certificate/i', $message) => 'tls',
                default => 'connection',
            });
        }

        if ($response->status() >= 300 && $response->status() < 400) {
            return self::fail('redirect');
        }
        if ($response->status() !== 200) {
            return self::fail('http_'.$response->status());
        }
        if (strlen($response->body()) > $maxBytes) {
            return self::fail('too_large');
        }

        return ['ok' => true, 'body' => $response->body(), 'reason' => null, 'content_type' => $response->header('Content-Type') ?: null];
    }

    /** The reason of a failed fetch in the current language, for finding texts. */
    public static function describe(string $reason): string
    {
        return str_starts_with($reason, 'http_')
            ? __('mailcheck.fetch_reasons.http', ['code' => substr($reason, 5)])
            : __("mailcheck.fetch_reasons.$reason");
    }

    private static function fail(string $reason): array
    {
        return ['ok' => false, 'body' => null, 'reason' => $reason, 'content_type' => null];
    }
}
