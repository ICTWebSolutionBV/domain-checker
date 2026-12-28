# Fase 4 (v1): nachtelijke monitoring van klantdomeinen

Getest op de ontwikkelserver (via Tailscale): https://ai-kva-01.tailecd6e0.ts.net:8449/mail/monitoring (alleen met login)

Van fase 4 is alleen monitoring gebouwd. De adviesmail met AI is overgeslagen: de adviesbrief en de deelafbeelding
dekken dat al. DMARC-rapporten verwerken is ook overgeslagen, omdat de rapporten al naar EasyDMARC gaan.

## Wat er bij is gekomen

**Monitoringpagina** (`/mail/monitoring`)
- Alleen voor ingelogde collega's. Bezoekers zien er niets van.
- Domeinen plakken, één per regel of gescheiden door komma's, maximaal 100 per keer en 500 in totaal. Ongeldige
  domeinen en domeinen die al op de lijst staan, worden overgeslagen en genoemd.
- Per domein staan:
  - de score en het oordeel, met icoon en label;
  - het aantal open punten;
  - wanneer het laatst is gecontroleerd ("nog niet gescand, vannacht de eerste keer");
  - wie het domein heeft toegevoegd;
  - een knop "Nu scannen". Die doet voor dat ene domein hetzelfde als de nachtscan: beginstand, meldingen en
    teamhistorie werken precies zo. Een scan duurt een paar seconden;
  - een kruisje om het domein te verwijderen.

  De scans zelf blijven in de teamhistorie staan.
- De pagina toont waar meldingen naartoe gaan. Op de mailcheck-pagina staat voor ingelogde collega's een link naar de
  monitoring.

**Nachtscan** (`php artisan mail-check:monitor`, of met `--domain=` voor één domein)
- Elke nacht om 03:00 (Amsterdamse tijd) worden alle domeinen na elkaar gescand.
- Elke scan komt in de teamhistorie. Een nacht zonder verandering werkt alleen de laatste regel bij.
- Een domein dat een fout geeft, wordt gelogd en overgeslagen; de rest van de nacht gaat door.

**Meldingen**
- De eerste nacht van een nieuw domein legt alleen de beginstand vast, zonder mail.
- Een nieuw kritiek of waarschuwingspunt geeft één melding. Daarna komt er geen nieuwe melding tot het is opgelost en
  terugkomt.
- "Kon niet controleren" geeft pas een melding als het twee nachten achter elkaar gebeurt, zodat een eenmalige
  time-out geen loos alarm geeft.
- Een punt wordt herkend aan het soort probleem, niet aan de volledige tekst. Getallen die vanzelf veranderen, zoals het
  aantal geprobeerde DKIM-namen, geven zo geen melding.
- Per nacht gaat er één verzamelmail uit, en alleen als er iets nieuws is. Per domein staan erin: de nieuwe punten, de
  score van voor en na, en een link naar de mailcheck.
- **Ontvanger:** het adres in Instellingen → "Mail monitoring alerts to", dat alleen een admin kan wijzigen. Staat daar
  niets, dan krijgt de collega die het domein heeft toegevoegd de melding.
- De mail is in het Engels, net als de andere systeemmails (bijvoorbeeld de uitnodiging), en gaat via de bestaande
  queue-worker.

**Techniek**
- **Opslag:** een nieuwe tabel `mail_monitors` met het domein, wie het toevoegde, de laatste scan, de open punten en de
  punten waarover al gemaild is.
- **Planning:** de nachtscan staat in `routes/console.php`. Hij draait alleen als op de server een cron
  `php artisan schedule:run` loopt. Die cron draait in Ploi sinds 19 december 2026, elke minuut.

## Controle

- Tests: 311 geslaagd, onder meer:
  - de regels voor meldingen: beginstand zonder mail, één keer melden, opnieuw melden na terugkeer, "kon niet
    controleren" pas na twee nachten;
  - de nachtscan: opslaan in de teamhistorie, doorgaan na een fout domein, één verzamelmail naar het ingestelde adres,
    het terugvallen op wie het domein toevoegde, en geen mail als er niets nieuw is;
  - de pagina: alleen met login, toevoegen met overslaan, de maximale aantallen, verwijderen, en de instelling alleen
    voor admins.
- Pint en PHPStan zijn schoon; build en Prettier zijn schoon. ESLint geeft geen fouten (5 oude waarschuwingen in
  Instellingen).
- Lokaal echt gedraaid voor ictwebsolution.nl en google.com. De mail is getest via de log-mailer, er is geen echte mail
  verstuurd: onderwerp "New mail-security issues on google.com", met "No DKIM found" en "DNSSEC is off".

## Screenshots

In `screenshots/fase-4/`: `monitoring-en-licht`, `monitoring-nl-donker`, `monitoring-mobiel`, `monitoring-leeg`,
`monitoring-nu-scannen` en `instellingen-monitoring`.

## Niet in deze versie

- Domeinen automatisch uit Realtime Register halen (Kay: zelf invoeren).
- Een melding als iets is opgelost.
- Een eigen pagina met de meldingen; de mail en de teamhistorie zijn genoeg.

## Niet getest

- Een echte mail via de mailserver van productie.
- "Kon niet controleren" twee nachten achter elkaar via de echte nachtscan; dat is alleen met unittests getest.
- De nachtscan op productie (daar is eerst de cron voor nodig).

## Om te weten

- Het MTA-STS-beleid van ictwebsolution.nl reageert nu al niet. Zet je ictwebsolution.nl op de lijst, dan hoort dat bij
  de beginstand en komt er dus geen melding over.
- Met veel .nl-domeinen duurt een nacht langer, omdat de registraropvraag bij SIDN vanaf de server tot 2 s per domein
  kost. Met 100 domeinen is dat een paar minuten.
