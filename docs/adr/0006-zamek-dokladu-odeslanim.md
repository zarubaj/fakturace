# 0006 – Neměnnost dokladu se váže na odeslání, ne na vystavení

**Stav:** přijato

Zamykat obsah dokladu už okamžikem vystavení je nepraktické. Uživatel po vystavení často najde
překlep nebo špatnou položku dřív, než fakturu pošle; jedinou cestou by bylo storno a nová faktura s dalším číslem.
Neměnnost se proto váže na odeslání:

- **Zámek** (`document.locked_at`) nastaví úspěšné odeslání e-mailem, ruční označení „odesláno“ nebo import.
  Vystavený nezamčený doklad jde upravit; **číslo, číselná řada a variabilní symbol se nemění nikdy** a datum
  vystavení zůstává v období čítače řady, takže číslování ani párování plateb podle VS nejsou dotčeny.
- Odemknutí je výslovná, potvrzovaná a auditovaná akce (`document.unlocked`); historie odeslání zůstává.
- Snapshot dodavatele se při úpravě neobnovuje automaticky (doklad má zůstat tím, co odběratel viděl) – jen na
  tlačítko „Obnovit údaje dodavatele“.
- Všechny tři vrstvy ochrany (entita, Doctrine listener, triggery) zůstávají, jen rozhodují podle zámku; zamčené
  jsou i doklady vystavené před touto změnou (migrace) a převzaté migrací dat.

Alternativy: storno + nová faktura (dosavadní stav; zbytečně spotřebovává čísla a mate odběratele) a dobropisy
(mimo rozsah neplátce DPH). Podrobnosti: [emaily.md](../tech/emaily.md).
