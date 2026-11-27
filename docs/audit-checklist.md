# Quality audit — fix checklist

Findings from the whole-repo audit, ordered by risk and by what shares code
rather than by finding number. Finding numbers match the audit report so the
two can be cross-referenced.

One item per branch/commit, tests included. Run
`vendor/bin/pint --dirty --format agent` before each commit, and tick a box
only when its test passes.

Effort: **S** ≈ under an hour, **M** ≈ half a day, **L** ≈ a day plus review.

Status: Wave 1 is done. The `/static` block needs its `curl` check on a
deployed host, and the image-upload tests need the GD extension (not installed
on the local PHP, so those 16 tests error here and pass in CI/Docker).

## Wave 1 — independent, no schema change (do first)

- [x] **1. Block external requests to `/static/`** — S · Must
  - Fix: in `public/.htaccess`, before the cache rewrites, reject the original
    request: `RewriteCond %{THE_REQUEST} \s/+static/ [NC]` →
    `RewriteRule ^ - [R=404,L]`. Use `THE_REQUEST`, not `REQUEST_URI`, or the
    internal rewrite breaks itself.
  - Files: `public/.htaccess`.
  - Test: PHPUnit cannot see Apache rules. Add an assertion to
    `StaticPageCacheTest` documenting that the cache is internal-only, and add
    the manual check below to the PR description.
  - Verify: `curl -sI https://<site-host>/static/<host>/index.html` → 404;
    normal page still 200 (proves the rewrite still works).

- [x] **11. Stop trusting every proxy** — S · Should
  - Fix: `trustProxies(at: ['172.16.0.0/12','10.0.0.0/8','192.168.0.0/16'])` in
    `bootstrap/app.php`, matching `deploy/apache/000-default.conf`.
  - Test: new `tests/Feature/TrustedProxyTest.php` — spoofed
    `X-Forwarded-For` from a public IP is ignored (`$request->ip()` stays the
    socket IP); a header from a private proxy is honoured.
  - Verify: `php artisan test --compact tests/Feature/TrustedProxyTest.php tests/Feature/Auth/AuthenticationTest.php`
    (the login limiter test must still pass).

- [x] **14. Cannot unpublish the home page** — S · Should
  - Fix: in `SiteController::publish()`, force `is_published = true` for
    `path === '/'` (or reject the request with a validation error). Reuse the
    rule already in `destroyPage()`.
  - Test: add to the existing page/publish test — post `published_pages`
    without home, assert `/` still 200 and other page unpublished.

- [x] **12. Slug race returns 500** — S · Should
  - Fix: wrap `store()`/`duplicate()` inserts in
    `try { … } catch (QueryException $e) { return back()->withErrors(...) }`,
    same as `update()` at line 259.
  - Test: simulate by inserting the slug between validation and create (or
    assert the catch path with a duplicate insert) → expect a redirect with an
    error, not a 500.

- [x] **5. Contact form must come from the site** — S · Must
  - Fix: in `TenantFormController::store()`, before the honeypot check, require
    `Origin` (fallback `Referer`) host to equal the site host or app host; reject
    otherwise. Keep the honeypot and per-IP limit.
  - Test: `TenantFormTest` — same-origin posts accepted; cross-origin,
    missing-header and `Origin: https://evil.test` rejected; honeypot path
    unchanged.
  - Note: cached pages need no change — browsers send `Origin` automatically
    for form posts.

- [x] **4. Pixel budget before decoding images** — S · Must
  - Fix: in `ImageOptimizer` (and the three upload validators), reject
    `width * height > 24_000_000` before `imagecreatefrom*`. Prefer a check in
    the service so all four callers are covered; keep
    `dimensions:max_width=8000` as a cheap pre-filter.
  - Test: `ImageOptimizationTest` — an 8000×8000 fixture (generate with GD at a
    small file size) is rejected with a validation error and no fatal.
  - Verify: `php artisan test --compact tests/Feature/ImageOptimizationTest.php`
    with `memory_limit=256M` for the run so the test actually means something.

- [x] **9. Reserve discount uses at apply time** — M · Should
  - Fix: in `BillingService::applyDiscount()`, insert the `DiscountRedemption`
    row when the code is applied (inside the transaction, after a
    `lockForUpdate` on the code), and delete it when the invoice is voided or
    expires. `remainingUses()` then counts held uses automatically — no schema
    change.
  - Test: `DiscountCodeTest` — a 1-use code applied to two invoices: second
    application fails; voiding the first releases the use; payment still
    records exactly one redemption.
  - Verify: `php artisan test --compact tests/Feature/DiscountCodeTest.php`.

- [x] **16. Health endpoint stops being free** — S · Should
  - Fix: require a token header (reuse the cron token pattern) or restrict to
    private networks via middleware; wrap the checks in a 30-second cache so
    repeated hits do not query.
  - Test: anonymous `/health` → 404/403; tokened → 200; two tokened calls in a
    row hit the cache once.

- [x] **15. Cron secrets out of the URL** — M · Should
  - Fix: accept the token from an `X-Cron-Token` header (keep the path variant
    for one release, or switch the scheduler entry at the same time), and drop
    `/cron/` from access logs. A state-changing POST with the token is the
    stricter option.
  - Test: `CronEndpointTest` — header works, old path still works (or is gone,
    per decision), wrong token rejected.
  - Verify: `php artisan test --compact tests/Feature/CronEndpointTest.php` and
    check `docker-compose.yml` / the scheduler still calls it correctly.

## Wave 2 — schema changes (one migration set, review together)

- [x] **3 + 2. One `domain_claims` table for ownership and purchases** — L · Must
  - Why together: both need "a domain name is reserved by exactly one party",
    and MariaDB has no partial unique indexes, so a separate table is the clean
    answer for both.
  - Fix: `domain_claims(domain unique, site_id, user_id, status
    pending|verified|expired|purchased, token, expires_at)`. Manual entry in
    `SiteController::update()` writes a claim instead of `sites.custom_domain`;
    `AutoVerifyDomains` verifies claims and only then sets `custom_domain`.
    `SiteDomainController::buy()` inserts a `purchased` claim in the same
    transaction as the order, and `Admin/DomainOrderController::complete()`
    releases it on cancellation. A failed/expired claim frees the name.
  - Migration: create table; backfill existing `custom_domain` rows as
    `verified` claims (they are already live — do not un-verify them).
  - Test: `DomainManagementTest` — two users claim the same pending domain,
    second gets a clear error; verified claim still blocks others; expired claim
    is reusable. `DomainPurchaseTest` — two buyers, second is refused before
    payment; cancelling frees the name.
  - Implemented as a reservation ledger: `domain_claims.domain` is unique and
    the claim decides ownership. Pending names stay on `sites.custom_domain` so
    the setup page, DNS instructions and Host routing keep working. Expiry is
    derived from `expires_at` rather than a stored `expired` status, and the
    site's `verificationToken()` remains the only token.
  - Verify: `php artisan test --compact tests/Feature/DomainManagementTest.php tests/Feature/DomainPurchaseTest.php`.

- [x] **7. Export without loading everything** — M · Should
  - Fix: stream per-site JSON files into the ZIP (write incrementally,
    `ZipArchive::addFile` from temp files), cap submissions per export, and move
    exports over a size threshold to a queued job with a download link.
  - Test: `DataExportTest` — an account with many submissions exports
    successfully under a lowered memory limit; a capped export truncates with a
    documented note.
  - Implemented by streaming submissions into `sites.json` through a temp file
    (one row at a time) and capping each site at
    `EXPORT_MAX_SUBMISSIONS_PER_SITE` (default 5000), with
    `form_submissions_truncated` on the site record. The queued-job path was
    skipped: the archive no longer grows with the inbox in memory.
  - Verify: `php artisan test --compact tests/Feature/DataExportTest.php` plus a
    manual run with `memory_limit=64M`.

- [x] **17. Stop recounting storage on every request** — M · Nice
  - Fix: add `bytes_used` to sites (and users, for tickets), update it on
    store/delete, and read it instead of scanning. Keep a monthly reconcile
    command that recounts and logs mismatches.
  - Test: quota rejection uses the counter; store then delete returns to zero;
    the reconcile command fixes a deliberately corrupted counter.
  - Implemented with `sites.bytes_used` and `users.ticket_bytes_used`, updated
    inside the existing `user-storage` lock on upload, on prune and on ticket
    deletion. The migration backfills both counters from disk and from existing
    attachments; `storage:reconcile` runs monthly and logs every mismatch.
  - Verify: `php artisan test --compact tests/Feature/StorageUsageTest.php`.

## Wave 3 — structure and smaller correctness

- [x] **6. Tenant pages stop creating sessions** — M · Must
  - Fix: give tenant GET routes a group without `StartSession`/CSRF
    (`routes/tenant.php:6-21`); keep `web` for `/_cc/forms`. Verify
    `EnsureTermsAccepted`, `SecurityHeaders` and the CSRF exemption still behave.
  - Test: `TenantRoutingTest` — a GET sets no session cookie and writes no
    `sessions` row; the form endpoint still gets a session and CSRF/`Origin`
    checks still apply.
  - Watch out: this is the one change that can silently break form posting; run
    the full `TenantFormTest` after it.
  - Implemented with a `tenant` middleware group (bindings, `ForceHttps`,
    `SecurityHeaders`) and only the form route in `web`. Public tenant pages no
    longer read the auth session, so a logged-in owner is not redirected to the
    terms screen while viewing their own site.
  - Verify: `php artisan test --compact tests/Feature/TenantRoutingTest.php tests/Feature/TenantFormTest.php`.

- [x] **8. Invalidate only what changed** — M · Should
  - Fix: `SitePage::saved` deletes only that page's files per host;
    `SiteContent::save` and `publish()` do one site-wide invalidation after the
    loop instead of per sibling and per `$site->touch()`.
  - Test: `StaticPageCacheTest` — editing page A leaves page B's cached file in
    place; "apply to all pages" produces one invalidation, not N.
  - Implemented with `StaticPageCache::forgetPage()` (also removes the previous
    path, so renaming a page leaves no stale file). Single-page editor saves
    invalidate just that page; shared "apply to all" saves and publish use one
    site-wide invalidation after saving quietly.
  - Verify: `php artisan test --compact tests/Feature/StaticPageCacheTest.php`.

- [x] **13. Duplicate copies its own images** — S · Should
  - Fix: on duplicate, copy the referenced logo/footer/favicon files into the
    new site's folder and rewrite the URLs (or clear them). Do it after the site
    exists, inside the existing duplicate flow.
  - Test: duplicate then delete the original → copy's logo still resolves
    (HTTP 200).
  - Implemented in `SiteAssets::copySettingsAssets()`: local settings media is
    copied and the URLs are rewritten to the new site; stale references are
    dropped and the new counter is incremented.
  - Verify: `php artisan test --compact tests/Feature/SiteBuilderTest.php --filter=duplicat`.

- [x] **18 + 19. Collapse the duplicated blocks** — M · Nice
  - Fix: `UserStorage::storeWithQuota()` used by the four upload paths; one
    `PageResponse` service for tenant + main site rendering (also the natural
    home for the `/static` header/caching rules).
  - Test: existing upload and tenant-routing tests must pass unchanged — that is
    the point.
  - Lean: about -60 lines; plus move `laravel/tinker` to `require-dev` (no app
    code uses it).
  - Implemented as `UserStorage::storeSiteFile()` / `storeTicketFiles()` (the
    three site uploads and ticket attachments share the lock + quota check) and
    `PageResponse::render()` / `notFound()` for both renderers. `laravel/tinker`
    now lives in `require-dev`.
  - Verify: the full suite is unchanged apart from the local GD-only errors;
    `php artisan test --compact tests/Feature/MainSiteTest.php tests/Feature/TenantRoutingTest.php tests/Feature/StorageUsageTest.php`.

## Left out on purpose (say no explicitly, or add)

- **10. Enforce account email verification** — declined by design. Account
  verification stays optional; only a site's contact email must be verified to
  receive form notifications (`contact_email_verified_at`), and that remains
  the existing behaviour.
- **ForceHttps only covers the app host** — tenant custom domains can stay on
  `http`, so contact-form data is sent in clear. Worth adding as item 20 if HSTS
  on customer domains matters.
- The six smaller items from the audit (registration lock contention,
  unbounded submission search, discarded page description, copy/UX nits).

## Suggested commit order

1. 1, 11, 14, 12, 5, 4 — one deploy of cheap safety fixes.
2. 9, 16, 15 — billing/infra hygiene.
3. 3+2 migration, then 7, then 17 — schema wave, one migration review.
4. 6, 8, 13 — behavior changes, full suite before shipping.
5. 18+19 last, as a pure refactor with tests untouched.
