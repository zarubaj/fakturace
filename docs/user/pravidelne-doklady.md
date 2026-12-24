# Pravidelné doklady (předplatné)

![Šablona pravidelného dokladu](screenshots/pravidelny-doklad--detail.png)

**Pravidelný doklad** je šablona, ze které aplikace v nastaveném intervalu sama vystaví doklad – například měsíční
předplatné, roční licenci nebo paušál za podporu. Šablony najdete v menu **Pravidelné doklady**; novou založíte
tlačítkem **Nová šablona**, nebo z detailu faktury či výzvy (**Další akce → Vytvořit pravidelný doklad** – předvyplní
odběratele, položky a začátek po konci období dokladu).

## Co se vystaví

- **Výzva k úhradě** (doporučeno pro předplatné placené předem): odběratel dostane výzvu, po její úhradě aplikace
  vystaví fakturu ([Výzvy k úhradě](vyzvy-k-uhrade.md)).
- **Faktura**: vystaví se rovnou.

Odběratel se při každém vystavení bere **aktuální z kontaktů**, položky a ceny **ze šablony** – změna šablony platí
pro další doklady, vystavené doklady se nemění.

## Plán

- **Interval**: měsíčně, čtvrtletně, pololetně, ročně nebo každé 2 roky.
- **Začátek prvního období** – den v měsíci se drží (u 31. se v kratším měsíci použije poslední den).
- **Konec** (poslední období začíná nejpozději tento den) nebo **nejvýše počet vystavení**; bez nich šablona běží
  bez konce.
- **Vystavení předem** (za nadcházející období, volitelně o několik dní dřív) nebo **pozadu** (za uplynulé období,
  po jeho skončení).
- **Po vystavení**: vystavit, vystavit a **odeslat e-mailem**, nebo jen připravit **koncept** k ruční kontrole.

Každý doklad nese **období plnění** od–do (vytiskne se na PDF). V názvu položek a v poznámkách můžete použít
symboly, které se při vystavení nahradí údaji období:

| Symbol | Příklad |
| --- | --- |
| `{obdobi}` | 1. 4. 2026 – 30. 4. 2026 |
| `{od}`, `{do}` | 1. 4. 2026, 30. 4. 2026 |
| `{mesic}`, `{mesic_cislo}` | duben, 4 |
| `{ctvrtleti}` | Q2 |
| `{rok}` | 2026 |
| `{dalsi_mesic}` | květen |

Například „Předplatné {mesic} {rok}“ → „Předplatné duben 2026“. Symboly se počítají z **období**, ne z data vystavení
– výzva vystavená 27. 3. za duben má „duben“.

## Detail šablony

Detail ukazuje **příštích 6 období** s datem vystavení a textem první položky, **vystavené doklady** a akce:

- **Vystavit nyní** – doklad za příští období hned, mimo plán,
- **Přeskočit období** – příští období se vynechá,
- **Pozastavit / Obnovit**,
- **Upravit** – začátek a interval po prvním vystavení změnit nejde (založte novou šablonu),
- **Smazat** – vystavené doklady zůstanou.

Doklady vystavuje plánovač jednou denně. Když se vystavení nepovede (např. neaktivní odběratel nebo chybějící
číselná řada), šablona ukáže chybu a zkusí to další den; ostatní šablony běží dál. Nezaplacená výzva z předchozího
období další vystavení nezastaví.
