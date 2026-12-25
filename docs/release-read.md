# Release read: v0.1 against SPEC

Read at commit `f8ba8b6` (2026-12-24), issue #106. Plain record of what was checked, what was seen, what was found, and what was not checked.

## How this was done

- Read against SPEC §6 (Must never), §8 (flows), §13 (security), §14 (uninstall) and the §4 parity table.
- A search of `src/`, `uninstall.php` and the main file for every route, form handler, nonce, capability check, `$_GET`/`$_POST` read, `$wpdb` call, mail call, HTTP call, cookie and write to a stock, status or price.
- The code of each handler was read: `Admin\Screen::save`, `Admin\ProductFields::save*`, `CategoryRules::save`, `Lifecycle` (uninstall and batch deletes), `Cart\ItemData` (the one `$_GET` read).
- The full line-by-line read of every file in `src/` was **not** completed in this pass (see "Not checked").
- The tests named below exist in the repo and are run by `bin/check --gate` (result at the end of this file).

## Security look

| Surface | Capability | Nonce | Input | Output / SQL |
| --- | --- | --- | --- | --- |
| Routes (REST, AJAX) | none registered (no `register_rest_route`, `wp_ajax_`) | n/a | n/a | n/a |
| Our screen's save (`admin_post_`) | `manage_woocommerce`, 403 otherwise | `check_admin_referer` | `Settings::check` and `ClosedDates` validate every field; closed rows capped at 300 | redirect by `wp_safe_redirect` |
| "Check a date" (`$_GET`, read only) | screen's capability | none, read only, no write | every value checked in `check_result()` | escaped on output |
| Product and variation fields | WooCommerce's own save hooks (its capability and nonce) | WooCommerce's | mode in an allowed list; from, to, when through `Settings::check_rule` | stored through the product object |
| Category fields | `edit_term` checked again in `CategoryRules::save` | WordPress's term form | `sanitize_text_field`, then `Settings::check_rule`; 500 cap | |
| `Cart\ItemData` `$_GET['wc-ajax']` | n/a | n/a | `sanitize_key`, compared to one fixed value | |
| WP-CLI `performant-mto` | the shell user | n/a | arguments validated in `Cli` | |
| SQL (`Lifecycle`, `Status`) | | | | every query uses `$wpdb->prepare`; identifiers with `%i`; deletes in batches of 1,000 |

Multisite: `UninstallTest::test_network_each_site_decides` and the multisite PHPUnit run cover each site deciding on "Keep data". Not exercised by hand.

No finding in this part.

## Must never

| # | What proves it |
| --- | --- |
| 1 Estimate as a promise | `ShippedStringsTest::test_no_shipped_string_promises_a_date`, `::test_shipped_defaults_say_usually_or_estimated`; seen by hand: product page "Usually ready to ship in 5–7 working days.", cart "Estimated ready to ship: December 31, 2026 – January 4, 2027" |
| 2 Change status, stock, price | `MustNeverTest::test_source_calls_no_forbidden_function` (source scan); `RecorderTest::test_backorder_line_keeps_stock_and_totals`; the search above found no call to any of them in `src/` |
| 3 Visitor's clock or UTC date | `CalendarTest`, `LabClockTest`, `PluginNowTest`; seen: the screen's "Check a date" starts from the site's date; the diagnostics line shows the site's zone (+00:00 on this dev site, so a non-UTC zone was not tried by hand) |
| 4 No date on a cacheable page | `cache.spec.ts`; seen: the product page text has working days only, the date is only in the cart |
| 5 No email | no `wp_mail` call in `src/` (search above); `tests/e2e/org/no-email.spec.ts` |
| 6 No other host | no `wp_remote_*` or URL to another host in `src/`; `tests/e2e/org/no-outbound.spec.ts`. In the browser on the cart and product page the only hosts were the site and `secure.gravatar.com`, which is WordPress's admin-bar avatar for the logged-in admin, not ours |
| 7 Nothing about a shopper | no `setcookie`, session or user meta call in `src/`; the cookies seen on the product page (`sbjs_*`, `wp-settings-time`) are WooCommerce's order attribution and WordPress's; `RecorderTest` for what is stored on orders |
| 8 No unbounded work | caps in code (500 category rules, 300 closed rows, batches of 1,000, 20 overdue orders); `LargeBudgetTest`, `OverdueTest::test_find_20_earliest_first_with_total` |

## Parity table (v0.1 rows)

| Row | What proves it |
| --- | --- |
| Minimum and maximum days, date ranges | `RulesTest`, `CalendarTest`; seen: `wp performant-mto estimate 12` gave 5–7, 2026-12-31 to 2027-01-04 |
| Site's own date format | `ItemDataTest`; seen in the cart |
| Store default, category, product, variation rules | `RulesTest`, `CategoryRulesTest`, `ProductFieldsTest`; `fields.spec.ts` |
| Product rules that turn off or override | `RulesTest`, `ProductFieldsTest` |
| Weekends, closed dates, ranges, every year | `ClosedDatesTest`, `CalendarTest`; screen seen at both widths |
| Cut-off time | `CalendarTest` |
| Per-item dates in cart, classic and block | `ItemDataTest`, `cart.spec.ts`; seen: the block cart and block checkout (#112); the classic cart was not used by hand |
| Whole order's date on the order, shown to owner | `RecorderTest`, `DisplayTest`, `OrdersColumnTest`, `orders.spec.ts`; seen by hand (2026-12-25, #112): order screen line, private note and the orders list column, see "Used by hand" |
| Product page: automatic, block, shortcode | `ProductLineTest`, `EmbedTest`, `product.spec.ts`, `embed.spec.ts`; seen: on the block theme (Ipsum) the sentence appeared with no block added, although the screen's notice says product pages show nothing until the block is added. Looked into in #112: WooCommerce's block-template compatibility fires `woocommerce_single_product_summary`, so the automatic placement runs on block themes and the status line is wrong; filed as #113. With the block added in the Site Editor the sentence still appears once |
| "Check a date" | `CheckDateTest`; seen on the screen |
| Variation settings | `ProductFieldsTest`, `fields.spec.ts` |
| Closed dates and ranges (free) | `ClosedDatesTest` |
| Overdue orders, status header, WP-CLI, diagnostics, Site Health | `OverdueTest`, `StatusTest`, `CliTest`, `DiagnosticsTest`; diagnostics block and `estimate` command seen |
| Estimate on the customer's order and emails when switched on | `DisplayTest`; seen by hand on the order-received page and My account → view order (#112); the email was not seen (no mail transport in the sandbox) |

## Used by hand

Dev site, logged in as the admin, one product ("Oak table", 5–7 working days, added through meta), Chrome at 1280 px and 390 px.

The rows marked #112 were done on 2026-12-25 at `abd92f5` on the Ipsum block theme with WooCommerce 11.4.1 and HPOS on, with: a product with a long name (5–7 days), "Walnut side table" (12 days), "Gift card" (rule off), three Processing orders seeded through WP-CLI with ready-to-ship dates in the past (one guest, one long name), and one order placed by hand. Each screenshot was looked at.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Our screen (settings, closed dates, store default, Check a date, Copy diagnostics) | Laid out cleanly; labels beside inputs; nothing cut off; diagnostics box readable | No horizontal scroll. Closed dates: each input has its own label above it (From, To (optional), Every year, Remove), so the two checkboxes are told apart. The #108 fault is fixed by #110; seen again on 2026-12-25 at 390 px and 1280 px, with the 1280 px headings unchanged. The rest was fine |
| Product page | Screenshot looked at (#112): long product name over three lines, "Usually ready to ship in 5–7 working days." under the price, above the add-to-cart form; nothing overlaps | Screenshot looked at: no horizontal scroll (`scrollWidth` 390); the sentence wraps to two lines, inside the column |
| Cart (block) | Screenshot looked at (#112), three rows: the long-named table "Estimated ready to ship: January 1, 2027 – January 5, 2027", a "Gift card" with its rule off shows no line, the Walnut side table × 2 "January 12, 2027" (one date, as its rule is 12–12). Empty cart: WooCommerce's empty state, nothing of ours | Screenshot looked at: the entry wraps under the item, no horizontal scroll |
| Deactivate, then activate | Settings left unchanged (`perfmto_settings` read after deactivation), the estimate command gave the same answer after activating | n/a |
| Checkout (block) and order received (#112) | Placed by hand with Cash on delivery (enabled for this), billing name "Maximilian Alexander Featherstonehaugh-Worthington". Order received page: each line's estimate under its item, none on the gift card | Order received screenshot looked at: the estimates wrap inside the table, no horizontal scroll. The checkout form itself was filled at 1280 px only |
| Order screen (HPOS) (#112) | "Estimated ready to ship (at checkout): …" under each made-to-order line; one private note "Made to order estimates shown at checkout, 2026-12-25 04:58 +00:00: …"; status and totals untouched (these products do not manage stock, so stock was not tried) | Screenshot looked at: the line wraps under the item name, no horizontal scroll |
| Orders list (#112) | "Ready to ship (est.)" column: the new order "January 12, 2027" (the latest line), three seeded Processing orders "Overdue: December 10/18/22, 2026" in bold | Columns fold into each row, as WordPress does; WordPress cuts the column's name to "Ready to ship (e…" in the folded row (core's list-table style, not ours to change) |
| Overdue list on our screen (#112) | Three rows, earliest first; long customer name on one line; a guest order says "Guest"; the header says "3 orders in Processing are past their estimated ready-to-ship date." | Table fits; the long name wraps over three lines; no horizontal scroll |
| Customer's order page, My account → view order (#112) | Estimate under each line, as on order received | Wraps inside the table, no horizontal scroll |
| A failed save on our screen (#112) | A closed range ending before it starts and an empty Cart label: "Some settings were not saved." at the top, the bad row shown again with "The end date must be on or after the start date.", the label kept at its old value with "The label must be 1 to 60 characters."; the valid closed row was saved | Each field labelled (the #108 fix), the error under its row; no horizontal scroll. The error lines are in the same grey as help text, so they are easy to miss below the top notice; a design note, not filed |
| Non-UTC site time zone (#112) | America/Chicago at 05:00 UTC on December 25 (23:00 December 24 on the site): `wp performant-mto estimate 11` gave day zero 2026-12-24 and the block cart said "December 31, 2026 – January 4, 2027", the site's date, not UTC's | n/a (same page as the cart row) |
| Block in the Site Editor (#112) | The Made to Order block inserts into the Single Product template ("Made to Order", "Shows how many working days a product takes to make."); in the editor it previews as "Block rendered as empty." as the template has no product. Saved: the product page shows the sentence once, and the status check no longer flags the template | Not checked in the editor at 390 px (the Site Editor is not a narrow-screen tool) |
| Uninstall (#112), `wp plugin uninstall … --skip-delete` | "Keep data" off: before, 4 options, 9 product meta, 8 order item meta, 5 order meta of ours; after, 0 of each; the 4 orders, their status, totals and the private notes remain. "Keep data" on: after uninstall and activating again, `estimate 11` gave the same rule, source and dates | n/a |

Nothing moved while loading and nothing was slow that was noticed; no timing was measured by hand (the performance budget is `bin/check`'s).

## Found

- #108: Closed dates table at 390 px loses its labels. Larger than a small fix (layout and markup of the form), so it is its own issue.
- No defect found in the security look or the Must never list.
- #113: on a block theme the product page shows the sentence without our block (WooCommerce fires `woocommerce_single_product_summary` in its block template), while the status line says product pages show nothing until the block is added. SPEC says automatic placement is for classic themes only, so which side changes is a decision; its own issue.
- #112 found no other defect in the flows above. Two notes, not filed: the screen's field errors are grey like help text; the block previews as "Block rendered as empty." in the Site Editor template.
- The browser console on the admin and front end logged `ERR_NAME_NOT_RESOLVED`, a failed Gravatar load for the admin-bar avatar (WordPress core, logged-in users only); the sandbox has no outside network.

## Not checked

- A full read of every file in `src/`; only the handlers and flagged calls above were read.
- The estimate line in WooCommerce's order emails: the sandbox has no mail transport (WooCommerce's own notes say "failed to send"), so no email was seen. Covered by `DisplayTest`.
- Multisite by hand (the dev stack runs single site; covered by the multisite PHPUnit run); HPOS off and compatibility mode by hand; a classic theme and the classic cart; the large fixture; the checkout form at 390 px.
