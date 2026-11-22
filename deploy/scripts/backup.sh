#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/../.."

dest="${BACKUP_DIR:-backups}"
stamp="$(date +%Y%m%d-%H%M%S)"

mkdir -p "$dest"

docker compose exec -T mariadb sh -c \
    'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines --events "$MARIADB_DATABASE"' \
    | gzip > "$dest/db-${stamp}.sql.gz"

docker run --rm \
    -v cachecool_app_storage:/data:ro \
    -v "$(pwd)/${dest}:/backup" \
    alpine tar czf "/backup/storage-${stamp}.tar.gz" -C /data .

docker run --rm \
    -v cachecool_app_static:/data:ro \
    -v "$(pwd)/${dest}:/backup" \
    alpine tar czf "/backup/static-${stamp}.tar.gz" -C /data .

docker run --rm \
    -v cachecool_maildata:/data:ro \
    -v "$(pwd)/${dest}:/backup" \
    alpine tar czf "/backup/maildata-${stamp}.tar.gz" -C /data .

tar czf "$dest/config-${stamp}.tar.gz" \
    .env \
    templates \
    deploy/bind/zones \
    deploy/bind/generated \
    deploy/bind/rndc.key \
    deploy/bind/acme.key \
    deploy/mailserver/config \
    deploy/traefik/acme

find "$dest" -type f -mtime +14 -delete

echo "Backup written to ${dest}/ (db, storage, static, mail, config)."
