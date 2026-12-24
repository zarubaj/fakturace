# Číselné řady

![Číselné řady](screenshots/ciselne-rady--seznam.png)

Výchozí řada faktur **FV** má formát `{YY}11{NNNNNN}`: rok dvoumístně, „11“ a šestimístné pořadí →
`2611000001`. Číslo je zároveň **variabilní symbol**.

- Pořadí začíná každý rok od 1 (nulování **každý rok**).
- Faktura s datem vystavení v minulém roce (např. 31. 12. 2025 vystavená v lednu) pokračuje v řadě **toho roku**
  (`2511…`).
- Číslo se přiděluje až při vystavení; koncepty čísla nemají.

## Formát

`{YYYY}` rok, `{YY}` rok dvoumístně, `{MM}` měsíc, `{NNN…}` pořadí (2–8 znaků N); ostatní znaky se opisují
(např. `FV-{YYYY}-{NNNN}`). Číslo smí obsahovat nejvýše 10 číslic (variabilní symbol). Řadě, která už má přidělená
čísla, nejde formát změnit – deaktivujte ji a založte novou.

## Navázání na předchozí systém

![Detail řady](screenshots/ciselne-rady--detail.png)

V detailu řady zadejte **období** (např. `2026`) a **poslední pořadové číslo** z předchozího systému (např. 37
pro `2611000037`) – další faktura dostane `2611000038`. Jde to jen v období, kde řada ještě nemá přidělené číslo.

Převezmete-li faktury z předchozího systému [migrací (ISDOC)](migrace.md), řada na převzatá čísla odpovídající
jejímu formátu naváže sama.

Číslo lze také **ručně přepsat při vystavení** (musí odpovídat formátu a být volné); další faktura na něj naváže.

## Řada výzev k úhradě

[Výzvy k úhradě](vyzvy-k-uhrade.md) mají vlastní řadu **VU** (formát `{YY}31{NNNNNN}`, štítek *výzva k úhradě*),
takže jejich čísla ani variabilní symboly se nepletou s fakturami. Výzva může mít jen řadu výzev a faktura jen řadu
faktur.

## Řada přijatých dokladů

Přijaté faktury a účtenky dostávají při zaevidování vlastní **interní číslo** z řady **PF** (formát `{YY}21{NNNNNN}`,
štítek *přijaté doklady*) podle data přijetí. Číslo dokladu od dodavatele se eviduje zvlášť. Formát řady PF upravíte
stejně jako u faktur; řada vydaných a přijatých dokladů se po založení nemění.
