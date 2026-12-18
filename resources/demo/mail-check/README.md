# Demo-data mailpaspoort

Vaste scans voor de ontwerpvarianten op `/mail-check/voorbeeld/{a|b|c|d}?scenario=rood|oranje|groen|parked&view=pagina|rapport`.
Alleen beschikbaar als `APP_ENV=local`. Er wordt geen DNS opgevraagd. Alle domeinen, IP-adressen (documentatiebereiken
203.0.113.0/24, 198.51.100.0/24, 2001:db8::/32), sleutels en DS-records zijn verzonnen.

| Bestand | Domein | Score | Oordeel |
|---|---|---|---|
| rood.json | kapsalon-voorbeeld.nl | 1.8 | Kwetsbaar |
| oranje.json | bouwbedrijf-voorbeeld.nl | 6.2 | Aandacht nodig |
| groen.json | advocaat-voorbeeld.nl | 10.0 | Goed beschermd |
| parked.json | oude-merknaam-voorbeeld.nl | 7.3 | Aandacht nodig |

## Score (spec par. 4)

Gewichten: DMARC 35, SPF 25, DKIM 25, MTA-STS 7, DNSSEC 5, BIMI 3. ok = volle punten, waarschuwing = de helft,
kritiek = 0, DKIM "niet gevonden" = de helft. Score = `round(punten / maximum * 10, 1)` (naar boven bij .x5).
MX en TLS-RPT hebben geen gewicht.

Aannames waar de spec zwijgt:

- Een optioneel protocol dat `not_set` is, geeft 0 punten en telt wel mee in het maximum.
- `error` (kon niet controleren) valt buiten de noemer: de punten voor dat onderdeel zijn niet verloren en niet gewonnen.
  In oranje valt zo MTA-STS (7) weg: 57,5 van 93 punten.
- DNSSEC uit telt als `warning` (de helft).
- BIMI met SVG maar zonder VMC is status `ok` (volle punten) met een info-bevinding.
- Parked domein: alleen SPF 25, DMARC 35 en DNSSEC 5 tellen mee. De overige onderdelen hebben `weight: 0`
  en status `not_set` met de tekst "Niet van toepassing". Een ontbrekend DMARC-record en een ontbrekende null MX zijn bij
  een parked domein een waarschuwing (spec par. 2.9), geen kritiek.
- `mail_provider` van een parked domein is `{ "key": "none", ... }`; `none` staat niet in de servicetabel.

## Oordeel

Vanuit de bevindingen, kleine punten (`is_minor`) tellen niet mee:
kwetsbaar = minstens één kritieke bevinding; goed = geen kritiek, geen waarschuwing en DMARC op quarantine of reject;
anders aandacht nodig. `history[].verdict` volgt dezelfde regel op basis van de checkstatussen.
`verdict_sentence` komt uit een vast sjabloon per code van de ernstigste bevinding (geen AI).

## Velden en conventies

- `counts` telt alleen niet-kleine bevindingen; `minor_count` is het aantal kleine bevindingen (voor de toggle "toon ook kleine punten").
- `findings` zijn gesorteerd: ernst, dan groot voor klein, dan DMARC, SPF, DKIM, MX, MTA-STS, DNSSEC, BIMI, TLS-RPT.
  Ook `ok`-bevindingen staan erin (voor de teller "n ok"); die hebben `advice` en `advice_customer` op `null`.
- Een optioneel protocol dat ontbreekt (MTA-STS) is een gewone info-bevinding; TLS-RPT en BIMI zijn klein.
- `spf.tree[].lookups` is het totaal van die include inclusief de onderliggende `children`. Bij een dubbel record (rood)
  heeft elk blok een extra `record: 1|2`. `service_key: null` betekent een onbekende include.
- `senders[].service_key` is `null` voor een onbekende include (`known: false`); `name` is dan de ruwe include.
- `dkim.selectors` bevat alle 29 geprobeerde selectors (`tried`); `source` is `mx`, `spf` of `list`.
- Voorgestelde records voor TransIP-DKIM (`transip-a._domainkey` CNAME) zijn demo-waarden, niet geverifieerd.
- `mta_sts` in oranje heeft `status: "error"` en `error: "Time-out na 3 s"`. Toon dat grijs, nooit rood.
- De fixtures zijn gegenereerd met een script dat score, tellers en oordeel uitrekent; wijzig ze liever niet met de hand zonder die te herberekenen.
