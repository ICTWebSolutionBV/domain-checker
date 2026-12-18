# Vergelijking fase 1: echte domeinen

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
Info: 3 onbekende includes (`spf.mydomainprovider.com`, `_spf.mijnspamfilter.nl`, `_servers.webhostingcontroller.com`),
"DKIM gevonden door selectornamen te proberen". Kleine punten: `ruf` ingesteld, vier 1024-bit sleutels, één MX.

Duur: 371 ms (eerste scan) en 289 ms (tweede scan, nieuwe resolver dus geen cache).

### Afwijkingen en waarom

- **k3 en litesrv extra.** Wij proberen 29 vaste selectors plus de selectors van de diensten uit MX en SPF.
  `k3` (Mailchimp) staat in onze lijst; `litesrv` komt uit de MailerLite-include in SPF. chief.tools probeert die
  kennelijk niet. Beide sleutels staan echt in DNS (`k3` CNAME naar `dkim3.mcsv.net`).
- **Groot adresbereik.** Een eerdere versie meldde twee keer "SPF staat een heel groot adresbereik toe" voor de /14- en
  /15-blokken van Microsoft binnen `spf.protection.outlook.com`. Die regel geldt nu alleen voor het eigen record en een
  `redirect=`-doel, niet voor records die via `include:` binnenkomen. chief.tools beoordeelt dit SPF ook als goed.
- **Verzenders.** Wij tonen ook Mailchimp en SendGrid als verzender, afgeleid uit de DKIM-CNAME's (`dkim2.mcsv.net`,
  `*.sendgrid.net`). Dat staat niet in SPF; of die diensten nog mailen, is na te vragen.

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
