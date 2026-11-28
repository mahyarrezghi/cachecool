#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/../.."

dest="${BACKUP_DIR:-backups}"
stamp="$(date +%Y%m%d-%H%M%S)"
host_uid="$(id -u)"
host_gid="$(id -g)"

umask 077
mkdir -p "$dest"
chmod 700 "$dest"

docker compose exec -T mariadb sh -c \
    'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines --events "$MARIADB_DATABASE"' \
    | gzip > "$dest/db-${stamp}.sql.gz"

# Volumes and files written by root (app storage, Traefik ACME state) are read
# through a short-lived root container. The archive is chowned back to the
# invoking user so the backup can be copied off the host without sudo.
docker run --rm \
    -e HOST_UID="$host_uid" \
    -e HOST_GID="$host_gid" \
    -e NAME="storage-${stamp}.tar.gz" \
    -v cachecool_app_storage:/data:ro \
    -v "$(pwd)/${dest}:/backup" \
    alpine sh -c 'umask 077; tar czf "/backup/$NAME" -C /data .; chown "$HOST_UID:$HOST_GID" "/backup/$NAME"'

docker run --rm \
    -e HOST_UID="$host_uid" \
    -e HOST_GID="$host_gid" \
    -e NAME="static-${stamp}.tar.gz" \
    -v cachecool_app_static:/data:ro \
    -v "$(pwd)/${dest}:/backup" \
    alpine sh -c 'umask 077; tar czf "/backup/$NAME" -C /data .; chown "$HOST_UID:$HOST_GID" "/backup/$NAME"'

docker run --rm \
    -e HOST_UID="$host_uid" \
    -e HOST_GID="$host_gid" \
    -e NAME="maildata-${stamp}.tar.gz" \
    -v cachecool_maildata:/data:ro \
    -v "$(pwd)/${dest}:/backup" \
    alpine sh -c 'umask 077; tar czf "/backup/$NAME" -C /data .; chown "$HOST_UID:$HOST_GID" "/backup/$NAME"'

docker run --rm \
    -e HOST_UID="$host_uid" \
    -e HOST_GID="$host_gid" \
    -e NAME="config-${stamp}.tar.gz" \
    -v "$(pwd):/src:ro" \
    -v "$(pwd)/${dest}:/backup" \
    alpine sh -c 'umask 077; tar czf "/backup/$NAME" -C /src .env templates deploy/bind/zones deploy/bind/generated deploy/bind/rndc.key deploy/bind/acme.key deploy/mailserver/config deploy/traefik/acme; chown "$HOST_UID:$HOST_GID" "/backup/$NAME"'

find "$dest" -type f -mtime +14 -delete

echo "Backup written to ${dest}/ (db, storage, static, mail, config)."
