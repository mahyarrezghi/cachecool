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
DOMAIN_NAMESERVERS=ns1.example.com,ns2.example.com

DB_CONNECTION=mysql
DB_DATABASE=account_sitebuilder
DB_USERNAME=account_dbuser
DB_PASSWORD=secret

CACHE_STORE=file
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
LOG_CHANNEL=daily
LOG_LEVEL=warning

MAIL_MAILER=smtp
MAIL_TIMEOUT=10
MAIL_HOST=mail.example.com
MAIL_PORT=587
MAIL_USERNAME=hello@example.com
MAIL_PASSWORD=secret
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=hello@example.com
MAIL_FROM_NAME="${APP_NAME}"
```

`APP_NAME` is only the fallback for the app name; after logging in, change the name and upload a logo under **Admin → Settings → Branding** (logo is stored in `storage/app/public/branding`, so the `storage:link` step below is required). `APP_URL` is the fallback host for the admin app until a **Sites domain** is saved. `APP_DOMAIN` is the fallback for the sites domain. After logging in as admin, set the real value under **Admin → Settings → Sites domain** (stored in the database; the migration default is `dev.cache.cool`). Saving it moves the admin app to that domain, clears route caches and signs everyone out, so point DNS and TLS for the new domain at this app first. `SITE_SERVER_IP` is used for DNS ownership checks. `DOMAIN_NAMESERVERS` enables the nameserver verification option for customers using your DNS provider.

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

Create a wildcard subdomain `*.example.com` pointing at the Laravel `public` directory and install a wildcard TLS certificate for it. Customer subdomains do not need individual cPanel entries: the app resolves any `*.APP_DOMAIN` host to the matching site slug, and the wildcard certificate covers all of them.

Until DNS and wildcard TLS are ready, the dashboard still shows the generated subdomain URL.

## 5. Custom domains

Custom domains are added as **alias/parked domains** in cPanel so they share the Laravel `public/` document root. Do not create addon domains for customer sites.

Per customer:

1. In the dashboard **Settings → Custom domain**, enter the domain and save.
2. The customer adds DNS records:
   - Apex A/AAAA and `www` CNAME/A pointing at `SITE_SERVER_IP`.
   - TXT `_cachecool.customer-domain.com` containing the token shown by the app.
   - Alternatively, point the domain at `DOMAIN_NAMESERVERS`; the app accepts nameservers plus a matching A/AAAA record.
3. The customer clicks **Verify domain now**. DNS verification is automatic in both modes.
4. Open **Admin → Domains**, confirm the DNS evidence, add the domain as an alias/parked domain in cPanel and run AutoSSL.
5. Press **Alias created**. The app checks TLS on the `domains:check-tls` cron and marks the domain active once a valid certificate is served.

Unverified and pending domains keep serving on the subdomain. The old HTTP token endpoint remains available but is no longer used for verification.

Fully automatic cPanel alias creation and AutoSSL triggering will be added later behind a cPanel API token. Until then, activation is admin-assisted.

## 6. Templates

Upload template folders with cPanel File Manager or SFTP:

```
sitebuilder/templates/{template-slug}/...
```

Then run `php artisan templates:scan` (or press **Refresh templates** in the admin) to rebuild the field map. Adding a template needs no docroot changes: the `public/template-assets -> ../templates` symlink serves every new folder automatically. Raw `.html` files and dotfiles are blocked by `public/.htaccess`; only asset extensions are public. If the symlink is missing or blocked, the PHP route in `routes/web.php` serves the same files.

## 7. Mail

Use a cPanel email account for SMTP. Contact form messages are always stored in the site inbox. Email notifications are sent only when the site's contact email is verified. The contact email verification link is sent through the same mailer.

Application mail is queued. Keep `QUEUE_CONNECTION=database` and add the **Process queued mail** cron task from **Admin → Settings → Maintenance**, running every minute:

```sh
wget -q -O - "https://app.example.com/cron/<queue-token>"
```

Ticket notifications, invoices, renewal reminders, contact form emails, password resets, and email verification all use this worker. After a deployment run `php artisan queue:restart` so workers pick up new code. Failed mail is logged and never deletes the stored submission.

If SMTP is temporarily unavailable, `MAIL_TIMEOUT=10` bounds each attempt. Queued mail is retried up to three times by the worker.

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
   It expires plans after the grace period, downgrades canceled plans, sends renewal reminders and clears cached pages for websites that became unavailable. It also holds a lock so overlapping runs cannot double-send mail.
6. Add the **Check custom domain TLS** and **Process queued mail** tasks to cPanel cron. Run TLS checks every five minutes and the queue worker every minute.
7. `BILLING_GRACE_DAYS` and `BILLING_REMINDER_DAYS` in `.env` are fallbacks; the admin settings override them. After a paid plan ends, sites beyond the free website limit and custom domains stop serving until payment is recorded. Content and uploaded images are never deleted by billing.
8. Set the fixed tax percentage under **Admin → Settings → Billing**. Tax is added on top of plan prices and snapshotted on each invoice. Invoice screens and emails show subtotal, tax and total.
9. Plan quotas under **Admin → Plans** control account-wide website storage, ticket attachment storage and the maximum number of open tickets.
10. A real gateway can be added by implementing `App\Services\Payments\PaymentGateway`, registering it in `config/payments.php`, and calling `BillingService::markPaid($invoice, $reference, $method)` after a confirmed payment.

## 10. Privacy, legal, and retention

- Edit the legal page content at **Admin → Settings → Legal**. Markdown is supported, raw HTML is stripped, and placeholders such as `:company`, `:contact_email`, `:jurisdiction`, and `:effective_date` are filled automatically. Set the legal company name, contact email, jurisdiction, effective date, and terms version in the same section.
- Setting a terms version requires every signed-in user to accept the current version. Leave the version blank to disable prompts.
- Users download their account data from **Profile → Your data**. The ZIP includes JSON exports and uploaded/files. Passwords, session tokens, and 2FA secrets are excluded.
- Add the **Prune retention data** cron task. Defaults are 365 days for form submissions, 730 days for closed tickets, 365 days for activity logs, 90 days for cron runs, and 30 days for failed jobs. Set a period to `0` to keep that data indefinitely. Invoices are never deleted by this task.
- Preview the cleanup with `php artisan privacy:prune --dry-run` before changing retention periods.
- Account email verification is non-blocking. New accounts receive a verification email and a banner; the first admin is auto-verified. Changing an email address resets verification and resends the link.
- Two-factor authentication is optional under **Profile → Two-factor authentication**. It uses TOTP and one-time recovery codes. The secret is encrypted at rest.

## 11. Backups

Back up these paths on a schedule and test a restore before launch:

- MySQL database (`mysqldump`) or cPanel account backup.
- `storage/app/public` for website uploads and branding.
- `templates` for the template source files.
- `.env` for secrets and hosting configuration.

`public/static` is generated and can be rebuilt with `php artisan sites:static-cache`.

## 12. Ongoing

- Add each maintenance task from **Admin → Settings → Maintenance** to cPanel cron. To prune unused site uploads, copy its task URL and add it under **cPanel → Cron Jobs**:
  ```sh
  wget -q -O - "https://dev.cache.cool/cron/<token>"
  ```
  Schedule it once per day (or as needed). Each task has its own URL and token; regenerating a token requires updating its cPanel entry. If `wget` is not on the default path, use the full binary path (`/usr/bin/wget` or `/usr/local/bin/curl`).
- After deploying code changes: `composer install --no-dev`, `npm run build` (locally), `php artisan migrate --force`, `php artisan optimize`.
- Run `php artisan sites:normalize-asset-urls --dry-run` once after upgrading, then run it without `--dry-run` to rewrite old absolute `/storage` URLs.
- Run `php artisan sites:optimize-images --dry-run` before optimizing existing uploads, then run it without `--dry-run`. New uploads are optimized automatically.
- Keep the queue worker cron task running every minute; queued mail and ticket notifications will not send otherwise.
- Domain status is maintained by `php artisan domains:check-tls`; the Admin → Domains page shows pending aliases and TLS failures.
- Rendered pages cache for up to an hour and are invalidated automatically when content changes; assets cache for an hour.
