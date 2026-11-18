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

`APP_NAME` is only the fallback for the app name; after logging in, change the name and upload a logo under **Admin → Settings → Branding** (logo is stored in `storage/app/public/branding`, so the `storage:link` step below is required). `APP_URL` is the fallback host for the admin app until a **Sites domain** is saved. `APP_DOMAIN` is the fallback for the sites domain. After logging in as admin, set the real value under **Admin → Settings → Sites domain** (stored in the database; the migration default is `dev.cache.cool`). Saving it moves the admin app to that domain, clears route caches and signs everyone out, so point DNS and TLS for the new domain at this app first. `SITE_SERVER_IP` lets domain verification fall back to a DNS check.

```sh
php artisan migrate --force
php artisan storage:link
ln -s ../templates public/template-assets
php artisan optimize
```

The `template-assets` link lets Apache/nginx serve template CSS, JS, images and fonts without PHP or a database session. If the app's docroot is `public_html` instead of `public/`, create the link inside `public_html` pointing at the app's `templates` directory (for example `ln -s /home/ACCOUNT/sitebuilder/templates template-assets`). If symlinks are unavailable, the PHP fallback route still serves these files.

The first account registered through `/register` becomes the admin. Register it immediately after deploy, or promote an existing account:

```sh
php artisan users:role you@example.com admin
```

If the host blocks symlinks, ask support to create `public/storage -> ../storage/app/public` (uploaded images are served from `/storage/...` on every tenant domain). The optional `template-assets` link only affects asset performance; without it the PHP fallback route keeps working.

## 3. Document roots

All domains must be served by the same Laravel `public/` directory:

- Primary domain: cPanel usually fixes it to `public_html`. Either move Laravel up one level and copy `public/*` into `public_html` (editing `public_html/index.php` paths), or ask your host to change the docroot, or symlink `public_html` to the project `public` directory.
- Addon domains and subdomains: set **Document Root** to `/home/ACCOUNT/sitebuilder/public` when creating them.

## 4. Subdomains for customer sites

Customer sites use `https://slug.{sites domain}` and the admin app uses `https://{sites domain}` (Admin → Settings).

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

Then run `php artisan templates:scan` (or press **Refresh templates** in the admin) to rebuild the field map. Adding a template needs no docroot changes: the `public/template-assets -> ../templates` symlink serves every new folder automatically. Raw `.html` files and dotfiles are blocked by `public/.htaccess`; only asset extensions are public. If the symlink is missing or blocked, the PHP route in `routes/web.php` serves the same files.

## 7. Mail

Use a cPanel email account for SMTP. Form submissions are emailed synchronously (no queue worker needed). Every submission is also stored under **Inbox** for the site owner. If emails fail, the submission is still saved.

## 8. Static page cache

The app renders each published page to `public/static/{host}/{path}.html` and serves it from there:

- Ensure `public/static` is writable by the PHP user. The directory is created automatically; if writes fail, pages render dynamically and a warning is logged.
- `public/.htaccess` (shipped with the app) serves cached GET/HEAD requests directly, before `index.php`. Requests with `?sent=1`, POSTs and cache misses fall through to Laravel, which generates the file. This only works under Apache; `php artisan serve` and nginx use the Laravel file-backed path.
- Only published pages for the site's subdomain and verified custom domain (apex + `www`) are cached. Previews, pending domains and 404s never are.
- Invalidation is automatic on page edits, SEO edits, publish changes, site/domain changes, template refreshes and sites-domain changes.
- Headers: `Cache-Control: public, max-age=60` (configure with `STATIC_CACHE_MAX_AGE`), plus ETag/Last-Modified.
- Operational commands:
  ```sh
  php artisan sites:static-cache                 # warm all sites
  php artisan sites:static-cache slug --clear    # clear one site
  php artisan sites:static-cache --clear         # clear all
  ```
  Admin → Settings → Static cache holds the cache dashboard, settings and “Clear all caches”.
- Verify direct serving on the server after a first visit: `curl -I https://site.example.com/` should show `Cache-Control: max-age=60` and no Laravel session cookie; temporarily renaming `public/static/{host}/index.html` should fall back to Laravel and regenerate it.
- Optional nginx equivalent (query-string exception for `sent=1` needs a `map` if you use it):
  ```nginx
  location / {
      try_files /static/$host$uri.html /static/$host/index.html $uri $uri/ /index.php?$query_string;
  }

  # Template assets: serve the templates directory directly (or create the
  # public/template-assets symlink instead of this alias)
  location ~ ^/template-assets/.*\.html?$ {
      return 404;
  }

  location ~ ^/template-assets/(.*/)?\. {
      return 404;
  }

  location /template-assets/ {
      alias /home/ACCOUNT/sitebuilder/templates/;
      add_header Cache-Control "public, max-age=3600";
  }
  ```
- After replacing template files, run `php artisan templates:scan` (or use the admin Refresh button) to flush cached pages.

## 9. Plans and billing

The migration seeds Free, Pro and Agency plans and moves every account that existed at migration time to Pro. New registrations get the default Free plan.

1. Adjust monthly/yearly pricing and limits under **Admin → Plans**. Leave the yearly price blank to hide the yearly option. Keep exactly one plan marked **Default** (it is used for new signups and as the fallback after expiry).
2. Under **Admin → Settings → Billing**, set the grace period, reminder days, company name and bank/payment instructions. Customers see those instructions with a pending invoice when manual payments are enabled.
3. Under **Admin → Settings → Billing → Payment methods**, enable or disable each method independently. Manual invoicing is the bank-transfer flow. The sandbox is a simulated checkout for testing and is enabled by default only in `local`; enabling it elsewhere lets any customer activate a plan without a real payment.
4. Payment flow: the customer chooses a plan under **Billing**. With one method enabled they go straight to it; with several they pick one on the checkout page. For manual payments, after the transfer arrives open **Admin → Billing**, enter the reference and press **Mark paid** (or use **Record a payment** directly). This activates or extends the plan and emails a receipt.
5. Add the **Sync billing** task from **Admin → Settings → Maintenance** to cPanel cron and run it **hourly**:
   ```sh
   wget -q -O - "https://dev.cache.cool/cron/<billing-token>"
   ```
   It expires plans after the grace period, downgrades canceled plans, sends renewal reminders and clears cached pages for websites that became unavailable.
6. `BILLING_GRACE_DAYS` and `BILLING_REMINDER_DAYS` in `.env` are fallbacks; the admin settings override them. After a paid plan ends, sites beyond the free website limit and custom domains stop serving until payment is recorded. Content and uploaded images are never deleted by billing.
7. A real gateway can be added by implementing `App\Services\Payments\PaymentGateway`, registering it in `config/payments.php`, and calling `BillingService::markPaid($invoice, $reference, $method)` after a confirmed payment. The existing `method`/`reference` invoice columns and `provider`/`provider_ref` subscription columns are already used for this.

## 10. Ongoing

- Core features do not need cron. To prune unused site uploads, open **Admin → Settings → Maintenance**, copy the task URL, then add it under **cPanel → Cron Jobs**:
  ```sh
  wget -q -O - "https://dev.cache.cool/cron/<token>"
  ```
  Schedule it once per day (or as needed). Each task has its own URL and token; regenerating a token requires updating its cPanel entry. If `wget` is not on the default path, use the full binary path (`/usr/bin/wget` or `/usr/local/bin/curl`).
- After deploying code changes: `composer install --no-dev`, `npm run build` (locally), `php artisan migrate --force`, `php artisan optimize`.
- Rendered pages cache for up to an hour and are invalidated automatically when content changes; assets cache for an hour.
