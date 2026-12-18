# Verkenning (§0): e-mailbeveiligingscheck

Alleen gelezen, geen code gewijzigd. Datum: 2026-12-18.

## 1. Stack en structuur

- **Backend:** PHP ^8.4, Laravel ^13.0, Inertia-laravel ^3.0, Fortify ^1.36. Tests/kwaliteit: PHPUnit, Pint, PHPStan (`phpstan.neon`).
- **Frontend:** Vue ^3.5 (Inertia, Ziggy-`route()`), Vite ^8, Tailwind ^4.2, `@lucide/vue` ^1.45. Eén tool per pagina in `resources/js/Pages/*.vue`.
- **Patroon per check:** route (`routes/web.php`) -> dunne controller -> service in `app/Services/` -> JSON of SSE.
  - Streaming (SSE): `DomainCheckController`, `BulkDomainCheckController` (`verdictStream()` in `Controllers/Concerns`) en `Http3CheckController` (GET, `Accept: text/event-stream`). Service krijgt een `$emit`/`$onResult`-callback (`Http3CheckService`, `WhoisService::streamCheck`, `RdapService::streamCheck`).
  - Gewoon JSON: `IpLookupController`, `RedirectCheckController`, `BulkDnsController` (frontend doet `fetch` + JSON).
  - Frontend-streaming staat in composables (`useDomainCheck`, `useBulkDomainCheck`) en in `Http3.vue` (fetch + ReadableStream, abort bij verlaten pagina).
- **Opslag van resultaten:** geen. Er zijn geen check-tabellen; migrations bevatten alleen users, cache, jobs, passkeys, settings, invites. Modellen: `User`, `UserInvite`, `Setting`. Resultaten leven alleen in de browser en in de cache.
  - Cache: `CACHE_STORE=database`, `QUEUE_CONNECTION=database` (`.env.example`). `VerdictCache` bundelt `Cache::many/putMany` per TTL (een niet-antwoord `unknown` krijgt korte TTL). `BulkDnsService` cachet DNS 300 s (`dns:{type}:{domain}`), geo 3600 s.
  - **Gevolg voor §1 (scanhistorie, voor/na):** er is een nieuwe migration + model nodig (bv. `mail_scans`: domein, user_id nullable, score, oordeel, JSON met bevindingen/records, `created_at`). Eerste domeingebonden tabel in dit project.
- **Rate limiting:** `RateLimiter::for()` in `AppServiceProvider`, aangeroepen met `->middleware('throttle:<naam>')`. Namen: `domain-check` (ingelogd 60/min per user, anoniem 10/min per IP), `http3-check`, `ip-lookup`, `redirect-check` (ingelogd 30-45/min, anoniem 60/uur per IP), `dns-bulk` (30/min resp. 5/min), `partner-api(-bulk)`. Fortify: `login`, `two-factor`. Conventie: ingelogd per user-id, anoniem per IP, strenger voor zwaardere checks. Een `mail-check` limiter volgt dit patroon (anoniem ~ 20/uur, ingelogd ~ 30/min; een scan = ~12 DNS-lookups plus MTA-STS-fetch).
- **Beveiligingsheaders:** `SecurityHeaders`-middleware zet een CSP met nonce; `connect-src 'self'` omdat elke check van onze eigen SSE streamt. Een JSON/SSE-endpoint op dezelfde origin past; externe fetches vanuit de browser niet.
- **Autorisatie:** checks zijn publiek; `auth`-groep voor settings/admin. Historie per gebruiker kan achter `auth`, anonieme scans blijven vluchtig.

## 2. Designsysteem

- **Tokens** (`resources/css/app.css`, `@theme`): `--font-sans` Instrument Sans (self-hosted woff2 400/500/600, OFL), `--color-indigo-500/600/700` als merkaccent, semantische kleuren `--color-canvas`, `surface`, `surface-muted`, `hairline`, `field`, `field-line`, schaduwen `--shadow-card`, `-card-hover`, `-overlay`. Gray-ramp wordt in `:root.dark` herverklaard, dus `bg-surface`/`border-hairline` volgen het thema vanzelf.
- **Dark mode:** `@custom-variant dark (&:is(.dark *))`, klasse `.dark` op `<html>`, beheerd door `composables/useTheme`; inline bootstrap-script vermijdt flits. Gebruik `dark:`-varianten of de semantische tokens.
- **`ui-*` componentklassen** (`@layer components`): `ui-card`, `ui-card-header`, `ui-surface-light`, `ui-panel-muted`, `ui-label`, `ui-label-hint`, `ui-help`, `ui-section-title`, `ui-input`, `ui-field-shell`, `ui-chip`, `ui-accent-panel/-title/-help`, `ui-input-accent`, `ui-btn` (+ `-sm`, `-primary`, `-secondary`, `-ghost`, `-accent`, `-help`, `-danger`), `ui-icon-btn`, `ui-attention-dot`, `.dot-grid` (achtergrond).
- **Vue-componenten** (`resources/js/Components`): `Dialog`, `FormField`, `NavLink`, `Pagination`, `BulkCheckInput`, `IpMap`. Layouts: `AppLayout`, `AuthLayout`.
- **Ontbreekt, nieuw te bouwen in dezelfde stijl:** badge/status-pill (er is alleen `ui-chip`), tabs, tabel, accordeon/bevindingenkaart, scoremeter. Bouw als `ui-badge`, `ui-tabs` enz. in `app.css` en kleine Vue-componenten. Ernstkleuren: rood = kritiek, amber = waarschuwing, blauw/gray = info, groen = ok. Gebruik naast kleur altijd icoon en tekst (toegankelijkheid; "kon niet controleren" apart, grijs-gestippeld).
- **Iconen:** `@lucide/vue` (benoemde imports in `AppLayout.vue`).
- **Fonts:** alleen Instrument Sans (self-hosted woff2, `font-display: swap`). Besluit 18-12-2026: Hemi Head van de website wordt niet gebruikt; grote koppen volgen de huisstijl van `Home.vue` (`font-bold tracking-tight`).
- **Print:** er is geen print-CSS gevonden; voor de export (§1) is `@media print` nieuw.

## 3. DNS-lookups

**Wat er is** (`BulkDnsService::fetchRecords`, `PublicNetworkGuard::resolvePublicIps`, `resolveIp`): uitsluitend PHP `dns_get_record()` (libc/systeemresolver), met `@` om fouten te onderdrukken, en `gethostbyname()`. Geen library, geen DoH. Geen eigen resolver-instelling: wat `/etc/resolv.conf` zegt.

| Eis | Huidige code |
|---|---|
| NXDOMAIN vs NODATA vs SERVFAIL vs timeout | **Nee.** `dns_get_record` geeft `false` of `[]`; alles wordt `[]`. Fouten gaan naar `Log::warning` en worden ook `[]`. |
| CNAME-keten volgen/vastleggen | **Nee.** Bij `DNS_TXT` volgt libc de CNAME stilzwijgend en toont alleen het eindresultaat; een aparte `DNS_CNAME`-query geeft alleen de eerste stap. Geen keten, geen M365-`selector1` herkenning mogelijk. |
| Multi-string TXT samenvoegen | Ja: `$r['txt'] ?? implode('', $r['entries'])`. |
| TTL | Niet doorgegeven (de `ttl` uit `dns_get_record` wordt weggegooid), cache is vaste 300 s. |
| Eigen time-out per lookup | Nee (alleen resolver-default; kan blokkeren). |
| Parallel | Nee, synchroon per aanroep. |

**Conclusie:** bestaande laag is te beperkt voor §2/§6 (geen onderscheid tussen "ontbreekt" en "kon niet controleren" is precies acceptatiecriterium 6) en mag niet hergebruikt worden voor de mailcheck. `BulkDnsService` blijft ongewijzigd.

**Uitgaande HTTP:** `Http`-facade, met `Http::timeout(6..10)->get(...)` (IP-lookup, TLD-lijst), `Http::pool` (geo-batch, timeout 8) en `Http::batch` (`RdapService`, bounded concurrency). Daarnaast ruwe sockets (`stream_socket_client` + `stream_select`) voor WHOIS/EPP en curl voor HTTP/3. `PublicNetworkGuard` (`inspectHttpUrl`, `normalizeHttpUrl`, `resolvePublicIps`, `isBlockedHostname`, `isPublicIp`) is de SSRF-bescherming: lost de host op en weigert alles dat niet-publiek is. Let op: hij gebruikt zelf `dns_get_record` en is dus gevoelig voor een TOCTOU/rebinding; `Http3CheckService` pint daarom via `curl_resolve`.

**Aanbeveling resolverlaag mailcheck (nieuwe `MailDnsResolver` achter een interface):**
1. **DoH via `Http::pool`/`Http::batch` met JSON-API** (Cloudflare `cloudflare-dns.com/dns-query`, `Accept: application/dns-json`; Google `dns.google/resolve` als tweede). Reden: geeft per antwoord `Status` (0 NOERROR, 2 SERVFAIL, 3 NXDOMAIN), `Answer` (met `TTL` en de volledige CNAME-keten) en `Authority` (NODATA = NOERROR zonder Answer), plus `AD`-bit voor DNSSEC (§2.8). Past in het bestaande `Http`-patroon, parallel en met time-out per check, en werkt zonder poort 53 of PHP-extensies.
2. Verpakken in een result-object `{status: ok|nodata|nxdomain|servfail|timeout, records[], ttl, chain[]}` en dat als vaste fixture-vorm in de tests gebruiken (§9: gemockte DNS via `Http::fake`).
3. Raadpleeg DoH als eerste en laat een **instelbare resolver-URL** in `config/domain-checker.php`, zodat later naar een eigen resolver (Unbound) gewisseld kan worden.
4. Alternatief `dns_get_record` of PEAR/`Net_DNS2`: beide lager gekwalificeerd (eerste mist status/keten/TTL; `Net_DNS2` is een nieuwe dependency en UDP/53 vanuit de Ploi-server is niet aangetoond). Eigen UDP-implementatie: niet doen.
5. Beperking van DoH: de antwoorden komen van een publieke resolver, niet van de autoritatieve server (cache, mogelijk andere view). Dit is voor een advieslaag acceptabel; noteer in de rapportage dat de bron "Cloudflare/Google DoH" is. Cloudflare/Google-ratelimits tellen mee voor de limiter en cache (§ korte TTL, respecteer minimale TTL).
6. De SSRF-guard is voor DNS niet nodig (we vragen records op, we verbinden niet naar die hosts). Wel nodig voor **MTA-STS-policy** (`https://mta-sts.<domein>/.well-known/mta-sts.txt`) en BIMI (VMC/SVG): daar `PublicNetworkGuard::inspectHttpUrl` + `curl_resolve`-pinning gebruiken, geen redirects volgen.

**Poort 25:** SMTP-STARTTLS-controle van MX-hosts (bv. TLS-versie/certificaat) zou uitgaand poort 25 vereisen. Op Ploi/cloud-VPS's (en veel andere hosters) is poort 25 vaak geblokkeerd of beperkt. Niet getest (zoals opgedragen). Advies: niet in v1 opnemen; MTA-STS/TLS-RPT/DNSSEC kunnen volledig via DNS en HTTPS. Als SMTP-test later gewenst is: apart onderzoeken en het resultaat als "niet getest" tonen.

## 4. Navigatie

- **Header** (`AppLayout.vue`, desktop): `NavLink`s met routes `http3`, `my-ip`, `ip`, `redirect`, `dns-bulk`, plus een `Link` naar `transfer`; rechts account/login. De mobiele drawer dupliceert dezelfde lijst met `Link`. Elke tool heeft een eigen route en een eigen `NavLink`.
- **Voorstel:** nieuwe route `mail` (GET pagina, POST/GET check met `throttle:mail-check`) en een `NavLink route-name="mail" label="Mail"` (icoon `Mail` of `ShieldCheck`) direct na "DNS" in zowel header als drawer. Dit raakt `routes/web.php` en `AppLayout.vue`, waaraan nu al een andere agent werkt; niet door deze agent gewijzigd.
- **Domeinresultaten** (`Home.vue`): de pagina toont per TLD beschikbaarheid in kaarten (`ui-surface-light`) en een registratiemodal. Er is geen "domeinpagina" met tabs. Logische koppeling: bij een bezet domein (of in de kaart/het detail) een secundaire knop "Mail controleren" naar `route('mail', {domain})`. Voor de overnamegebruiker is dat nuttiger dan een tab, omdat Home een zoekpagina is zonder domeincontext. Houd dit klein.
- **Taal:** de UI en alle bestaande teksten zijn Engels (`APP_LOCALE=en`, Engelse labels, geen i18n-laag). De spec vraagt Nederlandse module-teksten (bevindingen, adviezen, rapportage). Zie open vraag 1.

## Open vragen

1. **Taal:** de rest van de app is Engels; moet de mailmodule volledig Nederlands zijn (kop, knoppen, bevindingen), of Nederlandse bevindingen/export in een Engelse shell? Of een taalschakelaar (NL/EN) met bevindingen als vertaalsleutels? Eenvoudigste is vaste NL; dan is het menulabel mogelijk ook NL ("E-mail").
2. **Historie:** alleen voor ingelogde gebruikers (past bij het huidige model: geen opslag voor anonieme bezoekers), of ook per domein voor anoniem? Bewaartermijn en privacy van opgeslagen DNS-gegevens?
3. **Resolver:** akkoord met DoH (Cloudflare met Google als terugval) als bron? Of moet het via een eigen resolver op de Ploi-server?
4. **Publiek of intern:** is de module publiek (zoals de rest) of alleen voor ingelogde medewerkers? Dit bepaalt limiter, historie en of een klantexport nodig is voor anonieme bezoekers.
5. ~~Hemi Head~~: vervallen, de module gebruikt het font van de domain-checker (besluit 18-12-2026).
6. **Poort 25/SMTP-test:** bewust buiten v1 laten (zie §3)?
7. **PDF vs print-CSS:** er is geen PDF-pakket; print-CSS (browser "Opslaan als PDF") is nu de goedkoopste route. Akkoord?
8. **Menu en plaatsing:** een eigen item "Mail" naast DNS, plus knop vanaf Home, of alleen het menu-item?
