# Plan: E-mailbeveiligingscheck in de domain-checker

> Opdracht voor de coding agent. Bouw een module in de bestaande **domain-checker** van ICTWebSolution die voor één domeinnaam in één keer laat zien hoe de e-mailbeveiliging ervoor staat (SPF, DMARC, DKIM, MX, MTA-STS, TLS-RPT, BIMI, DNSSEC), met concreet advies.
> De belangrijkste gebruikers zijn nieuwe klanten: wat treffen we aan bij een overname, en welk advies geven we?

---

## 0. Eerst verkennen, dan bouwen

Lees eerst de bestaande codebase. Schrijf nog geen code. Leg je bevindingen vast in `docs/mail-check/verkenning.md`:

- **Stack en structuur**: framework en versie, hoe bestaande checks zijn opgebouwd (services, jobs, actions), waar resultaten worden opgeslagen.
- **Designsysteem**: kleuren, typografie, componenten (cards, badges, tabellen, tabs), iconenset, en of de huisfont **Hemi Head** al wordt gebruikt.
- **DNS-lookups**: hoe die nu gaan (PHP `dns_get_record`, een library, DoH?). Hergebruik wat er is als het TTL's, CNAME-ketens en NXDOMAIN versus NODATA goed afhandelt.
- **Navigatie**: waar deze check logisch in het menu en de domeinpagina past.

**Regel:** de nieuwe module moet aanvoelen als een onderdeel van de domain-checker en niet als een losse app. Gebruik bestaande componenten en tokens. Voeg alleen nieuwe componenten toe als ze er nog niet zijn, en bouw die dan in dezelfde stijl.

---

## 1. Scope

**In v1**
- Een domein invoeren en alle mailchecks tegelijk uitvoeren (parallel, met een time-out per check).
- Eén overzichtspagina met eindoordeel, score, status per protocol, bevindingen met advies en de ruwe records.
- Herkenning van de mailprovider, de DNS-provider en de diensten die namens het domein mailen (afgeleid uit SPF).
- Scanhistorie per domein, zodat je een "voor/na" ziet bij een overname.
- Een exporteerbaar advies (print-CSS of PDF) dat we bij een offerte of mail kunnen voegen.

**Niet in v1**
- DMARC-rapportverwerking (rua/ruf). Dat komt later, waarschijnlijk met parsedmarc als parser.
- Automatische monitoring van alle bestaande klantdomeinen. Het datamodel moet dat later wel mogelijk maken.
- Records aanpassen in Cloudflare. Deze module leest alleen.

---

## 2. Checks en regels

Elke check levert een lijst **bevindingen** op. Een bevinding bestaat uit `code`, `ernst`, `titel`, `uitleg`, `advies`, `voorgesteld_record` (optioneel) en `bron` (het ruwe record).
Ernstniveaus: `kritiek` · `waarschuwing` · `info` · `ok`.

> Leg de beoordeling vast als **vaste, deterministische regels** in code. Dezelfde invoer geeft altijd dezelfde uitkomst. Gebruik geen AI voor de beoordeling.

### 2.1 SPF
| Situatie | Ernst |
|---|---|
| Geen SPF-record | kritiek |
| Meer dan één `v=spf1`-record | kritiek (permerror) |
| `+all` | kritiek |
| `?all` of geen `all`-mechanisme | waarschuwing |
| `~all` | ok (internet.nl accepteert dit), plus info: "overweeg `-all`" |
| `-all` | ok |
| Meer dan 10 DNS-lookups (`include`, `a`, `mx`, `ptr`, `exists`, `redirect`, recursief geteld) | kritiek |
| 8–10 lookups | waarschuwing: "zit tegen de limiet" |
| Meer dan 2 void lookups | waarschuwing |
| `ptr`-mechanisme gebruikt | waarschuwing (afgeraden) |
| Include verwijst naar een niet-bestaand domein | kritiek |
| Syntaxfout of onbekend mechanisme | kritiek |

- Volg `redirect=` en `include:` recursief, met detectie van lussen en een maximale diepte.
- Toon een **lookup-boom** in de UI (uitklapbaar), met per stap het aantal lookups.

### 2.2 DMARC
| Situatie | Ernst |
|---|---|
| Geen `_dmarc`-record (ook niet op het organisatiedomein) | kritiek |
| Meer dan één DMARC-record | kritiek |
| `p=none` | waarschuwing ("monitort alleen, beschermt niet") |
| `p=quarantine` met `pct` < 100 | waarschuwing |
| `p=quarantine` / `p=reject` | ok |
| `sp=none` terwijl `p` strenger is | waarschuwing |
| Geen `rua` | info (minor): "je krijgt geen inzicht in wie er namens het domein mailt" |
| `rua` naar een extern domein zonder `_report._dmarc`-autorisatie bij dat domein | waarschuwing |
| Syntaxfout, `v=DMARC1` niet vooraan, onbekende tags | kritiek of waarschuwing |

- Subdomeinen: als er geen record is, val terug op het organisatiedomein (gebruik de Public Suffix List).
- Volg CNAME-ketens (sommige providers hosten DMARC via een CNAME).

### 2.3 DKIM
Bij een nieuw domein kennen we de selector niet. Pak het daarom zo aan:
1. Leid de waarschijnlijke selectors af uit MX en SPF (zie de kennistabellen in §3).
2. Probeer daarna een vaste lijst met bekende selectors (configureerbaar): `selector1`, `selector2` (M365), `google`, `k1`, `k2`, `k3` (Mailchimp/Mandrill), `s1`, `s2` (SendGrid), `default`, `dkim`, `mail`, `smtp`, `mxvault`, `transip-a`, `transip-b`, `transip-c`, `fm1`, `fm2`, `fm3`, `protonmail`, `protonmail2`, `protonmail3`, `zoho`, `zmail`, `mandrill`, `everlytickey1`, `everlytickey2`, `cm`, `sig1`.
3. Laat de gebruiker in de UI een eigen selector toevoegen en opnieuw scannen.

| Situatie | Ernst |
|---|---|
| Selector gevonden, RSA ≥ 2048 of Ed25519 | ok |
| RSA 1024-bit | info (minor) |
| Sleutel ingetrokken (`p=` leeg) | info |
| Ongeldige base64 of geen geldige sleutel | kritiek |
| Geen enkele selector gevonden | **"niet gevonden"**, niet "afwezig". Dit is een waarschuwing met de uitleg dat DKIM wel kan bestaan onder een onbekende selector. |

- Volg CNAME's (M365 gebruikt CNAME's naar `*.dkim.mail.microsoft` of `*.onmicrosoft.com`).
- Toon per selector: de CNAME-keten, het sleuteltype, de sleutellengte en de flags (`t=y` testmodus is een waarschuwing).

### 2.4 MX en mailprovider
- MX-records met prioriteit, resolutie naar A/AAAA en herkenning van de provider (§3).
- Geen MX en wel A-record: info ("ontvangt mogelijk via impliciete MX").
- Null MX (`0 .`): ok voor een domein dat niet mailt. Controleer dan ook of SPF `-all` heeft en DMARC `p=reject` (zie §2.9).
- Optioneel: STARTTLS-test op de MX (poort 25). Alleen inbouwen als de server poort 25 uitgaand mag openen. Anders overslaan en dat in de UI tonen.

### 2.5 MTA-STS
- `_mta-sts` TXT (`v=STSv1; id=...`) en het beleidsbestand ophalen via `https://mta-sts.<domein>/.well-known/mta-sts.txt`.
- Controleren: `mode` (testing/enforce/none), dat de `mx:`-patronen overeenkomen met de echte MX'en, `max_age`, en het certificaat van de policy-host.
- Ontbreekt het: info. Een fout of een mismatch: waarschuwing.

### 2.6 TLS-RPT
- `_smtp._tls` TXT `v=TLSRPTv1; rua=...`. Ontbreekt het: info.

### 2.7 BIMI
- `default._bimi` TXT. Controleer of `l=` een SVG is en of `a=` (VMC/CMC) aanwezig is.
- BIMI vereist DMARC quarantine of reject. Bij `p=none` is BIMI zinloos, meld dat als waarschuwing.
- Ontbreekt het: alleen info (optioneel, branding).

### 2.8 DNSSEC en DNS-beheer
- Is DNSSEC actief (DS bij de parent, geldige handtekening)?
- Nameservers en herkende DNS-provider (Cloudflare, TransIP, Antagonist, Hostnet, Versio, Mijndomein, enzovoort).
- Zo mogelijk de registrar via RDAP. Laat het weg als het traag of onbetrouwbaar is.

### 2.9 Domein dat niet mailt
Is er geen MX, of een null MX, en zijn er geen diensten in SPF, dan beoordeelt de module het domein als **"parked/geen mail"**. De verwachte configuratie is dan:
```
@       TXT  "v=spf1 -all"
_dmarc  TXT  "v=DMARC1; p=reject;"
@       MX   0 .
```
Ontbreekt iets hiervan, dan is dat een waarschuwing met precies deze records als voorstel. Dit is ons interne beleid voor domeinen die niet mailen.

---

## 3. Kennistabellen (configureerbaar, niet hardcoded)

Leg deze tabellen vast in config- of seed-bestanden die het team zelf kan uitbreiden:

**MX → mailprovider**
`*.mail.protection.outlook.com` → Microsoft 365 · `aspmx.l.google.com` / `*.googlemail.com` / `smtp.google.com` → Google Workspace · `*.transip.email` → TransIP · `*.antispamcloud.com` / `*.spamexperts.*` → SpamExperts · `*.mimecast.com` → Mimecast · `*.pphosted.com` → Proofpoint · `*.protonmail.ch` → Proton · `*.zoho.eu` → Zoho · `mx*.mailspamprotection.com` → SiteGround · … (aanvullen)

**SPF-include → dienst**
`spf.protection.outlook.com` → Microsoft 365 · `_spf.google.com` → Google Workspace · `servers.mcsv.net` / `spf.mandrillapp.com` → Mailchimp · `sendgrid.net` → SendGrid · `mailgun.org` → Mailgun · `amazonses.com` → Amazon SES · `spf.flowmailer.net` → Flowmailer · `_spf.exact.com` → Exact · `spf.mailjet.com` → Mailjet · `_spf.salesforce.com` → Salesforce · `spf.brevo.com` / `spf.sendinblue.com` → Brevo · `_spf.transip.email` → TransIP · … (aanvullen)

**Dienst → verwachte DKIM-selectors**
Microsoft 365 → `selector1`, `selector2` · Google → `google` · Mailchimp → `k1`, `k2`, `k3` · SendGrid → `s1`, `s2` · …

Elke dienst heeft een **naam en een logo of icoon**. Die worden getoond als chips (zie de layout).

---

## 4. Score en eindoordeel

- Score van 0–10, vergelijkbaar met wat klanten van EasyDMARC kennen. Voorstel voor de weging: DMARC 35 · SPF 25 · DKIM 25 · MTA-STS 7 · DNSSEC 5 · BIMI 3. Een `ok` krijgt volle punten, een `waarschuwing` de helft, een `kritiek` nul. DKIM "niet gevonden" krijgt de helft.
- **Eindoordeel** in drie niveaus, gebaseerd op de ernstigste bevinding (en niet alleen op de score):
  - 🟢 **Goed beschermd**: geen kritieke bevindingen, DMARC op quarantine of reject.
  - 🟠 **Aandacht nodig**: geen kritieke bevindingen, maar wel waarschuwingen (bijvoorbeeld `p=none`).
  - 🔴 **Kwetsbaar voor spoofing**: minstens één kritieke bevinding.
- Bevindingen met de ernst `info (minor)` tellen standaard **niet** mee in het eindoordeel. Een toggle "toon ook kleine punten" zet ze aan (zoals we dat ook in de Cloudflare-audit hebben gedaan).

---

## 5. Datamodel (voorstel, pas aan op de bestaande conventies)

```
mail_scans
  id, domain, scanned_at, score, verdict, mail_provider, dns_provider,
  is_parked (bool), raw (json: alle records + resolutieketens), created_by

mail_scan_findings
  id, mail_scan_id, check (spf|dmarc|dkim|mx|mta_sts|tls_rpt|bimi|dnssec),
  code, severity, is_minor, title, explanation, advice, suggested_record, source

mail_scan_senders
  id, mail_scan_id, service_key, service_name, via (spf_include|mx|dkim)

mail_scan_dkim_selectors
  id, mail_scan_id, selector, found, key_type, key_bits, testing, cname_chain
```
Koppel waar mogelijk aan het bestaande domein- of klantmodel van de domain-checker, zodat de historie bij het domein staat.

---

## 6. Techniek

- **Eén service per check** (`SpfCheck`, `DmarcCheck`, …) met een gedeelde interface die `CheckResult` (status en bevindingen) teruggeeft. Ze mogen niets van elkaar weten. De koppelingen tussen checks (BIMI↔DMARC, parked-detectie, DKIM-hints uit SPF) zitten in een aparte `MailPostureEvaluator`.
- **DNS**: gebruik één resolverlaag met
  - expliciete afhandeling van NXDOMAIN, NODATA, SERVFAIL en time-outs (de UI moet "kon niet controleren" kunnen tonen, apart van "afwezig");
  - CNAME-ketens volgen en vastleggen;
  - samenvoegen van TXT-records die over meerdere strings zijn verdeeld;
  - een cache per scan (dezelfde lookup niet twee keer doen bij SPF-recursie).
  Voorkeur voor een echte resolver-library of DNS-over-HTTPS (Cloudflare 1.1.1.1 met Google als fallback) boven `dns_get_record`, omdat die laatste foutcodes en CNAME's slecht doorgeeft. Kies op basis van wat de domain-checker al doet.
- **Parallel**: start de checks tegelijk (queue-jobs of concurrent HTTP voor DoH). Doel: een volledige scan binnen **5 seconden** voor een normaal domein.
- **Live voortgang** in de UI: tegels gaan één voor één van "scannen…" naar hun resultaat (polling, Livewire, websockets of wat de domain-checker al gebruikt).
- **Invoer opschonen**: `https://`, `www.`, paden en hoofdletters weghalen, IDN omzetten naar punycode en het organisatiedomein bepalen via de PSL.
- **Rate limiting** op het scan-endpoint.

---

## 7. Layout: het "Mailpaspoort"

> Uitgangspunt: het voelt als een **paspoort of keuringsrapport** van het domein. Je ziet in één oogopslag of het goed zit, en je kunt het zo aan een klant laten zien. Gebruik de bestaande stijl van de domain-checker. Gebruik **Hemi Head** voor de grote koppen en het eindoordeel als dat in de app beschikbaar is.

### 7.1 Opbouw van de pagina

```
┌──────────────────────────────────────────────────────────────────────┐
│  voorbeeld.nl                                   [Opnieuw scannen]    │
│  Gescand 18 dec 2026 20:14 · vorige scan 3 dagen geleden  [Export ▾] │
│                                                                      │
│   ╭─────────╮   KWETSBAAR VOOR SPOOFING                              │
│   │  4.5/10 │   Iedereen kan nu mail versturen die van               │
│   ╰─────────╯   info@voorbeeld.nl lijkt te komen.                    │
│                 2 kritiek · 3 aandacht · 4 ok                        │
├──────────────────────────────────────────────────────────────────────┤
│  PROTOCOLSTRIP                                                       │
│  [SPF ●] [DMARC ●] [DKIM ◐] [MTA-STS ○] [TLS-RPT ○] [BIMI ○] [DNSSEC ●]│
│   klik = spring naar sectie · tooltip = één zin samenvatting         │
├───────────────────────────────┬──────────────────────────────────────┤
│  WAAR LOOPT DE MAIL?          │  WIE MAILT NAMENS DIT DOMEIN?        │
│  ✉ Mail:  Microsoft 365       │  [M365] [Mailchimp] [Exact]          │
│  ⚙ DNS:   TransIP             │  [? include:spf.onbekend.nl]         │
│  🔒 DNSSEC: aan               │  afgeleid uit SPF + DKIM-selectors   │
│  📋 Registrar: …              │                                      │
├───────────────────────────────┴──────────────────────────────────────┤
│  WAT MOET ER GEBEUREN  (gesorteerd op ernst)    [□ toon kleine punten]│
│  ┃🔴 DMARC ontbreekt                                                 │
│  ┃   Zonder DMARC kunnen ontvangers vervalste mail niet weigeren.   │
│  ┃   Voorstel:  _dmarc TXT "v=DMARC1; p=none; rua=mailto:…"  [Kopieer]│
│  ┃🟠 SPF zit tegen de lookup-limiet (9/10)                           │
│  ┃   …                                                               │
├──────────────────────────────────────────────────────────────────────┤
│  DETAILS PER PROTOCOL (tabs of accordeons)                           │
│  SPF: ruwe record + lookup-boom │ DMARC: tags uitgelegd in een tabel │
│  DKIM: geprobeerde selectors, gevonden/niet + [selector toevoegen]   │
│  MX / MTA-STS / TLS-RPT / BIMI / DNSSEC: records + uitleg            │
├──────────────────────────────────────────────────────────────────────┤
│  OVERNAME-CHECKLIST                                                  │
│  ☐ MX omzetten naar …   ☐ SPF-include M365 behouden                   │
│  ☐ DKIM selectors opnieuw aanmaken bij nieuwe provider               │
│  ☐ Mailchimp/Exact blijven mailen → include meenemen                  │
│  ☐ DMARC eerst p=none + rua, na 2–4 weken naar quarantine            │
├──────────────────────────────────────────────────────────────────────┤
│  HISTORIE  ▁▂▂▅▇  score per scan · klik voor diff "wat is veranderd" │
└──────────────────────────────────────────────────────────────────────┘
```

### 7.2 Ontwerpkeuzes
- **Score-ring** met een kleurverloop van rood via oranje naar groen. Het eindoordeel komt groot in tekst ernaast, want de tekst is belangrijker dan het getal.
- **Één zin in klanttaal** onder het eindoordeel, gegenereerd uit de ernstigste bevinding (met een vast sjabloon, geen AI). Bijvoorbeeld: *"Iedereen kan nu mail versturen die van @voorbeeld.nl lijkt te komen."*
- **Protocolstrip** als compacte pills met een statusbolletje: ● ok, ◐ deels of niet gevonden, ● waarschuwing (oranje), ● kritiek (rood), ○ niet ingesteld (grijs, alleen bij optionele protocollen).
- **Dienst-chips** met logo of icoon. Onbekende includes krijgen een neutrale chip met een vraagteken en de ruwe include, plus een link "toevoegen aan kennistabel" (alleen voor admins).
- **Bevindingen** als kaarten met een gekleurde linkerrand. Elk voorstel staat in een monospace-blok met een kopieerknop. Bij een wijziging aan een bestaand record toon je een **diff** van het huidige en het voorgestelde record.
- **SPF-lookup-boom**: een ingesprongen boom met per regel `include → n lookups`, en de totaalteller als voortgangsbalk (x/10).
- **DMARC-tagtabel**: per tag de waarde en een uitleg in één zin in gewoon Nederlands.
- **Overname-checklist**: automatisch samengesteld uit de herkende provider, de diensten en de bevindingen. Afvinkbaar en opgeslagen bij de scan.
- **Historie**: een sparkline van de score. Klik op twee scans voor een "voor/na"-vergelijking. Daarmee laat je een klant na de overname zien wat er verbeterd is.
- **Lege en foutstaten**: "kon niet controleren (time-out)" krijgt een eigen grijze stijl en mag nooit als rood (afwezig) worden getoond.
- **Responsief**: op mobiel stapelen de secties onder elkaar en wordt de protocolstrip horizontaal scrollbaar.
- **Toegankelijkheid**: de status nooit alleen met kleur aangeven, er staat altijd een icoon en een label bij.

### 7.3 Export / klantrapport
- Een print-weergave (of PDF) met de header van ICTWebSolution, het eindoordeel, de protocolstrip, de bevindingen met advies en de checklist. Zonder ruwe DNS-details, tenzij je "technische bijlage" aanvinkt.
- Voetnoot: *"Gecontroleerd door ICTWebSolution B.V. op [datum]. Vragen? help@ictwebsolution.nl"*.
- De layout past op 1–2 A4'tjes.

---

## 8. Adviesteksten

- Per bevindingscode een **vaste Nederlandse tekst**, in twee varianten:
  - `technisch`: voor ons team, met de exacte records;
  - `klant`: begrijpelijk zonder DNS-kennis, zonder jargon.
- Leg de teksten vast in een vertaal- of configbestand, zodat het team ze kan aanpassen zonder de code te wijzigen.
- Standaard adviesvolgorde voor domeinen die wel mailen: **SPF op orde → DKIM aan → DMARC `p=none` met rua → na 2–4 weken monitoren `p=quarantine` → `p=reject`**.

### 8.1 Optioneel (fase 2): AI-samenvatting
- Een knop "Schrijf adviesmail". Het model krijgt **alleen de JSON met bevindingen** en geen ruwe DNS-data. De opdracht: schrijf een korte, vriendelijke adviesmail in het Nederlands, zonder feiten die niet in de bevindingen staan.
- Het resultaat is een bewerkbaar concept en wordt nooit automatisch verstuurd.
- Houd de modelkeuze achter een interface, zodat de provider later te wisselen is.

---

## 9. Testen

- Unit-tests per check met **gemockte DNS-antwoorden** (fixtures), minimaal voor:
  - SPF: meerdere records, `+all`, 11 lookups, een include-lus, redirect, void lookups.
  - DMARC: ontbreekt, dubbel, `p=none`, `pct=50`, fallback naar het organisatiedomein, CNAME.
  - DKIM: M365-CNAME, 1024-bit, ingetrokken sleutel, niets gevonden.
  - Een parked domein met en zonder de juiste records.
  - Time-outs en SERVFAIL, die "kon niet controleren" moeten geven.
- Een vergelijkingstest tegen een paar echte domeinen. De uitkomsten voor DMARC/SPF/DKIM moeten overeenkomen met **internet.nl**, of je documenteert waarom ze afwijken.
- Een snapshot- of browsertest van de overzichtspagina in de drie staten: groen, oranje en rood.

---

## 10. Acceptatiecriteria v1

1. Ik voer `voorbeeld.nl` in en zie binnen ±5 s het volledige mailpaspoort.
2. Eindoordeel, score en protocolstrip kloppen met de bevindingen.
3. De mailprovider en de verzendende diensten worden herkend voor ten minste M365, Google, TransIP, Mailchimp, SendGrid en Exact.
4. M365-domeinen tonen de DKIM-status via `selector1`/`selector2`, inclusief CNAME-keten.
5. Elk probleem heeft een concreet advies en waar mogelijk een kopieerbaar record.
6. "Niet gevonden" en "kon niet controleren" zijn visueel en tekstueel duidelijk anders dan "ontbreekt".
7. De export levert een nette klantversie van 1–2 pagina's op.
8. Na een tweede scan zie ik de historie en kan ik twee scans vergelijken.
9. De look-and-feel past naadloos bij de rest van de domain-checker.

---

## 11. Fasering

| Fase | Inhoud |
|---|---|
| **1** | Verkenning (§0), DNS-laag, checks SPF/DMARC/DKIM/MX + kennistabellen, overzichtspagina basis |
| **2** | MTA-STS, TLS-RPT, BIMI, DNSSEC, parked-detectie, score en eindoordeel |
| **3** | Overname-checklist, historie en vergelijken, export/klantrapport |
| **4** (later) | AI-adviesmail, monitoring van bestaande klantdomeinen, DMARC-rapportverwerking (parsedmarc) |

Lever per fase een korte demo-notitie in `docs/mail-check/` op met screenshots, wat er gebouwd is en welke open vragen er zijn. **Vraag Kay om akkoord voordat je aan de volgende fase begint.**
