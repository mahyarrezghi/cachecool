#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/../.."

base_domain="${BASE_DOMAIN:-cache.cool}"
mail_domain="${MAIL_DOMAIN:-mail.cache.cool}"
acme_file="${ACME_FILE:-deploy/traefik/acme/acme-dns.json}"
out_dir="${OUT_DIR:-deploy/mailserver/config/ssl}"

if [ ! -f "$acme_file" ]; then
    echo "ACME storage not found: ${acme_file}" >&2
    exit 1
fi

if ! command -v jq >/dev/null 2>&1; then
    echo "jq is required (apt-get install jq)." >&2
    exit 1
fi

mkdir -p "$out_dir"

cert_json="$(jq -c --arg base "$base_domain" '
    [.. | objects | select(has("domain") and has("certificate") and has("key"))]
    | map(select((.domain.main // "") == $base or ((.domain.sans // []) | index("*." + $base))))
    | .[0] // empty
' "$acme_file")"

if [ -z "$cert_json" ] || [ "$cert_json" = "null" ]; then
    echo "No wildcard certificate for *.${base_domain} yet. Warm https://${base_domain} first." >&2
    exit 1
fi

printf '%s' "$cert_json" | jq -r '.certificate' | base64 -d > "$out_dir/${mail_domain}-cert.pem"
printf '%s' "$cert_json" | jq -r '.key' | base64 -d > "$out_dir/${mail_domain}-key.pem"

chmod 600 "$out_dir/${mail_domain}-cert.pem" "$out_dir/${mail_domain}-key.pem"

openssl x509 -in "$out_dir/${mail_domain}-cert.pem" -noout -subject -enddate

echo "Certificate written to ${out_dir}/${mail_domain}-{cert,key}.pem"
