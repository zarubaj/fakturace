# 0009 – Registrace k DPH jako intervaly, režim dokladu podle stavu k DUZP

**Stav:** přijato, implementováno

Původní model měl na firmě příznaky `vat_payer`, `vat_identified_person` a `vat_payer_since` (v UI zamčené). Plátcovství ale
vzniká a zaniká k určitému dni (povinná registrace den po překročení obratu nebo od 1. ledna, dobrovolná registrace,
zrušení registrace, opětovná registrace, identifikovaná osoba → plátce) a o režimu dokladu rozhoduje den
uskutečnění zdanitelného plnění, ne datum vystavení ani „aktuální stav“ firmy.

**Rozhodnutí**

- Tabulka `company_vat_registration` – intervaly `payer` / `identified` od–do (konec NULL = trvá), DIČ a zdaňovací
  období na interval. Intervaly se nepřekrývají, mezera = neplátce. Stav k datu určuje jediné místo
  `Company::vatStatusAt()`; příznaky firmy a `Company::isVatPayer()` jsou zrušené.
- Vydaný doklad dostane režim DPH a snapshot stavu (`document.supplier_vat_status`, DIČ registrace) podle stavu
  **k DUZP** (výzva a koncept bez DUZP: k datu vystavení). Režim se přepočítá při každé úpravě konceptu i při
  vystavení s jiným DUZP (faktura z výzvy = den úhrady), takže hranice registrace se řeší pravidlem, ne automatikou.
- Změna registrace, která by změnila režim už vystaveného dokladu, se **odmítne** (výčet dokladů) – doklad s chybným
  režimem je daňové riziko; žádné „uložit s varováním“.
- Datum registrace zadává uživatel; Registr plátců DPH (SOAP Finanční správy) DIČ jen ověřuje, datum nevrací.

**Zvažované alternativy**

- *Příznak plátce + datum od na firmě* – neumí zrušení a opětovnou registraci ani IO → plátce; historické doklady by
  se vyhodnocovaly podle dnešního stavu.
- *Stav jen jako snapshot na dokladu bez historie na firmě* – výchozí hodnoty, kontrola kolizí, import ISDOC,
  přehled DPH a limity by neměly z čeho vycházet.

**Důsledky:** `vatStatusAt()` volají kalkulace (doklad, výzva, pravidelný doklad, import, přijaté doklady – odpočet
jen v plátcovství, reporty – limity); API `update_company_settings` pole plátce nezná; hashe starších dokladů zůstávají
platné, nové klíče (`supplierVatStatus`, `vatSummary`, `vatTotalNative`, `correction`) se do `canonicalData()` přidávají
jen s nevýchozí hodnotou.
