# Vergelijking met echte domeinen

Scan op 18-12-2026 met de echte resolver (DNS-over-HTTPS via Cloudflare, Google als terugval), checks MX, SPF,
DMARC en DKIM. Tijden zijn de volledige scan (`duration_ms`), gemeten vanaf de ontwikkelserver.

## ictwebsolution.nl tegenover chief.tools

| Onderdeel | chief.tools | Onze scan | Gelijk? |
|---|---|---|---|
| MX | 1 host `ictwebsolution-nl.mail.protection.outlook.com` (Microsoft 365), 4 IPv4 + 4 IPv6 | Zelfde host, herkend als Microsoft 365, 4 IPv4 + 4 IPv6 | Ja |
| SPF | Eén record, `-all`, 5/10 lookups | Eén record, `-all`, 5/10 lookups, 0 void lookups | Ja |
| SPF-termen | `ip4:185.40.93.145` + 5 includes, w.o. `spf.protection.outlook.com` | Zelfde; Microsoft 365 en MailerLite herkend, 3 includes onbekend | Ja |
| DMARC | `p=reject`, rua en ruf bij EasyDMARC, `fo=1` | Zelfde, plus de CNAME-keten naar `_dmarc.ictwebsolution_nl._d.easydmarc.pro`; rua-autorisatie bij EasyDMARC aanwezig | Ja |
| DKIM | selector1 1024, selector2 1024, k2 2048, s1 2048, s2 1024 | Dezelfde vijf met dezelfde lengtes, plus k3 2048 en litesrv 1024 | Ja, met 2 extra |

Statussen: MX ok, SPF ok, DMARC ok, DKIM ok. Geen kritieke punten en geen waarschuwingen.
Info: "DKIM gevonden door selectornamen te proberen". De drie includes `spf.mydomainprovider.com`,
`_spf.mijnspamfilter.nl` en `_servers.webhostingcontroller.com` zijn sinds fase 2 herkend als het eigen mailplatform
van ICTWebSolution (eerst: 3 onbekende includes). Kleine punten: `ruf` ingesteld, vier 1024-bit sleutels, één MX.

Duur: 371 ms (eerste scan) en 289 ms (tweede scan, nieuwe resolver dus geen cache).

### Afwijkingen en waarom

- **k3 en litesrv extra.** Wij proberen 29 vaste selectors plus de selectors van de diensten uit MX en SPF.
  `k3` (Mailchimp) staat in onze lijst; `litesrv` komt uit de MailerLite-include in SPF. chief.tools probeert die
  kennelijk niet. Beide sleutels staan echt in DNS (`k3` CNAME naar `dkim3.mcsv.net`).
- **Groot adresbereik.** Een eerdere versie meldde twee keer "SPF staat een heel groot adresbereik toe" voor de /14- en
  /15-blokken van Microsoft binnen `spf.protection.outlook.com`. Die regel geldt nu alleen voor het eigen record en een
  `redirect=`-doel, niet voor records die via `include:` binnenkomen. chief.tools beoordeelt dit SPF ook als goed.
- **Verzenders.** Wij tonen ook Mailchimp en SendGrid als verzender, afgeleid uit de DKIM-CNAME's (`dkim2.mcsv.net`,
  `*.sendgrid.net`). Dat waren testsleutels; ze blijven staan en zijn geen bevinding om op te lossen.

## Drie publieke domeinen

| Domein | MX | SPF | DMARC | DKIM | Duur |
|---|---|---|---|---|---|
| google.com | ok: `smtp.google.com` (Google Workspace), 4+4 IP's | ok: `include:_spf.google.com ~all`, 1 lookup | ok: `p=reject` met rua | niet gevonden | 209 ms |
| microsoft.com | ok: `microsoft-com.mail.protection.outlook.com` (Microsoft 365) | ok: 4 includes, `-all`, 6 lookups | ok: `p=reject; pct=100`, rua en ruf | ok: selector2 (1024) | 292 ms |
| rijksoverheid.nl | ok: 2 hosts bij ssonet.nl (onbekende provider) | ok: `redirect=spf-a.ssonet.nl`, `-all` via de redirect, 6 lookups | ok: `p=reject` via CNAME naar `_dmarc.reject.ssonet.nl` | ok: selector1 en selector2 (2048), mandrill (1024) | 316 ms |

Toelichting:

- **google.com DKIM "niet gevonden".** Google ondertekent eigen mail met selectors op datum (zoals `20230601`), die
  niet in de vaste lijst staan. Dat is precies het geval waarvoor "niet gevonden" bestaat in plaats van "ontbreekt";
  met de eigen selector uit een mailheader is het te controleren.
- **microsoft.com.** De vier includes zijn Microsofts eigen SPF-records en staan als "onbekende dienst" (info). Dat
  klopt technisch; toevoegen aan de kennistabel is aan het team.
- **rijksoverheid.nl.** Laat zien dat redirect, de CNAME-keten van DMARC en rua-adressen met een groottelimiet
  (`mailto:...!2m`) goed worden verwerkt. De rapportage-adressen bij ssonet.nl hebben de vereiste autorisatie.

## Doel: scan binnen 5 seconden

Gehaald: alle scans tussen 0,2 en 0,4 s. De eerste ronde haalt MX, SPF, DMARC, A/AAAA en de 29 DKIM-selectors in één
gelijktijdige DoH-ronde op; daarna volgen alleen nog SPF-includes (per niveau gelijktijdig), MX-hosts en
rua-autorisaties.

# Fase 2: MTA-STS, TLS-RPT, BIMI, DNSSEC, score en oordeel

Scan op 18-12-2026, zelfde opzet, nu met alle acht checks, de score (0-10), het oordeel, de DNS-provider (uit de
nameservers) en de registrar (RDAP, budget 2 s). Taal van de teksten: NL.

| Domein | MTA-STS | TLS-RPT | BIMI | DNSSEC | Score / oordeel | DNS-provider / registrar | Duur |
|---|---|---|---|---|---|---|---|
| ictwebsolution.nl | testing (ok + info): mx `ictwebsolution-nl.mail.protection.outlook.com`, max_age 364 d | ok (EasyDMARC) | ok zonder VMC (info), logo geen Tiny PS (klein punt) | uit (waarschuwing) | 9,8 / aandacht | Cloudflare / Realtime Register | 1,7 s |
| google.com | enforce, mx-patronen kloppen | ok | niet ingesteld | uit | 8,2 / aandacht | eigen nameservers (google.com) / MarkMonitor | 0,3 s |
| microsoft.com | enforce, `*.mail.protection.outlook.com` | ok (https-rua) | niet ingesteld | uit | 9,5 / aandacht | Azure DNS / MarkMonitor | 0,4 s |
| rijksoverheid.nl | niet ingesteld (info) | niet ingesteld (klein punt) | niet ingesteld | aan | 9,0 / goed | eigen nameservers / Rijksoverheid | 0,4 s |
| gmail.com (MTA-STS enforce) | enforce, wildcard `*.gmail-smtp-in.l.google.com` dekt alt1-4 | ok | niet ingesteld | uit | 6,5 / aandacht (DMARC `p=none`) | eigen nameservers / MarkMonitor | 0,3 s |
| cnn.com (BIMI) | niet ingesteld | niet ingesteld | ok: SVG + VMC (`a=`) | uit | 9,1 / aandacht | AWS Route 53 / Com Laude | 0,4 s |
| example.com (parked) | n.v.t. | n.v.t. | n.v.t. | aan | 10 / goed, `is_parked` | Cloudflare / IANA | 0,3 s |
| dnssec-failed.org (kapotte DNSSEC) | niet te controleren | idem | idem | niet te controleren | geen score, neutrale zin | - / CSC | 0,8 s |

Toelichting:

- **ictwebsolution.nl** scoort 9,8: alles ok behalve DNSSEC uit (halve punten, waarschuwing). MTA-STS op testing
  telt als ok met een info-bevinding, net als BIMI zonder VMC, zodat de status nooit afwijkt van de bevindingen. Die waarschuwing houdt het oordeel op "aandacht" ondanks `p=reject`; zet DNSSEC
  aan bij Cloudflare en het wordt "goed". Deze checks zijn niet opnieuw naast chief.tools gelegd.
- **Wildcards in MTA-STS** dekken precies één label: `*.gmail-smtp-in.l.google.com` dekt
  `alt1.gmail-smtp-in.l.google.com`, maar niet de host zelf; die staat er bij Gmail apart in.
- **DNSSEC "kapot".** Een domein met een DS-record waarvan de handtekeningen niet kloppen (dnssec-failed.org) geeft bij
  een validerende resolver SERVFAIL op elke vraag. Dan is alles "niet te controleren" (grijs), komt er geen score en
  zegt de zin alleen dat het domein niet te controleren was. De waarschuwing "DNSSEC is kapot" (DS zonder gevalideerd
  antwoord) is daardoor in de praktijk zeldzaam; de test dekt hem met een nep-resolver.
- **Registrar** komt uit de RDAP-server van de TLD. Werkt die niet binnen 2 s, dan is de registrar leeg en gaat de scan
  gewoon door.

Doel binnen 5 s: gehaald, 0,3 tot 1,7 s. De langste is ictwebsolution.nl door het ophalen van het BIMI-logo en het
MTA-STS-beleid (elk maximaal 3 s) en RDAP.
