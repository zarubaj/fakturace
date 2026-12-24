# Odesílání faktur e-mailem

Fakturu odešlete odběrateli přímo z aplikace – z vašeho vlastního e-mailu přes SMTP server vašeho poskytovatele,
s PDF v příloze a textem ze šablony, kterou si upravíte. Odesláním se faktura **zamkne**: její obsah už nejde
měnit, dokud ji výslovně neodemknete.

## Nastavení SMTP

**Nastavení → E-maily.** Nová firma má odesílání vypnuté – zaškrtněte **Odesílání zapnuto** a vyplňte server, port a zabezpečení podle návodu vašeho poskytovatele (Seznam, Google,
Microsoft, hosting…), přihlašovací jméno a heslo, e-mail a jméno odesílatele. Heslo se ukládá zašifrované a nikde
se nezobrazuje; prázdné pole při další úpravě heslo nemění. **Posílat skrytou kopii odesílateli** vám uloží kopii
každého odeslaného e-mailu do vaší schránky.

![Nastavení SMTP](screenshots/nastaveni-emaily--smtp.png)

Po uložení klikněte na **Odeslat zkušební e-mail** – pošle se na váš přihlašovací e-mail a výsledek posledního testu
zůstane zobrazený nad formulářem. Bez funkčního nastavení tlačítko **Odeslat e-mailem** u faktury vede sem.

Každá firma vašeho účtu má vlastní nastavení (jiný odesílatel, jiný server).

## Šablony e-mailů

Pod nastavením SMTP jsou šablony faktur – **Vystavení dokladu**, **Uhrazení dokladu**, **Upomínka na úhradu**
a **Storno dokladu** – a šablony [výzev k úhradě](vyzvy-k-uhrade.md): **Výzva k úhradě**, **Připomínka výzvy po
splatnosti**, **Zrušení výzvy** a **Faktura po úhradě výzvy** (poděkování za úhradu s fakturou v příloze); plátce DPH má navíc
šablonu **Opravný daňový doklad** ([DPH](dph.md#opravný-daňový-doklad)). Nová firma má připravené výchozí texty (HTML i textovou verzi); každou šablonu můžete upravit
(předmět, text e-mailu, textová verze pro klienty bez HTML, zda přiložit PDF) a kdykoli vrátit na výchozí. Text
e-mailu upravujete ve **vizuálním editoru** (tučné písmo, odkazy, seznamy, tabulky); tlačítkem **Zdroj** v jeho liště
přepnete na HTML kód. Stejný editor je i v dialogu odeslání faktury.

![Šablona e-mailu](screenshots/nastaveni-emaily--sablona.png)

Výchozí šablony mají grafickou podobu e-mailu: barevnou hlavičku s názvem firmy, zvýrazněný box s částkou,
splatností a variabilním symbolem, tabulku položek, **QR platbu** a patičku s kontaktem. QR kód je vložený přímo
v e-mailu (ne jako odkaz na web), zobrazí ho Gmail, Outlook i Apple Mail; objeví se jen u faktur s IBAN a způsobem
úhrady s QR platbou.

V textu používejte **zástupné symboly** ve tvaru `{{klíč}}` – seznam je vedle editoru a kliknutím se vloží na
pozici kurzoru: číslo faktury, variabilní symbol, částky, data, číslo účtu a IBAN, název odběratele a vaší firmy,
`{{items}}` pro tabulku položek a `{{qr}}` pro obrázek QR platby. **Náhled** vykreslí šablonu nad vaší poslední
vystavenou fakturou (nebo ukázkovými daty), ještě než ji uložíte; tlačítkem **Poslat náhled na …** si ji pošlete na
svůj přihlašovací e-mail a zkontrolujete, jak vypadá ve vašem poštovním klientovi. Neznámý symbol šablonu uložit nedovolí.

## Odeslání faktury

V detailu vystavené faktury klikněte na **Odeslat e-mailem**. Dialog je předvyplněný:

- **Šablona** podle stavu faktury (zaplacená → uhrazení, po splatnosti → upomínka, stornovaná → storno, jinak
  vystavení); po změně šablony klikněte na **Načíst text ze šablony**.
- **Komu** – [fakturační e-maily kontaktu](kontakty.md), případně e-mail kontaktu nebo odběratele na faktuře.
  Více adres oddělte čárkou; můžete doplnit kopii a skrytou kopii.
- **Předmět a text** ze šablony – pro tento jeden e-mail je můžete libovolně upravit.
- **Přiložit PDF faktury** – příloha `faktura-<číslo>.pdf`.

![Odeslání faktury](screenshots/faktura-detail--odeslat.png)

Stejný e-mail (stejní příjemci, předmět, text i příloha) se během jedné hodiny neodešle podruhé – chrání to před
dvojím kliknutím nebo opakovaným odesláním. Aplikace zobrazí, kdy e-mail odešel; když potřebujete poslat znovu
hned, změňte příjemce, předmět nebo text. Neúspěšný pokus (chyba serveru) se nepočítá. Totéž platí pro zkušební
e-mail a odeslání náhledu šablony.

Po odeslání faktura dostane štítek **Odesláno** s datem a ikonu zámku. Karta **Odeslání** v detailu ukazuje historii:
každý e-mail (i neúspěšný pokus s chybou serveru), ruční označení a převzetí migrací; ikona oka u e-mailu otevře
dialog s přesně odeslaným obsahem (příjemci, předmět, HTML i textová verze). Když SMTP server odeslání odmítne, faktura zůstane neodeslaná a odemčená a chyba se zobrazí.

Fakturu, kterou jste poslali mimo aplikaci (jiným e-mailem, poštou, předali osobně), **označte jako odeslanou** –
zadáte datum a poznámku a faktura se zamkne stejně jako po odeslání.

## Úprava vystavené faktury a zámek

Dokud fakturu neodešlete, můžete ji i po vystavení **upravit** – opravit překlep, položku, splatnost nebo odběratele.
Číslo, číselná řada a variabilní symbol zůstávají a datum vystavení musí zůstat ve stejném roce řady (převzatá faktura
s číslem mimo vaše řady toto omezení nemá). Po uložení se
vytvoří nové PDF a nový otisk obsahu. Údaje vaší firmy (název, adresa, účet) se do faktury znovu nenačítají; pokud
jste je mezitím změnili a chcete je mít i na této faktuře, použijte **Obnovit údaje dodavatele**.

Odeslaná faktura je zamčená. Potřebujete-li ji přesto upravit, klikněte na **Odemknout pro úpravy** a potvrďte –
dialog připomene, kdy byla odeslána. Odemknutí se zapíše do historie faktury; po úpravě fakturu znovu odešlete
nebo označte jako odeslanou, tím se opět zamkne.

![Odemknutí faktury](screenshots/faktura-detail--odemknout.png)

Faktury převzaté [migrací](migrace.md) jsou odeslané a zamčené automaticky. Stornovanou fakturu upravit nejde,
e-mail o stornu jí ale poslat můžete.

## Seznam a přehled

V seznamu faktur filtr **Odeslání** ukáže jen neodeslané nebo jen odeslané faktury; ikona obálky v řádku rozlišuje
odeslané (zelená) a neodeslané. Přehled ukazuje počet neodeslaných vystavených faktur.
