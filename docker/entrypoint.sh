#!/bin/sh
# Start kontejneru Fakturace. Režim podle příkazu (CMD / `command:` ve stacku):
#   apache2-foreground (výchozí) – web: klíče OAuth vygeneruje jen poprvé, migrace DB při RUN_MIGRATIONS=1, Apache
#   migrate                     – jen migrace DB a konec (Swarm / CI krok před nasazením; replikám RUN_MIGRATIONS=0)
#   scheduler                   – plánovač: recurring:run hned a pak každých SCHEDULER_INTERVAL s (výchozí 3600;
#                                 běh je idempotentní a dožene zmeškané dny), bez Apache
#   console <příkaz> …          – bin/console jako www-data (např. `console oauth:keys`, `console user:add …`)
# Hesla DB jdou předat souborem (DB_PASSWORD_FILE … – Docker secrets), načte je aplikace (App\Bootstrap).
set -e
cd /var/www/html

mkdir -p var/log var/temp var/sessions var/storage var/mcp-sessions config/keys
chown -R www-data:www-data var
# config/keys: soubory můžou být Docker secrets (jen pro čtení, uid 33) – ty se nemění
chown www-data:www-data config/keys
find config/keys -maxdepth 1 -type f ! -user www-data -exec chown www-data:www-data {} + 2>/dev/null || true

as_www() {
	setpriv --reuid=www-data --regid=www-data --init-groups "$@"
}

keys_present() {
	[ -f config/keys/oauth-private.key ] && [ -f config/keys/oauth-public.key ] && [ -f config/keys/oauth-encryption.key ]
}

migrate() {
	# DB může startovat pomaleji než aplikace
	tries=0
	until as_www php bin/console migrations:migrate --no-interaction --allow-no-migration; do
		tries=$((tries + 1))
		if [ "$tries" -ge "${DB_WAIT_TRIES:-30}" ]; then
			echo "fakturace: migrace selhaly (DB nedostupná?)" >&2
			exit 1
		fi
		echo "fakturace: čekám na DB ($tries)…"
		sleep 2
	done
}

case "${1:-}" in
	migrate)
		migrate
		exit 0
		;;
	scheduler)
		# šifrovací klíč (hesla SMTP, TOTP) musí být stejný jako u webu – vlastní by nic nerozšifroval
		if ! keys_present; then
			echo "fakturace: plánovač potřebuje klíče z config/keys (stejné jako web – secrets nebo sdílený svazek)" >&2
			exit 1
		fi
		echo "fakturace: plánovač, recurring:run každých ${SCHEDULER_INTERVAL:-3600} s"
		# docker stop posílá STOPSIGNAL z php:apache (SIGWINCH = šetrné ukončení Apache), Swarm totéž
		trap 'exit 0' TERM INT WINCH
		while :; do
			as_www php bin/console recurring:run || echo "fakturace: recurring:run skončil chybou (detail v UI a auditu)" >&2
			sleep "${SCHEDULER_INTERVAL:-3600}" &
			wait $!
		done
		;;
	console)
		shift
		exec setpriv --reuid=www-data --regid=www-data --init-groups php bin/console "$@"
		;;
esac

if [ ! -f config/keys/oauth-private.key ]; then
	# jen poprvé a jen do perzistentního místa (svazek) – nový šifrovací klíč = nečitelná hesla SMTP a TOTP
	echo "fakturace: generuji klíče OAuth do config/keys"
	as_www php bin/console oauth:keys
elif ! keys_present; then
	echo "fakturace: config/keys je neúplný (oauth-private.key, oauth-public.key, oauth-encryption.key)" >&2
	exit 1
fi

if [ "${RUN_MIGRATIONS:-1}" = "1" ]; then
	migrate
fi

exec docker-php-entrypoint "$@"
