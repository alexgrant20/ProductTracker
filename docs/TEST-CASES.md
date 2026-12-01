# GraciaBakeHouse test cases

The automated cases are in `tests/Feature/AppTest.php` and `tests/Feature/PreOrderTest.php`. Create `graciabakehouse_test` with the `utf8mb4_unicode_ci` collation before running the MariaDB suite.

```bash
php artisan test
DB_CONNECTION=mysql DB_DATABASE=graciabakehouse_test php vendor/bin/phpunit
```

The first command uses an in-memory SQLite database. The second uses MariaDB. In PowerShell, set `$env:DB_CONNECTION = 'mysql'` and `$env:DB_DATABASE = 'graciabakehouse_test'` before running PHPUnit.

| ID | Requirement | Scenario | Expected result |
|----|-------------|----------|-----------------|
| TC-01 | R1 | Visit `/`, `/cashier`, `/sales`, or `/products` as a guest. | Redirect to `/login`. |
| TC-02 | R1 | Sign in with an incorrect password, then with the correct password. | Show the credentials error and keep the session unauthenticated after the first attempt. The second opens the dashboard. |
| TC-03 | R8 | Open every authenticated page, including a receipt and `/products?stock=1`. | Each request returns HTTP 200. |
| TC-04 | R2 | Save an empty product form with a negative price, then submit valid values with spaces around the category. | Show field errors for invalid input. Save the valid product and trim the category. |
| TC-05 | R2, R4 | Edit a price, then try adding zero and five units of stock. | Save the new price, reject zero, and increase stock from 10 to 15. |
| TC-06 | R3, R4 | Save a QRIS sale with two coffees, one bread, and a customer note. Later change the coffee prices. | Open the receipt for Rp 42,000. Reduce stock and retain the recorded prices and profit. |
| TC-07 | R4 | Request two coffees with 10 in stock and three bread with one in stock. | Show the stock error for Bread, leave stock unchanged, and record no sale. |
| TC-08 | R4 | Add a product with two units available three times, then decrease to zero and save. | Cap the quantity at two and reject the empty cart. |
| TC-09 | R5 | Sell four units and delete the sale in History. | Restore stock to 10 and remove the sale and its sale items. |
| TC-10 | R2, R5 | Delete a previously sold product, then delete the sale. | Keep the recorded name and clear the product reference. The sale can still be deleted. |
| TC-11 | R7 | Select 30 November in History and advance one day. | Display only the selected day's sales, then show sales for 1 December. |
| TC-12 | R7 | Check the dashboard with sales today, two days ago, and 20 days ago, including a sale item sold at a loss. | Confirm totals, negative profit, seven default chart points, top products, low stock, and Today, 30 days, and custom filters. |
| TC-13 | R3 | Add an available product and save with tomorrow's sale date. | Show “The sale date cannot be in the future.” Leave sales and stock unchanged. |

| TC-14 | R11–R13 | Place a pre-order with missing customer, past pickup date, missing deposit method, or a deposit above the total. Add a customer from the Cashier form and correct the errors. | Reject invalid input. Save the customer and pre-order together, without recording a sale or reducing stock. |
| TC-15 | R11–R12 | Reprice an existing product and add another product while editing a pre-order. Pick up and pay later, then settle. | Keep the original line's selling price, lock the new line's current price, record current cost at pickup, and reduce stock. Settle the whole balance once. Deleting the sale restores stock and reopens the pre-order. |
| TC-16 | R11 | Attempt pickup with short stock and again after a product is deleted. | Keep the pre-order open and preserve stock and sales. Show per-product stock errors with a + Stock link, or ask the owner to edit the pre-order if a product was deleted. |
| TC-17 | R11–R12 | Edit a pre-order below its deposit, cancel by keeping the deposit, delete that sale, then cancel with a refund. | Reject the edit. Count a kept deposit as revenue and profit. Deleting the sale reopens the pre-order. Refund cancellation creates no sale. |
| TC-18 | R11–R14 | Pick up with a payment or a full deposit, try a pay-later sale without a customer, and review Right now and the new pages. | Settle both pickups, require a customer for a pay-later sale, show current deposits held and unpaid balances and today's open pickup count, block customer deletion with history, and redirect guests to sign-in. |
| TC-19 | R11–R13 | Open the pickup dialog with insufficient stock, then add stock and pick up on credit. Settle from History and Customer detail. | Link to the correct Add stock form. Confirm pickup redirects to the receipt. Settling removes the sale from the unpaid list. |
| TC-20 | R3, R11–R14 | Seed the shop early in the morning. | No demo sale is dated in the future. Seed three open pre-orders and one unpaid sale with a customer. |

The suite also covers invalid date filters and the missing admin password during seeding.

## Browser checks

These scenarios passed in a previous Playwright run.

| ID | Scenario |
|----|----------|
| M-01 | Sign in, confirm the chart appears, and switch to 30 days without a JavaScript error. |
| M-02 | Navigate using the sidebar and bottom navigation without a full reload. |
| M-03 | Save a QRIS sale for two Milk Coffees and one Iced Tea with a customer note. Confirm the receipt shows Rp 35,000, QRIS, and the note. |
| M-04 | Confirm the service worker registers. |
| M-05 | Open every page at 390 px and check for horizontal scrolling. |
| M-06 | Open Add stock on mobile and confirm it displays as a bottom sheet. |

Pending device checks include PWA installation and offline fallback, thermal printing, and sharing through Web Share or WhatsApp.


## Telegram bot and customer display

| ID | Scenario | Expected result |
|----|----------|-----------------|
| TG-01 | Send a bad webhook secret, a message from an unlisted user, or a non-text update. | No Telegram reply or order write. A bad secret returns 403. |
| TG-02 | Enter a pre-order with a new customer and a transfer deposit. Reply OK after reviewing the English summary. | The pre-order and customer are saved, stock stays the same, and the reply links to the slip. |
| TG-03 | Confirm a paid sale and a pay-later sale. | Both reduce stock and link to the receipt. Only the pay-later sale has a balance due. |
| TG-04 | Enter a name with multiple matches. Pick a number, then repeat with NEW. | The selected or new customer appears on the draft and is linked when the order is saved. |
| TG-05 | Confirm a draft that violates stock, deposit, pickup date, customer, or sale date rules. | The bot replies with the validation messages and keeps the draft. No partial records are saved. |
| TG-06 | Submit ambiguous text, a refused parse, or a request while the assistant API is unavailable. | The bot asks for a rephrase or reports the outage. Nothing is saved. |
| TG-07 | Reply CANCEL or wait 15 minutes, then reply OK. | A cancellation says Draft discarded. OK says No draft to save. |
| TG-08 | View one open pre-order on the Customers page. Search for an existing name with different capitalization in the customer picker. | The count says 1 open pre-order. The picker hides the add option for the exact match. |


## Product variants and options

| Case | Action | Expected result |
| --- | --- | --- |
| V4-01 | Submit two lines for the same variant with different options. Let each line fit individually while their combined quantity exceeds stock. | Reject checkout atomically. No sale or sale items are saved and no stock changes. |
| V4-02 | Sell named variants with option extras, omitting an option group choice on one line. Delete the sale afterward. | Apply the default to the unspecified group. Snapshot variant and option labels, add all extras to unit price and profit, and restore each variant's stock when the sale is deleted. |
| V4-03 | Place a pre-order with a priced option, then change the variant price and cost before pickup. | Use the locked unit price including the option extra and calculate profit with the current variant cost. |
| V4-04 | Remove an open pre-order's selected option or variant and attempt pickup. | Show "Product was deleted, edit the pre-order." Preserve the snapshot, open order, stock, and sales. |
| V4-05 | Save an option group without a default, then choose a default and attach the group to a product. Try deleting the group. | Require one default and block deletion while a product uses the group. |
| V4-06 | Remove the last size. Add a second size and attempt to save with missing or duplicate sizes. | Keep the last row and require unique names on multi-variant products. |
| V4-07 | Sell two sizes and bring only one size below the low stock threshold. | Show two Top products labels and one Low stock row. The row opens + Stock for the low variant. |
| V4-08 | Add identical choices twice and another choice once. Review the cart, receipt, order slip, History and pickup dialog. | Merge the identical selections, keep different selections separate, and display the options beneath the item label. |
| V4-09 | Draft two Milk Coffee 1 L with low sugar in Telegram, then reply OK. | Show the variant, option and line total in the draft. Save only after confirmation and persist the selected variant and option IDs. |
| V4-10 | Open the cashier picker at 390 px. Try long names, arrow keys within the radio groups, Enter to add, and Escape or the backdrop to close. Check sold-out variants in both modes. | Chips wrap within the sheet. The keyboard operates the picker. Sale mode disables sold-out choices and pre-order mode permits them. |
