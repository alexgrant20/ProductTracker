# Matcha UI Redesign Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Restyle every page of GraciaBakeHouse in the approved "Matcha" look. The look lives in a set of anonymous Blade components and theme tokens. No behavior changes.

**Architecture:** Tailwind 4 `@theme` tokens and a self-hosted Manrope font define the look. Anonymous Blade components in `resources/views/components` wrap it. Each Livewire page is rewritten to compose those components, with every `wire:*`, `x-*` and `aria-*` attribute kept. The old `card`, `btn`, `field`, `chip` and `chip-on` utilities are deleted at the end.

**Tech Stack:** Laravel 13, Livewire 4 single-file pages, Alpine (bundled), Tailwind 4 via Vite, Chart.js 4, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-01-matcha-ui-redesign-design.md`. Read it first. Its "Visual system" tokens, "Key screens" and "Calls settled during the builder check" sections are binding. Approved mockups are in `.superpowers/brainstorm/1071-1796142037/content/`: `cashier-directions-v2.html` option D, and `matcha-dashboard-mobile.html`.

## Global Constraints

- No change to routes, Livewire properties or actions, validation, queries, models or migrations.
- No new npm or Composer dependencies. Chart.js stays.
- UI copy is English. Money goes through `idr()` (`app/helpers.php`), shown as `Rp 15,000`.
- Token hex values are exactly the spec's: `canvas #E9ECE4`, `panel #F8F9F5`, `surface #FFFFFF`, `ink #1E2A1C`, `muted #5E6B5A`, `line #E3E8DC`, `leaf #C9DDB0`, `moss #3F6A2A`, `wheat #F2E6D3/#8A5A1E`, `sprout #E4EED8/#3F6A2A`, `berry #F3DEDC/#9B3B33`.
- Radii: 12px for controls, 16px for cards and tiles, 18px for panels and the rail, full for pills. No glass, glow or gradients. Shadows only on dialogs and the phone cart sheet.
- Text contrast is at least WCAG AA, and no body text is below 12px.
- Every component forwards `$attributes`.
- Print output of the receipt and the pre-order slip stays plain black on white: the rail, dock, canvas and panel get `print:hidden` or neutral print styles.
- After PHP or Blade edits, run `vendor/bin/pint --dirty --format agent`.
- Tests: `php artisan test --compact` (or `--filter`). Every existing test stays green.
- Create test files with `php artisan make:test --phpunit <Name> --no-interaction`.
- Commit after each task. End each commit message with `Co-Authored-By: GPT <noreply@openai.com>`.

## Review Focus

1. **Validation errors on the phone cart sheet.** A failed save or checkout while the sheet is closed must open the sheet, so the error is visible. The test for this is in Task 7.
2. **Long product, variant or option names.** They must wrap or truncate inside horizontal tiles, cart lines and pills without overflowing horizontally at 390px width. Task 7 checks this manually; the existing classes `break-words` and `min-w-0` must be kept.
3. **Icon-only rail links need accessible names and a visible focus ring.** Each has `aria-label`, and the active link has `aria-current="page"`. The test is in Task 4.
4. **Many categories on a phone.** The chip row scrolls horizontally, as today, instead of wrapping into many lines. Task 7 checks this manually.
5. **Printing the receipt or slip.** The shell must not print. The test asserts `print:hidden` on the rail and dock (Task 4).

---

### Task 1: Page smoke-test safety net

**Files:**
- Create: `tests/Feature/PageRenderTest.php`

**Interfaces:**
- Produces: `PageRenderTest` with one test per route. Later tasks rerun it after every page change.

- [ ] **Step 1: Write the tests**
  - `test_guest_sees_login_page`: `get('/login')` returns 200 and shows `GraciaBakeHouse`.
  - `test_every_authenticated_page_renders`:
    1. Log in a user created with `User::create([...])`, as in `AppTest::login()`.
    2. Seed a product with a variant, a customer, a pre-order and a sale. Use the factories plus `Sale::checkout(...)` the way `AppTest` does.
    3. `get(route(...))` must return 200 for `dashboard`, `cashier`, `sales`, `sales.show`, `pre-orders`, `pre-orders.show`, `customers`, `customers.show`, `products` and `options`.
- [ ] **Step 2: Run them**
  - Run: `php artisan test --compact --filter=PageRenderTest`
  - Expected: PASS against the current UI.
- [ ] **Step 3: Commit:** `test: add page render smoke tests`

### Task 2: Tokens, font, icons, pills

**Files:**
- Modify: `resources/css/app.css`
- Create: `public/fonts/manrope-latin-wght-normal.woff2`
- Create: `resources/views/components/icon.blade.php`
- Create: `resources/views/components/pill.blade.php`
- Modify: `resources/views/components/stock-badge.blade.php`
- Test: `tests/Feature/UiComponentsTest.php`, created with `make:test`

**Interfaces:**
- Produces:
  - Tailwind color utilities for every token: `bg-canvas`, `text-ink`, `ring-line`, `bg-wheat`, `text-wheat-ink`, and so on.
  - The theme declares each tint pair as `--color-wheat`/`--color-wheat-ink`, `--color-sprout`/`--color-sprout-ink` and `--color-berry`/`--color-berry-ink`.
  - `--font-sans` is Manrope, falling back to the current system stack.
  - `<x-icon name="..." />` renders an inline 24×24 stroke `<svg aria-hidden="true">` with `$attributes` merged.
    - Names: `dashboard`, `cashier`, `pre-orders`, `history`, `customers`, `products`, `more`, `search`, `bread`, `cake`, `cup`, `wallet`, `clock`, `bag`, `plus`, `minus`, `close`, `logout`.
    - Path data for the six nav icons is copied from the current `$nav` array in `layouts/app.blade.php`. The rest come from the mockups or are drawn in the same stroke style.
    - An unknown name throws `InvalidArgumentException`.
  - `<x-pill tone="neutral|wheat|sprout|berry">`: a rounded-full pill, 12px, weight 800.
  - `x-stock-badge` keeps `@props(['stock'])` and now renders `x-pill`: `berry` at 0, `wheat` at or below `config('app.low_stock')`, otherwise `neutral`.

- [ ] **Step 1: Write the failing tests** in `UiComponentsTest`, using `$this->blade(...)`:
  - `test_icon_renders_named_svg`: `<x-icon name="cashier" class="size-5" />` shows `<svg`, `aria-hidden="true"` and `size-5`.
  - `test_icon_rejects_unknown_name`: `expectException(InvalidArgumentException::class)` when rendering `<x-icon name="nope" />`. Unwrap a `ViewException` if needed.
  - `test_stock_badge_tones`: `stock` 0 shows `bg-berry`, and 50 shows neither `bg-berry` nor `bg-wheat`.
- [ ] **Step 2: Run** `php artisan test --compact --filter=UiComponentsTest`. Expected: FAIL, because the component is not found.
- [ ] **Step 3: Download the font.**
  - Source: `https://cdn.jsdelivr.net/npm/@fontsource-variable/manrope@5/files/manrope-latin-wght-normal.woff2`
  - Save it to `public/fonts/manrope-latin-wght-normal.woff2`.
  - If the download fails, skip the file, keep the system font stack, and say so in the task report.
- [ ] **Step 4: Add the theme to `app.css`.**
  - Add `@font-face` with `font-weight: 400 800`, `font-display: swap`, and `src: url('/fonts/manrope-latin-wght-normal.woff2')`.
  - Add the `@theme` tokens.
  - Leave the old `@utility` blocks in place; Task 10 removes them.
- [ ] **Step 5: Implement `icon`, `pill` and the new `stock-badge` body.**
- [ ] **Step 6: Run the tests.**
  - `php artisan test --compact --filter=UiComponentsTest` passes.
  - `--filter=PageRenderTest` still passes.
  - `npm run build` succeeds.
- [ ] **Step 7: Pint, then commit:** `feat(ui): add Matcha tokens, Manrope font, icon and pill components`

### Task 3: Core components

**Files:**
- Create in `resources/views/components/`: `button.blade.php`, `chip.blade.php`, `segmented.blade.php`, `input.blade.php`, `select.blade.php`, `textarea.blade.php`, `card.blade.php`, `panel.blade.php`, `stat.blade.php`, `page-header.blade.php`, `empty-state.blade.php`
- Test: `tests/Feature/UiComponentsTest.php`

**Interfaces:**
- Consumes: the tokens and `x-icon` from Task 2.
- Produces:
  - **`<x-button variant="primary|secondary|ghost|danger" size="md|sm|icon" href="?" icon="?">`**
    - Renders `<a>` when `href` is set; otherwise `<button>` with `type="button"`, unless `type` is passed.
    - `primary` is `bg-ink text-leaf`. `secondary` is `bg-surface ring-1 ring-line text-ink`. `ghost` is transparent `text-muted`. `danger` is `text-berry-ink`.
    - Includes `focus-visible:ring-2 ring-offset-2`, `active:scale-95` and `disabled:opacity-50`.
  - **`<x-chip :active="bool" href="?" as="button|a|label">`**
    - An active chip is `bg-leaf text-ink`; an inactive chip is `bg-surface ring-1 ring-line text-muted`.
    - When active, a button chip emits `aria-pressed="true"` (`"false"` otherwise), and a link chip emits `aria-current="page"`.
    - A label chip carries no aria state; its radio input inside is the state.
  - **`<x-segmented name="..." :options="[value => label]" :value="current" model="livewireProp">`**
    - A rounded-full track in `bg-line`, with the active segment `bg-ink text-panel`.
    - Each segment is a `<label>` wrapping an `sr-only` radio bound with `wire:model.live="{{ $model }}"`, plus `focus-within` ring.
    - Also has a button mode: `:buttons="true"` renders buttons that run `wire:click="$set('{{ $model }}', value)"` with `aria-pressed`. This mode is used for the Cashier Sale/Pre-order toggle.
  - **`<x-input label="?" name="?" />`**, **`<x-select>`** and **`<x-textarea>`**
    - Render an optional `<label>` wrapping the control.
    - The control is `bg-surface rounded-xl ring-1 ring-line px-3 py-2.5 focus:ring-2 focus:ring-ink`.
    - `@error($name)` renders `<p class="text-sm text-berry-ink">`.
    - All other attributes go on the control itself, not the wrapper.
  - **`<x-card title="?">`**: `bg-surface rounded-2xl ring-1 ring-line p-4`. Has an optional `<h2>` title.
  - **`<x-panel>`**: `bg-panel rounded-[18px] p-4 md:p-5`, with `print:bg-white print:p-0`.
  - **`<x-stat label value icon="?" tone="default|hero" href="?">`**
    - `hero` is `bg-ink text-panel` with the label in `leaf`.
    - The icon is a 42px tile.
    - Renders `<a wire:navigate>` when `href` is set.
  - **`<x-page-header title :date="bool=true">`**
    - When `date` is true, shows a muted date line with `now()->format('l, j F')`.
    - The `<h1>` is `text-[26px] font-extrabold tracking-tight`.
    - Default slot holds the right-hand actions.
  - **`<x-empty-state message>`**: a muted centered paragraph, plus an optional slot for the action.

- [ ] **Step 1: Write failing tests** in `UiComponentsTest`:
  - `test_button_renders_link_when_href_given`: `<x-button href="/cashier">Go</x-button>` shows `<a` and `href="/cashier"`, and does not show `<button`.
  - `test_button_forwards_livewire_attributes`: `<x-button wire:click="save">Save</x-button>` shows `wire:click="save"` and `type="button"`.
  - `test_active_chip_button_is_pressed`: `<x-chip :active="true">7 days</x-chip>` shows `aria-pressed="true"`.
  - `test_active_chip_link_is_current`: `<x-chip href="/products" :active="true">Products</x-chip>` shows `aria-current="page"`.
  - `test_input_shows_validation_error`:
    1. Share an error bag with `note => 'Too long'` through `$this->withViewErrors(['note' => 'Too long'])`.
    2. Render `<x-input name="note" label="Note" wire:model="note" />`.
    3. Assert it shows `Too long` and `wire:model="note"`.
  - `test_page_header_shows_date_line`:
    1. Freeze time at `2026-12-01`.
    2. Render `<x-page-header title="Cashier" />`.
    3. Assert it shows `Tuesday, 1 December` and `Cashier`.
- [ ] **Step 2: Run them.** Expected: FAIL.
- [ ] **Step 3: Implement the components** listed under Interfaces.
- [ ] **Step 4: Run** `--filter=UiComponentsTest`. Expected: PASS.
- [ ] **Step 5: Pint, then commit:** `feat(ui): add core Matcha Blade components`

### Task 4: Layout shell (rail, dock) and PWA colors

**Files:**
- Modify: `resources/views/layouts/app.blade.php`
- Modify: `public/manifest.webmanifest`
- Test: `tests/Feature/PageRenderTest.php`

**Interfaces:**
- Consumes: `x-icon` and `x-button`.
- Produces: the `main` content area is a plain container on `bg-canvas`, with no white wrapper. Pages supply their own `x-panel`, and from this task on every page body must be wrapped in one. Tasks 6–9 do this; until then, pages render directly on `canvas`, which is acceptable for intermediate commits.

- [ ] **Step 1: Write failing tests** in `PageRenderTest`:
  - `test_rail_marks_current_page`:
    1. As the authenticated user, `get(route('cashier'))`.
    2. Assert the response shows `aria-label="Cashier"` and `aria-current="page"`.
    3. `assertSeeInOrder(['aria-label="Cashier"', 'aria-current="page"'])` is acceptable here.
  - `test_shell_is_hidden_in_print`: on the dashboard response, assert `print:hidden` appears at least twice, once for the rail and once for the dock.
- [ ] **Step 2: Run them.** Expected: FAIL.
- [ ] **Step 3: Rewrite the layout.**
  - `<body class="bg-canvas text-ink font-sans">`.
  - **Rail** (`md:` and up):
    - A fixed 64px `bg-ink rounded-[18px]` column inset 14px from the edges.
    - A `leaf` "G" monogram on top.
    - One `<a wire:navigate aria-label="{label}" title="{label}">` per nav item.
    - The active item is chosen by `request()->routeIs(...)` and gets `bg-leaf text-ink` plus `aria-current="page"`.
    - Sign out is a form button at the bottom.
  - **Dock** (below `md`):
    - A fixed `bottom-3 inset-x-3 bg-ink rounded-[20px]` grid of 5 items.
    - Labels: Home, Cashier, Orders, History, More.
    - Respects the safe area, `pb-[env(safe-area-inset-bottom)]`.
    - "More" keeps the existing Alpine bottom sheet with Customers, Products and Sign out, restyled with `x-button`.
  - **Removed:** the old mobile top bar.
  - **`<main>` padding:** `md:pl-[92px] p-3.5 pb-28 md:pb-3.5`.
  - **Theme color:** `<meta name="theme-color" content="#1E2A1C">`.
- [ ] **Step 4: Update the manifest:** `"theme_color": "#1E2A1C"`, `"background_color": "#E9ECE4"`.
- [ ] **Step 5: Run** `--filter=PageRenderTest` (PASS), then `npm run build`.
- [ ] **Step 6: Pint, then commit:** `feat(ui): Matcha app shell with icon rail and floating dock`

### Task 5: Product thumbnail

**Files:**
- Create: `resources/views/components/product-thumb.blade.php`
- Test: `tests/Feature/UiComponentsTest.php`

**Interfaces:**
- Produces: `<x-product-thumb :name="string" :category="?string" size="md|sm">`.
  - `md` is a 52px tile with a 26px icon (rounded 14px).
  - `sm` is a 38px tile with a 20px icon (rounded 10px).
- Mapping, a case-insensitive `str_contains` on the category, checked in this order:

  | Keywords | Icon | Tint |
  |----------|------|------|
  | bread, roti, bun | `bread` | `wheat` |
  | cake, kue, brownie, pastry | `cake` | `berry` |
  | drink, minum, coffee, kopi, tea, teh | `cup` | `sprout` |

  - Otherwise: a monogram, `mb_strtoupper(mb_substr($name, 0, 1))`.
  - Monogram tint: `['wheat', 'sprout', 'berry'][crc32($category) % 3]`, or `sprout` when the category is null or empty.

- [ ] **Step 1: Write failing tests:**
  - `test_thumb_maps_category_keywords`: `Roti Manis` shows the bread `<svg` and `bg-wheat`, and `Drinks` shows `bg-sprout`.
  - `test_thumb_falls_back_to_monogram`: name `apple pie` with category `Seasonal` shows `>A<` and does not show `<svg`.
  - `test_thumb_without_category_uses_sprout`.
- [ ] **Step 2: Run them.** Expected: FAIL.
- [ ] **Step 3: Implement the component.**
- [ ] **Step 4: Run them.** Expected: PASS.
- [ ] **Step 5: Commit:** `feat(ui): add category-based product thumbnail`

### Task 6: Dialogs, pickers and shared order components

**Files:**
- Modify in `resources/views/components/`: `shop-dialog`, `item-picker`, `customer-picker`, `payment-methods`, `pre-order-summary`, `product-tabs`, `settlement-dialog` (all `.blade.php`)

**Interfaces:**
- Consumes: `x-button`, `x-chip`, `x-segmented`, `x-input`, `x-icon` and `x-pill`.
- Produces: the same component names and `@props` as today.

**Changes:**
- **`payment-methods`** renders `x-segmented` (radio mode) bound to its `field`.
- **Dialogs**
  - Backdrop: `bg-ink/40`.
  - Sheet: `bg-surface rounded-t-[26px] md:rounded-2xl shadow-[0_-10px_30px_rgba(30,42,28,.18)]`, with a grab handle on phone.
  - Buttons: Cancel is `secondary`, Confirm is `primary`.
- **Item picker**
  - Size and option radios become `x-chip as="label"`.
  - Checked state: `peer-checked:bg-ink peer-checked:text-panel`.
  - Quantity uses −/+ steppers with `x-icon` and the round style from the mockup.
- **`product-tabs`** uses `x-chip href` with `:active`.

- [ ] **Step 1: Restyle each component.** Keep every `wire:*`, `x-*`, `aria-*`, `name`, `value`, `@disabled` and `@error`.
- [ ] **Step 2: Run** `php artisan test --compact`. Expected: all PASS. `PreOrderTest` and `AppTest` drive these dialogs.
- [ ] **Step 3: Pint, then commit:** `feat(ui): restyle dialogs, pickers and payment selector`

### Task 7: Cashier page

**Files:**
- Modify: `resources/views/pages/cashier.blade.php` (markup section only, from about line 315 to the end)
- Test: `tests/Feature/PreOrderTest.php`, or `AppTest`, whichever holds cashier checkout tests

**Interfaces:**
- Consumes: Tasks 2–6.
- Laptop (`lg:`):
  - `grid lg:grid-cols-[1fr_290px] gap-3.5`.
  - Left: an `x-panel` holding:
    - `x-page-header`, with the Sale/Pre-order `x-segmented :buttons="true"` in its slot.
    - A row with the search `x-input` and category `x-chip`s.
    - A product grid of horizontal tiles, `grid-cols-2 xl:grid-cols-3`. Each tile: `x-product-thumb`, name, `idr` price with the existing "from" logic, and stock.
    - Selected tile: `ring-2 ring-ink` with a quantity bubble.
  - Right: the cart `<form id="cart">` as a white floating card, sticky at the top.
- Below `lg`:
  - The same `<form>` becomes a fixed bottom sheet.
  - Alpine state lives on the page root: `x-data="{ cartOpen: @js($errors->any()) }"`. The sheet is shown when `cartOpen`, and the backdrop click and Escape both close it.
  - A `leaf` cart bar reads `{n} item(s) · Rp X` with a "View cart" label. It sets `cartOpen = true` and replaces the old `<a href="#cart">` bar. It sits at `bottom-24` below `md`, and at `bottom-4` between `md` and `lg`.
- Cart lines: `x-product-thumb size="sm"`, name, options, line total, and round −/+ steppers. The quantity input is kept.
- The total is large (`text-[26px] font-extrabold tabular-nums`).
- The submit button is `x-button variant="primary"` and reads `Pay {{ idr($total) }}` in sale mode. Keep the existing pre-order and edit labels.

- [ ] **Step 1: Write the failing test** `test_cart_sheet_opens_when_checkout_fails`:
  1. `Livewire::test('pages::cashier')`.
  2. Trigger a validation error the existing tests already provoke. Use the same setup, for example a pre-order missing its customer, or an empty cart if `save` validates it.
  3. Call `save`.
  4. `assertSeeHtml('cartOpen: true')`.
- [ ] **Step 2: Run it.** Expected: FAIL.
- [ ] **Step 3: Rewrite the markup.** Keep all bindings, `wire:key`s, `@error`s and pre-order fields: pickup date and time, `x-customer-picker`, deposit with `x-payment-methods`, and note.
- [ ] **Step 4: Run** `php artisan test --compact`. Expected: all PASS.
- [ ] **Step 5: Manual check at 390px and 1280px.** Long names do not overflow (Review Focus 2), the chip row scrolls horizontally on the phone (Review Focus 4), and the keyboard can reach the tiles, the cart and the sheet.
- [ ] **Step 6: Pint, then commit:** `feat(ui): Matcha cashier with floating cart and phone cart sheet`

### Task 8: Dashboard and chart colors

**Files:**
- Modify: `resources/views/pages/dashboard.blade.php` (markup only)
- Modify: `resources/js/app.js` (dataset colors only)
- Modify: `tests/Feature/AppTest.php:297`

**Layout (inside one `x-panel`):**
1. `x-page-header` with a "+ New sale" `x-button href=route('cashier')` in its slot.
2. "Right now": `grid sm:grid-cols-[1.2fr_1fr_1fr]` of `x-stat`:
   - Pickups today: `hero`, icon `bag`, `href` to pre-orders, value `"{n} orders"`.
   - Deposits held: icon `wallet`.
   - Unpaid: icon `clock`, `href` to `sales?unpaid=1`.
3. Period: `x-chip`s with `wire:click="setPeriod(...)"` and `:active`. The custom range is a chip-styled container around the two date inputs, which keep their `wire:model.live` and `aria-label`s.
4. One `bg-surface rounded-2xl ring-1 ring-line` panel with 4 cells divided by `border-l border-line`: Revenue, Profit (`text-moss`, or `text-berry-ink` when negative), Sales, Average per sale.
5. `grid lg:grid-cols-[1.6fr_1fr]`:
   - The chart `x-card` titled "Daily revenue & profit", with the hint "Click a bar to see that day's sales". It keeps `x-data="salesChart"`, `data-chart` and `wire:ignore`.
   - A stack of a "Top products" `x-card` (rank tile, name, `× qty`, revenue) and a "Low stock" `x-card` (`x-stock-badge` and a "+ Stock" link).
   - Empty lists use `x-empty-state`.

**Chart:** Revenue bars `#3F6A2A`, Profit line `#8A5A1E`. `leaf` is too light for a line on white, so this uses the spec's "darker if contrast needs it" option.

- [ ] **Step 1: Change the test.** At `AppTest.php:297`, replace `assertSeeHtml('class="chip chip-on">7 days')` with an assertion that the active period chip is pressed: `assertSeeHtmlInOrder(['aria-pressed="true"', '7 days'])`. Run it; expected FAIL.
- [ ] **Step 2: Rewrite the markup** and the chart colors.
- [ ] **Step 3: Run** `php artisan test --compact` (all PASS) and `npm run build`.
- [ ] **Step 4: Pint, then commit:** `feat(ui): Matcha dashboard`

### Task 9: Remaining pages

**Files (markup only):**
- `resources/views/pages/`: `sales`, `receipt`, `pre-orders`, `pre-order-slip`, `customers`, `customer`, `products`, `options`, `login` (all `.blade.php`)

**Rules for every page:**
- Wrap the body in `x-panel` and start with `x-page-header`.
- Lists become rows inside `x-card`s, with `x-pill` for statuses:
  - Pre-order: open is `sprout`, picked up is `neutral`, cancelled is `berry`.
  - Unpaid is `berry`.
- Every control uses Task 3 components. Empty lists use `x-empty-state` with the page's existing message.
- Flash and status messages (on any page, including Cashier and Dashboard) use `x-card`, or `x-pill` with the `sprout` tone for success and `berry` for errors. No toast system is added.
- **Products list:** rows start with `x-product-thumb size="sm"`.
- **Receipt and slip:** the slip keeps its monospace block and every `print:` class. Only the surrounding screen chrome (share and print buttons, header) is restyled.
- **Login:** a centered `x-card` on `canvas`, with the brand "GraciaBakeHouse" in `ink` above a `leaf` "G" tile. Fields use `x-input`, and the submit is a `primary` `x-button`.

- [ ] **Step 1: Convert `sales`, `receipt`, `pre-orders` and `pre-order-slip`.** Run `php artisan test --compact` (all PASS), then commit: `feat(ui): Matcha sales and pre-order pages`.
- [ ] **Step 2: Convert `customers`, `customer`, `products`, `options` and `login`.** Run `php artisan test --compact` (all PASS), then commit: `feat(ui): Matcha customer, catalog and login pages`.
- [ ] **Step 3: Pint** after each step.

### Task 10: Remove old styling and verify

**Files:**
- Modify: `resources/css/app.css`
- Modify: any view still matching the grep below

- [ ] **Step 1: Delete the old utilities.** Remove the `@utility field`, `btn`, `chip`, `chip-on` and `card` blocks.
- [ ] **Step 2: Grep for leftovers.**
  - Run: `grep -rnE '\b(btn|field|chip|chip-on|card)\b|emerald-|slate-' resources/views resources/js`
  - Expected: no styling hits. Component tag names like `<x-card` and `<x-chip`, and words inside copy, are fine.
  - Fix any remaining hits.
- [ ] **Step 3: Verify everything.**
  - `npm run build` succeeds.
  - `php artisan test --compact`: all PASS.
  - `vendor/bin/pint --dirty --format agent` is clean.
- [ ] **Step 4: Commit:** `refactor(ui): drop legacy utilities`
