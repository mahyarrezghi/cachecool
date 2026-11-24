# Template roadmap

Statuses are updated only after `php artisan templates:scan` and the template tests pass.

## Retrofit status

Complete: navigation lists on every template, plus content lists, variants, nested lists and tables in the existing templates.

Remaining polish:

- [ ] Add explicit variant labels for any gallery or plan style that still falls back to `Style 2`.
- [ ] Audit footer link lists where a column uses varied link classes.
- [ ] Add a standards checklist to `TemplateIntegrityTest` for new list markers.

## Tier 1 — missing business verticals

- [x] `hearth-vine` — restaurant / café — Food & Drink — 1 page
- [x] `wellspring` — clinic / dental / physio — Health & Wellness — 4 pages
- [x] `halo-studio` — salon / spa / barber — Health & Wellness — 1 page
- [x] `ardent-legal` — law / accounting — Professional Services — 4 pages
- [x] `hearth-key` — estate agent / property — Real Estate & Property — 4 pages
- [x] `iron-oak` — gym / PT / yoga — Fitness & Sport — 1 page
- [x] `marlowe-goods` — boutique / local shop — Retail & Shops — 3 pages
- [x] `field-wire` — electrician / HVAC / roofing — Local Services — 1 page

## Tier 2 — backlog

- [x] `aperture` — photography / video — Personal & Portfolio — 1 page
- [x] `bright-path` — tutoring / courses — Education & Coaching — 1 page
- [x] `torque` — garage / detailing — Local Services — 1 page
- [x] `wag-and-walk` — pet grooming / vet — Local Services — 1 page
- [x] `the-foundry` — event venue / planner — Landing Pages & Events — 1 page
- [x] `harbour-house` — hotel / B&B — Travel & Stays — 1 page

## Tier 3 — thin verticals

- [x] `copper-crumb` — coffee shop / bakery — Food & Drink — 3 pages (index, menu, visit)
- [x] `ledger-lane` — accounting / bookkeeping — Professional Services — 3 pages
- [x] `sable-financial` — financial adviser / mortgage broker — Professional Services — 1 page + calculator
- [x] `launchpad` — online course / bootcamp — Education & Coaching — 1 page
- [x] `lotus-room` — yoga / pilates studio — Fitness & Sport — 2 pages
- [x] `stillwater-therapy` — therapy / counselling practice — Health & Wellness — 1 page
- [ ] `newground` — property developer / new homes — Real Estate & Property — 3 pages

## Tier 4 — new categories

- [ ] `pressroom` — blog / magazine with article page — Media & Publishing — 4 pages
- [ ] `gather-community` — church / community centre / membership club — Community & Nonprofit — 2 pages
- [ ] `civic-hall` — library / museum / gallery — Public & Civic — 1 page
- [ ] `green-gable` — landscaper / decorator / solar installer — Home & Garden — 1 page + calculator
- [ ] `openbench` — open source project / developer docs — SaaS & Apps — 3 pages
- [ ] `wild-stem` — florist / local shop showcase — Retail & Shops — 2 pages (no cart)

## Tier 5 — feature gaps

- [ ] Booking/scheduling slot picker, reused by salon, clinic, tutor and studio templates.
- [ ] Multi-page upgrades: `hearth-vine` (menu/about/visit), `iron-oak` (timetable/coaches/memberships), `halo-studio` (services/team/booking).
- [ ] Calculator expansion: solar, mortgage, insurance, landscaping.

## New categories to register

- [ ] Add `Media & Publishing`, `Community & Nonprofit`, `Public & Civic` and `Home & Garden`
      to `$categoryOrder` in `resources/views/sites/create.blade.php:23` and
      `resources/views/sites/template.blade.php:25` when the first template in each ships.

## Section reuse

- Menus, enquiries and price calculators: `long-table`, `cleaning`, `plumber`, `moving`
- Service grids, trust numbers, team and process: `halden-rowe`, `northwind`, `meridian`
- Plans, feature grids, FAQ and reviews: `relay`, `stillday`, `nimbus`
- Galleries, portfolios and case studies: `studio-kiln`, `lena-park`, `vacation-rental`
- Newsletter, countdown and registration: `sunday-sum`, `webinar`, `link-in-bio`
- Bakery menus, pre-order and opening hours: `copper-crumb`

## Done criteria per template

- [ ] Folder with `template.json`, `thumbnail.webp` at 1280px WebP quality 81, pages and assets.
- [ ] One `<header>`, `<main>` and `<footer>` per page; relative internal links.
- [ ] Wired form with `name="email"`; no external form actions.
- [ ] Lists use `data-cc-list` / `data-cc-item` and stay within two levels.
- [ ] New categories added to `$categoryOrder` in `resources/views/sites/create.blade.php`.
- [ ] `php artisan templates:scan`, template tests and a desktop/mobile preview check pass.
