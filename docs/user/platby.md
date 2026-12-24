# Platby a stav úhrady

Platbu zaznamenáte v detailu vystavené faktury tlačítkem **Přidat platbu** (datum, částka, účet, poznámka):

![Přidání platby](screenshots/platby--pridat.png)

Stav úhrady se počítá z plateb:

| Stav | Kdy |
| --- | --- |
| nezaplaceno | bez plateb |
| částečně | uhrazeno méně než celková částka |
| zaplaceno | uhrazeno přesně |
| přeplaceno | uhrazeno víc (aplikace upozorní) |

![Částečně zaplacená faktura](screenshots/platby--castecne.png)

- **Označit jako zaplacené** zaznamená platbu zbývající částky s dnešním datem.
- Smazáním platby (ikona koše) se stav úhrady přepočítá zpět.
- Stornovanou fakturu nelze zaplatit.

## Faktura v cizí měně

U faktury v cizí měně zadáte **Částku** v měně faktury (předvyplní se celý nedoplatek) a **Připsáno v Kč** –
kolik vám skutečně přišlo na korunový účet. Tato částka v Kč se počítá do příjmů (Daňový přehled, statistiky);
kurz ČNB se v tom případě nepoužije. Pokud pole **Připsáno v Kč** necháte prázdné (např. platba na účet v eurech),
přepočte se částka kurzem ČNB ke dni úhrady. U plateb v cizí měně ukazuje detail faktury pod částkou i hodnotu v Kč.

## Platby z bankovního výpisu

Platby nemusíte zadávat ručně: po importu výpisu v [Bance](banka.md) se příchozí platby přiřadí k fakturám
podle variabilního symbolu a částky. Taková platba má na faktuře štítek **z výpisu**; smazat ji jako ruční platbu
nejde – přiřazení zrušíte v detailu pohybu v Bance.
