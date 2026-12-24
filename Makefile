# Vývojové prostředí v Dockeru – návod v docs/tech/provoz.md
COMPOSE = docker compose
EXEC = $(COMPOSE) exec -u www-data app
EXEC_T = $(COMPOSE) exec -T -u www-data app
NODE = $(COMPOSE) run --rm --no-deps node
TEST = $(COMPOSE) --profile test

.PHONY: up down bash install migrate migration seed seed-reset console assets assets-dev test check e2e docs keys check-config

## Spuštění (aplikace, MySQL); bez buildu frontendu ho sestaví
up: check-config
	$(COMPOSE) up -d --build
	@test -f www/build/.vite/manifest.json || $(MAKE) assets

down:
	$(TEST) down

bash:
	$(EXEC) bash

## Závislosti PHP a JS
install:
	$(EXEC) composer install --no-interaction
	$(NODE) npm ci --no-audit --no-fund

## Migrace DB (fakturace)
migrate:
	$(EXEC_T) php bin/console migrations:migrate --no-interaction

## Nová migrace z rozdílu mapování a DB
migration:
	$(EXEC_T) php bin/console migrations:diff --no-interaction

## Ukázková data (účet demo@example.invalid / demo-heslo-123, faktury, výdaje a platby za 20 měsíců zpět)
seed:
	$(EXEC_T) php bin/console app:seed

## Demo účet smazat a vygenerovat znovu (make seed-reset MONTHS=12)
seed-reset:
	$(EXEC_T) php bin/console app:seed --reset --months=$(or $(MONTHS),20)

## Příkaz konzole: make console CMD="pdf:regenerate --missing"
console:
	$(EXEC_T) php bin/console $(CMD)

## Klíče OAuth (RS256) do config/keys a šifrovací klíč
keys:
	$(EXEC_T) php bin/console oauth:keys

## Frontend (Vite) do www/build
assets:
	$(NODE) sh -c 'npm ci --no-audit --no-fund && npm run build'

## Vite dev server (HMR) za Traefikem
assets-dev:
	$(COMPOSE) run --rm --no-deps node sh -c 'npm ci --no-audit --no-fund && npm run dev'

## Unit a integrační testy (DB fakturace_test_N)
test:
	$(EXEC_T) composer tester

## Lint, PHPStan (level 8 + vrstvy), coding standard, testy, TypeScript + ESLint
check:
	$(EXEC_T) composer check
	$(NODE) sh -c 'npx tsc --noEmit && npx eslint assets'

## E2E (Playwright) proti instanci app-e2e s DB fakturace_e2e
e2e:
	@test -f www/build/.vite/manifest.json || $(MAKE) assets
	$(TEST) up -d app-e2e playwright
	$(TEST) exec -T -u www-data app-e2e rm -rf var/temp/cache
	$(TEST) exec -T -u www-data app-e2e php tests/e2e/reset-db.php
	$(TEST) exec -T playwright sh -c 'test -d node_modules/@playwright/test || npm ci --no-audit --no-fund'
	$(TEST) exec -T playwright npx playwright test $(ARGS)

## Screenshoty pro uživatelskou nápovědu (docs/user/screenshots) + kontrola odkazů v docs
docs:
	$(MAKE) e2e ARGS="screenshots.spec.ts"
	$(EXEC_T) php tests/check-doc-links.php

check-config:
	@test -f docker-compose.yml || { echo "Chybí docker-compose.yml – cp docker/docker-compose.traefik.example.yml docker-compose.yml" >&2; exit 1; }
	@test -f config/local.neon || { echo "Chybí config/local.neon – cp config/local.example.neon config/local.neon" >&2; exit 1; }
