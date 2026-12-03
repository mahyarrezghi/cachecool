# Template build playbook

The repeatable process used for new Cachecool templates. The `hearth-vine` template is the reference implementation.

Use this when adding a template from `templates/ROADMAP.md`. Do not reuse the same palette or layout blindly — run the design and copy steps for each vertical.

## 1. Pick the brief

Start from `templates/ROADMAP.md`:

- Template slug and display name.
- Business vertical and category.
- Number of pages.
- Any reuse notes.

Confirm the one-page/multi-page shape before writing copy. One-page templates still need a clear primary action, usually a booking, quote, call or signup.

## 2. Design with UI UX Pro Max

Load the `ui-ux-pro-max` skill, then run the design-system search:

```sh
python3 ~/.agents/skills/ui-ux-pro-max/scripts/search.py \
  "<product type> <industry> <mood>" \
  --design-system \
  -p "<Template Name>" \
  --variance 4 --motion 3 --density 5
```

Examples:

```sh
python3 ~/.agents/skills/ui-ux-pro-max/scripts/search.py \
  "restaurant cafe warm editorial" \
  --design-system -p "Hearth & Vine" --variance 4 --motion 3 --density 5
```

Useful follow-up searches:

```sh
python3 ~/.agents/skills/ui-ux-pro-max/scripts/search.py "restaurant cafe culinary" --domain product
python3 ~/.agents/skills/ui-ux-pro-max/scripts/search.py "warm dark wine ember cream" --domain color
python3 ~/.agents/skills/ui-ux-pro-max/scripts/search.py "restaurant menu editorial serif" --domain typography
python3 ~/.agents/skills/ui-ux-pro-max/scripts/search.py "restaurant reservation form hours" --domain ux
```

Use the output as a starting point, not a mandate. The design-system result can recommend a generic style for an overlapping query; check it against the product search and the template's positioning. For `hearth-vine`, the restaurant typography and warm palette were kept, while the layout was made darker and more editorial so it did not duplicate `long-table`.

Before building, write down:

- Typography pairing.
- Colour tokens with hex values.
- Section order and layout.
- Motion level.
- Accessibility constraints.
- One thing that makes the template visually distinct from existing templates in the same category.

## 3. Write the copy with the copywriting skill

Load the `copywriting` skill. Define:

- Page purpose and the single primary action.
- Audience and the problem they arrive with.
- Offer and what makes it different.
- Proof points or, for demo content, clearly fictional example quotes.

Write in this order:

1. Hero headline: outcome first, then specificity.
2. Subheadline: who it is for, where, and what they get.
3. Primary CTA: action + result, for example `Book a table`, not `Learn more`.
4. Section headings that each advance one argument.
5. Final CTA with risk reversal or a practical note.

Rules:

- Use plain, specific language.
- Avoid unsupported statistics.
- Keep demo testimonials fictional and low-risk.
- Keep one primary action per page.
- Put practical objections near the CTA: opening hours, response time, table hold, turnaround, guarantees.

For `hearth-vine`, the copy deck was:

- Hero: `Cooked over fire. Poured with care.`
- CTA: `Book a table`.
- Menu: `At the hearth`.
- Wine: `Bottles with a point of view.`
- Visit: `Find us on North Mississippi.`
- Reservation: `Save your seat.`

## 4. Source stock photography

Image CDNs are blocked in this environment. Use the local proxy:

```sh
curl --proxy http://127.0.0.1:10808 ...
```

Search Unsplash through the proxy and extract image IDs with their alt text:

```sh
curl -L -s --proxy http://127.0.0.1:10808 \
  "https://unsplash.com/s/photos/restaurant-interior" |
python3 -c '
import sys, re, html
s = sys.stdin.read()
for m in re.finditer(r"<img[^>]+>", s):
    tag = m.group(0)
    alt = re.search(r"alt=\"([^\"]*)\"", tag)
    src = re.search(r"src=\"([^\"]*)\"", tag)
    if src and "images.unsplash.com/photo-" in src.group(1):
        print(html.unescape(alt.group(1) if alt else ""), "|", src.group(1).split("?")[0])
'
```

Download the chosen image at the size you need:

```sh
curl -L --proxy http://127.0.0.1:10808 --fail \
  -o /tmp/hero.jpg \
  'https://images.unsplash.com/photo-...?auto=format&fit=crop&w=2000&q=88'
```

Convert to local WebP:

```sh
cwebp -quiet -q 82 -resize 1600 0 /tmp/hero.jpg -o templates/<slug>/assets/img/dining-room.webp
```

Then:

- Serve every image from `assets/img/`.
- Never hotlink to Unsplash, Pexels or another image CDN.
- Write descriptive alt text.
- Add real `width` and `height` attributes.
- Use `fetchpriority="high"` on the hero image.
- Use `loading="lazy"` below the fold.
- Check the downloaded image dimensions before writing the attributes.
- If the image host is unavailable, reuse validated local stock photos from existing templates rather than adding a new dependency.

`TemplateIntegrityTest` rejects `images.unsplash.com`, `unsplash.com`, `fonts.googleapis.com`, `fonts.gstatic.com`, `application/ld+json`, missing local assets and external form actions.

Photos are third-party assets, not template code: only use a source whose licence
allows commercial redistribution, and never commit an image you cannot trace to
a licence. The bundled photos are Unsplash (see `templates/ATTRIBUTION.md`) and
are demo content, not MIT-covered.

## 5. Self-host the fonts

Request the Google Fonts CSS with a browser user agent so it returns WOFF2 files:

```sh
curl -L -s 'https://fonts.googleapis.com/css2?family=Karla:wght@300;400;500;600;700&family=Playfair+Display+SC:wght@400;700&display=swap' \
  -H 'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36'
```

Download the `latin` and `latin-ext` WOFF2 files into `assets/fonts/`, then write `assets/css/fonts.css` with:

- `font-display: swap`.
- The same `unicode-range` values as the returned CSS.
- A local `src: url(../fonts/...)`.
- A weight range such as `300 700` when the returned file supports it.

No page may link to Google Fonts directly.

## 6. Build the template

Folder shape:

```text
templates/<slug>/
  template.json
  thumbnail.webp
  index.html
  assets/css/fonts.css
  assets/css/style.css
  assets/fonts/*.woff2
  assets/img/*.webp
```

`template.json`:

```json
{
  "name": "Hearth & Vine",
  "description": "Candlelit neighbourhood bistro with a seasonal menu, natural wine list and reservation form.",
  "category": "Food & Drink"
}
```

### Template questionnaire (`brief`)

Every template also ships the questions the copy assistant asks a customer.
They are rendered under the shared business questions, so only ask for facts
this template visibly needs (menu, timetable, listings, plans, team) that the
core questions do not already cover.

```json
{
  "name": "Hearth & Vine",
  "description": "Candlelit neighbourhood bistro with a seasonal menu, natural wine list and reservation form.",
  "category": "Food & Drink",
  "brief": {
    "intro": "Tell us about the food, wine and how reservations work.",
    "questions": [
      {
        "key": "menu",
        "label": "Menu highlights",
        "type": "textarea",
        "required": true,
        "hint": "One per line: dish — short description and price."
      },
      {
        "key": "reservations",
        "label": "How do reservations work?",
        "type": "text"
      }
    ]
  }
}
```

Rules:

- 2–8 questions, keys unique, lowercase `[a-z0-9_]`, max 40 characters.
- Types: `text`, `textarea`, `select`. `select` needs at least two `options`.
- One required question per template. Support `hint` and `placeholder`.
- Never reuse a core key: `business_name`, `what_you_do`, `audience`,
  `differentiators`, `existing_copy`, `offerings`, `primary_cta`,
  `contact_email`, `contact_phone`, `location`, `address`, `hours`,
  `social_links`, `tone`, `language`, `notes`.
- Ask for prices, statistics, reviews or credentials only with wording that
  tells the customer to include real figures they can stand behind.
- Keep `intro` under 240 characters. `TemplateBriefTest` enforces all of this.

Markup requirements:

- One `<header>`, `<main>` and `<footer>` per page.
- Skip link and visible focus states.
- Relative asset paths.
- App credit in the footer:
  `data-cc-app-credit` and `data-cc-app-name`.
- Semantic section headings and `aria-labelledby` where useful.
- Forms post internally, include `name="email"`, and use `data-cc-success` for the thank-you message.
- No external form action.

Follow `.ai/rules/web-interface-guidelines.md` for accessibility, focus, forms,
animation, typography, images and performance. The machine-checkable subset is
enforced by `TemplateIntegrityTest::test_pages_follow_web_interface_guidelines`.
In particular, every page needs `color-scheme` and `theme-color`, a skip link,
one `h1` without skipped heading levels, focus-visible styles, `touch-action`,
`scroll-padding-top`, tabular numerals, balanced heading wrapping, explicit
select styling, image dimensions plus a loading hint, autocomplete on inputs,
placeholders ending in `…`, and Escape-to-close on the mobile menu.

Use the list markers documented in `README.md`:

- `data-cc-list` on the container.
- `data-cc-item` on each direct child.
- `data-cc-section` for sidebar grouping.
- Optional `data-cc-shared` and `data-cc-active-class` for multi-page nav.
- Maximum two levels.
- No `id`, `<script>` or `<form>` inside list items.
- List names must be unique at the same level.

Plan nested lists deliberately. For example, `hearth-vine` uses one `menu` list whose items each contain a nested `dishes` list.

Add the category to both gallery views:

- `resources/views/sites/create.blade.php`
- `resources/views/sites/template.blade.php`

Run `php artisan templates:scan` after the HTML is in place.

## 7. Generate the thumbnail

1. Start the local app and sign in with the demo editor.
2. Open the template preview.
3. Set the browser viewport to 1280px.
4. Confirm the page has no horizontal scroll.
5. Take a full-page screenshot inside the workspace.
6. Convert it:

```sh
cwebp -quiet -q 81 -resize 1280 0 thumbnail-raw.png -o thumbnail.webp
rm thumbnail-raw.png
```

The thumbnail must be a WebP, 1280px wide, quality 81.

## 8. Verify

Run:

```sh
php artisan templates:scan
php artisan test --compact --filter=TemplateIntegrityTest
php artisan test --compact
vendor/bin/pint --dirty --format agent
```

Then walk `.ai/rules/web-interface-guidelines.md` for the manual items the test
cannot cover: contrast, `alt` text quality, accessible names, hover/active
contrast and copy claims.

Browser checks:

- 1440, 1280, 768 and 375 widths.
- No horizontal scroll.
- Mobile nav opens, closes and updates `aria-expanded`.
- All images load, including lazy images after scrolling.
- Form labels are visible and focus states work.
- Preview displays the expected fonts, colours and section order.
- Lighthouse desktop and mobile accessibility are clean.
- Contrast is at least 4.5:1 for body text, labels and links.
- CTA foreground/background contrast is at least 4.5:1.
- Accessible names match visible text; avoid `aria-label` that omits visible words.

Only then mark the template done in `templates/ROADMAP.md`.

## 9. Recurring pitfalls

- Light-section eyebrow text and links need a darker accent than the CTA background. `hearth-vine` uses `--ember-text` on cream.
- Gold on a wine/red background can fail contrast. `hearth-vine` uses `--gold-on-wine`.
- Do not use a generic `aria-label` on a brand link if it does not include the visible text.
- Do not put ids on list items; the editor rejects them.
- Do not rely on hover for any primary action.
- Do not add GSAP, icon libraries or a CSS framework for a one-page template. CSS transitions and inline SVG are enough.
- Do not create a new base folder or change dependencies for a template.

## Reference implementation

`hearth-vine` is the worked example:

- Page: `templates/hearth-vine/index.html`
- Styles: `templates/hearth-vine/assets/css/style.css`
- Fonts: `templates/hearth-vine/assets/css/fonts.css`
- Meta: `templates/hearth-vine/template.json`
- Thumbnail: `templates/hearth-vine/thumbnail.webp`

Its palette is a good example of separating brand accents from text-safe accents:

```css
--ink: #171310;
--surface: #211A16;
--cream: #F4EBDD;
--muted: #C9B9A7;
--ember: #B94E24;
--ember-text: #A8431F;
--wine: #7C2D3A;
--gold: #C9A36A;
--gold-on-wine: #D8B37F;
```

Use the pattern, not the exact palette. Each new vertical should get its own design-system search and its own contrast check.

## Tools used

- `ui-ux-pro-max` skill: design system, product, colour, typography and UX searches.
- `copywriting` skill: positioning, headline, CTA and section copy.
- Unsplash via `curl --proxy http://127.0.0.1:10808` for stock photography.
- `cwebp` for local WebP conversion.
- Google Fonts CSS + WOFF2 files for self-hosted fonts.
- Chrome DevTools browser tools for preview, responsive checks, screenshots and Lighthouse.
- Laravel `templates:scan`, PHPUnit test commands and Laravel Pint.
