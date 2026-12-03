# Cachecool

[![CI](https://github.com/mahyarrezghi/cachecool/actions/workflows/ci.yml/badge.svg)](https://github.com/mahyarrezghi/cachecool/actions/workflows/ci.yml)

A small, opinionated website builder for static company websites. Pick a finished HTML template, edit the text, images and links in a field editor, and publish. Cachecool handles the subdomain, custom domain, forms, SEO and caching.

**[See it live at cache.cool →](https://cache.cool)**

## Hosted or self-hosted

Same Laravel app, different operator.

- **Hosted** — [cache.cool](https://cache.cool) is the managed service. Sign up free, pick a template, publish to a subdomain; paid plans add a custom domain and more sites. Nothing to install.
- **Self-hosted** — this repository. The included Docker Compose stack runs Traefik, BIND9, PHP 8.4/Apache, MariaDB, the queue worker and mail on your VPS. You own the server, DNS, TLS and the MIT-licensed code (Laravel 13, Blade, Alpine.js, Tailwind).

Setup: [local](#local-setup) · [production VPS](#production-docker-vps).

**What it is not:** drag-and-drop layout editing and static ZIP export are not included. The editor works on normal HTML templates — text, images and links only; it is not a page builder. The full list of deliberate omissions is [below](#not-included-deliberately).

## What it does

- **Plain HTML templates** — no marker attributes required. Fields are detected automatically from text nodes, images and links.
- **Field editor** — left sidebar with collapsible sections and search; live preview patches in place as you type (desktop/mobile widths).
- **Multi-page templates** — every `.html` file becomes a page (`index.html` → `/`, `about.html` → `/about`, `services/web-design.html` → `/services/web-design`).
- **Images** — upload replacements for any `<img>` (jpg, png, webp, gif), edit alt text, or point at a URL.
- **Links** — edit any anchor target; internal template links (`about.html`) are rewritten to clean site URLs automatically.
- **Shared header/footer** — opt in to “Apply to all pages” and identical fields (same DOM location) update everywhere at once.
- **SEO per page** — meta title, description, social image, noindex.
- **Contact forms** — any template form is auto-wired; submissions are stored in an inbox and emailed via SMTP. Honeypot + rate limiting included.
- **Domains** — sites work instantly on `slug.yourdomain.com`; custom domains are verified through a token endpoint and map by `Host` header.
- **Roles** — the first registered user becomes an admin. Admins get an `/admin` area with every website, user roles, domains and template management; clients only see their own websites and can't open admin pages.
- **Template 404** — ship a `404.html` and unknown paths render it.
- **Sitemap and robots.txt** generated per site.
- **Static page cache** — published pages are rendered to `public/static/{host}/…html` on first visit (or via `php artisan sites:static-cache`), served by Apache without PHP, and invalidated automatically on edits, domain changes and template refreshes.
- **Rendered output cache** with ETag and page assets served with long-lived cache headers.
- **Plans and billing** — free/paid plans with website, storage, ticket and custom-domain limits, invoices, configurable tax, grace periods and individually toggleable payment methods. Manual invoicing and a simulated sandbox gateway are included; real providers can be added through the gateway interface.
- **Privacy controls** — legal pages with terms acceptance, self-serve data export, configurable retention periods, account email verification, and optional TOTP two-factor authentication.
- **Safe uploads and delivery** — uploaded images are resized and re-encoded, app responses send baseline security headers, and mail is queued through the database queue.

## Local setup

```sh
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
ln -s ../templates public/template-assets
npm install && npm run build
php artisan serve --host=0.0.0.0 --port=80
```

`APP_URL` is the fallback host (currently `http://dev.cache.cool`). Once you save a **Sites domain** in Admin → Settings, that domain becomes both the customer sites domain and the admin app host. Binding port 80 may require `sudo` on macOS.

Register at `http://localhost:8000/register` and create a site. The first account registered is the admin. Website URLs use the **Sites domain** set in Admin → Settings (default `dev.cache.cool`). For local browsing either change it to `localhost` there (then `slug.localhost` resolves automatically) or add the subdomain to your hosts file.

```sh
php artisan test                        # feature + unit tests
php artisan templates:scan              # re-scan template folders and list detected fields
php artisan sites:optimize-images       # resize and re-encode existing uploads
php artisan privacy:prune --dry-run     # preview retention cleanup
php artisan queue:work                  # process queued mail locally
php artisan users:role you@example.com admin   # promote or demote an account
php artisan billing:sync                       # expire plans and send renewal reminders
```

## Production (Docker VPS)

The production stack is Docker Compose: Traefik (TLS), BIND9 (authoritative DNS), PHP 8.4/Apache, MariaDB 11, a queue worker, a scheduler, and docker-mailserver.

```sh
cp .env.example .env          # fill in the production block
sudo ./deploy/scripts/deploy.sh   # prepare host, wire DNS_ACME_KEY, build and start
```

Start `mailserver` after the wildcard certificate exists (see the deployment doc).

See [docs/vps-docker-deployment.md](docs/vps-docker-deployment.md) for DNS nameserver/glue setup, TLS, mail, backups and the cPanel cutover runbook.

## Template authoring

See [docs/template-build-playbook.md](docs/template-build-playbook.md) for the repeatable design, copy, stock-photo, font, thumbnail and verification workflow used for new templates.

```
templates/
  agency/
    template.json           # optional: name, description, category, thumbnail
    thumbnail.webp          # full-page screenshot shown in the galleries
    index.html              # home  -> /
    about.html              #       -> /about
    contact.html            #       -> /contact
    services/web-design.html
    404.html                # optional
    assets/css/style.css
    assets/img/hero.jpg
```

Rules:

- Plain HTML. Every non-empty text node, `<img>` and `<a href>` becomes an editable field.
- Add `thumbnail.webp` — a full-page screenshot of `index.html`, 1280px wide at WebP quality 81. It is shown on the admin templates page and the website creation page; without it those pages fall back to a live preview iframe.
- Set `category` in `template.json` (for example `Agency & Studio` or `SaaS & Apps`) to group the template on the website creation page. Templates without a category appear under **Other**.
- Use **relative asset paths** (`assets/css/style.css`). They are rewritten to `/template-assets/{template}/...`. Assets are served directly by the web server through the `public/template-assets -> ../templates` symlink (no PHP, no database); the PHP route in `routes/web.php` remains as a fallback when the symlink is missing.
- Keep one `<header>`, `<main>` and `<footer>` per page if you want header/footer fields to be shared across pages (shared fields are matched by DOM path).
- A form without an external `action` is wired to the built-in handler. Search forms (`input[name=q|s|query]`, `role="search"`) are left alone.
- Add `data-cc-ignore` to any element whose text should not be editable.
- Optional markers override auto-detection: `data-cc="hero.title"` names a field, `data-cc-section="Hero"` names a sidebar section, `data-cc-type="text|image|link"` forces a type.
- Do not upload SVG through the editor (SVGs from templates are fine). Uploads accept jpg, png, webp and gif.

### Lists and repeating sections

Wrap a repeating group in `data-cc-list="<name>"` and mark each direct child with `data-cc-item`:

```html
<div class="services" data-cc-list="services" data-cc-section="Services">
  <h2>What we do</h2>
  <article data-cc-item>
    <h3>Strategy</h3>
    <p>A short description.</p>
  </article>
</div>
```

- The list name must be unique at the same level on a page. Non-item siblings such as the `<h2>` stay editable.
- Items may contain text, images and links. They must share structure and must not contain `id` attributes, `<script>` or `<form>`.
- Up to 50 items per list. Empty lists are allowed in the editor.
- Add `data-cc-variant="Featured"` to items that use a different visual style. The editor shows a style selector when a list has more than one variant.
- Nest one list inside another with the same markers. Maximum depth is two levels (for example menu cards with dish lists).
- Tables: put `data-cc-list` on `<tbody>` and `data-cc-item` on each `<tr>`. Keep the header row in `<thead>`.
- Shared navigation: add `data-cc-shared` to the nav list so add/remove/reorder updates every page, and `data-cc-active-class="active"` (or the class your template uses) so the current page link is marked automatically.
- Reordering, adding or removing a list item rebuilds that list in the live preview without reloading the page.

Adding list markers to an existing template changes its field keys. Saved nav/list overrides for those fields are ignored and fall back to the template defaults; unrecognised keys are removed the next time the page is saved.

`template.json` is optional:

```json
{
  "name": "Agency Dark",
  "description": "Four-page site for agencies.",
  "thumbnail": "thumbnail.jpg"
}
```

## Roles and admin area

- `users.role` is `admin` or `client`. The first registered user is promoted to admin automatically.
- `/admin` — overview with counts and newest sites.
- `/admin/sites` — every website with owner, domain status, and links to edit or settings.
- `/admin/users` — all accounts, site counts, and role switching (the last admin cannot be demoted).
- `/admin/templates` — template gallery and refresh; template selection in the create-site wizard stays available to clients.
- `/admin/settings` — sites domain, branding (app name + logo), billing, platform (plan fallbacks, upload and image limits), domains (domain search, DNS details and TLS probe), static cache and maintenance. App-level values stored here override their `.env` fallbacks. The branding name and logo appear in the header, auth pages, pricing and invoices; `APP_NAME` in `.env` is only the fallback.
- Site policies let admins view, edit and delete any site; clients are restricted to their own.
- Form submissions are **owner-only**: admins can manage sites but cannot read client inboxes.

## How domains work

- The admin app and customer sites share one domain: the app is served on the **sites domain**, sites on `slug.{sites domain}`. `APP_URL` is only the fallback until the setting is saved.
- Sites resolve by `Host`: either `slug.{sites domain}` or a verified custom domain.
- The **sites domain** is configurable in Admin → Settings (stored in the `settings` table; `APP_DOMAIN` is only the fallback when unset). Saving a new domain also moves the admin app to it, clears route caches and requires signing in again. Make sure DNS and TLS for the new domain point to the app first.
- For wildcard subdomains you need a real DNS wildcard (`*.dev.cache.cool` A record, or a local dnsmasq/resolver). `/etc/hosts` does **not** support wildcards; add individual subdomains there if you only need a couple.
- Admin routes are constrained to the app host, so a customer page such as `/login` never collides with the login screen.
- Unverified custom domains show a setup placeholder (HTTP 503) and stay on the subdomain. The primary onboarding path is nameserver delegation: point the domain at `ns1.cache.cool` and `ns2.cache.cool`, the app creates the BIND zone automatically, and TLS is issued over HTTP-01. Delegation is intended for new or parked domains; Cachecool owns the whole zone, so existing email or other records stop resolving. Clients who keep their own DNS can still verify with an A/AAAA record plus the `_cachecool.<domain>` TXT token. Pending domains are visible under Admin → Domains.

Full Docker/VPS, DNS, TLS and mail steps are in [docs/vps-docker-deployment.md](docs/vps-docker-deployment.md).

## Static page cache

- Files live under `public/static/{host}/` (`index.html`, `about.html`, nested page paths). Add the directory to your backups if desired; it is git-ignored.
- The first request renders and writes the file; later GETs read the file. `public/.htaccess` serves existing files directly in Apache before Laravel boots. `php artisan serve` ignores `.htaccess`, so local dev uses the Laravel fast path (still file-backed).
- `?sent=1` (form success), previews, 404s, unpublished pages and unverified custom domains are never cached.
- Cache-Control is `public, max-age=60` by default (`STATIC_CACHE_MAX_AGE`); ETag/Last-Modified support revalidation.
- Invalidation: page save, SEO save, publish toggle, site rename/domain/verification/settings, template refresh, and sites-domain change all clear affected files. Old host directories are removed too.
- Commands:
  ```sh
  php artisan sites:static-cache                  # warm all sites (subdomain + verified custom/www hosts)
  php artisan sites:static-cache site-slug        # warm one site
  php artisan sites:static-cache --clear          # clear everything
  php artisan sites:static-cache site-slug --clear
  ```
- Disable with `STATIC_CACHE_ENABLED=false` or from **Admin → Settings → Static cache**, which also shows per-site file counts/sizes, lets you rebuild or clear individual sites, and adjust the max-age (defaults come from `STATIC_CACHE_*`).
- After editing template HTML on disk, run `php artisan templates:scan` (or use **Admin → Templates → Refresh**) so caches are flushed.
- Template assets (`/template-assets/{template}/...`) are served as static files through the `public/template-assets` symlink, so they never boot Laravel. `public/.htaccess` blocks raw `.html` files and dotfiles and sets `Cache-Control: public, max-age=3600`; if the symlink is unavailable, the PHP fallback route serves the same files.

## Maintenance cron

- Admin → Settings → Maintenance lists every maintenance task with its own tokenized URL, for example `https://dev.cache.cool/cron/<token>`.
- On the Docker VPS, the `scheduler` container runs these tasks automatically (`php artisan schedule:work`); the URLs remain for manual runs:
  ```sh
  curl -fsS "https://dev.cache.cool/cron/<token>"
  ```
- For automation, send the token in a header so it stays out of URLs and logs:
  ```sh
  curl -fsS -X POST -H "X-Cron-Token: <token>" "https://dev.cache.cool/cron"
  ```
- Tokens are secrets. The Apache access log skips `/cron/`, and the header route keeps the token out of the URL entirely. Set `CRON_ALLOW_URL_TOKEN=false` once every caller uses the header; regenerating a token in Settings invalidates the old one immediately.
- `prune-uploads` deletes files under `storage/app/public/sites/{id}/` that no page content, SEO or site settings references after `UPLOAD_PRUNE_GRACE_HOURS` (default 24h). Referenced files are never touched; empty folders are removed. Run it manually with `php artisan sites:prune-uploads` (`--dry-run` to preview).
- Add new tasks in `config/cron.php`; the admin card and URL are generated automatically.

## Plans and billing

- Plans live in the database and are managed under **Admin → Plans** (monthly price and optional yearly price in the billing currency — set it under **Admin → Settings → Billing**, `BILLING_CURRENCY` is the fallback, default EUR — website limit, custom-domain access, feature bullets, default/hidden flags). Customers can choose monthly or yearly when yearly pricing is set. The migration seeds Free, Pro and Agency examples.
- New accounts get the default (Free) plan. Existing accounts are moved to **Pro** during the migration with no end date, so they stay active until a plan change or payment is recorded.
- Limits: website count (oldest sites keep serving) and custom domains. After a paid plan ends there is a configurable grace period; then the account falls back to free limits. Extra sites and custom domains return instantly when a payment is recorded.
- Payment methods are enabled or disabled under **Admin → Settings → Billing**. The available choices are **Manual invoice**, which creates a pending invoice and shows the bank-transfer instructions, and **Sandbox**, a simulated checkout with no real charge.
- When one method is enabled, choosing a plan goes straight to it. When several are enabled, the customer picks one on the checkout page. If every method is disabled, customers cannot start a plan payment.
- Sandbox is enabled by default only in `local`; admins can enable it elsewhere. Enabling it lets any customer activate a plan without paying, so treat it as a testing tool.
- Manual payments are confirmed under **Admin → Billing** (or by marking a pending invoice paid), which activates/extends the plan and emails a receipt. Gateway payments record the method, reference, and provider fields on the subscription.
- To add a real gateway, implement `App\Services\Payments\PaymentGateway`, register the class in `config/payments.php`, and call `BillingService::markPaid($invoice, $reference, $method)` from its return or webhook handler.
- Invoices are printable from the browser (no PDF dependency). Customers can cancel at period end or resume.
- `php artisan billing:sync` marks expired plans, downgrades canceled ones, sends renewal reminders and clears static caches for sites that became unavailable. The scheduler container runs it hourly.
- Admin dashboard shows active paid plans, MRR and pending invoices. The public `/pricing` page lists active plans.

## Privacy, legal, and security

- Legal pages live at `/terms`, `/privacy`, and `/cookies`. Edit their content under **Admin → Settings → Legal** using Markdown; raw HTML is stripped. Add the legal company name, contact email, jurisdiction, and effective date in the same section. Placeholders such as `:company` and `:contact_email` are filled automatically.
- Set **Terms version** under **Admin → Settings → Legal** to require signed-in users to accept the current terms. Leave it blank to disable prompts. A version change prompts every user again.
- Users can download a ZIP with their account data, websites, invoices, tickets, form submissions, and uploaded files from **Profile → Your data**. Passwords, session tokens, and 2FA secrets are excluded.
- Retention defaults: form submissions 365 days, closed tickets 730 days, activity logs 365 days, cron runs 90 days, failed jobs 30 days. Invoices are never deleted. Set any period to `0` to keep it indefinitely. Add the **Prune retention data** cron task.
- Account email verification is non-blocking: new accounts get a verification email and an in-app banner. The first registered admin is auto-verified. Change an account email to reset verification and resend the link.
- Two-factor authentication is optional for every account. Users enable it from **Profile → Two-factor authentication** with an authenticator app and receive one-time recovery codes. Disabling requires the account password.
- Responses send `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, and a limited `Content-Security-Policy` that does not restrict inline template scripts or styles. HSTS is sent only in production over HTTPS.
- Uploads over 2400px are resized and re-encoded with GD. Animated GIFs and ICO files are left untouched. Run `php artisan sites:optimize-images --dry-run` before applying it to existing files.

## Mail and notifications

- All application mail is queued. In production set `QUEUE_CONNECTION=database`; the Docker stack runs a dedicated `queue` worker. Local development can use `QUEUE_CONNECTION=sync` or run `php artisan queue:work`.
- Ticket notifications go to admins when a ticket is opened or a customer replies, and to the customer when an admin replies. The actor is never notified.
- Password reset and email verification messages are queued through the same worker.

## Not included (deliberately)

Drag-and-drop layout editing, theme colour controls, multiple custom domains per site, static ZIP export, registrar API automation, a per-domain DNS record editor, multi-language pages. The code is intentionally small so these can be added when they are actually needed.

## License

The application code is released under the [MIT License](LICENSE). Bundled web fonts are covered by their own licenses, listed in [FONT-LICENSES.md](FONT-LICENSES.md); the adapted HTML templates and their attribution are documented in [templates/ATTRIBUTION.md](templates/ATTRIBUTION.md). The bundled demo photographs are from Unsplash and are not covered by the MIT licence.
