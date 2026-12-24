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
| Per-item dates in cart, classic and block | `ItemDataTest`, `cart.spec.ts`; seen: the cart page showed the date (which cart type it was, classic or block, was not checked) |
| Whole order's date on the order, shown to owner | `RecorderTest`, `DisplayTest`, `OrdersColumnTest`, `orders.spec.ts`; not seen by hand |
| Product page: automatic, block, shortcode | `ProductLineTest`, `EmbedTest`, `product.spec.ts`, `embed.spec.ts`; seen: on the block theme (Ipsum) the sentence appeared with no block added, although the screen's notice says product pages show nothing until the block is added; not looked into, so the notice or the behaviour may be out of date |
| "Check a date" | `CheckDateTest`; seen on the screen |
| Variation settings | `ProductFieldsTest`, `fields.spec.ts` |
| Closed dates and ranges (free) | `ClosedDatesTest` |
| Overdue orders, status header, WP-CLI, diagnostics, Site Health | `OverdueTest`, `StatusTest`, `CliTest`, `DiagnosticsTest`; diagnostics block and `estimate` command seen |
| Estimate on the customer's order and emails when switched on | `DisplayTest`; not seen by hand |

## Used by hand

Dev site, logged in as the admin, one product ("Oak table", 5–7 working days, added through meta), Chrome at 1280 px and 390 px.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Our screen (settings, closed dates, store default, Check a date, Copy diagnostics) | Laid out cleanly; labels beside inputs; nothing cut off; diagnostics box readable | No horizontal scroll. **Closed dates: the column headings (From, To, Every year, Remove) are listed together above the rows and each row's inputs have no label, the two checkboxes per row look the same.** Filed as #108. The rest was fine |
| Product page | not screenshotted at 1280 px; the text was read from the page | "Usually ready to ship in 5–7 working days." present, no horizontal scroll. The screenshot taken shows the title and price only; the sentence was read from the page text, not looked at |
| Cart | Not screenshotted at 1280 px; text read: "Estimated ready to ship: December 31, 2026 – January 4, 2027" under the item | Same text, no horizontal scroll |
| Deactivate, then activate | Settings left unchanged (`perfmto_settings` read after deactivation), the estimate command gave the same answer after activating | n/a |

Nothing moved while loading and nothing was slow that was noticed; no timing was measured by hand (the performance budget is `bin/check`'s).

## Found

- #108: Closed dates table at 390 px loses its labels. Larger than a small fix (layout and markup of the form), so it is its own issue.
- No defect found in the security look or the Must never list.
- Possible mismatch, not confirmed: see the product page row above (notice versus automatic output on a block theme).
- The browser console on the admin and front end logged `ERR_NAME_NOT_RESOLVED`, a failed Gravatar load for the admin-bar avatar (WordPress core, logged-in users only); the sandbox has no outside network.

## Not checked

- A full read of every file in `src/`; only the handlers and flagged calls above were read.
- Placing an order at checkout by hand, the order screen, the orders list and the overdue list, the customer's order page and email line, block product page placement in the Site Editor.
- Uninstall by hand (covered by `UninstallTest`, `lifecycle.spec.ts`; deleting the plugin would have taken down the dev stack).
- Multisite by hand; HPOS off and compatibility mode by hand; a non-UTC site time zone by hand; a classic theme; the large fixture.
- Screenshots at 1280 px of the product page and cart; the cart at 390 px was read as text, not looked at.
