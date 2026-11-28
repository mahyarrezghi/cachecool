# Deploying on a Docker VPS

Production runs as Docker Compose on a small VPS:

- **Traefik** terminates TLS. It issues `cache.cool` + `*.cache.cool` with a Let's Encrypt DNS-01 challenge (RFC2136 updates to BIND) and each verified custom domain with HTTP-01.
- **BIND9** is authoritative for `cache.cool` and for every client domain delegated to `ns1.cache.cool` / `ns2.cache.cool`.
- **app** is the Laravel application on PHP 8.4 + Apache. Apache serves the static page cache from `public/static` directly.
- **mariadb** stores the app data.
- **queue** runs `queue:work`; **scheduler** runs `schedule:work` and the domain sync commands.
- **mailserver** is docker-mailserver (SMTP/IMAP, DKIM, DMARC, SpamAssassin).

## Prerequisites

- A VPS with a public IPv4 (2 vCPU / 4 GB RAM / 40 GB disk recommended) and Docker + Compose v2.
- Ports open: `22`, `53/tcp`, `53/udp`, `80`, `443`, `25`, `143`, `587`, `993`.
- Registrar access for `cache.cool` (nameserver + glue records).
- Provider PTR/rDNS set to `mail.cache.cool`, and outbound port 25 allowed.
- `jq` and `openssl` installed on the host.

## Firewall

Run the host firewall once Docker is installed and SSH key auth works:

```sh
sudo ./deploy/scripts/harden-firewall.sh
```

It enables ufw (deny incoming, allow outgoing), allows only the ports above,
rate-limits SSH with `ufw limit 22/tcp`, and writes a `DOCKER-USER` block into
`/etc/ufw/after.rules`. That second layer is required: Docker publishes ports by
DNAT, which bypasses ufw's `INPUT` chain entirely, so ufw alone cannot filter
`80`, `443`, `25`, `143`, `587`, `993` or `53`.

Because `DOCKER-USER` runs after DNAT, the rules match the *original* destination
port (`--ctorigdstport`). A new mapping such as `-p 8099:80` is therefore dropped
until its host port is added to the script's port list. Re-run the script after
changing `ports:` in `docker-compose.yml`.

To temporarily disable everything, keep an SSH session open and run:

```sh
sudo ufw disable
sudo iptables -F DOCKER-USER
```

## 1. Create the DNS zone and nameservers

On the host, from the project directory:

```sh
cp .env.example .env
# Fill in the production block: SITE_SERVER_IP, DB_*, ACME_EMAIL, etc.

# If this is not a migrated cPanel install, set APP_KEY (paste the output into APP_KEY=):
echo "base64:$(openssl rand -base64 32)"

sudo ./deploy/scripts/prepare-host.sh
```

The script creates runtime directories, generates BIND TSIG keys, and prints the `DNS_ACME_KEY` value. Add that value to `.env`, then make sure `SITE_SERVER_IP` is the VPS public IPv4.

It also replaces `YOUR_VPS_IP` in `deploy/bind/zones/platform/cache.cool.zone`. If you prefer to do it by hand, set the A records for `@`, `ns1`, `ns2`, `mail`, `www` and `*`.

At the registrar:

1. Create **glue/host records** for `ns1.cache.cool` and `ns2.cache.cool` pointing at the VPS IPv4.
2. Set the domain's nameservers to `ns1.cache.cool` and `ns2.cache.cool`.

Both nameservers point at the same VPS (a single point of failure, like the reference setup). A secondary server can be added later.

## 2. Start the stack

`./deploy/scripts/deploy.sh` does this section end to end (prepare host, write
`DNS_ACME_KEY`, build and start). The manual equivalent:

```sh
docker compose up -d --build traefik bind app queue scheduler mariadb
docker compose ps
```

The app entrypoint waits for MariaDB, runs migrations, discovers packages and caches config/routes/views. The first HTTP request to `https://cache.cool` should reach the app. The `mailserver` service is started later, after its certificate is extracted in section 4.

Then:

1. Register the first account. It becomes the admin.
2. Open **Admin → Settings** and set **Sites domain** to `cache.cool`. Until this is saved, customer subdomains use the migration default `dev.cache.cool`.
3. Confirm `https://cache.cool` works and `https://<slug>.cache.cool` serves a site.

If you want to test against Let's Encrypt staging first, set `ACME_CA_SERVER` in `.env` to `https://acme-staging-v02.api.letsencrypt.org/directory`, start the stack, and delete `deploy/traefik/acme/*.json` before switching back to the production CA. Warm the wildcard certificate with `curl -I https://cache.cool`; Traefik issues on the first TLS handshake.

## 3. How client domains work

### Nameserver delegation (primary)

1. Client saves `client.com` under the website's **Custom domain**.
2. Within a minute `domains:sync-dns` writes a zone to `deploy/bind/zones/clients/client.com.zone` and reloads BIND:
   ```
   client.com.        NS  ns1.cache.cool.
                      NS  ns2.cache.cool.
   client.com.    A   VPS_IP
   www.client.com A   VPS_IP
   ```
3. Client sets `ns1.cache.cool` and `ns2.cache.cool` at their registrar. No TXT record is needed.
4. `domains:auto-verify` checks every five minutes. When the nameservers and A record match, the status becomes `awaiting_tls`.
5. `domains:sync-proxy` writes the Traefik router, and `domains:check-tls` triggers/observes the HTTP-01 certificate. The domain becomes `active`.

Only use delegation for new or parked domains. Cachecool becomes authoritative for the **entire** zone, so existing `MX`, SPF/DKIM, DMARC or other subdomains stop resolving. There is no automatic record import (yet).

Removing the custom domain deletes the zone and router automatically.

### TXT fallback (client keeps their DNS)

Clients who do not want to move nameservers can:

1. Point `A`/`AAAA` for the apex and `www` at `SITE_SERVER_IP`.
2. Add a TXT record `_cachecool.client.com` with the token shown in the dashboard.
3. Press **Verify domain now**.

`DOMAIN_NAMESERVERS` must be set (`ns1.cache.cool,ns2.cache.cool`) for the nameserver check; the TXT path works regardless.

### Manual commands

```sh
docker compose exec -u 33 scheduler php artisan domains:sync-dns
docker compose exec -u 33 scheduler php artisan domains:sync-proxy
docker compose exec -u 33 scheduler php artisan domains:auto-verify
docker compose exec -u 33 scheduler php artisan domains:check-tls
docker compose exec -u 33 scheduler php artisan schedule:list
```

BIND config permissions: `deploy/bind/zones/clients` and `deploy/bind/generated` must be writable by uid 33 (the PHP user). `prepare-host.sh` does this.

If you edit the platform zone (`cache.cool`) by hand, freeze it first because it has an ACME journal:

```sh
docker compose exec bind rndc freeze cache.cool
# edit deploy/bind/zones/platform/cache.cool.zone, bump the serial
docker compose exec bind rndc thaw cache.cool
```

## 4. Mail

1. Warm the wildcard certificate (`curl -I https://cache.cool`).
2. Extract it for the mailserver:

   ```sh
   sudo apt-get install -y jq
   ./deploy/scripts/sync-mail-cert.sh
   docker compose up -d mailserver
   ```

   Host cron (daily) keeps it current:

   ```cron
   15 3 * * * cd /opt/cachecool && ./deploy/scripts/sync-mail-cert.sh && docker compose restart mailserver >/dev/null 2>&1
   ```

3. Create the mailbox and DKIM key:

   ```sh
   docker compose exec mailserver setup email add hello@cache.cool
   docker compose exec mailserver setup config dkim
   ```

4. Add the printed DKIM TXT record to the platform zone (freeze/thaw as above), then reload BIND.
5. Set `MAIL_*` in `.env` to `mail.cache.cool:587` with the mailbox credentials, then restart `app` and `queue`.
6. Verify SPF/DKIM/DMARC and send a test message (for example with `swaks` or a mail-tester address).

The app reaches the mailserver over the internal `backend` network using the alias `mail.cache.cool`, so TLS names match without hairpin NAT.

## 5. Queue and scheduler

- `queue` is a long-running `queue:work` container. Restart it after deploying: `docker compose restart queue` (or `docker compose exec -u 33 app php artisan queue:restart`).
- `scheduler` runs `schedule:work`: DNS/proxy sync every minute, auto-verify and TLS checks every five minutes, billing hourly, pruning daily. Logs: `docker compose logs -f scheduler`.
- The tokenised `/cron/<token>` URLs in Admin → Settings → Maintenance still work for manual runs, but are no longer required.

## 6. Backups

Run daily and copy off the VPS:

```cron
30 2 * * * cd /opt/cachecool && ./deploy/scripts/backup.sh >> /var/log/cachecool-backup.log 2>&1
```

The script writes MariaDB dumps, app storage, static cache, mail data, `.env`, zones, BIND keys, mail config and Traefik ACME state to `backups/` and prunes files older than 14 days. `templates/` is intentionally left out because it is tracked in git; restore it with `git pull`.

Restore:

```sh
docker compose up -d mariadb
gunzip -c backups/db-<stamp>.sql.gz | docker compose exec -T mariadb sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'
# restore storage/static/mail tarballs with `docker run --rm -v ...`
```

`public/static` is generated; it can be rebuilt with `php artisan sites:static-cache`.

## 7. Upgrades

```sh
git pull
docker compose build
docker compose up -d
docker compose exec -u 33 app php artisan migrate --force
docker compose exec -u 33 app php artisan queue:restart
```

The entrypoint re-runs `migrate --force`, `package:discover` and `optimize` on start. If you edit template files, run `php artisan templates:scan` (or use Admin → Templates → Refresh). If you change `.env`, restart the services so the cached config is rebuilt: `docker compose up -d --force-recreate app queue scheduler`.

## 8. Cutover from cPanel

1. Lower the DNS TTL on the old cPanel zone to `300` at least 24–48 hours before.
2. Export the database (`mysqldump`), `storage/app/public`, `templates` and `.env`.
3. Import the database into MariaDB and copy the files to the VPS.
4. Run `docker compose up -d`; the app migrates on start.
5. Run `php artisan templates:scan`, `php artisan sites:normalize-asset-urls --dry-run` then apply, and `php artisan sites:static-cache --clear`.
6. Clear the `sessions` table so users sign in again.
7. Move the registrar nameservers to `ns1/ns2.cache.cool`; wait for propagation.
8. Re-verify existing custom domains; the scheduler creates zones and activates TLS automatically.
9. Configure mail DNS/PTR and send a test message.
10. Keep cPanel read-only for a few days, then decommission.

## Troubleshooting

- **BIND won't start**: run `docker compose exec bind named-checkconf /etc/bind/named.conf` and check `deploy/bind/generated/named.conf.zones` exists. Confirm the zone has no `YOUR_VPS_IP` placeholder.
- **Wildcard cert not issued**: `docker compose logs traefik | grep -i acme`; confirm `DNS_ACME_KEY` matches `deploy/bind/acme.key` and that `ns1/ns2` answer for `_acme-challenge.cache.cool`.
- **Client domain stuck on pending**: check `docker compose logs -f scheduler` and `docker compose exec -u 33 scheduler php artisan domains:auto-verify`; confirm the client set both nameservers and the zone was created.
- **Custom domain validates but never activates**: `domains:check-tls` probes `traefik:443` internally (`TLS_PROBE_HOST=traefik`), so hairpin NAT is not involved. Check the router in `deploy/traefik/dynamic/tenants.yml` and Traefik logs.
- **Mail TLS errors**: run `./deploy/scripts/sync-mail-cert.sh`, confirm the PEMs exist under `deploy/mailserver/config/ssl`, then restart `mailserver`.
- **Static pages bypass PHP but look stale**: clear from Admin → Settings → Static cache or `php artisan sites:static-cache --clear`.
