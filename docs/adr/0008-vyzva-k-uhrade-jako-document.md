# 0008 – Výzva k úhradě v tabulce `document`, mimo všechny reporty

**Stav:** přijato, implementováno

Výzva k úhradě je neúčetní a nedaňový podklad k platbě, po jehož
úhradě se automaticky vystaví faktura. Výzva je strukturou z velké části faktura (hlavička, položky, kalkulátor,
snapshoty stran a banky, číslo a VS z řady, zámek odesláním, úprava nezamčené, smazání s vrácením čísla, PDF a hash,
měny, štítky, kategorie, e-maily, platby a párování s bankou). Proto je to **tatáž tabulka `document`** s typem
`proforma` (`DocumentType::Proforma`, ENUM i univerzální číselné řady s ním počítají), stejně jako přijaté
doklady v [ADR 0007](0007-prijaty-doklad-jako-document.md).

**Zvažovaná alternativa – samostatná tabulka `payment_request`.** Výhodou by byla izolace od reportů danou schématem,
užší tabulka bez sloupců přijatých dokladů a DUZP a vlastní stavy bez větvení v entitě `Document`. Zamítnuto, protože:

- na `document_id` visí `payment`, `document_item`, `document_delivery`, `document_attachment`, PDF (`stored_file`),
  audit a triggery neměnnosti – vše by se muselo zdvojit nebo převést na polymorfní vazbu bez skutečného FK;
- převod plateb z uhrazené výzvy na fakturu je v jedné tabulce `UPDATE payment SET document_id` (vazba na bankovní
  pohyb zůstává); mezi tabulkami by platba přecházela i se stavem párování;
- `PaymentMatcher`, kandidáti, přiřazení pohybu, učení protiúčtu, šablony a odeslání e-mailů, PDF služba, DTO
  a editor by se rozdvojily;
- stejná otázka by pak vyvstala u dalších typů (dobropis, nabídka, objednávka).

**Důsledky a pravidla**

- Výzva **nevstupuje do žádného reportu** (statistiky, Daňový přehled, peněžní deník, DPH, dashboard, exporty) – ani
  její platby; příjem se projeví až fakturou, na kterou se platby převedou s původním datem úhrady.
- Podmínka „účetní doklad“ je na **jednom místě** (`AccountingDocuments` – SQL fragment / DB view `accounting_document`:
  ne `proforma`, ne koncept, ne smazaný); reportové dotazy ji nesmí psát ručně. Dnešní dotazy s `type = 'invoice'`
  i peněžní deník (typ nefiltruje) se na ni převedou.
- Integrační test „výzvy mimo reporty“: uhrazená i částečně uhrazená výzva bez faktury nezmění Daňový přehled,
  statistiky, deník (CSV i PDF) ani dashboard; každý nový report se do testu přidá.
- Výzva má navenek vlastní aplikační služby a operace API/MCP (`*_payment_request`) nad stejnou entitou; služby
  faktur dostanou výzvu jen výslovně (`DocumentRepository::get(…, type: …)`), aby nešlo výzvu omylem zpracovat
  jako fakturu a naopak.

Podrobnosti: [vyzvy-k-uhrade.md](../tech/vyzvy-k-uhrade.md).
