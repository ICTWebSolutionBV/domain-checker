<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\StreamsServerSentEvents;
use App\Models\MailScan;
use App\Services\MailCheck\MailCheckService;
use App\Services\MailCheck\MailScanHistory;
use App\Support\DomainName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Mail-security check. GET /mail/check?domain=&lang=nl|en&selectors[]= streams server-sent events, each
 * `data: <json>` with a `type`: start {domain, org_domain, scanned_at}, check {key, check, findings} once per
 * protocol, done {scan}, or error {message} when the scan itself crashes. The scan is then stored, for the team
 * when logged in or for the guest's mail_visitor cookie otherwise, and followed by saved {scope: team|visitor,
 * scan_id, checklist_done, history}. An invalid request is a 422 JSON {message} before any streaming.
 */
class MailCheckController extends Controller
{
    // Only push() and sseHeaders(): this stream has its own event contract, not the done/error frames of sseStream().
    use StreamsServerSentEvents;

    private const VISITOR_COOKIE = 'mail_visitor';

    public function index(Request $request): Response
    {
        return Inertia::render('MailCheck/Index', [
            'domain' => DomainName::forMailCheck(self::text($request->query('domain'))),
            'lang' => self::lang($request),
        ]);
    }

    public function check(Request $request, MailCheckService $service, MailScanHistory $history): StreamedResponse|JsonResponse
    {
        $lang = self::lang($request);
        App::setLocale($lang);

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

        $user = $request->user();
        $visitor = null;
        if ($user === null && ($visitor = self::visitor($request)) === null) {
            $token = Str::random(40);
            Cookie::queue(self::VISITOR_COOKIE, $token, 60 * 24 * 365, null, null, null, true, false, 'lax');
            $visitor = hash('sha256', $token);
        }

        return response()->stream(function () use ($service, $history, $domain, $selectors, $lang, $user, $visitor) {
            set_time_limit(60);
            $send = fn (array $event) => $this->push(
                'data: '.json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            );

            $this->push(': ping');

            try {
                $scan = $service->scan($domain, $selectors, $send);
            } catch (Throwable $e) {
                Log::error('Mail check stream failed', ['domain' => $domain, 'exception' => $e]);
                $send(['type' => 'error', 'message' => __('mailcheck.scan_failed')]);

                return;
            }

            try {
                $row = $history->record($scan, $lang, $user, $visitor);
                $send(['type' => 'saved', 'scope' => $visitor === null ? 'team' : 'visitor', 'scan_id' => $row->id,
                    'checklist_done' => $row->checklist_done, 'history' => $history->summaries($domain, $lang, $visitor)]);
            } catch (Throwable $e) {
                Log::error('Mail scan could not be saved', ['domain' => $domain, 'exception' => $e]);
            }
        }, 200, $this->sseHeaders());
    }

    /** PATCH {done: [id, …]}: the ticked checklist items of a stored scan; each id must be in its checklist. */
    public function checklist(Request $request, MailScan $mailScan): HttpResponse
    {
        self::authorise($request, $mailScan);
        $done = $request->validate([
            'done' => ['present', 'array', 'max:100'],
            'done.*' => ['string', Rule::in(array_column($mailScan->result['checklist'] ?? [], 'id'))],
        ])['done'];

        $mailScan->update(['checklist_done' => array_values(array_unique($done))]);

        return response()->noContent();
    }

    public function destroy(Request $request, MailScan $mailScan): HttpResponse
    {
        self::authorise($request, $mailScan);
        $mailScan->delete();

        return response()->noContent();
    }

    /** A team scan for a logged-in user, the guest's own scan otherwise; 404 so a scan's existence is not revealed. */
    private static function authorise(Request $request, MailScan $scan): void
    {
        $visitor = $request->user() ? null : self::visitor($request);
        // A guest without a cookie has no scope: their null must not match the team's null.
        abort_unless(($request->user() !== null || $visitor !== null) && $scan->visitor_hash === $visitor, 404);
    }

    /** The guest's visitor hash, from the mail_visitor cookie (encrypted, so it cannot be forged). */
    private static function visitor(Request $request): ?string
    {
        $token = $request->cookie(self::VISITOR_COOKIE);

        return is_string($token) && $token !== '' ? hash('sha256', $token) : null;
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
