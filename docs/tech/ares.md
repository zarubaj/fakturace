# ARES – údaje subjektu podle IČO

Předvyplnění firmy (registrace, nová firma, nastavení) a odběratele (kontakt, inline odběratel v editoru faktury)
z registru ARES Ministerstva financí. Nic se automaticky neukládá – formulář se jen vyplní a uživatel údaje potvrdí.

- Aplikace: `Application\Registry\LookupBusinessRegistryQuery` (kontrola IČO včetně kontrolní číslice, scope
  `contacts:read`), rozhraní `BusinessRegistry`, výstup `RegistrySubjectDto`.
- Infrastruktura: `Infrastructure\Registry\AresBusinessRegistry` – REST API
  `https://ares.gov.cz/ekonomicke-subjekty-v-be/rest/ekonomicke-subjekty/{ico}` (bez klíče), timeout 5 s,
  cache 24 h (i „nenalezeno“); HTTP 404 = subjekt neexistuje, jiná chyba = `registry.unavailable`.
- Mapování (`AresSubjectMapper`): ulice + č. p./č. o. (obec bez ulic: část obce + č. p., č. ev.), u Prahy
  městský obvod („Praha 6“), PSČ „160 00“, právní forma 100–110 = fyzická osoba, DIČ, `vatRegistered` podle
  registrace DPH, `active` podle data zániku, text zápisu v OR ze spisové značky (`C 12345/MSPH` →
  „…vedeném Městským soudem v Praze, oddíl C, vložka 12345.“, soudy v `lang/ui.cs.neon` `ares.court`).
- Web: signál `aresLookup!` (`SecuredPresenter`, v registraci `SignPresenter` – jen s rozpracovanou registrací),
  tlačítko u pole s volbou `ares` (`FormFactory`, šablona `aresInput` v `@fields.latte`), `assets/js/ares.ts` doplní
  pole téhož formuláře (i s prefixem kontejneru, např. `customer[name]`).
- API / MCP: `GET /api/v1/registry/subjects?ico=` = tool `lookup_business_registry` (read-only).
- Testy a E2E používají `tests/Toolkit/FixtureBusinessRegistry` s odpověďmi v `tests/Fixtures/ares/<ico>.json`
  (vymyšlené subjekty ve skutečném tvaru API; IČO `11111119` simuluje nedostupný ARES).
