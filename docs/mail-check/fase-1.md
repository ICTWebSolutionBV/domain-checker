# Fase 1: DNS-laag, vier checks en de overzichtspagina

Demo: https://ai-kva-01.tailecd6e0.ts.net:8449/mail?domain=ictwebsolution.nl (alleen via Tailscale).
Taal via de NL/EN-knop of `&lang=en`.

## Wat er nu staat

- **DNS-laag** (`app/Services/MailCheck/Dns/`): DNS-over-HTTPS via Cloudflare, met Google als terugval bij een
  storing. Onderscheidt NXDOMAIN, NODATA, SERVFAIL en time-out, volgt CNAME-ketens en bewaart TTL en de
  DNSSEC-vlag. Antwoorden worden per scan hergebruikt.
- **Public Suffix List** (`app/Support/PublicSuffix.php`, momentopname in `resources/data/`) voor het
  organisatiedomein bij DMARC.
- **Invoer** (`DomainName::forMailCheck`): haalt `https://`, `www.`, pad, poort en `iemand@` weg; IDN wordt
  punycode.
- **Checks** MX, SPF, DMARC en DKIM (`app/Services/MailCheck/`), elk los van elkaar. `MailPostureEvaluator` legt de
  verbanden: DKIM-selectors afgeleid uit MX en SPF, de lijst verzenders en de mailprovider.
- **Kennistabellen** in `config/mail-check.php`: MX-provider, SPF-include → dienst, dienst → DKIM-selectors, de vaste
  selectorlijst, plus naam, afkorting en kleur per dienst. Het team kan hier diensten toevoegen; de pagina toont wat
  de server meestuurt.
- **Teksten** per bevinding in `lang/nl/mailcheck.php` en `lang/en/mailcheck.php`, technisch en in klanttaal.
- **Live-stream** `GET /mail/check` met rate limit: 30 scans per uur per IP, 30 per minuut voor ingelogde
  gebruikers. Een ongeldig of niet-bestaand domein krijgt direct een melding, zonder scan.
- **Pagina** `/mail`, gebouwd op ontwerp D. De protocollen kleuren live mee. Verder:
  - de adviesroute;
  - de punten in de groepen Nu doen, Daarna en Later;
  - waar de mail loopt;
  - details per protocol (SPF-termen en lookupboom, DMARC-tags, DKIM-selectors, MX-hosts);
  - de knoppen Klanttaal/Technisch en NL/EN;
  - een eigen DKIM-selector toevoegen.

  "Mail" staat nu altijd in het menu. De voorbeelden A–D werken nog onder `/mail-check/voorbeeld/…`.

## Wat chief.tools toont en wij nu ook doen

- MX-hosts moeten naar een IP-adres wijzen.
- Eén MX-host wordt gemeld als klein punt.
- Een MX-doel dat een CNAME of een IP-adres is, wordt gemeld.
- SPF krijgt een tabel met wat elke term doet.
- Een te groot adresbereik in het eigen SPF-record wordt gemeld.
- `ruf` geeft een klein punt.
- Alle DMARC-tags worden uitgelegd.
- Er komt een kanttekening als een DKIM-sleutel alleen is gevonden door selectornamen te proberen.

## Controle

- `php artisan test`: 249 tests groen, waaronder die uit §9 van het plan voor deze vier checks en de stream. Pint,
  PHPStan, ESLint en de build zijn schoon.
- Vergelijking met de echte wereld staat in [vergelijking.md](vergelijking.md). Uitkomsten:
  - ictwebsolution.nl komt op alle vier de checks overeen met chief.tools; wij vinden twee DKIM-sleutels extra (k3 en
    litesrv).
  - Ook google.com, microsoft.com en rijksoverheid.nl zijn gescand.
  - Een scan duurt 0,2 tot 0,4 s (doel was 5 s).
- Screenshots staan in [screenshots/fase-1/](screenshots/fase-1/): NL licht, EN donker, mobiel, leeg en een
  niet-bestaand domein.

## Bewust nog niet (volgende fases)

- **Fase 2:** score en eindoordeel, MTA-STS, TLS-RPT, BIMI, DNSSEC en herkenning van geparkeerde domeinen. De
  pagina zegt nu eerlijk dat de totaalscore later volgt.
- **Fase 3:** checklist, historie (opslag), rapport/export en de deelafbeelding.

## Niet getest

- De Google-terugval tegen een echte storing; alleen nagebootst in de tests.
- Een echte 429 van de rate limit in de browser; die melding is alleen met een nagebootste respons bekeken.
- Safari en Firefox.

## Vragen voor Kay

1. Bij ictwebsolution.nl zijn drie includes onbekend: `spf.mydomainprovider.com`, `_spf.mijnspamfilter.nl` en
   `_servers.webhostingcontroller.com`. Welke diensten zijn dat? Dan zetten we ze in de kennistabel.
2. Wij tonen ook Mailchimp en SendGrid als verzender, op grond van hun DKIM-sleutels (k2/k3 en s1/s2). Gebruiken jullie
   die nog? Zo niet, dan is dat een mooi voorbeeld van een sleutel die weg kan.
3. De module staat standaard op NL, terwijl de rest van de app Engels is. Zo laten?
