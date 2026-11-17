# Deploying on cPanel / shared hosting

The app renders sites dynamically, so it needs PHP and a database — a static-only hosting plan will not work. Requirements: PHP 8.3+, MySQL, Composer available via SSH or Terminal in cPanel.

## 1. Upload and install

Put the project outside `public_html`, for example `/home/ACCOUNT/sitebuilder`, then install dependencies:

```sh
cd ~/sitebuilder
cp .env.example .env
composer install --no-dev --optimize-autoloader
php artisan key:generate
```

You do not need Node.js on the server if you build assets locally first (`npm ci && npm run build`) and upload `public/build`.

Permissions: `storage/` and `bootstrap/cache/` must be writable by the PHP user (usually `755` or `775`).

## 2. Configure `.env`

```dotenv
APP_NAME=Cachecool
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.example.com

APP_DOMAIN=example.com
SITE_SERVER_IP=203.0.113.10

DB_CONNECTION=mysql
DB_DATABASE=account_sitebuilder
DB_USERNAME=account_dbuser
DB_PASSWORD=secret

CACHE_STORE=file
SESSION_DRIVER=database
QUEUE_CONNECTION=sync

MAIL_MAILER=smtp
MAIL_HOST=mail.example.com
MAIL_PORT=587
MAIL_USERNAME=hello@example.com
MAIL_PASSWORD=secret
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=hello@example.com
MAIL_FROM_NAME="${APP_NAME}"
```

`APP_DOMAIN` is only the fallback for the sites domain. After logging in as admin, set the real value under **Admin → Settings → Sites domain** (stored in the database; the migration default is `dev.cache.cool`). `SITE_SERVER_IP` lets domain verification fall back to a DNS check.

```sh
php artisan migrate --force
php artisan storage:link
php artisan optimize
```

The first account registered through `/register` becomes the admin. Register it immediately after deploy, or promote an existing account:

```sh
php artisan users:role you@example.com admin
```

If the host blocks symlinks, ask support to create `public/storage -> ../storage/app/public`; uploaded images are served from `/storage/...` on every tenant domain.

## 3. Document roots

All domains must be served by the same Laravel `public/` directory:

- Primary domain: cPanel usually fixes it to `public_html`. Either move Laravel up one level and copy `public/*` into `public_html` (editing `public_html/index.php` paths), or ask your host to change the docroot, or symlink `public_html` to the project `public` directory.
- Addon domains and subdomains: set **Document Root** to `/home/ACCOUNT/sitebuilder/public` when creating them.

## 4. Subdomains for customer sites

Customer sites use `https://slug.{sites domain}` (Admin → Settings).

Option A (recommended): create a wildcard subdomain `*.example.com` pointing at the Laravel `public` directory. A wildcard TLS certificate is required. Many cPanel hosts only issue Let's Encrypt certificates per hostname, so check **SSL/TLS Status → Run AutoSSL** — if wildcard is unsupported, use Option B.

Option B: create one subdomain per customer site in cPanel (or via cPanel API/UAPI later). AutoSSL can then issue a certificate for each hostname. The app needs no change: it resolves any `*.APP_DOMAIN` host to the matching site slug.

Until DNS and TLS are ready, sites are reachable on hosts you do create; the dashboard shows the generated subdomain URL.

## 5. Custom domains

Per customer:

1. In cPanel: **Domains → Create A New Domain**, enter `customer-domain.com`, set document root to the Laravel `public` directory.
2. In the customer's DNS: point the domain's A record (or CNAME for `www`) at the server IP.
3. Wait for DNS and cPanel AutoSSL to issue the certificate.
4. In the dashboard **Settings → Custom domain**, enter the domain, save, then **Verify domain now**.

Verification calls `http://DOMAIN/.well-known/cachecool/{token}`; if the request reaches this app and returns the token, the domain is marked verified. If `SITE_SERVER_IP` is set, a matching DNS A record also passes. Unverified domains show a “setup in progress” page and keep serving on the subdomain.

Fully self-serve domain creation would require automating cPanel UAPI with an API token. The domain resolution, verification and status UI are already built, so only the “create addon domain” step would need replacing.

## 6. Templates

Upload template folders with cPanel File Manager or SFTP:

```
sitebuilder/templates/{template-slug}/...
```

Then run `php artisan templates:scan` (or press **Refresh templates** in the admin) to rebuild the field map. Templates are served through a PHP route, so no docroot changes are needed when adding one.

## 7. Mail

Use a cPanel email account for SMTP. Form submissions are emailed synchronously (no queue worker needed). Every submission is also stored under **Inbox** for the site owner. If emails fail, the submission is still saved.

## 8. Ongoing

- No cron job is required for core features. Add `php artisan schedule:run` only if you later schedule tasks.
- After deploying code changes: `composer install --no-dev`, `npm run build` (locally), `php artisan migrate --force`, `php artisan optimize`.
- Rendered pages cache for up to an hour and are invalidated automatically when content changes; assets cache for an hour.
