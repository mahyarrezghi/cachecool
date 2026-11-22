#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/../.."

if [ "${1:-}" = "-h" ] || [ "${1:-}" = "--help" ]; then
    cat <<'EOF'
Usage: ./deploy/scripts/deploy.sh

One-shot first deploy on a fresh VPS. Expects a filled-in .env.
Creates host directories and BIND keys, wires DNS_ACME_KEY, builds and
starts traefik, bind, app, queue, scheduler and mariadb.

Mail is started separately after TLS is live. See docs/vps-docker-deployment.md.
EOF
    exit 0
fi

env_value() {
    grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | tr -d '"' || true
}

command -v docker >/dev/null || { echo "docker is not installed." >&2; exit 1; }
docker compose version >/dev/null 2>&1 || { echo "docker compose v2 is required." >&2; exit 1; }

if [ ! -f .env ]; then
    cp .env.example .env
    echo "Created .env from .env.example."
    echo "Fill in APP_KEY, APP_DOMAIN, SITE_SERVER_IP, DB_*, ACME_EMAIL, then re-run." >&2
    exit 1
fi

missing=0
for key in APP_KEY APP_DOMAIN SITE_SERVER_IP ACME_EMAIL DB_DATABASE DB_USERNAME DB_PASSWORD DB_ROOT_PASSWORD; do
    if [ -z "$(env_value "$key")" ]; then
        echo "Missing ${key} in .env" >&2
        missing=1
    fi
done
[ "$missing" -eq 0 ] || exit 1

if [ "$(env_value APP_ENV)" != "production" ] || [ "$(env_value APP_DEBUG)" != "false" ]; then
    echo "WARNING: APP_ENV should be production and APP_DEBUG=false." >&2
fi

domain="$(env_value APP_DOMAIN)"
if [ "$domain" != "cache.cool" ]; then
    echo "WARNING: deploy/bind/zones/platform/cache.cool.zone is hardcoded for cache.cool." >&2
    echo "Rename the zone and update its SOA/NS/records before going live with ${domain}." >&2
fi

echo "==> Preparing host directories, BIND keys and zone (${domain})"
bash ./deploy/scripts/prepare-host.sh

acme_secret="$(grep -o 'secret "[^"]*"' deploy/bind/acme.key | cut -d'"' -f2)"
if grep -q '^DNS_ACME_KEY=' .env; then
    awk -v k="$acme_secret" '
        $1 == "DNS_ACME_KEY" { print "DNS_ACME_KEY=" k; next }
        { print }
    ' FS='=' OFS='=' .env > .env.tmp
    mv .env.tmp .env
else
    printf '\nDNS_ACME_KEY=%s\n' "$acme_secret" >> .env
fi

echo "==> Building and starting the stack"
docker compose up -d --build traefik bind app queue scheduler mariadb
docker compose ps

echo "==> Waiting for the app to answer (TLS is issued on first handshake)"
ok=0
for _ in $(seq 1 12); do
    if curl -fsS --connect-timeout 5 -o /dev/null "https://${domain}/up"; then
        ok=1
        break
    fi
    sleep 5
done
if [ "$ok" -eq 1 ]; then
    echo "https://${domain} is reachable."
else
    echo "Not reachable yet. Warm the certificate later with: curl -I https://${domain}"
fi

cat <<EOF

Next steps:
  1. Register the first account at https://${domain} (it becomes admin).
  2. Admin -> Settings -> set Sites domain to ${domain}.
  3. Mail (after TLS is live):
       ./deploy/scripts/sync-mail-cert.sh
       docker compose up -d mailserver
       docker compose exec mailserver setup email add hello@${domain}
       docker compose exec mailserver setup config dkim
     Add the DKIM TXT to the platform zone, set MAIL_* in .env, then:
       docker compose up -d --force-recreate app queue scheduler
  4. Daily backup cron:
       30 2 * * * cd $(pwd) && ./deploy/scripts/backup.sh >> /var/log/cachecool-backup.log 2>&1
EOF
