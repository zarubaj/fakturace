# Přijaté doklady

V menu **Finance → Přijaté doklady** evidujete faktury a účtenky od dodavatelů – nákupy, služby, software…
Z nich se počítají výdaje (statistiky, peněžní deník) a jejich úhrady párujete s bankou.

![Přijaté doklady](screenshots/prijate-doklady--seznam.png)

## Nový doklad

**Nový doklad** založí přijatou fakturu, **Účtenka** zjednodušený doklad (bez čísla dodavatele a splatnosti,
datum nákupu).

![Editor přijatého dokladu](screenshots/prijate-doklady--editor.png)

- **Dodavatel** z kontaktů, nebo ručně (název, IČO, adresa). Účet dodavatele pro úhradu se doplní z kontaktu;
  jiný účet zadáte v části *Bankovní spojení dodavatele a symboly*.
- **Číslo dokladu dodavatele** – evidenční číslo z faktury (povinné u faktury; bude potřeba pro kontrolní hlášení).
- **Data**: *Vystaveno*, *DUZP* (datum uskutečnění plnění, prázdné = vystavení), *Přijato* (kdy jste doklad dostali)
  a *Splatnost*. DUZP nemůže být po datu přijetí.
- **Položky s DPH**: cena za jednotku a **sazba** (21 %, 12 %, 0 %, *mimo DPH*). Přepínač **Ceny včetně DPH** –
  zadáváte částky z účtenky s daní a základ se dopočítá (součet sedí přesně na doklad).
- **Kategorie** (např. *Software a služby online*), u položky může být jiná (odkaz **Více**). **Daňově uznatelný** se
  řídí kategorií, u konkrétního dokladu ho můžete přepsat (např. reprezentace = nedaňový výdaj).
- **Celkem podle dokladu** – částka k úhradě z dokladu dodavatele; když se od výpočtu liší o víc než 1 Kč,
  detail upozorní (dodavatelé zaokrouhlují DPH různě).
- Část **DPH pro plátce** (nárok na odpočet, poměrný odpočet, samovyměření) se zatím jen ukládá.
- **Cizí měna**: měna a kurz jako u faktury ([Faktura v cizí měně](faktury.md#faktura-v-cizí-měně)).

## Přílohy (scan, originál)

K dokladu přiložte originál – PDF od dodavatele nebo fotku účtenky (**Přílohy** v editoru, nebo **Přidat přílohu**
v detailu). Podporované jsou PDF, JPG a PNG do 10 MB, nejvýš 10 souborů; fotky z iPhonu (HEIC) a obrázky AVIF či WebP
se převedou na JPG, pokud to server umí – které formáty přijme, uvádí nápověda pod polem pro soubory. První příloha je **náhled** vedle údajů dokladu, jinou nastavíte
ikonou oka. Faktura bez přílohy má v detailu upozornění.

## Import z ISDOC

Elektronické faktury od dodavatelů (ISDOC, ISDOCX, ZIP) převezmete tlačítkem **Import ISDOC** v seznamu přijatých
dokladů ([Migrace dat](migrace.md) se směrem *přijaté faktury*). Odběratelem v souboru musí být vaše firma.
Dodavatel se najde v kontaktech podle IČO (nebo se založí i s bankovním účtem), doklad se rovnou zaeviduje do řady PF
s položkami a sazbami DPH ze souboru a původní soubor je jeho příloha. Opakovaný import stejné faktury (IČO dodavatele
+ číslo dokladu) se přeskočí.

## Rozpracovaný a zaevidovaný doklad

- **Uložit rozpracovaný** – doklad čeká **ke schválení** (třeba když ho do aplikace poslal AI asistent přes MCP
  s údaji vytěženými ze scanu). Do statistik a peněžního deníku se nepočítá. Seznam nahoře upozorní, kolik
  dokladů čeká.
- **Uložit a zaevidovat** (nebo **Zaevidovat** v detailu) – zkontroluje náležitosti a přidělí **interní číslo**
  z řady **PF** (např. 2621000001). Zaevidovaný doklad můžete dál upravovat, každá změna je v historii.
- **Storno** (Další akce) – doklad bez úhrad zůstane s číslem, ale nepočítá se. **Smazat** jde doklad bez úhrad.

![Detail přijatého dokladu](screenshots/prijate-doklady--detail.png)

## Úhrada

**Zaplatit** v detailu zaznamená úhradu (předvyplní se zbývající částka). Má-li dodavatel IBAN (z kontaktu nebo
zadaný účet), detail ukáže **QR platbu** – naskenujete ji v bankovní aplikaci (částka, účet, VS a číslo dokladu jako zpráva).
**Účtenka placená hotově** se při zaevidování rovnou uhradí datem nákupu; placenou kartou spárujete s pohybem v bance. **Datum úhrady je datum výdaje** v daňové
evidenci. U dokladu v cizí měně zadejte i částku **strženou v Kč**. Úhrady z bankovního výpisu se k přijatým
dokladům párují v [Bance](banka.md).
