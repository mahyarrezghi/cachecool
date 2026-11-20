# Web interface guidelines for templates

Source: <https://raw.githubusercontent.com/vercel-labs/web-interface-guidelines/main/command.md>

This is the local, project-specific copy. The upstream document changes
independently; update this file when it does. The machine-checkable subset is
enforced by `tests/Feature/TemplateIntegrityTest.php` in
`test_pages_follow_web_interface_guidelines`.

## Required on every template page

### Document and navigation

- `<html lang="...">` is present.
- A `<meta name="viewport">` that never sets `user-scalable=no` or `maximum-scale=1`.
- `<meta name="theme-color">` matches the page background.
- `<meta name="color-scheme" content="light|dark">` plus a matching
  `color-scheme` declaration on `html`.
- A skip link (`<a class="skip" href="#main">`) before the header and a
  `<main id="main">` landmark.
- Exactly one `<h1>`. Never skip a heading level (`h1` to `h3` is a failure).
- One `<header>`, `<main>` and `<footer>` per page.
- Use `<a>` for navigation and `<button>` for actions. Do not put click handlers
  on `<div>` or `<span>`.
- Icon-only buttons and links need an `aria-label`.
- Decorative inline SVG needs `aria-hidden="true"` or `role="presentation"`.
  Meaningful SVG uses `role="img"` plus an accessible name.
- Mobile menu buttons need `aria-expanded`, `aria-controls`, a label that
  changes between open and closed, Escape-to-close and focus returned to the
  trigger.
- Do not use `href="#"` as the only destination for a primary action. Placeholder
  social links are acceptable in demo content only.

### Focus and keyboard

- Interactive elements need visible focus. Use `:focus-visible`, never
  `outline: none` without a replacement.
- Sticky headers must not cover the focused element or the anchor target. Every
  template sets `scroll-padding-top` on `html`.
- Menus and compound controls need keyboard support; Escape closes the mobile
  menu.

### Forms

- Every control has a `<label>` or an `aria-label`.
- Inputs have a meaningful `name` and an `autocomplete` value. Use the correct
  `type` (`email`, `tel`, `url`, `date`, `number`) and `inputmode` where useful.
- Never block paste.
- Placeholders end with `…` and show an example pattern.
- Disabled submit buttons are not allowed. Validate on submit and keep the
  button enabled.
- Errors appear next to the field, and the first error receives focus.
- Forms post internally and use `data-cc-success` for the thank-you copy. Do
  not post to an external endpoint.
- Async results, pricing changes and validation messages need an `aria-live`
  region (`polite` unless the message is urgent).
- Dynamic pricing widgets and calculators must announce their updated value.

### Images and media

- Every `<img>` has `alt` (empty for decorative images), `width`, `height`, and
  either `loading="lazy"` (below the fold) or `fetchpriority="high"` (critical
  above-the-fold hero).
- Below-fold images are lazy loaded.
- Prefer `<video autoplay muted loop playsinline>` over animated GIFs and provide
  a still fallback.

### Animation

- Honor `prefers-reduced-motion`; every template includes a reduced-motion block.
- Animate `transform` and `opacity` only. Never `transition: all`. Animate
  progress bars with `scaleX`, not `width`.
- Animations are interruptible and decorative loops stop under reduced motion.

### Typography and content

- Use `…` not `...`; use curly quotes; use non-breaking spaces for units and
  shortcuts.
- Loading states end in `…`.
- Prices, timetables and number columns use `font-variant-numeric: tabular-nums`.
- Headings use `text-wrap: balance`.
- Long content is truncated or wrapped (`min-w-0`, `truncate`, `line-clamp-*`,
  `break-words`). Empty states must not render broken UI.
- Active voice, second person. Title Case for headings and buttons. Numerals for
  counts. Specific button labels. Error copy includes the next step.

### Layout, touch and theming

- `touch-action: manipulation` on interactive elements.
- Set `-webkit-tap-highlight-color` intentionally.
- No unwanted horizontal scrollbars.
- Native `<select>` elements set explicit `background-color` and `color`.
- Full-bleed layouts use `env(safe-area-inset-*)` where relevant.
- Modals, drawers and menus use `overscroll-behavior: contain`.

### Performance

- Do not add layout reads in render.
- Large lists (more than 50 items) are virtualized.
- Preload critical local fonts when they appear above the fold; all fonts use
  `font-display: swap`.

### Locale and state

- Format dates and numbers with `Intl.DateTimeFormat` and `Intl.NumberFormat` in
  JavaScript. Static demo copy may hardcode a value.
- Wrap brand names, code tokens and identifiers in `translate="no"` when they
  must not be translated.
- Filters, tabs, pagination and expanded panels should be reflected in the URL
  for interactive templates.
- Destructive actions need confirmation or undo.

## Manual review items

The test cannot check these; review them in the browser and with a screen
reader:

- Colour contrast (4.5:1 for body text and links).
- Quality of `alt` text and accessible names.
- Hover, active and focus contrast.
- Copy tone and claim support.
- Hydration safety, beforeunload warnings and gesture alternatives.
- Lighthouse accessibility at 1440, 1280, 768 and 375 widths.

## Running the guardrails

```sh
php artisan test --compact --filter=TemplateIntegrityTest
php artisan test --compact
vendor/bin/pint --dirty --format agent
```
