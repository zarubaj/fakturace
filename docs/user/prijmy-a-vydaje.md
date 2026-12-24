# Příjmy a výdaje a peněžní deník

**Finance → Příjmy a výdaje** ukazuje, kolik jste vydělali a utratili a za co – podle kategorií a měsíců. Počítá se
**peněžním principem** jako v daňové evidenci: rozhoduje **datum úhrady**, ne datum vystavení dokladu, a částka
v korunách, která skutečně přišla nebo odešla.

![Příjmy a výdaje](screenshots/prijmy-a-vydaje--prehled.png)

## Co se počítá

- **Úhrady vydaných faktur** = příjmy, **úhrady přijatých dokladů** = výdaje (u přijatých celá částka včetně DPH –
  pro neplátce je DPH součástí výdaje). Úhrada se rozpočítá na kategorie položek dokladu poměrně k jejich částkám,
  takže částečná úhrada faktury s více kategoriemi se rozdělí.
- **Platby bez dokladu** zařazené v [Bance](banka.md) do kategorie (pojistné, daň, poplatky, osobní výběry a vklady).
- **Daňový režim** kategorie určuje sloupec: *daňový*, *nedaňový* (pojistné OSVČ, daň z příjmů, reprezentace;
  osobní výběr a vklad), *průběžná položka* (převod mezi vlastními účty – v součtech příjmů a výdajů se nepočítá).
  Přijatý doklad může mít u sebe přepsanou uznatelnost (např. reprezentace = nedaňový výdaj).
- Pohyby na účtu **bez dokladu a bez kategorie** se nepočítají – přehled na ně upozorní (**Zařadit v Bance**).
- Rozpracované (neschválené) přijaté doklady a neuhrazené doklady se nepočítají.

Dlaždice nahoře ukazují **daňové příjmy**, **daňové výdaje** a jejich rozdíl. Je to orientační výsledek podle
skutečných výdajů – [Daňový přehled](danovy-prehled.md) počítá daň s paušálními výdaji a skutečné výdaje ukazuje jen
pro srovnání. Klik na kategorii otevře peněžní deník s jejími řádky.

## Peněžní deník

Záložka **Peněžní deník** je chronologický seznam všech úhrad a zařazených plateb se sloupci *příjem daňový, příjem
nedaňový, výdaj daňový, výdaj nedaňový, průběžná položka* a součty. Filtrovat jde podle roku, měsíce, kategorie
a účtu (i pokladny). Pohyby k zařazení jsou zvýrazněné a v součtech nejsou.

![Peněžní deník](screenshots/prijmy-a-vydaje--denik.png)

- **CSV** – pro účetní nebo Excel (středník, desetinná čárka, UTF-8).
- **PDF** – k tisku nebo archivaci na konci roku (na šířku, se součty).
