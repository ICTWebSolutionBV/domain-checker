# Changelog

All notable changes to Domain Checker are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Versioning policy

- **Major (`X.0.0`)** — Breaking changes to routes, database schema, or configuration that require manual intervention.
- **Minor (`1.X.0`)** — New user-facing features, backwards-compatible.
- **Patch (`1.0.X`)** — Bug fixes, performance improvements, copy/UI tweaks.

Every push that ships production-visible changes should bump the appropriate segment and add a dated entry below.

---

## [Unreleased]

Everything below is on `main` and deployed, but not yet released under a
version number. Two of these are security fixes and two are major dependency
bumps, so the omission mattered.

### Security
- **Public-network guard on every outbound probe.** `App\Services\PublicNetworkGuard` resolves and validates each target host before `Http3CheckService`, `RedirectCheckService`, `WhoisService` and `RdapService` connect, rejecting loopback, link-local and RFC1918 destinations.
- **TLS peer verification re-enabled** in both clients that had it off: the Realtime Register socket no longer retries with `verify_peer => false`, and `RedirectCheckService` sets `CURLOPT_SSL_VERIFYPEER => true` / `CURLOPT_SSL_VERIFYHOST => 2`. Verification had been disabled since 1.1.0 and 1.7.0 respectively.
- **Reserved ranges that PHP's IP filter calls public are now rejected.** `FILTER_FLAG_NO_PRIV_RANGE|NO_RES_RANGE` passes shared address space, multicast, protocol assignments, benchmarking and documentation ranges, and curl really did connect to them. `PublicNetworkGuard` now carries an explicit CIDR blocklist for both families, with prefix matching on packed addresses. `100.64.0.0/10` is the one with operational teeth: carrier-grade NAT and Tailscale live there, so a visitor could have pointed the redirect, DNS or HTTP/3 tools at hosts on our own tailnet.
- **Admin and two-factor authorization hardened**, with regression tests in `tests/Feature/AdminUserSecurityTest.php` and `tests/Feature/TwoFactorSettingsTest.php`.
- **`league/commonmark` 2.9.0 → 2.10.0**, patching four advisories.
- **`nanoid` → 3.3.18**, patching the infinite-loop advisory.
- **Dependency advisories cleared again (2026-12-28):** 69 Composer advisories in 15 packages (`laravel/framework` 13.44.1 → 13.49.0, `laravel/fortify`, the Symfony 8.2.2 releases, `guzzlehttp/guzzle` 8.9.1, `nesbot/carbon`, `league/commonmark` and the WebAuthn libraries) and the npm advisory for `minimatch`.

- **Password-reset links can no longer be pointed at another host.** `trustProxies(at: '*')` trusted `X-Forwarded-Host`, so a forged header produced a genuine reset mail carrying a valid token on a host the sender chose. The host is no longer taken from the request: `X-Forwarded-Host` is untrusted, `trustHosts()` is pinned to `APP_URL`, and every URL is generated from `APP_URL`.
- **Registrar credentials are admin-only.** `PUT /settings/api` sat in the plain `auth` group, so any account could rewrite the global Realtime Register host and API key — and exfiltrate the key by pointing the host at its own server.
- **Login can no longer be brute-forced by rotating `X-Forwarded-For`.** A per-account limit (20/min) now sits next to the per-email+IP one (5/min), and two-factor verification is limited per pending-login session. Both named limiters had lived in a `FortifyServiceProvider` that was never registered, so neither had ever existed.
- **The two-factor grant is scoped to the user**, instead of a session-wide flag a second account in the same browser could inherit, and Fortify's nine parallel two-factor routes — writing the same columns with different semantics — are disabled.
- **Role lockouts closed:** a super admin cannot change their own role, and the last super admin cannot be demoted.
- **No account enumeration** on `/forgot-password`: it answers the same way whether or not the address exists.
- **Users can remove their own passkeys again.** `laravel/passkeys`, pulled in by Fortify, binds the `{passkey}` route parameter to its own model, so `DELETE /passkeys/{passkey}` answered 403 even to the owner and a lost authenticator could not be revoked. The parameter is renamed; the URL is unchanged.
- **The trusted host pattern is anchored.** `trustHosts()` was given the bare `APP_URL` host as a regular expression, so a Host header such as `<host>.evil.com` was accepted too. It now uses the framework's anchored pattern for that host and its subdomains.
- **Dependency advisories cleared:** 24 Composer advisories in 7 packages (`laravel/framework` 13.39.0 → 13.44.1, `symfony/http-foundation`, `http-kernel`, `mailer`, `routing` and `serializer` 8.1.10 → 8.2.0, `web-auth/webauthn-lib` 5.3.9 → 5.3.17) and 3 moderate npm ones (`minimatch` via `eslint`, build tooling only). Everything else moved to its latest release within the existing constraints.
- **Security headers and a nonce-based Content-Security-Policy**, with neither `'unsafe-inline'` nor `'unsafe-eval'`. Asset origins are derived from `ASSET_URL`/`APP_URL`, because Vite emits absolute asset URLs and a flat `'self'` renders a blank page behind a CDN or proxy hostname.
- **The webfont is self-hosted**, so no page load depends on or reports to `fonts.bunny.net`.
### Added
- **Partner API for our own sites.** `POST /api/v1/check` streams exactly the lines of the public `/check` stream for a name and either up to 100 extensions or `scope: all` (the full IANA list, as the public "All extensions" mode sends it). `POST /api/v1/bulk-check` streams the public bulk lines for up to 50 full domains, with an extra `invalid` status for an entry that is no domain or has an extension outside the IANA list. `GET /api/v1/tlds` returns the popular and the full IANA list. Clients authenticate with a bearer token, of which only the SHA-256 hash is configured (`PARTNER_API_CLIENTS`, generated by `php artisan partner-api:token <name>`, which prints the token once). The routes are stateless, send no CORS headers and answer every error as JSON (401, 422, 429 with `Retry-After`). Each endpoint is limited per token and per visitor IP reported in `X-Client-IP` (IPv6 per /64, IPv4-mapped addresses as IPv4), a header that is only read after the token is accepted: 300/min and 20/min for a list check, 60/hour and 3 per 10 minutes for `scope: all`, 60/min and 5/min for bulk. Failed authentication is capped at 30/min per caller IP. Rejections, reached limits and a missing or invalid `X-Client-IP` are logged without the token or any IP address. Needs `PARTNER_API_CLIENTS` set on the server; see the README.
- **The typed extension is always checked and answered first**, shown as a headline result card above the grid even when that TLD is not in the selected list.
- **Internationalised domain names are accepted.** Both check endpoints run input through `DomainName::toAscii()`, a no-op for ASCII and punycode otherwise, so `münchen` reaches the registry as `xn--mnchen-3ya`. The registries that sell these names (.de, .fr and .nl among them) were previously answered with a generic validation error. `ext-intl` is now declared in `composer.json`, since the code has always assumed it.
- **First tests for the check stream**, covering the invariant the front end depends on: however a check ends, it ends with a `done` event.

- **Recovery codes work at the two-factor challenge.** Settings issued eight and nothing accepted one. They are matched case-insensitively and spent on use, and the challenge form has a recovery-code mode, since the six-digit field could not hold one.
- **A running check can be stopped.**
- **Pagination** on the admin user and invite lists, and `php artisan invites:prune`, which removes invites that were accepted or whose address already has an account — work the admin index used to do as a side effect of a GET.
### Fixed
- **Bulk rows no longer spin forever.** A pasted line carrying an invisible character (a zero-width space from a document) or a unicode name was normalised on the server, which then answered under the normalised name, so the row the client had drawn for the line as sent never got a result. Every reply is now keyed on the line the client sent, and when the stream ends any row still without an answer becomes "unknown" instead of spinning.
- **WHOIS availability parsing for European ccTLDs.** Three defects on the fallback path, all reproduced against live registries: the "looks registered" heuristic ran first and matched the bare `domain:` line every registry echoes back, so .be, .de, .eu and .it reported genuinely free domains as taken; the not-found patterns were negation-blind, so "not available for registration" matched "available for registration"; and the WHOIS-server lookup let `\s+` cross a newline, so a TLD with an empty `whois:` field in its IANA record (.uk since Nominet moved to RDAP) was queried at the hostname `status:`. The IANA TLD → WHOIS server map is now cached for 24 h as well — it used to be re-queried per TLD per check, which IANA throttles; a repeat .be check drops from ~2.5 s to 0.05 s.
- **`CURLOPT_RESOLVE` pinning for hosts with AAAA records.** One entry per resolved IP was sent, but libcurl keeps only the last entry per host:port, so every check was pinned to whatever address came last — an unbracketed, therefore malformed, IPv6 entry for any dual-stack host. The redirect checker failed outright and the HTTP/3 checker reported false negatives for essentially every modern host. All vetted addresses now go in a single comma-separated entry with IPv6 bracketed.
- **The check stream always terminates.** A 300-character TLD travelled into the cache key and was rejected by a `varchar(255)` column, and the resulting `QueryException` surfaced inside the SSE body after the headers were sent: one result, no terminal event, a spinner that never stopped. TLD labels over 63 characters are dropped, the `tlds` parameter is capped at 20 KB, the list is deduped before the 1,500 cap so a repeated TLD cannot inflate `total`, and the stream body is wrapped so a `done` event is emitted whatever happens, after logging the exception and sending an `error` event.
- **Bulk domains split on a known TLD.** `explode('.', $line, 2)` read `blog.google.com` as the name `blog` under the TLD `google.com` — a TLD no registry knows, which came back available. `TldRepository::splitDomain()` now matches the longest known suffix from the IANA list, falling back to the last label when that list is unreachable.
- **`ob_flush()` is guarded in all SSE controllers.** The CLI SAPI hard-codes `output_buffering=0`, so a bare `ob_flush()` raised a warning that Laravel turned into an `ErrorException`, killing the stream after the first result under `php artisan serve`.
- **An `unknown` verdict is no longer cached as if it were an answer.** It means a registry refused us, timed out or replied in a shape we could not read; cached for the full 15 minutes, a momentary blip lasted the rest of the client call. It now gets `domain-checker.cache.unknown_ttl` (60 s), which still damps hammering.
- **Order and transfer forms reflow on small screens.**

- **A pasted subdomain is checked as its registrable domain.** No registry holds a record of `blog.google.com`, so RDAP's 404 reported it available; it is now checked as `google.com`, with the reply keyed on the line as typed plus `checked_domain`.
- **A registry's terms-of-use notice is no longer read as a registration.** `whois.nic.es` answers unauthorised queries with ~2 KB of conditions, which tripped the registered patterns and reported a free `.es` domain as taken. A verdict now requires the response to mention the queried domain.
- **Whole TLD families no longer turn into `unknown` under load.** One Identity Digital RDAP endpoint answers for hundreds of TLDs and returns 429 to a burst; RDAP concurrency is now capped per host (`domain-checker.concurrency.rdap_per_host`).
- **Accessibility:** result rows are real checkboxes and keyboard-selectable, streaming results and errors are announced, every form control is labelled, the modal and drawer are proper dialogs, the measured AA contrast failures are fixed, every control has a visible focus ring, dark mode no longer flashes white, the tool navigation marks the current page, and filter controls meet the 24px target minimum.
- **Abandoned checks are aborted** instead of holding a server worker, and a stream that dies without finishing is reported instead of leaving rows spinning.
- **"All extensions" no longer freezes the browser** on 1,287 rows.
- **My IP reports a refused clipboard write** instead of a button that does nothing.
### Changed
- **The map on the IP pages comes from Map Chief** instead of CARTO, which prints a warning across every map without a key. Zooming takes Ctrl or Cmd with the wheel, or two fingers on a phone, so the page keeps scrolling past the map. `VITE_MAPCHIEF_API_KEY` replaces `VITE_CARTO_BASEMAP_KEY` and is read during the build; without it there is no map.
- **Shared SSE plumbing.** Both check endpoints repeated the same stream mechanics and only one had learned what the HTTP/3 endpoint already knew. They now share a `StreamsServerSentEvents` trait that opens the pipe with a ping, guarantees a terminal `done`, logs failures and sends an `error` event first. It also sets `ignore_user_abort(false)`, so an abandoned check stops burning a worker instead of running to completion for nobody.
- **Dependency refresh** — `guzzlehttp/guzzle` 7.15.2 → **8.1.0** (major), `@simplewebauthn/browser` 13.x → **14.0.0** (major, the passkey library), `laravel/framework` → 13.30.1, `inertiajs/inertia-laravel` → 3.3.1, `phpunit/phpunit` → 13.3.2, `vite` → 8.2.2, `vue` → 3.5.42. Note that 1.10.2 below records Guzzle as staying on the 7.x line; that is no longer true.
- **Engineering infrastructure**, with no effect on the running app: GitHub Actions CI (PHPUnit on PHP 8.4 and 8.5, Pint, the frontend build, weekly `composer audit` and `npm audit`), a tracked `deploy.sh` replacing the README's inline block, a repo-wide Pint pass, an `.env.example` that matches this application, and the `LICENSE` file the README has always linked to.
- **Lookups run concurrently.** RDAP and WHOIS legs run in parallel with a bounded, per-host concurrency and batched cache access: 46 popular TLDs from about 14 s to about 2.5 s cold, and the full IANA list — which never finished — in about a minute.
- **Invite and password-reset mail are queued.** Production needs a queue worker on connection `database`, queue `default`; see the README.
- **Smaller front end:** pages are code-split, the home page drops from 135 KB to 91 KB gzip, `axios` and `@vueuse/core` are gone, and `lucide-vue-next` is replaced by `@lucide/vue`.
- **More engineering infrastructure:** Larastan at level 5 with a documented baseline, ESLint and Prettier in CI, `CONTRIBUTING.md`, a pull-request template and Renovate configuration.

---

## [1.11.1] — 2026-08-18

Follow-up polish on the 1.11.0 light-theme pass.

### Changed
- **"How does this work?" is now a proper help affordance** instead of a quiet secondary button, so users who are stuck can actually find it. Indigo-tinted pill with an indigo border and semibold label, a pulsing amber dot while the instructions are collapsed (same badge language as the nav Transfer link), and a deeper tinted state while they are open. Applied identically on `/transfer` and in the registration modal via the shared `.ui-btn-help` / `.ui-btn-help-on` / `.ui-attention-dot` classes. The toggle also exposes `aria-expanded` now, and shortens to "Help" in the modal on narrow screens.
- **Registration modal is wider on desktop** — `max-w-lg` → `max-w-2xl` (512 → 672 px) with roomier `sm:px-8` gutters, so it fills more of a desktop screen and stops feeling cramped. Phone and email now sit side by side at `sm` and up (matching first/last name), which uses the extra width instead of stretching lone fields and cuts the amount of scrolling. Mobile is unchanged: the panel is still width-capped by the viewport and those fields still stack.

---

## [1.11.0] — 2026-08-18

Light-mode design-system pass. Dark mode intentionally unchanged.

### Changed
- **Light theme reworked into a proper surface hierarchy.** The application background is now a soft cool neutral (`--color-canvas`) instead of pure white, so white cards, panels and modals visibly sit *on* the page rather than dissolving into it. Dark mode keeps its current values — the default Tailwind gray ramp is restored on `:root.dark`, and every new token has a dark counterpart.
- **Semantic design tokens** added in `resources/css/app.css`: `canvas`, `surface`, `surface-muted`, `field`, `hairline`, `field-line`, plus `shadow-card` / `shadow-card-hover` / `shadow-overlay`. They resolve per theme, so `bg-surface`, `border-hairline` etc. work in both.
- **Shared component classes** replace the repeated utility strings across every page: `.ui-card`, `.ui-card-header`, `.ui-panel-muted`, `.ui-surface-light`, `.ui-label`, `.ui-help`, `.ui-section-title`, `.ui-input`, `.ui-field-shell`, `.ui-chip`, `.ui-accent-panel` / `.ui-accent-title` / `.ui-accent-help` / `.ui-input-accent`, `.ui-btn` (+ `primary`, `secondary`, `ghost`, `accent`, `danger`, `sm`) and `.ui-icon-btn` / `.ui-icon-btn-danger`.
- **Form controls** are now white in light mode with a clear `slate-300`-level resting border, a hover border step and an indigo focus border + ring, instead of gray fills with near-invisible borders. Placeholders stay lighter; disabled states are explicit.
- **Light-mode typography contrast** raised app-wide by retuning the light half of the neutral ramp (cooler, darker at 400–700). Labels, helper text, section headings and the footer all clear WCAG AA at their sizes.
- **`/transfer`**: wider intentional content column (`max-w-5xl`), card headers separated from card bodies, section headings with subtle rules, refined domain chip field, first-class "Existing account" panel, consistent field spacing and single-column stacking for address fields on mobile.
- **Registration modal** (domain checker): same tokens as the full page — stronger section headings, matching input treatment, distinct sticky footer band, unchanged behaviour.
- **Domain results** now sit on a light-mode card; the single/bulk mode toggle became a segmented control in light mode. Both are transparent in dark mode, exactly as before.

No behavioural changes: validation, clipboard, API calls, routing, auth and domain grouping are untouched.

---

## [1.10.2] — 2026-08-04

No user-facing behaviour changes. Maintenance release covering two fresh Guzzle
advisories and a routine dependency refresh.

### Security
- **Guzzle updated 7.15.1 → 7.15.2**, patching two advisories published 2026-08-03 against the HTTP client behind every outbound request (`RdapService`, `BulkDnsService`, `IpLookupService`, `TldRepository`):
  - `GHSA-v5mv-p594-2x33` / `CVE-2026-69246` (high) — a noncanonical host (trailing dot, mixed case, encoded forms) could bypass host-based checks. Reachable in principle via the redirects these services follow at Laravel's defaults, since a redirect target's host is what such checks compare.
  - `GHSA-f7vp-7xgx-4w4r` / `CVE-2026-69245` (medium) — a noncanonical cookie domain retained subdomain scope. Low practical exposure here: no cookie jar is enabled on any of the four services, so cookies are neither persisted nor replayed across hosts.
  - Both advisories also cover Guzzle 8.0.0; the tree stays on the 7.x line (`laravel/framework` requires `^7.8.2`), so 7.15.2 is the patched release rather than 8.0.1.
- `composer audit` and `npm audit` both report no advisories.

### Changed
- **Composer refresh** — `laravel/framework` 13.22.0 → 13.23.0, `inertiajs/inertia-laravel` 3.1.1 → 3.2.1, `league/commonmark` 2.8.3 → 2.9.0, symfony components 8.1.x → 8.1.2/8.1.3, `symfony/polyfill-*` 1.38.x → 1.41.0. Dev-only: `laravel/pint` 1.29.3 → 1.30.3, `phpunit/phpunit` 13.2.5 → 13.2.6, `phpunit/php-code-coverage` 14.2.3 → 14.2.4, `sebastian/cli-parser` 5.0.0 → 5.0.1, `sebastian/recursion-context` 8.0.0 → 8.0.1.
- **npm refresh** — `vite` 8.1.5 → 8.2.0 (rolldown 1.1.5 → 1.2.2, lightningcss 1.33.0), `axios` 1.18.1 → 1.19.0, `@vueuse/core` 14.3.0 → 14.4.0, `postcss` 8.5.23 → 8.5.25.
- Major bumps available but not taken, since nothing in the tree requires them: `guzzlehttp/guzzle` 8.0.1 and its `promises`/`psr7`/`uri-template` 2.x–3.x siblings, `brick/math` 0.19.0, `hamcrest/hamcrest-php` 3.0.0.

### Verified
- `php artisan test` — 2 passed, and `npm run build` completes clean on Vite 8.2.0.

---

## [1.10.1] — 2026-07-25

No user-facing behaviour changes. Maintenance release covering dependency
security fixes and test-tooling upgrades.

### Security
- **Guzzle updated 7.12.1 → 7.15.1**, picking up four upstream advisory fixes in the HTTP client that backs every outbound request (RDAP registries, ip-api.com, IANA). Redirect following is left at Laravel's default throughout `RdapService`, `BulkDnsService`, `IpLookupService` and `TldRepository`, which is the surface two of these cover:
  - `GHSA-94pj-82f3-465w` — prevent first-class and proxy URL credentials from reaching origins (7.14.2).
  - `GHSA-wm3w-8rrp-j577` — preserve host-only cookie scope and require explicit persistence markers (7.15.1).
  - `GHSA-f283-ghqc-fg79` — bound response cookie admission and generated `Cookie` headers (7.15.1).
  - `GHSA-h95v-h523-3mw8` — exclude URI fragments from `Referer` headers generated for redirects (7.15.1).
- `composer audit` and `npm audit` both report no advisories.

### Changed
- **Composer `php` constraint raised `^8.3` → `^8.4`.** This corrects a stale manifest rather than dropping support: the README has documented PHP 8.4+ as a requirement for some time, and `laravel/framework` v13.22.0 pulls symfony 8.x (`php >=8.4.1`), so the committed lock could not install on 8.3 regardless. Deployment requirements are unchanged.
- **PHPUnit 12 → 13** (`^12.5.12` → `^13.2`). Dev-only; `phpunit.xml` needed no migration and runs clean with `--display-deprecations --display-warnings`.
- **Dependency refresh** — `laravel/framework` 13.20.0 → 13.22.0, `laravel/fortify` 1.37.2 → 1.37.3, `laravel/serializable-closure` 2.0.13 → 2.0.15, `concurrently` 10.0.3 → 10.0.4, `postcss` 8.5.23, `es-toolkit` 1.50.0.

### Removed
- **`brick/math: ^0.17` pin.** Added in 8c60e59 to avoid a conflict between `laravel/framework`'s `^0.17` cap and `ramsey/uuid`'s inclusive `<=0.18` bound. Framework v13.22.0 now accepts `^0.18`, as do `cbor-php`, `pki-framework` and `cose-lib`, so the pin had become the only constraint holding the package back (now 0.18.0).
- **`shell-quote` npm override.** `GHSA-395f-4hp3-45gv` covers `<=1.8.4` and `concurrently` 10.0.4 pins an already-patched 1.9.0, so the override fixed nothing while hoisting a floating `^1.10.0` over concurrently's tested pin.

---

## [1.10.0] — 2026-06-07

### Added
- **Bulk DNS Lookup tool** — new `/dns` page (linked from the main navigation) that resolves MX, NS, TXT, A, AAAA, or CNAME records for up to 100 domains at once.
- **IP geolocation columns** — Country (with emoji flag), Region, City, ISP, and ASN are fetched alongside each domain's DNS records using ip-api.com's batch endpoint. Geo results are cached server-side for 1 hour; DNS records for 5 minutes.
- **4 concurrent geo workers** — IPs are split into up to 4 chunks and dispatched to ip-api.com in parallel via `Http::pool()`, keeping batch lookups fast regardless of list size.
- **Show / Hide geo toggle** — Eye button in the results toolbar collapses all five geo columns for a clean DNS-only view.
- **IP links** — resolved IPs in the IP column and in A/AAAA record cells link directly to the IP Lookup page (`/ip?q=<ip>`), opening in a new tab.
- **Instant record-type refresh** — switching the record-type selector (MX → NS → TXT, etc.) while results are on screen immediately re-runs the lookup without clearing the domain list or geo data.
- **Copy as TSV** — toolbar button copies the full results table (including geo columns, respecting the current show/hide state) as tab-separated values ready to paste into Excel or a spreadsheet.
- **Rate limiter `dns-bulk`** — 30 requests/minute for authenticated users, 5 requests/minute for guests.

---

## [1.9.2] — 2026-06-05

### Changed
- **Registration modal — UI overhaul for readability.** Inputs now use a white background with clearly visible `gray-300` borders (previously `gray-50/gray-200` — near-invisible on the white modal). Labels bumped to `text-sm font-medium text-gray-700`. Form fields reorganised into three named sections — Contact details, Address, and Business — with uppercase tracking-wide sub-headers as visual anchors. Vertical spacing increased throughout.
- **Registration details marked as required.** Subtitle, section header, hint text, and help instructions all updated to remove "optional" language.
- **"Copy to clipboard" button renamed to "Fill in details and request"** in the floating selection bar (Home) and the copy button (Transfer page).
- **Help / how-to instructions added.** A ghost outlined "How does this work?" button in the modal header and on the Transfer page hero expands a collapsible numbered step list explaining the full ordering flow.

---

## [1.9.1] — 2026-06-04

### Added
- **Mobile side drawer.** Navigation links collapse into a slide-in drawer on small screens, replacing the previous approach and giving a cleaner mobile experience.

### Fixed
- **Visitor IP detection.** Correctly resolves the real client IP behind proxies/load balancers.
- **My IP page now shows both IPv4 and IPv6** addresses when both are available.

---

## [1.9.0] — 2026-06-04

### Added
- **My IP page.** New `/my-ip` route shows the visitor's current IP address, geolocation data, and browser/device information. Linked from the main navigation.

---

## [1.8.0] — 2026-06-03

### Added
- **Bulk Check mode.** Toggle on the home page switches to a textarea where users can paste a list of complete domains (e.g. `example.com`, `example.nl`) and check all of them in one go via a dedicated SSE endpoint. Results stream in alongside the existing single-domain results.

---

## [1.7.0] — 2026-06-02

### Added
- **Redirect Checker tool.** New `/redirect` page traces the full redirect chain of any URL — shows each hop with its status code, `Location` header, and timing. Powered by a dedicated `RedirectCheckService`, hard-capped at 20 hops and a 15 s timeout (`private const`, not configurable), with selectable user agents. Linked from the main navigation.

---

## [1.6.5] — 2026-05-26

### Security
- Patched three Symfony advisories flagged by `composer audit`:
  - **`symfony/http-foundation`** v8.0.8 → v8.1.0 — [CVE-2026-48736](https://symfony.com/cve-2026-48736): `IpUtils::PRIVATE_SUBNETS` omits IPv6 transition forms (6to4, NAT64, Teredo, IPv4-compatible), enabling SSRF bypass in `NoPrivateNetworkHttpClient`.
  - **`symfony/routing`** v8.0.12 → v8.1.0 — [CVE-2026-48784](https://symfony.com/cve-2026-48784): `UrlGenerator` dot-segment encoding skips every other chained `../` or `./`, so a generated URL can collapse off-route under RFC 3986 normalization.
  - **`symfony/polyfill-intl-idn`** v1.37 → v1.38.1 — [CVE-2026-46644](https://symfony.com/cve-2026-46644): accepts `xn--` labels whose Punycode payload decodes to ASCII-only, causing insecure equivalence.
- `composer audit` now reports zero advisories. Build and test suite verified green.

---

## [1.6.4] — 2026-05-21

### Changed
- **Dependency maintenance.** Updated all Composer and npm packages to their latest versions within the existing `composer.json` / `package.json` constraints — no version constraints were widened, so this is a non-breaking refresh. Notable bumps: `laravel/framework` 13.5 → 13.11, `laravel/fortify` 1.36 → 1.37, `spatie/laravel-passkeys` 1.7.0 → 1.7.3, `inertiajs/inertia-laravel` 3.0 → 3.1, `@inertiajs/vue3` 3.0 → 3.2, `tailwindcss` 4.2 → 4.3, `vite` 8.0.9 → 8.0.13, `vue` 3.5.32 → 3.5.34. Build and test suite verified green. `composer audit` reports no known vulnerabilities.

---

## [1.6.3] — 2026-05-01

### Changed
- **"Transfer" nav link is now a highlighted call-to-action** — emerald/teal gradient pill with a soft glow shadow, white bold text, and a small pulsing amber dot in the corner. Sits next to the muted plain nav links (Domain check, HTTP/3, IP Lookup) so it visibly pops for visitors who land on the site.

---

## [1.6.2] — 2026-05-01

### Changed
- Tiny spacing tweak in the Transfer page group header — added breathing room between the "N domains" count and the trash/chevron buttons so they don't crowd each other.

---

## [1.6.1] — 2026-05-01

### Changed
- **Transfer page wording — "block" → "group" everywhere it's user-visible.** The page now talks about "groups of domains" with one set of owner details per group, which reads more naturally than the internal "registrant block" name.
- **The group-name field now visibly looks like a renameable input.** It has a dashed border, a small pencil icon next to it, an inviting placeholder ("Name this group (e.g. \"My company domains\")"), and brightens on hover/focus — so it's obvious the requester can give each group a meaningful name instead of leaving the auto "Group 1" label.
- **"Add another registrant block"** button renamed to **"Add domains for another owner"** — clearer about *why* you'd add a second group.
- New groups now start with a blank label (the placeholder shows the example name) rather than an auto-generated "Block N", which both makes the input look more clearly editable and avoids stale labels when groups are added/removed.

---

## [1.6.0] — 2026-05-01

### Added
- **Transfer domains** page at `/transfer`, plus a "Transfer" entry in the top navigation. Public, no login required.
- **Repeater of registrant blocks.** Each block is a collapsible card with its own list of domains and one shared registrant detail set (existing-account reference, or new registrant fields: company, name, address, phone, email, KVK, VAT ID, optional EPP/auth code, optional notes). The single registrant block applies to every domain inside that block. Add as many blocks as needed via "Add another registrant block" — useful when different domains in the same request need different owners.
- **Domain chip input** with paste-many, Enter/comma/space to commit, backspace to remove the last chip, and per-domain validation against a hostname regex.
- **Copy-to-clipboard output** mirroring the existing domain-search pattern: one button assembles a single, neatly formatted plain-text summary (requester header + every block) ready to paste into an email or chat. No data leaves the browser — there is no submission endpoint.
- **Live preview** toggle so the user can see exactly what will be copied before pressing the button.

---

## [1.5.5] — 2026-04-24

### Fixed
- **"Check aborted: Undefined array key `appconnect_time`"** on the HTTP/3 page. `curl_getinfo()` doesn't always populate `appconnect_time` (older curl builds, or failed TLS handshakes leave the timer unset), and the `?:` fallback we were using doesn't suppress the warning like `??` does. Under Laravel's strict error handler that became a fatal, which is why the stream was silently dying right after `altsvc` before v1.5.4 added the try/catch that surfaced it.
- All curl timing reads now coerce to float with `??` first, so missing timers fall back cleanly to 0.

---

## [1.5.4] — 2026-04-24

### Fixed
- **HTTP/3 check stream cutting off after `altsvc` event on production.** The CDN in front of the app (flowguard) was idle-closing the SSE connection while the backend waited on the baseline HTTP/2 probe and the 8-second QUIC probe, so the `server_info`, `http3`, and `done` events never reached the browser and the new detail cards stayed blank.
- Stream now flushes nested output buffers up-front, writes an initial `: ping` comment to open the pipe, emits `: hb` heartbeat comments between slow probes, and wraps the whole pipeline in a try/catch that logs exceptions and emits a `done` error event instead of dying silently.
- JSON encoding of SSE payloads now uses `JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR` so a single bad byte in a response header can't produce empty frames.

---

## [1.5.3] — 2026-04-24

### Added
- **`NoHtmlCache` middleware** applied to every web response. Marks the Inertia HTML shell and Inertia JSON partial responses as `Cache-Control: no-cache, no-store, must-revalidate, private`, so browsers and any CDN in front of the app never hold a stale copy that still references the previous build's asset hashes. Hashed JS/CSS under `/build/*` are served directly by the web server and keep their long-term immutable caching behavior.

### Fixes
- "Deployed a new version but users still see the old UI" — hard-refresh workaround no longer needed.

---

## [1.5.2] — 2026-04-24

### Added
- **Shareable check URLs.** Running an HTTP/3 check now updates the browser URL to `/http3?host=<hostname>`, and running an IP lookup updates it to `/ip?q=<input>`. Copy the URL to share or bookmark the exact result — the Inertia controllers already auto-populate the input and auto-run the check when the query param is present.

---

## [1.5.1] — 2026-04-24

### Added
- **QUIC session strip** at the top of the HTTP/3 server info panel showing **Connection ID**, **Packet RX**, and **Handshake Done** — matching the layout of tools like http3checker.com. Populated when curl is QUIC-capable; the panel stays hidden when we can't negotiate HTTP/3.
- Primary stats redesigned as three large cards: **HTTP Version**, **Status Code**, **Response Time**.
- Response headers now render as a proper **Header / Value** table.

### Changed
- `Http3CheckService` now captures curl's verbose output over a memory stream and parses the Connection ID, ALPN, and TLS cipher from it.
- `checkHttp3` now emits `quic.handshake_done_ms` and `quic.packet_rx_ms` timings alongside the regular response metrics.

---

## [1.5.0] — 2026-04-24

### Added
- **HTTP/3 server information panel** on the `/http3` page: HTTP version used, status code, server IP/port, DNS / connect / TLS / TTFB / total response timings, and the full list of response headers returned by the origin.
- Server info is emitted as a new `server_info` SSE event during the check. When curl has QUIC support, the panel prefers data observed over HTTP/3; otherwise it falls back to the HTTP/2 or HTTP/1.1 probe.

### Notes
- For richer HTTP/3-specific metadata (connection ID, per-packet stats, etc.) the host server needs a curl build linked against `ngtcp2 + nghttp3` or `quiche`. Without it, the panel still reports the server's actual HTTP version and headers, but the numbers come from the HTTP/2/1.1 probe.

---

## [1.4.1] — 2026-04-24

### Changed
- **IP Lookup history is now private.** Recent lookups are kept in the browser's `localStorage` (per-device, per-browser) and expire automatically after 7 days. Nothing is stored on the server.
- Added a "Clear" button on the IP Lookup page to wipe local history on demand.

### Removed
- Server-side `ip_lookups` table (dropped) and the associated global "Recent lookups" list on `/ip`.

### Migration required
```bash
php artisan migrate
```
Drops the `ip_lookups` table added in 1.4.0.

---

## [1.4.0] — 2026-04-24

### Added
- **IP Lookup** — new `/ip` page that geolocates any public IPv4/IPv6 address or hostname using [ip-api.com](https://ip-api.com). Shows country, region, city, postal code, coordinates, timezone, currency, ISP, organization, ASN, AS name, and reverse DNS.
- **Signals** — flags the IP as mobile, proxy/VPN/Tor, or hosting/datacenter.
- **Embedded map** — OpenStreetMap preview for the IP's coordinates.
- **Lookup history** — the five most recent distinct IPs looked up globally are shown below the search, clickable to re-run the lookup. _(Removed in 1.4.1: history moved to browser-local storage.)_
- **IP Lookup nav link** — "IP Lookup" entry in the top navigation bar, visible to all visitors.
- **Rate limiter `ip-lookup`** — 45 requests/minute for authenticated users, 60 requests/hour for guests.

### Migration required
```bash
php artisan migrate
```
Adds the `ip_lookups` table used to record lookup history.

---

## [1.3.0] — 2026-04-24

### Added
- **HTTP/3 checker** — new `/http3` page that verifies whether a host supports HTTP/3 via DNS, IPv6, HTTPS, TLS 1.3, HTTP/2, Alt-Svc advertisement, and a direct QUIC connection attempt. Results stream in real time via SSE.
- **HTTP/3 nav link** — "HTTP/3" entry added to the top navigation bar, visible to all visitors (public tool).
- **Rate limiter `http3-check`** — 30 requests/minute for authenticated users, 60 requests/hour for guests.

### Changed
- Domain search placeholder updated from `yourname` to `YourDomainName`.

---

## [1.2.0] — 2026-04-21

### Added
- **Multi-user management** — admin panel at `/admin/users` for creating, editing, and deleting user accounts.
- **Three-tier role system** — `user`, `admin`, and `super_admin`. Admins can manage users; only super admins can assign the `super_admin` role or delete other super admins.
- **Email invite flow** — admins can send invitation emails with a configurable expiry (1–720 hours). Invitees follow the link, set their name and password, and are auto-logged in. Expired/used/invalid tokens show a clear error page.
- **Pending invites table** — shows status (Pending / Expired / Used) with Resend and Revoke actions per row; used and fully-onboarded invites are cleaned up automatically.
- **Send password reset** — admins can trigger a password reset email for any user from the users panel.
- **Reset 2FA** — admins can clear a user's TOTP secret and all registered passkeys from the users panel.
- **Password reset flow** — `/forgot-password` → `/reset-password/{token}` with dedicated pages. "Forgot password?" link added to the login page.
- **Users nav link** — a "Users" link appears in the top navigation bar for admin and super admin users.
- **`first_name` / `last_name` fields** — users now store separate first and last name fields in addition to the computed `name` column.

### Changed
- First admin user creation (see Installation) now requires `role`, `first_name`, and `last_name` fields.
- `HandleInertiaRequests` now shares `role`, `is_admin`, and `is_super_admin` as part of the `auth.user` prop.
- Flash messages updated to also display `success` key (used by admin actions) alongside the existing `status` and `error` keys.

### Migration required
```bash
php artisan migrate
```
Adds `first_name`, `last_name`, `role` to the `users` table and creates the `user_invites` table.

---

## [1.1.0] — 2026-04-21

### Added
- **Realtime Register IsProxy integration** — optional socket-based domain availability API. When an API key is configured in Settings → API Integrations, all domain checks are routed through the IsProxy service first, with RDAP/WHOIS as fallback for unsupported TLDs.
- **Pipelined socket protocol** — all IS commands for the entire TLD list are sent over a single persistent TLS connection. The server processes them in parallel and streams responses back as they resolve, so total check time ≈ slowest single TLD regardless of list size (previously ~500 ms × number of batches).
- **`set_time_limit(0)`** in the SSE streaming closure to prevent PHP execution timeout on large TLD lists.
- **`checked` / `total` counters** in SSE events so the frontend can show accurate progress.

### Changed
- `/check` endpoint switched from GET to POST — the TLD list is now sent in the request body to avoid URL length limits when checking 1,200+ extensions.
- Domain check controller updated to call `streamCheck()` directly instead of looping fixed-size batches; results are emitted to the SSE stream as each one resolves.
- `DomainAvailabilityService` refactored: `checkBatch()` is now a thin wrapper around the new `streamCheck(callback)` method; cached results are flushed immediately before live checks begin.
- Rate limiter registration moved from `withRouting()->then:` to `AppServiceProvider::boot()` to ensure it is always registered even when the route cache is active.
- CSRF exemption added for `/check` (public read-only SSE endpoint).
- Clipboard bar hint text improved.

### Fixed
- "Something went wrong" error on domain check caused by rate limiter not being registered when route cache was active.
- "Something went wrong" on All Extensions mode caused by GET URL exceeding server URL length limits with 1,500+ TLD parameters.
- PHP 30-second execution timeout when checking large TLD lists.
- Socket TLS upgrade error (`stream_socket_enable_crypto` called with invalid argument) — fixed by using `stream_context_set_option()` before the crypto call instead of passing context as a fourth argument.

---

## [1.0.0] — 2026-04-20

### Added
- **Public domain availability checker** — check a domain name across 46 popular TLD extensions (`.nl`, `.com`, `.be`, `.de`, `.net`, `.org` and more) in real time via Server-Sent Events. No login required.
- **All extensions mode** — expand to the full IANA TLD list (1,200+ extensions) with a single click; list is fetched and cached daily.
- **RDAP-first lookup** — uses the free IANA RDAP bootstrap registry to query each TLD's authoritative RDAP server. HTTP 404 = available, HTTP 200 = taken.
- **WHOIS fallback** — for TLDs without an RDAP endpoint, a PHP socket connection to the authoritative WHOIS server is used with text-pattern parsing.
- **Result caching** — per-domain results are cached for 15 minutes; RDAP bootstrap and IANA TLD list are cached for 24 hours.
- **SSE streaming** — results stream in one by one as they resolve via `text/event-stream`; RDAP queries run concurrently in batches of 10 using `Http::pool()`.
- **Full-domain results list** — results displayed as a 3-column list showing the full domain name (e.g. `example.nl`) rather than just the extension.
- **Smart input parsing** — accepts plain names (`example`), full domains (`example.nl`), and URLs (`https://www.example.nl`); strips protocol/www/TLD automatically.
- **Auto-check on full domain input** — typing or pasting a full domain (e.g. `example.nl`) triggers the check automatically after 400 ms.
- **Pinned TLD** — when a specific TLD is typed (e.g. `.nl`), that result is pinned to the top of the list with a visual highlight.
- **Auto-select available pinned TLD** — if the explicitly typed TLD comes back available, it is pre-checked immediately.
- **Checkbox selection** — available domains can be individually checked or bulk-selected with "Select all available".
- **Clipboard bar** — a sticky bottom bar slides up when domains are selected, showing the count and a "Copy to clipboard" button that copies all selected full domain names, one per line, ready to paste in email or WhatsApp.
- **Filter toolbar** — filter results by All / Available / Taken; counts shown per status.
- **Progress bar** — live progress indicator while checking is in progress.
- **Dot-grid background** — subtle repeating dot-grid pattern across the page (light: slate dots; dark: translucent white dots), fading out at top and bottom.
- **Light / Dark / Auto theme** — stored in `localStorage`; dark class applied before first paint to prevent flash.
- **Rate limiting** — `/check` endpoint is throttled: 10 requests/min for guests, 60/min for authenticated users.
- **Authentication** — login via WebAuthn passkey (`spatie/laravel-passkeys`) or email + password.
- **TOTP two-factor authentication** — enable/disable 2FA from settings; QR code setup, code confirmation, and 8 recovery codes.
- **Settings page** — manage profile (name, email), password, 2FA, and registered passkeys.
- **Passkey management** — register multiple passkeys by name, view last-used date, delete individual passkeys.
