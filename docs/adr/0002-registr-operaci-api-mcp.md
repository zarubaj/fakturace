# 0002 – Jeden registr operací pro REST i MCP

**Stav:** přijato

REST endpointy a MCP tools jsou definované jednou (`app/Adapter/Api/ApiOperations.php`): metoda + cesta,
název toolu, parametry cesty, vstup (`Shape`), handler volající službu, výstupní DTO, anotace. Z toho vzniká
směrování REST, registrace toolů v `mcp/sdk`, JSON Schema i OpenAPI. Vstupy validuje služba (stejně pro web,
REST i MCP), takže adaptéry neobsahují logiku a nemohou se rozejít.
