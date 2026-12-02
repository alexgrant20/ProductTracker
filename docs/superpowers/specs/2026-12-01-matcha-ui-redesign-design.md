# Matcha UI redesign

Date: 2026-12-01
Status: draft, awaiting owner approval

## Intent

The owner finds the current UI "only text, no modern touch". Every page is plain slate text on white cards with an emerald accent. The goal is a visual overhaul of **every page**, giving the app a recognizable, modern look. The app stays fast to use at the counter.

The owner picked direction **D, "Matcha Mengambang"** (floating matcha) from six mockups. They also confirmed how D carries over to the Dashboard and to the phone layout. Approved mockups live in `.superpowers/brainstorm/1071-1796142037/content/` (git-ignored):

- `cashier-directions-v2.html`, option D: the Cashier on a laptop.
- `matcha-dashboard-mobile.html`: the Dashboard on a laptop, the Cashier on a phone, and the phone cart sheet.

## Goals

- Every page under `resources/views/pages` and every component under `resources/views/components` uses the Matcha look.
- The look is defined once, in a set of anonymous Blade components plus theme tokens. Pages compose components instead of repeating long Tailwind class strings.
- Products and key figures are visual, not just text: icon thumbnails on product tiles and cart lines, icons on "Right now" figures, and status pills for stock.
- Phone (PWA) and laptop both work. Laptop gets an icon rail; phone gets a floating dock.

## Non-goals

- No change to behavior, validation, routes, Livewire actions, data, or queries.
- No dark mode (still out of scope per `docs/DESIGN.md`).
- No product photos or photo upload. Thumbnails are icons only.
- No new npm or Composer dependencies.
- No new pages and no copy rewrite beyond the labels the new layout needs.
- The PWA icon PNGs stay unchanged.

## Anti-goals (a failure even if it looks good)

- A common Cashier path (walk-in sale, pickup) needs more taps or clicks than today.
- Any `wire:model`, `wire:click`, `wire:submit`, `wire:key`, `x-*` or `aria-*` attribute is lost while moving markup into components.
- Text contrast falls below WCAG AA (4.5:1 body, 3:1 large), or body text goes below 12px.
- Printed receipts and pre-order slips stop printing as plain black on white.

## Constraints

- Laravel 13, Livewire 4 single-file pages, Tailwind 4 (`@theme` and `@utility` in `resources/css/app.css`), Alpine (bundled with Livewire), Chart.js.
- English UI. Money is shown as `Rp 15,000` through the existing `idr()` helper.
- The app must render correctly offline as a PWA. Fonts must be self-hosted, not loaded from Google Fonts.
- Follow the existing component conventions: anonymous components with `@props` and `$attributes`.
- Run `vendor/bin/pint --dirty --format agent` after PHP changes. All existing tests must pass.

## Approaches considered

1. **Theme first, then polish each page.** Rewrite the existing `@utility` classes (`card`, `btn`, `field`, `chip`) and the theme tokens, then retouch page markup. This is the smallest diff, but pages keep long class strings.
2. **Blade components first (chosen).** Build a component set (`x-button`, `x-card`, `x-input`, …) on top of the theme tokens. Then convert every page to use it. Diff and risk are larger: attributes must survive the move. The owner chose this because it is tidier in the long run: one place to change the look.
3. **UI kit (Flux UI or daisyUI).** Rejected. It adds a dependency, its default look must be overridden to become Matcha anyway, and parts of Flux are paid.

## Visual system (decided)

### Tokens

Define these in `@theme` in `resources/css/app.css` as named colors, so classes read `bg-ink`, `text-muted`, and so on:

| Token | Hex | Use |
|-------|-----|-----|
| `canvas` | `#E9ECE4` | page background behind floating panels |
| `panel` | `#F8F9F5` | main floating panel |
| `surface` | `#FFFFFF` | cards, tiles, inputs, cart |
| `ink` | `#1E2A1C` | text, rail, dock, primary buttons, selected outline |
| `muted` | `#5E6B5A` | secondary text and labels |
| `line` | `#E3E8DC` | borders and dividers (inset 1px ring look) |
| `leaf` | `#C9DDB0` | active nav item, active chip, text on `ink` buttons |
| `moss` | `#3F6A2A` | positive numbers, links, revenue bars |
| `wheat` tint / text | `#F2E6D3` / `#8A5A1E` | thumbnail tint 1, low-stock pill |
| `sprout` tint / text | `#E4EED8` / `#3F6A2A` | thumbnail tint 2 |
| `berry` tint / text | `#F3DEDC` / `#9B3B33` | thumbnail tint 3, out-of-stock pill, danger |

Errors keep a red that passes AA on white. `#9B3B33`, or the current `rose-600`/`rose-700`, both work.

- **Font:** Manrope (variable, weights 400–800), self-hosted as woff2 in `public/fonts`, declared with `@font-face`, and set as `--font-sans`. Manrope is OFL-licensed; download the files once and commit them.
- **Radii:** 12px for controls, 16px for cards and tiles, 18px for floating panels and the rail, and full rounding for pills and the segmented toggle.
- **Elevation:** surfaces stay flat, with a 1px inset `line` ring. A shadow appears only on the phone cart sheet and on dialogs. No glass, no glow, no gradients.
- **Numbers:** `tabular-nums` and weight 800 for money and counts.

### Layout shell (`layouts/app.blade.php`)

- **Laptop (`md` and up):** page background `canvas` with 14px padding. On the left sits a 64px dark `ink` icon rail with rounded corners. It holds a "G" monogram, then one icon button per nav item, with the active item on a `leaf` background. Each item has a visible tooltip or `aria-label` with its name. Sign out sits at the bottom of the rail. The main content sits in a rounded `panel`.
- **Phone:** a floating dark dock sits 12px from the bottom edge. It holds Dashboard (labelled "Home"), Cashier, Pre-orders (labelled "Orders"), History, and More, with the active item on `leaf`. "More" opens the existing bottom sheet with Customers, Products and Sign out. The safe-area inset is respected.
- **Page header** component: a small `muted` date line (for example "Tuesday, 1 December"), the page title (26px, weight 800), and an actions slot on the right.
- Guests (login page) get no rail or dock; the login card is centered on `canvas`.

### Key screens

- **Cashier (laptop):** the product area and a 290px cart column sit side by side, with the cart in a white rounded card. The Sale / Pre-order toggle is a segmented pill, with the active option on `ink`. The search field and category chips share one row. The product grid has 3 columns of **horizontal tiles**: thumbnail, name, price, stock. A selected tile gets a 2px `ink` ring and a quantity bubble. Cart lines have −/+ steppers. Payment methods are a 3-way segmented choice. The total is large, and the primary button reads "Pay Rp X" on `ink` with `leaf` text. All pre-order fields (pickup date and time, customer, deposit, note) keep their current behavior inside the cart card.
- **Cashier (phone):** a single column of tiles. A `leaf` cart bar above the dock reads "N items · Rp X · View cart". Tapping it opens the cart as a bottom sheet with the same content as the laptop cart. This replaces today's emerald "View cart ↓" anchor link.
- **Dashboard:** in order:
  1. Page header with a "+ New sale" button.
  2. A "Right now" row of three icon figures: Pickups today on a dark `ink` card, plus Deposits held and Unpaid. The Unpaid and Pickups links stay as they are.
  3. Period chips and the custom date range.
  4. One white panel holding Revenue, Profit, Sales and Average per sale, separated by thin dividers.
  5. The chart (2/3 width) next to Top products and Low stock stacked (1/3 width).

  Chart colors: Revenue bars `moss`, Profit line `leaf`, or darker if contrast needs it.
- **Product thumbnails:** a `x-product-thumb` component picks an icon and tint from the product's free-text category by keyword match, case-insensitive:

  | Keywords | Icon | Tint |
  |----------|------|------|
  | bread, roti, bun | bread | `wheat` |
  | cake, kue, brownie, pastry | cake | `berry` |
  | drink, minum, coffee, kopi, tea, teh | cup | `sprout` |

  Any other category, or none, gets the product's first letter as a monogram on a tint chosen from the category name.

### Component set

Anonymous Blade components in `resources/views/components`. The names are decided; the exact props are left to the builder. Each must forward `$attributes`, so `wire:*`, `x-*`, `aria-*`, `id`, `name` and `disabled` pass through.

| Component | Replaces | Notes |
|-----------|----------|-------|
| `x-button` | `btn` utility and ad-hoc buttons | variants: primary (`ink`/`leaf`), secondary (white with ring), ghost, danger; renders `<a>` when given `href`; icon-only form needs `aria-label` |
| `x-panel` | `max-w-6xl` wrapper in layout | rounded `panel` surface pages put their content in |
| `x-card` | `card` utility | optional title |
| `x-input`, `x-select`, `x-textarea` | `field` utility | optional label and the `@error` message for a given field name |
| `x-chip` | `chip` / `chip-on` | `active` prop; renders button, link, or radio label |
| `x-segmented` | Sale/Pre-order chips, payment-method chips | radio-based where it is a form value |
| `x-icon` | inline SVG paths in layout and pages | one map of named icons: nav icons, search, bread, cake, cup, wallet, clock, bag |
| `x-product-thumb` | — | see Key screens |
| `x-stat` | dashboard figure cards | label, value, optional icon, tone, href |
| `x-page-header` | page `<h1>` rows | date line, title, actions slot |
| `x-pill` | `x-stock-badge` internals | `x-stock-badge` keeps its API and uses `x-pill` |
| `x-empty-state` | "No … yet" paragraphs | message plus an optional action |

Existing components (`shop-dialog`, `item-picker`, `customer-picker`, `payment-methods`, `pre-order-summary`, `product-tabs`, `settlement-dialog`, `stock-badge`) keep their names and props. They are restyled with the new components inside. Once no page uses the old `card`, `btn`, `field`, `chip` and `chip-on` utilities, they are removed from `app.css`.

### Other touch points

- `public/manifest.webmanifest`: set `theme_color` to `#1E2A1C` and `background_color` to `#E9ECE4`. Change the `<meta name="theme-color">` in the layout to match.
- `resources/js/app.js`: update the Chart.js colors to the tokens.
- Receipt and pre-order slip: on screen, they take the new look around the slip. The slip itself and its print output stay plain and monospace (`print:` rules unchanged).

## Testing

- All existing feature tests must stay green.
- `tests/Feature/AppTest.php:297` asserts `class="chip chip-on">7 days` and must be updated. Assert the active period through a stable hook that survives class changes, such as `aria-pressed="true"` or `aria-current`, rather than a class string.
- Add a test only where a component carries logic. Example: `x-product-thumb` keyword mapping and monogram fallback, or `x-button` rendering `<a>` when given `href`. Pure styling needs no test.
- Manual check of each page at 390px and 1280px widths, keyboard-only, before handover.

## Order of work (suggested)

1. Tokens, font and `x-icon`.
2. Core components.
3. Layout shell (rail and dock).
4. Cashier.
5. Dashboard.
6. The remaining pages.
7. Dialogs and pickers.
8. Remove the old utilities.
9. Manifest and chart colors.

## Calls settled during the builder check

These are decisions by the design author. The owner did not make them.

- **Panels are per page.** The layout renders the rail or dock and a content area on `canvas`. Pages wrap their content in a new `x-panel` component (rounded `panel` surface). The Cashier renders its cart as a separate white floating card beside the panel, as in mockup D. Every other page uses one panel.
- **Breakpoints:**
  - Rail and dock switch at `md`.
  - The Cashier cart column appears at `lg`.
  - Below `lg`, the Cashier shows the cart bar, and the existing cart `<form>` becomes a bottom sheet toggled by Alpine. It is one form, not duplicated, and closes on Escape or a backdrop click.
  - Below `md` the cart bar sits above the dock; between `md` and `lg` it sits at the bottom edge.
- **Payment methods** move to `x-segmented`. `x-payment-methods` keeps its props, so the settlement dialog and pre-order flows need no change.
- **Monogram tint** is deterministic: `crc32(category) % 3` picks `wheat`, `sprout` or `berry`. A missing category uses `sprout`.
- **Date line** format is `now()->format('l, j F')`, for example "Tuesday, 1 December".
- **Font source:** download Manrope variable woff2 (latin subset) from the `@fontsource-variable/manrope` package files on jsDelivr, without installing the package. Commit it to `public/fonts/manrope-latin-wght-normal.woff2`. If the network is unavailable, fall back to the system font stack and report it.
- **Flash and status messages** use `x-card`, or `x-pill` with the `berry`/`sprout` tones. No toast system is added.
- **Active-state hook for tests:** `x-chip` and `x-segmented` emit `aria-pressed` (on buttons) or `aria-current="page"` (on links) when active.

## Left to the builder

- Exact component props and slot names, and the spacing scale inside components.
- The SVG path for each icon. Keep the current nav icons' stroke style.
- Tooltip mechanics on the rail: `title` and `aria-label` are enough.
- How the phone cart sheet is built (Alpine toggle or Livewire state), as long as the cart content is not duplicated in markup.
- The grid column count on intermediate widths.
