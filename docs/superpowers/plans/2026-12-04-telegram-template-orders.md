# Telegram Template Orders Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The Telegram bot reads orders written in a fixed template with `/menu` numbers instead of calling the Anthropic API.

**Architecture:** `App\Services\OrderParser` keeps its `parse(string $text): ?array` contract and returns the same draft array the controller already validates, previews and saves; its body becomes a line-by-line template reader. It gains `menu(): string`. The controller adds the `/menu` command and replies with a help template when `parse()` returns null. The Anthropic SDK and its config are removed.

**Tech Stack:** Laravel 13, PHP 8.5, PHPUnit feature tests.

**Spec:** `docs/superpowers/specs/2026-12-04-telegram-template-orders-design.md`

## Global Constraints

- No paid API and no new dependency. Remove `anthropic-ai/sdk` (owner approved).
- Keywords and bot replies are English. Keywords are case-insensitive: `PO`, `SALE`, `Name:`, `Pickup:`, `Deposit:`, `Pay:`, `Note:`.
- Never guess: an unknown menu number, option, date, payment method or line is an error naming the line.
- Dates are Asia/Jakarta. Sale date is always now (`sale_date` null).
- Run `vendor/bin/pint --dirty --format agent` before each commit that touches PHP.
- Commit messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

- Extra spaces, blank lines and Windows/Telegram line breaks (`\r\n`) inside the template should be ignored. → Task 1 test `test_ignores_blank_lines_spacing_and_case`.
- An option word that matches nothing (`2x 1 Lwo`) must be an error, not silently dropped. → Task 1 test `test_errors_name_the_line`.
- Two options from the same group on one line (`2x 1 Low Normal`) must be an error. → Task 1 test `test_errors_name_the_line` (the existing `Choose one option per group.` from `ProductVariant::line` is acceptable as the message).
- A product with no variant name (single variant) shows only the product name in `/menu`. → Task 1 test `test_menu_numbers_variants_in_catalog_order`.
- `/menu` with an empty catalog replies `No products yet.` → Task 1 test `test_menu_numbers_variants_in_catalog_order`.

---

### Task 1: Template parser and menu in `OrderParser`

**Files:**
- Modify: `app/Services/OrderParser.php` (replace the whole body)
- Test: `tests/Feature/OrderParserTest.php` (create with `php artisan make:test --phpunit OrderParserTest --no-interaction`)

**Interfaces:**
- Produces: `OrderParser::menu(): string`
- Produces: `OrderParser::parse(string $text): ?array`
  - Returns `null` when the first non-blank line is not `PO` or `SALE` (case-insensitive).
  - Throws `Illuminate\Validation\ValidationException` with key `message` for every template error. Messages are listed below.
  - Otherwise returns exactly these keys, which `TelegramWebhookController::prepare()` already validates:
    `type` (`pre_order`|`sale`), `customer_name` (?string), `items` (list of `['variant_id' => int, 'option_ids' => int[], 'qty' => int]`), `pickup_date` (?`Y-m-d`), `pickup_time` (?`H:i`), `sale_date` (null), `deposit` (int, 0 when absent), `deposit_method` (?`cash|transfer|qris`), `payment` (?`cash|transfer|qris|pay_later`; `pay_later` when `Pay:` is missing or `later`; null for PO), `note` (?string).

Menu numbering: all variants, products ordered by `id`, variants by `id`, numbered from 1. One private method builds this list so `menu()` and `parse()` always agree. Label is `ProductVariant::$label` (product name plus variant name, trimmed).

Menu reply format (exact):
```
Menu
1. Milk Coffee 1 L · Rp 30,000
2. Milk Coffee 250 ml · Rp 12,000

Options
Sugar level: No / Low / Normal (default)
```
Prices use `idr()`. The `Options` block lists each option group used by any product once, ordered by group id, options by id, `(default)` after the default option; omit the block when there are no groups. Empty catalog: `No products yet.`

Item line: `/^(\d+)\s*x\s*(\d+)(.*)$/i` → qty, menu number, then option words. Match each option word case-insensitively against the option names of that variant's product option groups; multi-word option names are out of scope. Pass the matched ids to the draft; defaults are applied later by `ProductVariant::line`.

Error messages (exact; `N` is the 1-based line number in the original message, counting blank lines):
- `Line N: menu number K not found. Send /menu.`
- `Line N: option "WORD" not found for LABEL.`
- `Line N: use DD-MM or DD-MM-YYYY, optionally followed by HH:MM.`
- `Line N: pickup date is in the past.`
- `Line N: deposit must be an amount, optionally followed by cash, transfer or qris.`
- `Line N: payment must be cash, transfer, qris or later.`
- `Line N: Deposit is only for PO.` / `Line N: Pay is only for SALE.` / `Line N: Pickup is only for PO.`
- `Line N: not understood. Send /menu for numbers.`
- `Name is required for PO.` / `Pickup is required for PO.` / `Name is required when paying later.` / `Add at least one item.`

Report the first error only.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/OrderParserTest.php` (`RefreshDatabase`, `travelTo('2026-12-04 09:00', 'Asia/Jakarta')` in `setUp`). Catalog: product `Milk Coffee` with variants `1 L` (30000) and `250 ml` (12000), group `Sugar level` with options `No`, `Low`, `Normal` (default); product `Toast` with one variant named null (15000).

```php
public function test_menu_numbers_variants_in_catalog_order(): void
{
    $this->assertSame("Menu\n1. Milk Coffee 1 L · Rp 30,000\n2. Milk Coffee 250 ml · Rp 12,000\n3. Toast · Rp 15,000\n\nOptions\nSugar level: No / Low / Normal (default)", app(OrderParser::class)->menu());
    // then delete all products and assert menu() === 'No products yet.'
}

public function test_parses_a_pre_order(): void
{
    $draft = app(OrderParser::class)->parse("PO\nName: Bu Ani\nPickup: 06-12 10:00\n2x 1 Low\n1x 3\nDeposit: 50000 transfer\nNote: no ice");
    $this->assertSame(['type' => 'pre_order', 'customer_name' => 'Bu Ani',
        'items' => [['variant_id' => $coffee1L->id, 'option_ids' => [$low->id], 'qty' => 2], ['variant_id' => $toast->id, 'option_ids' => [], 'qty' => 1]],
        'pickup_date' => '2026-12-06', 'pickup_time' => '10:00', 'sale_date' => null,
        'deposit' => 50000, 'deposit_method' => 'transfer', 'payment' => null, 'note' => 'no ice'], $draft);
}

public function test_parses_sales_with_and_without_payment(): void
{
    // "SALE\n2x 2\nPay: qris" → type sale, customer_name null, payment 'qris', deposit 0, pickup_date null
    // "SALE\nName: Sari\n1x 3" → payment 'pay_later'
    // "SALE\nName: Sari\n1x 3\nPay: later" → payment 'pay_later'
}

public function test_pickup_accepts_a_year_and_no_time(): void
{
    // "Pickup: 05-01-2027" → pickup_date '2027-01-05', pickup_time null
}

public function test_ignores_blank_lines_spacing_and_case(): void
{
    // "\r\n  po \r\n\r\nname:  Bu Ani \r\npickup: 06-12\r\n 2 X 1  low \r\n" parses like the PO above (no time, no deposit)
}

public function test_returns_null_for_other_messages(): void
{
    // parse('halo') === null; parse('') === null
}

#[DataProvider('invalidTemplates')]
public function test_errors_name_the_line(string $text, string $message): void
{
    // catch ValidationException; assert collect($e->errors())->flatten()->first() === $message
    // (template errors use key `message`; the one-option-per-group error keeps ProductVariant's `cart` key)
}

public static function invalidTemplates(): array
{
    return [
        'unknown number' => ["SALE\n2x 9", 'Line 2: menu number 9 not found. Send /menu.'],
        'unknown option' => ["SALE\n2x 1 Lwo", 'Line 2: option "Lwo" not found for Milk Coffee 1 L.'],
        'two options one group' => ["SALE\n2x 1 Low Normal", 'Choose one option per group.'],
        'bad date' => ["PO\nName: A\nPickup: 6 Dec\n1x 3", 'Line 3: use DD-MM or DD-MM-YYYY, optionally followed by HH:MM.'],
        'past date' => ["PO\nName: A\nPickup: 03-12\n1x 3", 'Line 3: pickup date is in the past.'],
        'bad payment' => ["SALE\n1x 3\nPay: card", 'Line 3: payment must be cash, transfer, qris or later.'],
        'deposit on sale' => ["SALE\n1x 3\nDeposit: 1000", 'Line 3: Deposit is only for PO.'],
        'unknown line' => ["SALE\n1x 3\nhello", 'Line 3: not understood. Send /menu for numbers.'],
        'po without name' => ["PO\nPickup: 06-12\n1x 3", 'Name is required for PO.'],
        'po without pickup' => ["PO\nName: A\n1x 3", 'Pickup is required for PO.'],
        'pay later without name' => ["SALE\n1x 3", 'Name is required when paying later.'],
        'no items' => ["SALE\nPay: cash", 'Add at least one item.'],
    ];
}
```

For `two options one group`, call `ProductVariant::line()` (or equivalent check) inside `parse()` so the error surfaces before the draft reply.

- [ ] **Step 2: Run the tests and confirm they fail**

Run: `php artisan test --compact tests/Feature/OrderParserTest.php`
Expected: FAIL (`menu` undefined, parse calls the API).

- [ ] **Step 3: Implement `menu(): string` and `parse(string $text): ?array` in `app/Services/OrderParser.php`**, removing every `Anthropic\…` import and the API call.

- [ ] **Step 4: Run the tests and confirm they pass**

Run: `php artisan test --compact tests/Feature/OrderParserTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/OrderParser.php tests/Feature/OrderParserTest.php
git commit -m "feat(telegram): read orders from a fixed template instead of the AI"
```

### Task 2: `/menu`, help reply, and end-to-end webhook test

**Files:**
- Modify: `app/Http/Controllers/TelegramWebhookController.php` (`respond()`)
- Test: `tests/Feature/TelegramWebhookTest.php`

**Interfaces:**
- Consumes: `OrderParser::menu(): string`, `OrderParser::parse(string $text): ?array` from Task 1.

Behavior in `respond()`:
- `/menu` (case-insensitive, also `/start`) replies `$parser->menu()` and leaves any open draft untouched.
- When `parse()` returns null, reply the help text below and save nothing. Remove the `unclear` handling.
- `ValidationException` from `parse()` already becomes the reply through the existing catch.

Help text (exact):
```
Send an order in this format. Numbers come from /menu.

PO
Name: Bu Ani
Pickup: 06-12 10:00
2x 1 Low
Deposit: 50000 transfer
Note: optional

SALE
2x 3
Pay: cash, transfer, qris or later
```

- [ ] **Step 1: Update the tests**
  - Replace `test_unclear_and_failed_parses_ask_to_rephrase` with `test_unrecognized_messages_get_the_template`: `parser(failed: true)`, send `Roti`, assert reply equals the help text; then send `OK`, reply `No draft to save.`
  - Add `test_menu_lists_numbers_and_keeps_the_draft`: `parser()`, send `Dua roti`, send `/menu`, assert reply is `"Menu\n1. Bread · Rp 15,000"`; send `OK` and assert a pre-order was saved.
  - Add `test_template_order_end_to_end` with no fake parser: send `"SALE\n2x 1\nPay: cash"`, assert the draft reply contains `Sale draft` and `2 × Bread`, send `OK`, assert one sale with total 30000.
  - Add `test_template_errors_are_replied`: no fake parser, send `"SALE\n2x 9"`, assert reply `Line 2: menu number 9 not found. Send /menu.` and no draft (`OK` → `No draft to save.`).

- [ ] **Step 2: Run and confirm the new tests fail**

Run: `php artisan test --compact tests/Feature/TelegramWebhookTest.php`
Expected: FAIL on the new tests.

- [ ] **Step 3: Implement the `/menu` branch and help reply in `respond()`**

- [ ] **Step 4: Run the whole suite**

Run: `php artisan test --compact`
Expected: PASS (all tests).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/TelegramWebhookController.php tests/Feature/TelegramWebhookTest.php
git commit -m "feat(telegram): add /menu and reply with the template when a message is not an order"
```

### Task 3: Remove the Anthropic SDK and update docs

**Files:**
- Modify: `composer.json`, `composer.lock` (via `composer remove anthropic-ai/sdk`)
- Modify: `config/services.php` (drop the `anthropic` entry)
- Modify: `.env.example` (drop `ANTHROPIC_API_KEY` if present)
- Modify: `README.md` "Telegram bot setup" (drop step 3, renumber; replace the last paragraph with: send `/menu`, then an order in the template, reply OK or CANCEL; drafts expire after 15 minutes)
- Modify: `docs/DESIGN.md` v3 section: the `OrderParser` row describes the template parser and `/menu`; the config row drops `ANTHROPIC_API_KEY`

- [ ] **Step 1: Remove the package**

Run: `composer remove anthropic-ai/sdk --no-interaction`
Expected: lock file updated, no errors.

- [ ] **Step 2: Confirm nothing references it**

Run: `grep -rn -i "anthropic" app config tests routes .env.example README.md docs/DESIGN.md`
Expected: no output.

- [ ] **Step 3: Edit config, `.env.example`, README and `docs/DESIGN.md`** as listed above.

- [ ] **Step 4: Run the whole suite**

Run: `php artisan test --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add composer.json composer.lock config/services.php .env.example README.md docs/DESIGN.md
git commit -m "chore: remove the Anthropic SDK now that the bot needs no AI"
```
