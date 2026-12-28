# Fase 3: overname-checklist, historie en vergelijken, adviesbrief en deelafbeelding

Getest op de ontwikkelserver (via Tailscale): https://ai-kva-01.tailecd6e0.ts.net:8449/mail?domain=ictwebsolution.nl

## Wat er bij is gekomen

**Overname-checklist** (§7.2)
- De checklist wordt per scan samengesteld uit wat de scan vond: de mailprovider, de diensten die namens het domein
  mailen, onbekende includes en IP-reeksen, DKIM, DMARC, MTA-STS, de DNS-provider, DNSSEC en de registrar.
- Er staan alleen taken op. Een record dat al goed staat, krijgt geen regel.
- Een geparkeerd domein krijgt alleen de ontbrekende records van ons beleid (§2.9).
- De teksten staan in `lang/{nl,en}/mailcheck.php` onder `checklist`.
- Vinkjes worden direct opgeslagen bij de scan: voor collega's in de gedeelde teamhistorie, voor bezoekers in hun eigen
  historie.
- Bij een volgende scan van hetzelfde domein blijven de vinkjes staan voor taken die nog op de lijst staan.

**Historie en vergelijken** (§7.2, criterium 8)
- Elke scan wordt bewaard, in een van twee gescheiden historieën:
  - **Team:** wie is ingelogd, deelt de historie per domein met alle collega's.
  - **Bezoeker:** wie niet is ingelogd, krijgt bij de eerste scan een cookie (`mail_visitor`, 1 jaar, httpOnly). Zijn
    scans zijn alleen voor die browser te zien, en de pagina zegt dat.

  Team en bezoekers zien elkaars scans nooit.
- Elke scan in de historie heeft een kruisje om hem te verwijderen. Voor een teamscan vraagt de pagina eerst of hij
  voor alle collega's weg mag; een bezoeker krijgt die vraag niet. Een scan van een ander geeft 404, zodat niet te zien
  is of hij bestaat.
- Scans van bezoekers worden na een jaar opgeruimd, op het moment dat er een nieuwe bezoekersscan wordt opgeslagen. Er
  draaide toen nog geen scheduler voor deze site. Teamscans blijven staan.
- Er staat één regel per uitkomst:
  - Een scan met precies dezelfde uitkomst als de vorige van dat domein werkt die regel bij (nieuwe datum) en maakt
    geen nieuwe.
  - Tien keer de pagina openen levert zo geen tien gelijke regels op.
- Bij twee of meer uitkomsten verschijnen:
  - een blok "Sinds de eerste scan", met de score van toen en nu, en de protocollen en problemen die veranderden;
  - een sparkline van de score;
  - de keuze uit twee scans om naast elkaar te zetten;
  - de regel "vorige scan N dagen eerder".
- "Wat is veranderd" noemt de kritieke en waarschuwingspunten die zijn opgelost of nieuw zijn ("Opgelost: DMARC staat op
  p=none"). Die regels worden in de taal van de pagina opgebouwd, ook als de oude scan in de andere taal was gedaan.

**Adviesbrief** (§7.3, criterium 7)
- Een knop op de pagina toont de brief van de scan die er staat, zonder nieuwe scan.
- De brief bevat het logo, het oordeel met score, de stand per onderdeel, de adviesroute, de punten per stap
  met wat wij doen, wat er al verbeterd is (alleen met historie) en de checklist met vinkjes.
- De voetnoot luidt: "Gecontroleerd door ICTWebSolution B.V. op [datum]. Vragen? help@ictwebsolution.nl".
- **Logo uit is volledig neutraal:** zonder logo valt ook de voetnoot met ICTWebSolution weg, in de brief en in de
  afbeelding.
- De ruwe records komen er alleen in met het vinkje "Technische bijlage".
- Afdrukken of opslaan als PDF gaat via de browser.
- Pagina 1 neemt zoveel stappen mee als er passen. Komt er meer tekst dan op een vel past, dan loopt dat door op een
  extra pagina; er valt nooit tekst weg.

**Deelafbeelding**
- De afbeelding van 1080×1080 uit ontwerp D staat nu op de live pagina, met kopiëren, downloaden en logo aan/uit, in
  EN en NL.
- Onder "Wat wij adviseren" staan alleen de punten die meetellen voor het oordeel (kritiek en waarschuwing), maximaal
  drie, met titel en advies. Zijn die er niet, dan staat er "Niets dringends: de basis is in orde."
- "Kopieer compact" / "Copy compact" maakt een liggende versie (750×300, op dubbele resolutie) voor in een offerte:
  dezelfde gegevens, adviezen alleen met titel. Zonder logo vervalt de voetregel en is de kaart 272 hoog.

**Techniek**
- Eén nieuwe tabel `mail_scans`. Bevindingen, diensten en DKIM-selectors staan in de opgeslagen scan (JSON). Losse
  tabellen voor die gegevens kunnen erbij als de monitoring van fase 4 erop moet kunnen zoeken.
- Opslaan is één insert aan het eind van de bestaande scanstroom, dus er is geen queue voor nodig.
- Vinkjes gaan via `PATCH /mail/scans/{id}/checklist`, verwijderen via `DELETE /mail/scans/{id}`. Beide gelden alleen
  voor de eigen historie en zijn beperkt tot 60 per minuut.

## Controle

- Tests: 294 geslaagd, onder meer:
  - een scan zonder inlog zet het cookie en wordt in de eigen historie bewaard;
  - een tweede bezoeker en het team zien die scan niet;
  - een scan met inlog wordt bewaard en geeft de historie terug;
  - verwijderen en afvinken werken in de eigen historie en geven 404 voor die van een ander;
  - oude bezoekersscans worden opgeruimd, teamscans niet;
  - dezelfde uitkomst werkt de bestaande regel bij;
  - een andere uitkomst geeft een nieuwe regel met de juiste "Opgelost"/"Nieuw"-regels;
  - vinkjes gaan mee naar de volgende scan;
  - opslaan van vinkjes werkt, met 422 bij een onbekend vinkje;
  - de checklist voor M365, Google, een geparkeerd domein en een domein waar niets van bekend is.
- Pint en PHPStan zijn schoon; build, ESLint en Prettier zijn schoon voor de module.
- Adviesbrief als PDF (A4, Chrome): steeds 2 pagina's, zonder lege pagina's. Gemeten met en zonder technische bijlage
  voor:
  - ictwebsolution.nl en google.com, EN en NL, met en zonder logo;
  - badssl.com (score 1,5);
  - het rode demoscenario.

  Met `pdftotext` is gecontroleerd dat alle tekst van de pagina in de PDF staat. Een geforceerde overloop gaf 4
  pagina's, zonder dat er tekst wegviel.
- Vinkjes blijven na herladen staan. Lukt opslaan of verwijderen niet, dan verschijnt een melding en springt een vinkje
  terug.

## Screenshots

In `screenshots/fase-3/`:
- de pagina: `ictwebsolution-en-licht`, `ictwebsolution-nl-donker`, `ictwebsolution-mobiel`, `anoniem-google-nl`
  (zonder inlog: eigen historie met de cookie-regel), `historie-verwijderen` en `scannen-en`;
- de brief: `adviesbrief-en`, `adviesbrief-nl-donker`, `adviesbrief-neutraal-nl` en `adviesbrief-mobiel`, plus de
  PDF's;
- de deelafbeelding: `deelafbeelding-en` (met logo) en `deelafbeelding-nl` (zonder logo, dus neutraal).

> De historie van ictwebsolution.nl op deze screenshots is **demo-historie**. De twee eerdere scans (7 november, 4,6;
> 4 december, 7,9) zijn met de hand in de lokale database gezet om de vergelijking te laten zien. De laatste scan is
> echt.

## Gevonden bij het testen

- Het MTA-STS-beleid van ictwebsolution.nl (`mta-sts.ictwebsolution.nl`, gehost bij EasyDMARC) reageert niet, ook niet
  vanaf productie (time-out na 10 s). De check toont dat als "kon niet controleren". Verzenders die het beleid nog niet
  in hun cache hebben, kunnen het nu niet ophalen.

## Niet in deze fase

- Een oude scan volledig openen (alleen de samenvatting en de vergelijking).
- Na het verwijderen van een scan in het midden noemt de pagina tot de volgende scan nog de oude "wat is veranderd" bij
  de scan erna.
- Een PDF die op de server wordt gemaakt; de browser doet dat.
- Een bewaartermijn voor teamscans; die blijven staan.

## Niet getest

- Safari en Firefox. De verdeling van de brief over pagina 1 en 2 is gemeten in Chrome.
- De knop "PDF downloaden" maakt de PDF in de browser (de pagina's zijn afbeeldingen, tekst is niet te selecteren). Ctrl+P werkt nog via het printvenster van de browser.
- De historie op productie (de tabel komt er pas bij de deploy).

## Besluiten van Kay na de eerste demo

1. Bezoekers krijgen hun eigen historie, op basis van een cookie, met een kruisje om scans te verwijderen.
2. Logo uit is volledig neutraal: ook de voetnoot valt weg.
