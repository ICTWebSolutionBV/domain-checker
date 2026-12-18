# Fase 2: MTA-STS, TLS-RPT, BIMI, DNSSEC, parked, score en oordeel

Live: https://domain.ictwebsolution.nl/mail?domain=ictwebsolution.nl (Engels standaard, NL via de knop of `&lang=nl`).

## Wat er bij is gekomen

- **MTA-STS**: het TXT-record en het beleid via `https://mta-sts.<domein>/.well-known/mta-sts.txt`, met controle van
  mode, `max_age` en of de `mx`-patronen de echte MX-hosts dekken. Het beleid wordt opgehaald met:
  - alleen HTTPS;
  - alleen naar publieke adressen, vastgezet zodat DNS niet tussendoor kan wisselen;
  - een gecontroleerd certificaat;
  - geen redirects (RFC 8461);
  - een time-out van 3 s en maximaal 64 KB.

  `testing` telt als in orde, met een info-punt.
- **TLS-RPT**: het record `_smtp._tls`. Ontbreekt het, dan is dat een klein punt; een ongeldig record is een
  waarschuwing.
- **BIMI**: het record `default._bimi`. Het logo wordt op dezelfde beveiligde manier opgehaald (maximaal 32 KB) en
  gecontroleerd op SVG; SVG Tiny PS staat erbij als klein punt. Daarnaast wordt gekeken of er een VMC is. BIMI met DMARC
  `p=none` geeft een waarschuwing.
- **DNSSEC**: het DS-record bij de parent en de handtekening (`AD`-vlag). Uit geeft een waarschuwing. Verder:
  - de nameservers met de herkende DNS-provider (een nieuwe tabel `dns_providers` in `config/mail-check.php`);
  - de registrar via RDAP, binnen maximaal 2 s, anders leeg.
- **Parked** (§2.9): een domein zonder MX, of met een null MX, en zonder diensten in SPF wordt beoordeeld als "mailt
  niet". Elk ontbrekend record (`v=spf1 -all`, `v=DMARC1; p=reject;`, `MX 0 .`) is een waarschuwing met precies dat
  record als voorstel. De pagina toont dan de afsluitroute in plaats van de adviesroute.
- **Score, oordeel en zin** volgens de regels die bij ontwerp D zijn vastgelegd (`resources/demo/mail-check/README.md`).
  Een test rekent de vier demoscenario's na: 1,8 / 6,2 / 10,0 / 7,3. De status van elk protocol volgt altijd uit de
  ernstigste bevinding, zodat strip, tellers en oordeel nooit tegen elkaar in gaan.
- **Engels is de standaardtaal**, Nederlands de optie. De drie eigen SPF-includes zijn herkend als "ICTWebSolution".
- **Afwerking van de pagina**:
  - de knop Plain language/Technical breekt niet meer af;
  - de protocolpills lopen op mobiel door naar een volgende regel;
  - statusbadges staan altijd rechtsboven;
  - de actieknoppen van de demo passen op 390 px;
  - de Nederlandse klantteksten gebruiken overal "u".

## Controle

- Tests:
  - alle 279 tests slagen;
  - Pint, PHPStan, de build en ESLint zijn schoon (de 20 ESLint-waarschuwingen staan in bestaande pagina's buiten
    deze module).
- Echte domeinen staan in [vergelijking.md](vergelijking.md):
  - ictwebsolution.nl, google.com, microsoft.com, rijksoverheid.nl;
  - gmail.com (MTA-STS enforce), cnn.com (BIMI met VMC), example.com (parked) en dnssec-failed.org (kapotte DNSSEC).

  Een scan duurt 0,3 tot 1,7 s.
- Screenshots staan in [screenshots/fase-2/](screenshots/fase-2/):
  - ictwebsolution.nl (EN licht, NL donker, mobiel);
  - proton.me (groen);
  - example.com (parked);
  - het rode demoscenario.

## ictwebsolution.nl

Score 9,8, oordeel "Aandacht nodig": DNSSEC staat uit. Zet DNSSEC aan in Cloudflare en zet het DS-record bij de registrar
(Realtime Register); dan wordt het "Goed beschermd". MTA-STS staat nog op `testing`, een info-punt voor later.

## Niet in deze fase

- De STARTTLS-test op poort 25 (§2.4, optioneel). `mx.starttls` blijft leeg.
- Een voorbeeld van het BIMI-logo op de pagina; nu staat alleen de URL er.
- Fase 3: checklist, historie en vergelijken, export/klantrapport en de deelafbeelding, in beide talen.

## Niet getest

- De melding "DNSSEC is kapot" op een echt domein. Met een validerende resolver wordt alles "niet te controleren"; de
  melding zelf is alleen getest met een nagebootste resolver.
- De nieuwe checks naast chief.tools.
- Een echte 429 in de browser, en Safari en Firefox.

## Vragen voor Kay

1. Laat je bij ictwebsolution.nl DNSSEC aanzetten? Dat is de enige reden voor "Aandacht nodig".
2. DNSSEC uit telt als waarschuwing, dus veel verder goede domeinen komen op "Aandacht nodig" uit (ook google.com en
   microsoft.com). Zo laten, of DNSSEC uit als info laten tellen voor het oordeel (wel halve punten in de score)?
