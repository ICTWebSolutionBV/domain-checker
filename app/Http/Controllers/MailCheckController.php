<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\StreamsServerSentEvents;
use App\Services\MailCheck\MailCheckService;
use App\Support\DomainName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Mail-security check. GET /mail/check?domain=&lang=nl|en&selectors[]= streams server-sent events, each
 * `data: <json>` with a `type`: start {domain, org_domain, scanned_at}, check {key, check, findings} once per
 * protocol, done {scan}, or error {message} when the scan itself crashes. An invalid request is a 422 JSON
 * {message} before any streaming.
 */
class MailCheckController extends Controller
{
    // Only push() and sseHeaders(): this stream has its own event contract, not the done/error frames of sseStream().
    use StreamsServerSentEvents;

    public function index(Request $request): Response
    {
        return Inertia::render('MailCheck/Index', [
            'domain' => DomainName::forMailCheck(self::text($request->query('domain'))),
            'lang' => self::lang($request),
        ]);
    }

    public function check(Request $request, MailCheckService $service): StreamedResponse|JsonResponse
    {
        App::setLocale(self::lang($request));

        $domain = DomainName::forMailCheck(self::text($request->query('domain')));
        if ($domain === null) {
            return response()->json(['message' => __('mailcheck.invalid_domain')], 422);
        }

        $selectors = $request->query('selectors', []);
        $selectors = is_array($selectors) ? array_values(array_unique(array_map(fn ($s) => strtolower(trim((string) $s)), $selectors))) : [];
        foreach ($selectors as $selector) {
            if (! preg_match('/^[a-z0-9_]([a-z0-9_.-]{0,61}[a-z0-9_])?$/', $selector)) {
                return response()->json(['message' => __('mailcheck.invalid_selector', ['selector' => $selector])], 422);
            }
        }
        if (count($selectors) > config('mail-check.max_custom_selectors')) {
            return response()->json(['message' => __('mailcheck.too_many_selectors', ['max' => config('mail-check.max_custom_selectors')])], 422);
        }

        if (! $service->exists($domain)) {
            return response()->json(['message' => __('mailcheck.domain_not_found', ['domain' => $domain])], 422);
        }

        return response()->stream(function () use ($service, $domain, $selectors) {
            set_time_limit(60);

            $this->push(': ping');

            try {
                $service->scan($domain, $selectors, fn (array $event) => $this->push(
                    'data: '.json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                ));
            } catch (Throwable $e) {
                Log::error('Mail check stream failed', ['domain' => $domain, 'exception' => $e]);
                $this->push('data: '.json_encode(['type' => 'error', 'message' => __('mailcheck.scan_failed')], JSON_UNESCAPED_UNICODE));
            }
        }, 200, $this->sseHeaders());
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function lang(Request $request): string
    {
        return $request->query('lang') === 'nl' ? 'nl' : 'en';
    }
}
