# SPEC: Performant Made to Order for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-made-to-order-for-woocommerce` (free on WordPress.org when the research checked it, figures of 2026-12-06; recheck before submission). The repository is `performant-made-to-order` |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-25 (v0.2 added) |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-made-to-order.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfmto_` (options, hooks, meta, transients); REST namespace `performant-mto/v1` (reserved; v0.1 has no routes of its own); PHP namespace `Performant\MadeToOrder`; CLI `wp performant-mto` |

## 1. One-liner

Show how long made-to-order products take: working days on the product page, an estimated ready-to-ship date in the cart and on the order.

(138 characters.)

## 2. The problem and who has it

A store that makes things after they are ordered (furniture, signs, printed goods, custom parts), or that lets people order items it must first make or buy in, needs to tell shoppers how long that takes. WooCommerce has no built-in way to do it ([forum, 2021](https://wordpress.org/support/topic/backorders-and-lead-times/)). The free plugins that come closest are built for delivery dates by shipping method, and keep working days, cut-off times or order emails in a paid version; the plugins built for lead times are paid (§4). A date that is wrong, or that a shopper reads as a promise the store then breaks, costs the store a support email or a refund.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Owner of a made-to-order store | Tell shoppers how long each product takes to make, and keep a record of what each order was told | Set a making time once on a category or a product; the right text appears on the product page and the right date in the cart, with weekends and the store's closed days skipped |
| The same owner, a week later | See which orders are running late | One list of the orders in Processing that are past their estimated ready-to-ship date |
| Shopper | Know, before paying, roughly when the item will be ready to ship | A plain sentence on the product page; a date range beside the item in the cart and at checkout |
| Agency or developer | Add it to a client store without slowing it down | Nothing loads on pages that don't need it; works with the cart and checkout blocks and with HPOS |

## 3. Evidence: the pains we fix

The category's research file lists inventory and pre-order plugins (§4); none of them shows a making time. The pains below come from the plugins that do this job, read on the dates in §16. There are few reviews in this niche, so several rows rest on one or two threads each; that is said where it applies.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | WooCommerce itself cannot show a lead time for items made or ordered in; a forum volunteer pointed to plugins or a developer | [backorders and lead times (2021)](https://wordpress.org/support/topic/backorders-and-lead-times/) | Making times per category, product and variation, shown on the product page and in the cart (F1, F3, F4) |
| P2 | The basics are paid. One free plugin keeps working days, cut-off time, the estimate in order emails and per-variation backorder times in its paid version; the three plugins built for lead times are paid | [Estimated delivery date per product for WooCommerce](https://hr.wordpress.org/plugins/estimate-delivery-date-for-woocommerce/); [Product Lead Time](https://woocommerce.com/products/product-lead-time/); [Delivery Lead Time](https://woocommerce.com/products/delivery-lead-time/); [WooCommerce Lead Time](https://barn2.com/wordpress-plugins/woocommerce-lead-time/%20) | All of it is in the free plugin (§7) |
| P3 | Wrong or stuck dates: one title each, no pattern proven | ["Only display today's date"](https://wordpress.org/support/topic/only-display-todays-date/) (2024); ["Error in delivery date"](https://wordpress.org/support/topic/error-in-delivery-date/) (2025: a variation kept its old date after being set back to its parent's); "Different date between computer and mobile" (2021, title on the [forum list](https://wordpress.org/support/plugin/estimate-delivery-date-for-woocommerce/)) | One calculation, on the server, in the store's time zone, with worked examples as tests (F2); the first matching line of one table decides which making time applies (F1); a preview on our screen shows how a date was reached (F8) |
| P4 | Not working with WooCommerce's order storage | "Not compatible with the Woocoomerce version 9.8.2 High Performance version" (2025, title on the [forum list](https://wordpress.org/support/plugin/estimate-delivery-date-for-woocommerce/)) | Compatible with HPOS and the cart and checkout blocks, declared and tested both ways (§11) |
| P5 | Owners want the estimate on the order and in the order email | "How to show estimated delivery in order email" (2026, title on the [forum list](https://wordpress.org/support/plugin/estimate-delivery-date-for-woocommerce/)) | The estimate is stored on each order line, written in a private order note, and, when the owner switches it on, shown in WooCommerce's own order emails (F5, F6) |
| P6 | An estimate goes out of date and nobody notices until the customer asks | ["Update customer with changes in estimated delivery details"](https://wordpress.org/support/topic/update-customer-with-changes-in-estimated-delivery-details/) (2015, no reply) | Overdue orders listed on our screen and marked in the orders list (F6, F7). Telling the customer stays with the owner: the plugin sends nothing |
| P7 | An estimate read as a promise | factory research ("Never present an estimate as a promise") | Product pages say "usually" and show working days, never a date; dates are labelled estimates (Must never 1, 4) |

## 4. Competitors and our angle

Figures from the pages as read on the dates in §16.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [WPC Estimated Delivery Date for WooCommerce](https://id.wordpress.org/plugins/wpc-estimated-delivery-date/) | 6,000+ | version 4.0.7, "4 days ago" (read 2026-12-19) | 4.0/5 (9: 6 five-star, 0, 1, 1, 1 one-star) | The closest free plugin: minimum and maximum days, date ranges, rules by product, category, tag, attribute, shipping class, shipping method and zone; weekends, holidays and breaks; cut-off time; per-item cart dates; variation settings; a delivery simulator | Built around delivery by shipping method rather than making time; several skipped dates at once and an "extra timeline" are premium; checkout, block checkout and order emails are not mentioned on the page |
| [Estimated delivery date per product for WooCommerce](https://hr.wordpress.org/plugins/estimate-delivery-date-for-woocommerce/) | 300+ | version 4.11.63 (page copy of 2026-10-29) | 4.3/5 (83 counted: 60, 6, 5, 2, 10) | Shipping days per method and zone plus preparation days per product; ranges; product, shop, cart and checkout; block cart and checkout (changelog) | Working days, a cut-off time, unlimited holidays (free: 5), backorder times and emails are listed as Pro ($34) |
| [Estimated Delivery for WooCommerce](https://wordpress.org/plugins/estimated-delivery-for-woocommerce/) | 1,000+ | version 2.0.1, "1 month ago" (page copy of 2026-12-05) | 5/5 (13, all five-star) | Days per product and variation, non-delivery weekdays, holidays, date format, cart, thank-you page; no paid tier | No cut-off, no categories, block checkout and emails not mentioned |
| [QuickShipD](https://wordpress.org/plugins/quickshipd/) | 60+ | version 1.0.11, "5 days ago" (page copy of 2026-12-18) | 5/5 (7, all five-star) | Business days, holidays with ranges and yearly repeats, cut-off, cart, checkout and their blocks, order emails, My Account; no paid tier | Per product, not per category; per-variation settings not described; ships "AI/MCP abilities" |
| [Product Lead Time](https://woocommerce.com/products/product-lead-time/) (WooCommerce.com) | not shown | version 1.0.5 (read 2026-12-19) | 3.8/5 (4) | Lead times for made-to-order products by stock status (in stock, out of stock, backorder), per product, category or variation or store-wide; shop, product, cart, checkout | $49 a year; working days and holidays not mentioned |
| [Delivery Lead Time](https://woocommerce.com/products/delivery-lead-time/) (WooCommerce.com) | not shown | version 1.0.7 (read 2026-12-19) | not shown | By stock status, with variation, product, category and store rules; working days with a cut-off in the site's time zone; classic and block checkout; order emails ([docs](https://woocommerce.com/document/delivery-lead-time/)) | $49 a year; its docs say public holidays count as weekdays by default |
| [WooCommerce Lead Time](https://barn2.com/wordpress-plugins/woocommerce-lead-time/%20) (Barn2) | not shown | not shown | not shown | Store, category, product and variation; by stock status; text or a countdown to a fixed date; product, shop, cart, checkout, order details and emails | From $59 a year; no working-day or holiday calculation on its page |
| [Stock Manager for WooCommerce](https://wordpress.org/plugins/woocommerce-stock-manager/) | 20,000+ | version 3.13.1, "4 weeks ago" (read 2026-12-19) | 4.2/5 (131: 94, 8, 4, 6, 19) | Bulk stock, price and backorder editing (in the research file's list) | Shows no lead time or date |
| [ATUM Inventory Management](https://wordpress.org/plugins/atum-stock-manager-for-woocommerce/) | 10,000+ | version 2.0.7, "2 months ago" (read 2026-12-19) | 4.7/5 (128: 110, 6, 5, 1, 6) | Stock, suppliers, purchase orders (in the research file's list) | Shows no lead time or date |
| [Pre-Orders for WooCommerce](https://wordpress.org/plugins/pre-orders-for-woocommerce/) | 7,000+ | version 2.3.3, "3 weeks ago" (page copy of 2026-12-11) | 4.5/5 (66: 53, 3, 1, 5, 4) | An availability date for products not yet released (in the research file's list) | A release date, not a making time; changes order status to "pre-ordered" and later "completed" by itself |

**Our angle in one sentence:** the making-time plugin for stores that make to order: working days, closed dates, cut-off time and the store's time zone handled the same way everywhere, the estimate kept on every order, late orders shown to the owner, and all of it free.

**Parity with the closest competitor's free version** (WPC Estimated Delivery Date for WooCommerce, page read 2026-12-19; the description only, the plugin was not installed).

| Their free version | Ours | Where |
| --- | --- | --- |
| Minimum and maximum days; earliest and latest dates; date ranges | v0.1, as working days from and to | F1, F2 |
| Date format choice, custom formats | v0.1: the site's own date format (Settings → General), changeable by a filter | F4, §9 |
| Rules for all products, or by product, category, tag, attribute, brand, collection, visibility, shipping class | v0.1: store default, category, product, variation; the other groupings later | F1 |
| Product rules that turn off or override the general rules | v0.1 ("Not made to order", "Set a making time") | F1 |
| Rules by shipping method and zone | not doing: this plugin says when an item is ready to ship, not when a carrier delivers it | §7 |
| Weekends, holidays and breaks left out | v0.1: working weekdays, closed dates and closed ranges, each optionally every year | F2 |
| Cut-off time with an extra day after it | v0.1 | F2 |
| Per-item dates in the cart | v0.1, classic and block cart and checkout | F4 |
| A general (whole order) date in the cart | later; v0.1 records the whole order's date on the order and shows it to the owner | F5, F6 |
| Positions on the product page and on archive pages; a shortcode | v0.1: product page (automatic on classic themes, a block for block themes) and a shortcode; archive pages later | F3 |
| A side-cart plugin's popup | not doing: another plugin's own screen | — |
| Delivery simulator | v0.1: "Check a date" on our screen | F8 |
| Variation settings | v0.1 | F1 |
| *Premium:* several skipped dates picked at once | free: closed dates and ranges | F2 |
| *Premium:* extra timeline for an extra day | not doing: the cut-off covers the common case | — |

**Parity, v0.2.** The rows above marked "later", written as features (the comparison is the same page read of 2026-12-19).

| Their free version | Ours | Where |
| --- | --- | --- |
| Rules by tag, attribute, shipping class | **v0.2**: tags, shipping classes and global attributes (a term of one of them can carry a making time; shipping classes have no form, §15 question 10) | F9 |
| Rules by brand | **v0.3**: brand as a fourth term kind of F9 (`brand:<term id>`) | F9, §7 "Scope of v0.3" |
| Rules by collection, visibility | not doing: WooCommerce has no "collection" taxonomy and no source defines it; "visibility" is the catalog visibility setting (shop and search, shop only, search only, hidden), not a grouping an owner gives a making time | §15 question 9 |
| A general (whole order) date in the cart | **v0.2**: one line in the cart and checkout, the latest of the items' dates, shown only when the owner switches it on | F10 |
| Positions on archive pages | **v0.2**: shop and product archive pages, working days only, off until the owner switches it on | F11 |
| Quick and bulk edit (the "small addition from support requests", §7) | **v0.2** | F12 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Made to Order |
| Tags (up to 5) | lead time, made to order, processing time, backorder, woocommerce |
| Other phrases for the readme | product lead time; production time; estimated ship date; ready to ship date; working days; handmade; custom made products |

How these were chosen: "Lead Time" is in the name of three paid plugins in §4 and "estimated delivery" in the free ones; "made to order" is how stores and the lead-time plugins describe these products ([Product Lead Time](https://woocommerce.com/products/product-lead-time/)) and was free as a slug (factory research). "Processing time" is the word Etsy sellers know ([Etsy help](https://help.etsy.com/hc/en-us/articles/115015588087-How-to-Set-Processing-Times-and-Ship-By-Dates)). `woocommerce` names the product we work with (NAMING rule 4). Search volumes were not measured.

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 4 means product pages say "5–7 working days" where most plugins in §4 show a date; the cart, checkout and order show dates, as they do. Rule 5 means the line in WooCommerce's order emails is off until the owner switches it on; QuickShipD, Delivery Lead Time and WooCommerce Lead Time offer it, so ours offers it too.

1. **Present an estimate as a promise.** Every shopper-facing sentence or label the plugin ships as a default (the product page text, the cart label, the customer's order line) says "usually" or "estimated"; texts the owner writes are checked only for `{days}` and length, and our fixed suffix " It depends on the option you choose." is added only after the product page text; no string the plugin ships, shopper-facing or not, says "guaranteed", "will ship", "delivered by" or counts down to a deadline (a test reads the translation template). A date shown to a shopper always follows the cart label (default "Estimated ready to ship"), which cannot be empty (F8).
2. **Change an order's status, stock or price, or a product's stock or backorder setting.** The plugin reads them only. Recording an estimate writes our own meta and one private note, nothing else (F5).
3. **Use the visitor's clock or the server's UTC date.** Every date is worked out on the server, in the site's time zone, from one moment per request (F2).
4. **Put a date on a page a page cache may keep.** Product pages, shop pages and anything outside the cart, checkout, orders and our screens show working days, never a date. WooCommerce's caching guide lists cart, checkout and My Account as the pages to keep out of a cache (§16); product pages are not on that list.
5. **Email anyone, or add to an email unasked.** The plugin never calls `wp_mail()`. Its line appears in WooCommerce's own order emails only while the owner has switched it on (F6).
6. **Contact another host.** No HTTP request from the server, nothing loaded from another host in the browser.
7. **Keep anything about a shopper.** No cookie, session value or record of a visitor. An estimate is stored only on an order the shopper placed.
8. **Do unbounded work** (STANDARDS N8). Closed dates, category rules and the working-day count are capped (§9); the overdue list reads at most 20 orders.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Making times as working days (one number or a range) on the store, categories, products and variations, always or only when on backorder | yes |
| Working weekdays, closed dates and ranges (optionally every year), a cut-off time, the site's time zone | yes |
| The product page: a sentence with the working days; automatic on classic themes, a block and a shortcode | yes |
| Cart and checkout, classic and blocks: an estimated ready-to-ship date beside each item | yes |
| The order: the estimate on each line, the whole order's date, a private order note; shown in the order screen and the orders list | yes |
| The estimate on the customer's order page and in WooCommerce's order emails | yes, when the owner switches it on |
| Overdue orders on our screen and in the orders list | yes |
| "Check a date" preview, status header, WP-CLI, Copy diagnostics, Site Health info | yes |

The plugin does the whole job for one store, and all of it is free: no account, no card, no key of ours.

**Not doing (v1), and why:**
- **Delivery dates by shipping method or zone.** Transit times belong to the carrier and the shipping plugins; this plugin says when the item is ready to ship, which the store controls.
- **Dates on product pages, and countdowns.** A cached page would show yesterday's date, and a countdown pushes the shopper (Must never 1, 4).
- **Emails of our own** (a "your order is being made" or "your order is late" message). The owner tells the customer; WooCommerce's own customer note does that today.
- **Changing an order's estimate after checkout, or working it out again when payment arrives.** v0.1 records what the shopper saw; changing it is a separate design with its own record.
- **Capacity (units per day), a production queue, and extra days per unit ordered.** Each needs its own design; v0.1 keeps one making time per item.
- **Estimates on shop and category pages, a whole-order line in the cart, quick and bulk edit, rules by tag, attribute or shipping class.** Each is a "later" row in §4 or a small addition from support requests.
- **Orders created in the admin, by the REST API or by renewals.** Only checkout records an estimate.
- **WooCommerce's new block-based product editor.** The fields are in the classic product data panel; the new editor is added when stores use it.

### Scope of v0.2

Written from the "later" lines above (§4's rows and the last "Not doing" item), on Mike's decision of 2026-12-25 to write the second version now, without waiting for the first release (ROADMAP.md). Everything below is free, makes no outside connection, adds no Composer or npm dependency and stores nothing about a shopper. The v0.1 text above is unchanged; v0.2 only adds.

| Capability | In v0.2 | Flow |
| --- | --- | --- |
| Making times on tags, shipping classes and global attributes | yes (no form for shipping classes, §15 question 10) | F9 |
| A whole-order line in the cart and checkout, classic and blocks | yes, when the owner switches it on | F10 |
| A making-time sentence on shop and product archive pages | yes, when the owner switches it on | F11 |
| Quick edit and bulk edit of a product's making time | yes | F12 |

**Still not doing in v0.2:** rules by brand (v0.3, below), collection or visibility (not doing, §4 and §15 question 9); a variation's own shipping class; a product's own (custom, not global) attributes; making times on variable products in archive loops (F11); everything in "Not doing (v1)" above that is not named in the table. The reasons given there still hold.

### Scope of v0.3

Decided 2026-12-30 (issue #163: Mike, "fine with the recommendations"; lead, recommendations stand). Free, no outside connection, no new dependency, nothing stored about a shopper. v0.1 and v0.2 text is unchanged; v0.3 only adds.

| Capability | In v0.3 | Flow |
| --- | --- | --- |
| Making times on brands (`product_brand`, from WooCommerce 11.4.2: `show_ui` true, so the generic term-form hooks fire; §15 question 9) | yes | F9 |

Brand is the fourth kind of F9. It uses the same three fields on Products → Brands, is stored as `brand:<term id>` in `perfmto_category_rules`, counts in the same 500 cap of term kinds (refusal text: "Up to 500 tags, shipping classes, attributes and brands can have a making time."), and in line 5a ties break in the order tag, shipping class, attribute, brand, then the lowest term id. If `product_brand` does not exist on a store (older WooCommerce), brand rules do nothing and no field shows. `TermRules` and `TermLookup` gain the kind; no new component, option or migration, so §9 "Data, v0.2" and the §14 uninstall list hold (uninstall leaves no `brand:` entry). Tests: PHPUnit `TermRulesTest` and `RulesTest`, Playwright `fields.spec`. **Not doing:** rules by collection or visibility (§4).

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\MadeToOrder`, under `src/`; the block under `blocks/`), its empty and error states, and what it leaves out. Capability for our screen and its actions: `manage_woocommerce` (filter `perfmto_capability`). Product, variation and category fields are saved by WooCommerce's and WordPress's own forms, with their own checks. v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle` (requirement check, HPOS and block declarations), `Settings`, `ClosedDates`, `Calendar`, `Wording`, `Rules` with the store default, `Admin\ProductFields`, the screen with its settings form and "Check a date", the lab clock and the worked examples W1 to W15 (F1 without categories, F2, F8's screen). Milestone 2: `CategoryRules`, `Front\ProductLine`, `Front\Embed` (F1's categories, F3); §15 questions 5 and 8 are settled here. Milestone 3: `Cart\ItemData` in the classic and block cart and checkout (F4); §15 question 1. Milestone 4: `Order\Recorder` and `Order\Display` (F5, F6); §15 questions 2, 3, 4 and 6. Milestone 5: `Overdue`, the full status header, WP-CLI, diagnostics, the multisite and uninstall suites (F7, F8, §14). Question 7 is settled when the first issue is built.

**Words used below.**
- A *making time* is a whole number of working days, or a range of them: *from* and *to*, each 1 to 250, *to* at least *from* (one number is stored as from = to).
- A *rule* is a making time plus *when it applies*: `always`, or `backorder` (only when the item is on backorder).
- *Store time* is the date and time in the site's time zone (`wp_timezone()`).
- A *working day* is a date whose weekday is ticked under Working days and that is not a closed date.
- An *estimate* is two dates worked out from a rule and a moment: the *earliest* and the *latest* ready-to-ship date (the same date when from = to).
- *Ready to ship* means made and ready to hand to the carrier. The plugin says nothing about delivery.
- An order is *overdue* when its status is Processing and its recorded ready-to-ship date is before today's store date.

**F1 Making times.** Code: `Admin\ProductFields`, `CategoryRules`, `Settings`, `Rules`.

*Where the owner sets them.*

| Level | Where | Stored | Choices |
| --- | --- | --- | --- |
| Product | Product data → Inventory (hook `woocommerce_product_options_inventory_product_data`; saved on `woocommerce_process_product_meta` through the product object) | product meta `_perfmto_mode`, `_perfmto_from`, `_perfmto_to`, `_perfmto_when` | Made to order: "Use the category or store setting" (`inherit`, default), "Set a making time" (`own`), "Not made to order" (`off`); with `own`: from, to, "Applies: always / only when on backorder" |
| Variation | each variation's panel, after its other options (`woocommerce_product_after_variable_attributes`, which WooCommerce always shows; `woocommerce_variation_options_inventory` sits inside the "Manage stock?" block and is hidden unless the variation manages stock; saved on `woocommerce_save_product_variation` through the variation object) | the same four keys on the variation | "Same as the product" (`inherit`, default), `own`, `off` |
| Category | Products → Categories, add and edit forms (`product_cat_add_form_fields`, `product_cat_edit_form_fields`; saved on `created_product_cat`, `edited_product_cat`) | option `perfmto_category_rules` (F1 below, §9) | from and to (both blank: no rule), applies |
| Store | our screen (F8) | option `perfmto_settings` keys `default_from`, `default_to`, `default_when` | from and to (both blank: no store default, the default), applies |

Every field is a number input (`min` 1, `max` 250, `step` 1); the plugin adds no script to these screens. On save: *to* blank and *from* set means to = from. A rule that breaks a check is not saved, the earlier values stay, the rest of the product, variation or category saves normally, and the error is shown under the field the next time that form opens (a transient `perfmto_err_<user id>_<kind>_<id>`, where `<kind>` is `post` for a product or variation, `term` for a category and `screen` for our own screen with `<id>` 0; 60 seconds, deleted when shown):

| Check | Error text |
| --- | --- |
| `own` (or a category or store rule) with *from* blank | "Enter a making time in working days." |
| a value that is not a whole number from 1 to 250 | "Enter whole working days from 1 to 250." |
| *to* smaller than *from* | "The second number must be the same as the first or larger." |
| a 501st category rule | "Up to 500 categories can have a making time." |

WordPress's "Add New Category" form saves without reloading, so an error from it is shown on that category's edit form (`term_<new id>`), and the category is created without a rule. Deleting a category (`delete_product_cat`) removes its rule. `perfmto_settings` key `has_category_rules` is true while at least one category rule exists.

*Which rule applies.* For a product, or a variation and its parent product, the first matching line decides:

| # | When | Rule used | Source recorded |
| --- | --- | --- | --- |
| 1 | a variation whose mode is `off` | none | — |
| 2 | a variation whose mode is `own` | the variation's | `variation` |
| 3 | the product's mode is `off` | none | — |
| 4 | the product's mode is `own` | the product's | `product` |
| 5 | the product (the parent, for a variation) is directly in categories that have rules | of those, the one with the largest *to*; then the largest *from*; then the lowest category id | `category:<id>` |
| 6 | a store default is set | the store default | `store` |
| 7 | otherwise | none | — |

Only categories the product is directly assigned to count, not their parents. Then the *applies* check: a rule whose *applies* is `backorder` gives no estimate unless `$product->is_on_backorder( $quantity )` is true (WooCommerce's own test: the stock status is "on backorder", or stock is managed, backorders are allowed and the stock minus the quantity is below zero; §16). The quantity is 0 on a product page and the line's quantity in the cart and on the order. A product that is not purchasable, or whose stock status is "out of stock", gets no estimate.

- [ ] Given the lab fixture, then `Rules` returns for: Oak table, 5–7 `product`; Walnut shelf, 10–15 `category:<Furniture>`; the Sofa (in Furniture and Sale), 10–15 `category:<Furniture>`; Linen cushion "Small", 3 `product`; "Large", 8 `variation`; "Sample", none; Gift card, none.
- [ ] Given the Mug (rule 10, applies on backorder; stock 2, backorders allowed), then a quantity of 2 gives none and a quantity of 3 gives 10 `product`.
- [ ] Given a store default of 4 and the Gift card, then it gets 4 `store`; given the Gift card set to "Not made to order", then none.
- [ ] Given a product saved with "Set a making time", from 7 and to 5, then the product's other changes are saved, its rule keeps its earlier values, and the Inventory panel shows "The second number must be the same as the first or larger." once.
- [ ] Given the Linen cushion's "Large" variation set back to "Same as the product", then it gets 3 `product` (the old 8 is not used; P3).
- [ ] Given the Furniture category is deleted, then its rule is gone from `perfmto_category_rules` and the Walnut shelf gets none.

**F2 Working out an estimate.** Code: `Calendar` (pure functions: no WordPress call inside, so it is tested on its own), `ClosedDates`, `Settings`.

*Settings it reads* (our screen, F8): Working days, the weekdays ticked (default Monday to Friday; at least one); Cut-off time (default none; otherwise a time from 00:00 to 23:45 in 15-minute steps); Closed dates (up to 100 entries, each a *from* date, an optional *to* date, and "Every year"). A range is 366 days at most, counting both ends: 2027-01-01 to 2027-12-31 and 2028-01-01 to 2028-12-31 (a leap year) are accepted (366 days each), and so is 2027-01-01 to 2028-01-01 (366 days); 2027-01-01 to 2028-01-02 (367 days) is refused. An "Every year" entry is read by its month-day endpoints: it closes every date from its *from* month and day to its *to* month and day, in every year; when the *to* month-day comes before the *from* month-day, the span crosses the new year (24 December to 1 January closes 24 to 31 December of each year and 1 January of the next). An "Every year" single date of 29 February closes only in leap years; as an endpoint of a span, 29 February is read as 28 February in other years.

*Steps*, for a rule (*from*, *to*) and one moment (the request's time, from the filter `perfmto_now`, which returns a `DateTimeImmutable` and defaults to now):
1. Convert the moment to store time.
2. *Day zero* is the store date. When a cut-off is set and the store time is at or after it, day zero is the next calendar date.
3. Count forward from the day after day zero. Each working day adds one; other days add nothing. Day zero itself never counts. The date the count reaches *from* is the earliest date; the date it reaches *to* is the latest.
4. If the count has not reached *to* within 1,830 calendar days after day zero, there is no estimate: nothing is shown to the shopper or recorded on the order, and `Calendar` reports `no_working_day`, which `Status` records in the event log (CORE C6) at most once per store date (`perfmto_settings`' `last_failure_date`). Only the cart, the checkout, the Store API and F5 record it; "Check a date" and WP-CLI show the error and record nothing.

This is the count Etsy documents for its "ship by" date: processing starts the day after purchase and only the days on the shop's schedule count (§16); the cut-off is the one addition.

*Worked examples.* The lab's settings: time zone America/Toronto; Monday to Friday; no cut-off; closed 24 December 2026 to 1 January 2027 (not every year) and 1 July 2026 (every year). Each line is a test.

| # | Moment | Rule | Change to the settings | Earliest | Latest | What it shows |
| --- | --- | --- | --- | --- | --- | --- |
| W1 | Wed 2027-01-13 10:00 Toronto | 5 | — | Wed 2027-01-20 | Wed 2027-01-20 | Thursday counts as 1 |
| W2 | Wed 2027-01-13 15:30 Toronto | 5 | cut-off 14:00 | Thu 2027-01-21 | Thu 2027-01-21 | after the cut-off, day zero is Thursday |
| W3 | Sat 2027-01-16 09:00 Toronto | 5 | — | Fri 2027-01-22 | Fri 2027-01-22 | the weekend doesn't count |
| W4 | Mon 2026-12-21 10:00 Toronto | 5 | — | Wed 2027-01-06 | Wed 2027-01-06 | the closed range doesn't count |
| W5 | 2027-01-13 03:30 UTC (Tue 2027-01-12 22:30 Toronto) | 5 | — | Tue 2027-01-19 | Tue 2027-01-19 | the store's date, not UTC's (UTC would give the 20th) |
| W6 | the same moment as W5 | 5 | cut-off 14:00 | Wed 2027-01-20 | Wed 2027-01-20 | 22:30 is after the cut-off |
| W7 | 2027-03-15 18:30 UTC (Mon 14:30 Toronto, daylight time) | 3 | cut-off 14:00 | Fri 2027-03-19 | Fri 2027-03-19 | the offset is −4 after 14 March; with −5 it would be 13:30 and give Thu 2027-03-18 |
| W8 | Wed 2027-01-13 10:00 Toronto | 5–7 | — | Wed 2027-01-20 | Fri 2027-01-22 | a range |
| W9 | Tue 2027-06-29 10:00 Toronto | 2 | — | Fri 2027-07-02 | Fri 2027-07-02 | the every-year 1 July is closed in 2027 |
| W10 | Thu 2027-01-14 15:00 Toronto | 1 | cut-off 14:00 | Mon 2027-01-18 | Mon 2027-01-18 | after the cut-off; without it, Fri 2027-01-15 |
| W11 | Wed 2027-01-13 10:00 Toronto | 5 | Monday to Saturday | Tue 2027-01-19 | Tue 2027-01-19 | Saturday counts |
| W12 | Tue 2027-01-12 23:50 Toronto (04:50 UTC on the 13th) | 5 | cut-off 23:45 | Wed 2027-01-20 | Wed 2027-01-20 | a late cut-off is passed |
| W13 | Tue 2027-01-12 23:40 Toronto | 5 | cut-off 23:45 | Tue 2027-01-19 | Tue 2027-01-19 | just before a late cut-off |
| W14 | Wed 2027-01-13 00:10 Toronto | 5 | cut-off 00:00 | Thu 2027-01-21 | Thu 2027-01-21 | a cut-off of 00:00 starts every order the next day; without it, Wed 2027-01-20 |
| W15 | Mon 2027-12-20 10:00 Toronto | 5 | the lab's 24 December to 1 January range set to "Every year" | Tue 2028-01-04 | Tue 2028-01-04 | an every-year range across the new year |

- [ ] Given each line W1 to W15, then `Calendar` returns exactly those dates.
- [ ] Given W1's moment and six closed entries of 366 days each, one after another from 2027-01-14, then a rule of 1 gives no estimate and `no_working_day` is reported; given W1's moment, a rule of 250, Monday to Friday and the lab's closed dates, then an estimate is returned.
- [ ] Given a closed entry of 29 February "Every year", then 2027-03-01 counts and 2028-02-29 does not.
- [ ] Given a closed range of 2027-01-01 to 2027-12-31, then it is saved; given 2027-01-01 to 2028-01-01 (366 days), then it is saved; given 2027-01-01 to 2028-01-02 (367 days), then that row is not saved and shows "A closed range can be 366 days at most, counting both ends."
- [ ] Given the settings form with no weekday ticked, then nothing is saved and the screen says "Tick at least one working day."

**F3 The product page.** Code: `Front\ProductLine`, `Front\Embed`, `Wording`.

*Where it appears.* On a classic theme, on WooCommerce's `woocommerce_single_product_summary` action at priority 21 (after the short description, before the add-to-cart form, as WooCommerce's own custom-field guide does; §16), while "Show on product pages automatically" is on (default on). On a block theme, wherever the owner puts the block `performant/made-to-order` (server-rendered, no attributes, no front-end script; a small editor-only script registers it with `ServerSideRender` so it appears in the inserter; it uses the product of the template or page it is in). Anywhere, the shortcode `[performant_made_to_order]`, or `[performant_made_to_order id="<product id>"]`. Outside a product, or for a product id that doesn't exist, both print nothing.

*What it says.* One paragraph, `<p class="perfmto-making-time">`, with the setting "Product page text" (default "Usually ready to ship in {days}."), where `{days}` is "1 working day", "5 working days" or "5–7 working days" (translatable, with plural forms). No date, no style sheet and no script of ours.
- A simple product: its rule with a quantity of 0. No rule, or the *applies* check fails: nothing is printed.
- A variable product: only variations that are purchasable and not "out of stock" count. Each is resolved with lines 1 to 7 of F1, and a rule that applies only on backorder counts as no rule (each option's stock differs). No counted variation has a rule: nothing. Every counted variation has a rule and all are the same: that making time. Otherwise the smallest *from* and the largest *to* among those with a rule, and the sentence is followed by " It depends on the option you choose." The cart (F4) is exact for each variation.
- **Once per product per request.** Whichever of automatic placement, the block and the shortcode runs first for a product prints the sentence; later ones for the same product in the same request print nothing.
- Grouped and external products: nothing.

- [ ] Given the Oak table's page, then the page has exactly one `p.perfmto-making-time` reading "Usually ready to ship in 5–7 working days." and no date in it.
- [ ] Given the Walnut shelf's page, then it reads "Usually ready to ship in 10–15 working days."
- [ ] Given the Linen cushion's page, then it reads "Usually ready to ship in 3–8 working days. It depends on the option you choose." (Sample counts and has no rule.)
- [ ] Given the Linen cushion with "Large" set to "Same as the product" and "Sample" out of stock, then it reads "Usually ready to ship in 3 working days." with no suffix.
- [ ] Given a classic theme with automatic placement on and the shortcode in the Oak table's description, then the sentence appears exactly once.
- [ ] Given the Mug with 2 in stock, then nothing is printed; with its stock set to 0, then "Usually ready to ship in 10 working days."
- [ ] Given the Gift card's page and no category rules, then the page has no markup of ours and +0 queries against the plugin inactive.
- [ ] Given "Product page text" saved as "Made to order: ships in {days}", then the Oak table's page says "Made to order: ships in 5–7 working days"; given a text without `{days}`, or longer than 150 characters, then it is not saved and the screen says "The text must contain {days} and be 150 characters or fewer."
- [ ] Given a block theme with the block in the Single Product template, then the Oak table's page shows the sentence once; given a classic theme with automatic placement off and the shortcode in the product's description, then once.

**F4 Cart and checkout.** Code: `Cart\ItemData`, `Calendar`, `Rules`, `Wording`.

The plugin adds one entry to each cart item that has an estimate, through WooCommerce's `woocommerce_get_item_data` filter, which the classic cart and checkout show under the item and which the Store API returns as the item's `item_data` for the cart and checkout blocks (§16). The entry's label is the setting "Cart label" (default "Estimated ready to ship", 60 characters at most) and its value is the earliest date, or "earliest – latest", in the site's date format (`wp_date()` with the `date_format` option, in store time; filter `perfmto_date_format`); `raw_key` is `perfmto_estimate`. All items in one request use one moment.

The entry is added only on the cart page, the checkout page (including WooCommerce's checkout refresh requests) and in Store API requests. Elsewhere (a classic mini-cart in a header, for example) nothing is added, so ordinary pages do no work for us.

- [ ] Given the lab clock at W1's moment, the date format "F j, Y" and the Oak table in the classic cart, then its item shows "Estimated ready to ship: January 20, 2027 – January 22, 2027".
- [ ] Given the same cart in the Cart block and the Checkout block, then the Store API's `item_data` for the item holds that label and value, and both blocks show it.
- [ ] Given the Oak table and the Walnut shelf in one cart, then each shows its own (the Walnut shelf: "January 27, 2027 – February 3, 2027").
- [ ] Given the Mug with 2 in stock and backorders allowed, then a quantity of 2 shows nothing and a quantity of 3 shows "January 27, 2027".
- [ ] Given the Gift card alone, then no entry of ours.
- [ ] Given a block theme with the Mini-Cart block in the header and the Oak table in the cart, when the drawer is opened on the home page, then it shows the entry (it reads the Store API, whose answers no page cache keeps), and the home page's own HTML has no markup or query of ours.
- [ ] Given a classic theme with WooCommerce's mini-cart widget in the header and the Oak table in the cart, when the home page is loaded, then the widget shows no estimate and the page has +0 queries of ours.

**F5 Recording the estimate on the order.** Code: `Order\Recorder`.

Started by WooCommerce's `woocommerce_checkout_order_processed` (classic checkout) and `woocommerce_store_api_checkout_order_processed` (the checkout block), both of which fire after the order exists and before payment (§16). Steps, with one moment:
1. For each line item, take its product (the variation, if any) and quantity, and work out its rule and estimate (F1, F2).
2. For each line with an estimate, set through the item object: `_perfmto_from_date` and `_perfmto_to_date` (store dates, `Y-m-d`), `_perfmto_days` (`5-7`, or `5`), `_perfmto_source` (as F1's table). A line without one gets none of these, and loses them if an earlier run set them.
3. On the order, through the order object: `_perfmto_ready_by`, the latest `_perfmto_to_date` of its lines, and `_perfmto_computed_at` (the moment, ISO 8601 with the store's offset). With no line estimated, both are deleted if present.
4. Call `$order->save()` once.
5. When at least one line has an estimate now and the order had none before, or any line's four values or the set of lines with an estimate changed, add one private order note (not a note to the customer, so WooCommerce sends no email): "Made to order estimates shown at checkout, <store date and time> <time zone>: <item> × <qty>: <dates> (<days> working days, <source>); … Whole order: ready to ship <date> (estimate)."

When an order that had an estimate has none after a run (its made-to-order items were removed), the note is "Made to order: no estimate applies to this order any more." and `perfmto_order_estimated` is not fired. An order with no estimate before or after gets no note. A run happens only for a cart checkout (the classic checkout, or the checkout block submitting a cart) of a new, draft, pending or failed order: a checkout submitted again (a failed payment retried) runs the steps again with a new moment, so the latest note always matches the line meta. Paying for an existing order without a cart (WooCommerce's pay-for-order page or route) never runs F5: when the order already has `_perfmto_computed_at` and the request carries no cart, nothing changes. Orders created any other way get nothing.

- [ ] Given the lab clock at W1's moment and a classic checkout with the Oak table × 1, then the line has `_perfmto_from_date` 2027-01-20, `_perfmto_to_date` 2027-01-22, `_perfmto_days` `5-7`, `_perfmto_source` `product`; the order has `_perfmto_ready_by` 2027-01-22; exactly one private note; and no customer note.
- [ ] Given the same through the checkout block, then the same values.
- [ ] Given the Oak table and the Walnut shelf, then the order's `_perfmto_ready_by` is 2027-02-03 and the note lists both lines.
- [ ] Given the same cart placed with the plugin active and inactive, then the two orders have the same status, totals and line totals, and the products the same stock (Must never 2).
- [ ] Given the Gift card alone, then the order has no meta of ours and no note.
- [ ] Given a checkout block submission retried 10 minutes later with the same cart, then one note in total; retried with the Mug's quantity raised from 2 to 3 (now on backorder), then a second note listing the Mug.
- [ ] Given HPOS on, and HPOS off, then every criterion above holds.

**F6 Showing the estimate after the order.** Code: `Order\Display`.
- **Order screen** (admin): under each line with an estimate, "Estimated ready to ship (at checkout): <dates>", through WooCommerce's `woocommerce_after_order_itemmeta` action. Our line meta keys are added to `woocommerce_hidden_order_itemmeta`, so WooCommerce does not also list them raw.
- **Orders list:** a column "Ready to ship (est.)" after Status, on both order storages (§15 question 4): the order's `_perfmto_ready_by` in the site's date format, or "—"; for an overdue order, "Overdue: <date>" in `<strong>`.
- **The customer's order and WooCommerce's emails,** only while "Show the estimate on the customer's order and in WooCommerce's order emails" is on (default off): under each line with an estimate, "<cart label>: <dates>", through WooCommerce's `woocommerce_order_item_meta_end` action, which its email item template fires in HTML and plain text (§16) and its order details template fires on the order-received page and in My Account. Switched off, the line no longer appears on any page or email produced after that.

- [ ] Given the F5 order, then the order screen shows "Estimated ready to ship (at checkout): January 20, 2027 – January 22, 2027" under the line, and our four keys are not listed among the line's meta.
- [ ] Given the setting off (the default), when WooCommerce's "Processing order" email to the customer is rendered for that order, then it contains no text of ours; given it on, then the HTML email shows the line under the item, and the plain-text email shows it on its own line.
- [ ] Given the setting on, then the order-received page and My Account → Orders → View show the line.
- [ ] Given the lab clock at 2027-01-25 10:00 Toronto and the F5 order in Processing, then its column reads "Overdue: January 22, 2027"; marked Completed, then "January 22, 2027".

**F7 Overdue orders and the status header.** Code: `Overdue`, `Status`, `Admin\Screen`.

`Overdue` asks WooCommerce for orders with status Processing whose `_perfmto_ready_by` is before today's store date (`wc_get_orders()` with a `meta_query`, a string comparison of `Y-m-d` values), ordered by `_perfmto_ready_by` ascending and then by order date ascending, 20 at most, with the total. If ordering by meta value proves unavailable on one order store (§15 question 4), the query fetches up to 200 overdue orders by order date and sorts them in PHP; the total still comes from the query. When none are overdue the list is left out and the header's green or grey line stands. Otherwise our screen lists them under the status header: order number (a link to the order), date placed, ready-to-ship date, customer's name as WooCommerce shows it, and "N more" when the total is over 20.

*Status header* (CORE C3), the first matching line:

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | a `no_working_day` event is in the log, recorded less than 24 hours ago (rolling) and after `perfmto_settings`' `saved_at` | "An estimate could not be worked out: no working day within five years. Check Working days and Closed dates." | the settings are saved (which sets `saved_at` and clears `last_failure_date`, so the next failure that day is recorded again), or 24 hours pass without a new event |
| amber | overdue orders exist | "<n> orders in Processing are past their estimated ready-to-ship date." with the list below | none remain |
| amber | the theme is a block theme, and the Single Product template contains neither our block nor WooCommerce's classic single-product block | "Your theme uses blocks, so product pages show no making time until you add the Made to Order block to the Single Product template." with a link to the Site Editor | either block is in the template, or the theme changes |
| amber | the site's time zone is a UTC offset, not a city (`wp_timezone_string()` returns an offset such as `-05:00`; §16) | "Your site's time zone is a fixed offset (UTC<offset>), so estimates won't follow daylight saving time. Choose a city in Settings → General." | a city is chosen |
| amber | at least one rule exists and no closed date falls in the next 365 days | "No closed dates in the next 12 months: estimates count every working day, holidays included." | a closed date in that span is saved |
| green | at least one rule exists | "Making times are set on <n> products, <m> variations and <k> categories." and, when set, "Store default: <days>." | — |
| grey | no rule anywhere | "No making times yet. Set one on a product (Product data → Inventory), on a product category, or as the store default below." | a rule is saved |

- [ ] Given each line of the table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given 25 overdue orders, then the 20 with the earliest ready-to-ship dates are listed, earliest first, with "5 more".

**F8 The screen, "Check a date", WP-CLI and diagnostics.** Code: `Admin\Screen` (CORE C3), `Status`, `Cli`.

WooCommerce → Made to Order: one screen, rendered by the server, working without JavaScript. From the top: the status header and the overdue list (F7); the settings form; "Check a date"; the foot.

*Settings form*, saved by a POST to `admin-post.php?action=perfmto_save` with a nonce. Fields: Working days (seven boxes); Cut-off time ("None" or a time); Closed dates (rows of from, to, "Every year", with a Remove box on each row and three empty rows to add; more rows appear after saving, up to 100); Store default (from, to, applies); Product page text; Cart label (1 to 60 characters); "Show on product pages automatically" (on); "Show the estimate on the customer's order and in WooCommerce's order emails" (off); "Keep data when the plugin is deleted" (off). A field that fails a check keeps its earlier value and shows its error beside it; the others are saved. Closed dates are checked row by row: valid rows are saved, and a row that fails is not saved but is shown again with what was typed and its error (through the `screen` transient of F1). A Cart label that is empty or longer than 60 characters is refused with "The label must be 1 to 60 characters." Closed-date errors: "Enter a date as YYYY-MM-DD.", "The end date must be on or after the start date.", "A closed range can be 366 days at most, counting both ends.", "Up to 100 closed dates."

*Check a date*: a GET form on the same screen (date, time, from, to; default today's store date and time and the store default or 5). It shows the earliest and latest dates and the count, one line per day from day zero to the latest date (60 lines at most, then "…"): "Thu Jan 14, 2027: working day 1", "Sat Jan 16, 2027: not a working day", "Thu Dec 24, 2026: closed". A closed date that is also a weekday not worked is labelled "closed". It changes nothing.

*Foot:* Copy diagnostics (CORE C8), also in Site Health → Info: the settings above (texts included), the time zone string, the number of closed dates and the first and last, the counts of rules by level, the number of overdue orders, HPOS on or off, whether the cart and checkout pages use blocks, the theme type, and the last 20 lines of our event log. No order numbers, names or customer data.

*WP-CLI* (a person at the shell counts as the owner):
- `wp performant-mto estimate <product-id> [--qty=<n>] [--at=<datetime>] [--format=table|json]`: columns `product`, `rule`, `source`, `day_zero`, `earliest`, `latest`. `--qty` defaults to 1. `--at` is read in store time unless it carries an offset. For a variable product's own id, it prints F3's range across its variations with `source` `variations` and leaves `earliest` and `latest` empty; for a variation's id, that variation's estimate.
- `wp performant-mto rules [--format=table|json|csv]`: every product and variation whose mode is `own` or `off`, and every category with a rule (`off` rows have empty from, to and applies): `type`, `id`, `name`, `mode`, `from`, `to`, `applies`.
- `wp performant-mto overdue [--format=table|json|csv]`: every overdue order (no 20 cap, in pages of 100): `order`, `placed`, `ready_by`.
- Exit codes: 0 when the command finished (an `estimate` with no rule prints "No making time applies." and exits 0); 1 when it stopped on an error (WooCommerce inactive, `no_working_day`); 2 for a value we check and refuse (a product id that doesn't exist, `--qty` below 1, an `--at` that doesn't parse, an unknown `--format`). WP-CLI's own argument errors exit 1 before our code runs.

*Actions of ours* (there are no REST routes of ours):

| Request | Who | Does | Refuses with |
| --- | --- | --- | --- |
| `POST admin-post.php?action=perfmto_save` | `manage_woocommerce` and the nonce | saves the settings form | `wp_die` with 403 for a missing capability or a bad nonce; field errors redirect back to the screen with nothing saved for those fields |
| `GET` our screen with the check fields | `manage_woocommerce` | "Check a date" | values out of range are shown as the F1 errors, with no result |

- [ ] Given a subscriber, or a shop manager without `manage_woocommerce` through the filter, then the screen and the save action answer 403.
- [ ] Given "Check a date" with W4's moment and 5, then the result is Wed Jan 6, 2027 and the list marks every day from 24 December to 1 January "closed" (26 and 27 December included) and the weekend of 2 and 3 January "not a working day".
- [ ] Given `wp performant-mto estimate <Oak table> --at="2027-01-13 10:00"`, then `earliest` 2027-01-20, `latest` 2027-01-22, exit 0; with `--qty=0`, exit 2; with the Linen cushion's id, `rule` 3–8 and `source` `variations`, exit 0.
- [ ] Given every control on the screen, then it works with JavaScript off, and axe-core finds no serious or critical violation.

### v0.2 flows

The words, the capability and the build conventions of §8 above apply. **Build order for v0.2** is in ROADMAP.md. v0.2 is done when every box below is ticked and every v0.1 box still is. Nothing in F9 to F12 changes what a v0.1 setup shows: every v0.2 setting that changes what the site shows to shoppers starts off, and a store with no tag, shipping class or attribute rule gets the same estimates as in v0.1.

**F9 Rules by tag, shipping class and attribute (v0.2).** Code: `TermRules` (new, §9), `Rules`, `CategoryRules`, `Settings`, `Cli`.

*Where the owner sets them.* The same three fields as a category's (from, to, applies; both blank: no rule), on the add and edit forms of Products → Tags (`product_tag_add_form_fields`, `product_tag_edit_form_fields`; saved on `created_product_tag`, `edited_product_tag`) and of each global attribute's terms (Products → Attributes → Configure terms), with the hooks `{taxonomy}_add_form_fields`, `{taxonomy}_edit_form_fields`, `created_{taxonomy}` and `edited_{taxonomy}` WordPress fires for every taxonomy (§15 question 10 for the taxonomy names). Shipping classes have no form in v0.2: WooCommerce's Classes screen (Settings → Shipping → Classes) has no PHP form hooks, so a form there would need a script of our own on a WooCommerce screen, and the lead decided against it (§15 question 10). The `shipping_class:` kind stays in storage, in the 500 cap and in line 5a, so a later form needs no migration; until then an owner cannot set one, and only tests and fixtures write one directly. They use the same number inputs, the same checks and the same error texts as F1, the same `perfmto_err_<user id>_term_<id>` transient and the same rule for the "Add new" form that saves without reloading (the error shows on the term's edit form and the term is created without a rule). A term that is deleted loses its rule.

*Stored.* In the existing option `perfmto_category_rules` (autoload off), under the keys `tag:<term id>`, `shipping_class:<term id>` and `attribute:<term id>` next to the category ids it already holds; no new option, so §14's uninstall list does not change and a v0.1 install needs no migration (a missing key is no rule). At most 500 entries of these three kinds together (categories keep their own 500): the 501st is refused with "Up to 500 tags, shipping classes and attributes can have a making time." `has_category_rules` stays the one flag: it is true while the option holds at least one entry of any kind, and the front end reads the option only then.

*Which rule applies.* F1's table gains lines 5a and 5b between lines 5 and 6; lines 1 to 5 and 6 to 7 are as they are, so a product with a category rule gets exactly what v0.1 gave it:

| # | When | Rule used | Source recorded |
| --- | --- | --- | --- |
| 5a | line 5 did not match, and the product (the parent, for a variation) has a tag, a shipping class, or a term of a global attribute that has a rule | of those terms, the one with the largest *to*; then the largest *from*; then the kind in the order tag, shipping class, attribute; then the lowest term id | `tag:<id>`, `shipping_class:<id>` or `attribute:<id>` |
| 5b | otherwise | continue with line 6 | — |

Only terms the product is directly assigned to count (a global attribute counts through the terms the product lists, whether or not they are used for variations). A variation's own shipping class is not read, and a product's own custom attributes have no terms, so they carry no rules. The *applies* check, the quantity and the "purchasable, not out of stock" check are F1's. A rule from a term still goes through `perfmto_rule`.

*Empty, error and permission states.* No term rule exists: nothing is read beyond v0.1's reads and nothing changes. A term form with a rule that fails a check: not saved, the earlier values stay, the error shows under the field. A term the user may not edit has no field (WordPress's own capability check on the term form decides; ours adds none). `Status`' green line gains ", <t> tags, shipping classes and attributes" after the categories when t is above 0, and the grey line stands only while no rule of any kind exists. `wp performant-mto rules` lists these terms with `type` `tag`, `shipping_class` or `attribute`. Copy diagnostics counts them as one more level.

- [ ] Given the lab fixture plus the tag "Handmade" (rule 6, always) on the Gift card and the Oak table, then the Gift card gets 6 `tag:<Handmade>` and the Oak table keeps 5–7 `product` (line 4 before 5a).
- [ ] Given the Walnut shelf also tagged "Handmade" (rule 6), then it keeps 10–15 `category:<Furniture>` (line 5 before 5a).
- [ ] Given the Gift card with the tag "Handmade" (rule 6) and the shipping class "Bulky" (rule 8–9, set from fixture data, as no form sets it), then it gets 8–9 `shipping_class:<Bulky>` (the larger *to* wins); given both with *to* 9, then the larger *from* wins; given both equal, then the tag wins.
- [ ] Given a global attribute "Finish" with the term "Lacquer" (rule 12) assigned to the Gift card, then it gets 12 `attribute:<Lacquer>`; given the Linen cushion's "Sample" (mode `off`), then none (line 1 before 5a).
- [ ] Given a tag form saved with from 7 and to 5, then the term is saved, no rule is stored, and the edit form shows "The second number must be the same as the first or larger." once.
- [ ] Given a 501st tag, shipping class or attribute rule, then it is refused with the F9 text above; given the 500 category rules of the large fixture, then a tag rule is still accepted.
- [ ] Given the tag "Handmade" is deleted, then its key is gone from `perfmto_category_rules` and the Gift card gets none.
- [ ] Given a store with the v0.1 option and no new keys, then every v0.1 criterion of F1 to F8 passes unchanged and a product page runs no term lookup for tags, shipping classes or attributes.
- [ ] Given a rule on a tag, then the product page, the cart (F4) and the order (F5) all use it, and the F5 line's `_perfmto_source` is `tag:<id>`.

**F10 The whole order in the cart (v0.2).** Code: `Cart\OrderLine` (new), `Cart\ItemData`, `Calendar`, `Wording`.

Written from §4's row "a general (whole order) date in the cart". When the setting "Show one date for the whole order in the cart and checkout" is on (default off), the cart and checkout show one extra line while at least two cart items have an estimate: the label is the cart label followed by " (all made-to-order items)" (translatable as one string with the label in it, so it always follows the cart label; Must never 1) and the value is the latest of the items' *to* dates, in the site's date format. It is the same date F5 later records as `_perfmto_ready_by`, worked out from the same moment and the same estimates as the items' entries, so the two never differ. With one estimated item, or none, no line is added (it would repeat the item's entry).
- **Classic cart and checkout:** a row in the totals table through a WooCommerce action named in §15 question 11, on the cart page, the checkout page and its refresh request, as F4's context check does; nowhere else.
- **Cart and Checkout blocks:** the Store API's cart response carries our value as extension data (`performant-mto`: `{ label, value }`, strings only, present only in the cases above), and a small script, loaded only on a page with the Cart or Checkout block and only while the setting is on, shows it in the totals (§15 question 11 for the mechanism). The script is written by hand with no build step (as `blocks/made-to-order/`), under 3 KB gzipped, calls no other host and reads nothing but the Store API's own answer. With JavaScript off, a block cart shows no line (the items' own entries still show, as they do without it).
- **Nothing else:** no cookie, no stored value; the order gets nothing new (F5 already records the whole order's date).

*Empty, error and permission states.* Setting off: no line, no script, no extension data. No estimate for any item, or `no_working_day`: no line. A cart of 50 items: still one line and no extra query. There is no request of ours and no capability: it is shopper-facing, read-only, and the setting is saved by F8's form (`manage_woocommerce`, nonce).

- [ ] Given the setting on, W1's moment, the Oak table and the Walnut shelf in the classic cart, then a row "Estimated ready to ship (all made-to-order items): February 3, 2027" shows; with the setting off, no row.
- [ ] Given the same cart in the Cart block and the Checkout block, then the Store API answer's extension data holds that label and value, and both blocks show the row.
- [ ] Given the Oak table alone, or the Oak table and the Gift card, then no whole-order row.
- [ ] Given the F5 order placed from that cart, then its `_perfmto_ready_by` is 2027-02-03, the same date the cart showed.
- [ ] Given the setting on and the cart emptied, then no row and no extension data.
- [ ] Given the setting off, then the Cart and Checkout pages load no script of ours.
- [ ] Given a classic mini-cart in the header and the home page, then no row and +0 queries of ours (as F4).
- [ ] Given every date in the row, then it follows the cart label (Must never 1, a string test), and a page cache stand-in is never asked to keep it (the cart and checkout are outside it, Must never 4).

**F11 Estimates on shop and category pages (v0.2).** Code: `Front\ArchiveLine` (new), `Front\ProductLine`, `Front\Embed`, `Wording`.

Written from §4's row "positions on archive pages". Off until the owner ticks "Show on shop and category pages" (new setting `auto_place_archive`, default off, shown after "Show on product pages automatically").
- **Where.** On a classic theme, inside each product of the shop page and of product archives (category, tag, attribute and shipping class pages; search results are not archives here), after the title and price and before the add-to-cart button, through the WooCommerce loop action named in §15 question 12. It is printed only in the page's main product loop, not in the related, upsell or cross-sell loops, which are not archive pages. On a block theme, the block `performant/made-to-order` now also reads the product from the loop it sits in (inside a Product Collection or Product Template block); there is no automatic placement on block themes, as in F3. The shortcode is unchanged.
- **What it says.** The F3 paragraph with the same "Product page text" and `<p class="perfmto-making-time">`: working days only, never a date (Must never 4: archive pages are cached more than any other). The same rules for simple products as F3: the rule with a quantity of 0; no rule, or the *applies* check fails: nothing; a product that is not purchasable or is out of stock: nothing; once per product per request. A **variable product prints nothing on an archive page in v0.2**, because reading each product's variations would cost a query per product; the product page (F3) and the cart stay exact. Grouped and external products: nothing.
- **Cost.** One option read and one term lookup for all the products of the page together (§10); the loop's post meta is already read by WooCommerce. No script, no style.

*Empty, error and permission states.* Setting off, or no rule on a product: nothing printed and +0 queries of ours on the page. A page with 0 products: nothing. An archive in a theme that never fires the loop action: nothing (the status header does not warn; a block theme is covered by the block). No capability: shopper-facing; the setting is saved by F8's form.

- [ ] Given the setting on and a classic theme, then the shop page shows exactly one `p.perfmto-making-time` under each of the Oak table ("Usually ready to ship in 5–7 working days."), the Walnut shelf ("10–15 working days") and the Sofa ("10–15 working days"), and none under the Gift card, the Linen cushion (variable) or the grouped product.
- [ ] Given the Furniture category page, then the same sentence appears under its products; given the Oak table in the Related products on the Walnut shelf's page, then that page has one sentence (its own, F3) and none in the related loop.
- [ ] Given the setting off (the default), then the shop page has no markup of ours and +0 queries of ours against the plugin inactive.
- [ ] Given the setting on and 24 products on the page, then queries of ours stay within §10's archive budget with 1 product and with 24.
- [ ] Given the page cache stand-in, then the shop page's cached copy served a day later on the lab clock is still true and holds no date.
- [ ] Given a block theme with the block inside a Product Collection on the shop page, then each product with a rule shows its sentence once; the Mug with 2 in stock shows nothing.
- [ ] Given the Mug with its stock set to 0, then the shop page shows "Usually ready to ship in 10 working days."

**F12 Quick edit and bulk edit (v0.2).** Code: `Admin\QuickEdit` (new), `Admin\ProductFields`, `Rules`.

Written from §7's "quick and bulk edit". On the Products list, Quick Edit shows the four fields of F1's Product row (Made to order, from, to, applies) filled with the product's values, and Bulk Edit shows the same with every field set to "— No change —". They save to the same product meta as F1 (`_perfmto_mode`, `_perfmto_from`, `_perfmto_to`, `_perfmto_when`), through the product object, on WooCommerce's quick-edit and bulk-edit save actions (§15 question 13), with F1's checks and F1's error texts. A bulk edit changes only the products it is applied to and only the fields not left on "No change"; "Set a making time" in bulk needs *from* ("Enter a making time in working days."). A product that is a variation is not on that list and is not touched. The list's own request does the saving, so there is no REST route or action of ours.

The fields in the Bulk Edit panel are plain form fields and need no script. Quick Edit needs a small script (admin only, on the Products list screen only, under 2 KB gzipped, no library, no outside host) to fill the fields from values the list prints in a hidden element of ours in each row; without it, Quick Edit shows the fields empty and saves nothing for them (a field left blank in Quick Edit means no change).

*Empty, error and permission states.* No product selected: WordPress's own message. A product the user may not edit: WooCommerce's and WordPress's own check skips it before our code runs. A product with a rule that fails a check: its other bulk changes are saved, its rule is not, and an error shows on the list's next load for that product's row ("<product name>: <F1 error text>"), in the same 60-second transient as F1 (`perfmto_err_<user id>_post_<id>`). Changing `inherit` or `off` clears the stored *from*, *to* and *applies* as F1 does.

- [ ] Given the Products list and Quick Edit on the Oak table, then the fields show "Set a making time", 5, 7 and "always"; changing 7 to 9 and saving makes the page say "5–9 working days".
- [ ] Given three products selected in Bulk Edit and "Set a making time" 4 applied, then the three have mode `own`, 4–4 and their other settings are as before; given the same with *from* blank, then none of the three changes and each row shows "Enter a making time in working days.".
- [ ] Given Bulk Edit with every field on "No change", then no product meta changes.
- [ ] Given Bulk Edit with "Not made to order", then the Gift card and the Oak table have mode `off` and no rule.
- [ ] Given a shop manager without the right to edit a product, then Quick Edit and Bulk Edit leave it as it was.
- [ ] Given the Products list, then the script loads on that screen only, is under 2 KB gzipped, and the Bulk Edit fields work with JavaScript off.
- [ ] Given Quick Edit and Bulk Edit on a store with HPOS on and off, then both work (products are posts either way).

## 9. Design

- **Components** (17, one job each; CORE excluded): `Lifecycle` (activation, requirement check, feature declarations, uninstall, privacy text), `Settings` (the settings option, its schema and checks), `ClosedDates` (store, check and expand closed dates), `Calendar` (the count of F2; pure), `Rules` (F1's table and the *applies* check), `CategoryRules` (the category form fields and the map option), `Admin\ProductFields` (product and variation fields and saving), `Wording` (every shopper-facing string, `{days}`, date formatting), `Front\ProductLine` (the product page sentence and its automatic placement), `Front\Embed` (the block and the shortcode), `Cart\ItemData` (the cart and checkout entry and its context check), `Order\Recorder` (F5), `Order\Display` (the order screen line, the orders list column, the customer line), `Overdue` (the query and list), `Admin\Screen` (the screen, the save action, "Check a date"), `Status` (header, Site Health, diagnostics content, the failure record), `Cli`.
- **Components added in v0.2** (5 more, 22 in all; one job each): `TermRules` (the tag, shipping class and attribute term form fields and their entries in the map option; F9), `TermLookup` (a page's products' tag, shipping class and attribute term ids, in one cached query; F9), `Cart\OrderLine` (the whole-order row, the extension data and the cart script; F10), `Front\ArchiveLine` (the sentence in archive loops and the block's loop context; F11), `Admin\QuickEdit` (the quick-edit and bulk-edit fields, their save and the list script; F12). `Rules` gains lines 5a and 5b of F9 and `Settings` gains the keys `auto_place_archive` and `show_order_line` (booleans, both default off); nothing else of v0.1 changes. CORE: no new C-number is used.
- **CORE:** C1, C2, C3, C6, C8, C12, C13. This plugin's C6 event log is kept in the option `perfmto_events` (autoload off; entries older than 30 days and beyond 1,000 are dropped on each write), not in a table: it records at most one event a day. No job runner (C5) and no outside calls (C7): nothing runs in the background. How CORE reaches the repository is settled when it is created.
- **One clock.** Everything that needs "now" calls `perfmto_now` once per request and passes the moment on; the lab sets it.
- **Data.**

| Setting / stored data | Where stored | Default | On uninstall (the list in §14) |
| --- | --- | --- | --- |
| Settings: `weekdays` (seven booleans), `cutoff` (`HH:MM` or empty), `default_from`, `default_to`, `default_when`, `product_text` (150 characters at most; empty means the translated default), `cart_label` (1 to 60 characters once saved; empty means the translated default), `auto_place`, `show_on_orders`, `has_category_rules` (worked out again from `perfmto_category_rules` on every activation), `saved_at` (UTC time of the last save of our form), `last_failure_date` (store date of the last `no_working_day` event) | option `perfmto_settings` (autoload on; one array) | as F8 | deleted; kept with "Keep data" |
| Closed dates, 100 entries at most | option `perfmto_closed` (autoload off) | empty | deleted; kept with "Keep data" |
| Category rules, 500 at most, keyed by category id | option `perfmto_category_rules` (autoload off) | empty | deleted; kept with "Keep data" |
| Product and variation rules | product meta `_perfmto_mode`, `_perfmto_from`, `_perfmto_to`, `_perfmto_when`, written through the product object | none (read as `inherit`) | deleted; kept with "Keep data" |
| Line estimates | order item meta `_perfmto_from_date`, `_perfmto_to_date`, `_perfmto_days`, `_perfmto_source`, through the item object | none | deleted; kept with "Keep data" |
| Whole-order estimate | order meta `_perfmto_ready_by`, `_perfmto_computed_at`, through the order object (HPOS and the posts table alike) | none | deleted; kept with "Keep data" |
| Private order notes | WooCommerce's order notes | — | never touched: they are WooCommerce's order history |
| Schema version | option `perfmto_db_version` (autoload on; CORE C12) | set on activation | deleted; kept with "Keep data" |
| Event log (`no_working_day`, at most one a day) | option `perfmto_events` (autoload off; CORE C6), 30 days, cap 1,000 | empty | deleted; kept with "Keep data" |
| Form errors | transients `perfmto_err_<user id>_<kind>_<id>`, 60 seconds | none | deleted always |
| Keep data on uninstall | option `perfmto_keep_data` (autoload off) | off | deleted; kept with "Keep data" (so it stays ticked) |

No custom table, the event log included. `_perfmto_ready_by` is a `Y-m-d` string so that the overdue query can compare it as text; dates are never stored as timestamps.

- **Data, v0.2.** One new stored thing, in an option that exists already: entries `tag:<id>`, `shipping_class:<id>` and `attribute:<id>` in `perfmto_category_rules` (autoload off; up to 500 of those three kinds together, F9), and two booleans in `perfmto_settings` (`auto_place_archive`, `show_order_line`, default off, the activation rule of §14: added only where missing). Nothing is added to orders, products or transients except F12's use of F1's keys and the F1 transient. The §14 uninstall table therefore lists the same things as before and needs no new row: the option is deleted, or kept with "Keep data", as a whole. A v0.1 install upgrades with no migration (missing keys read as no rule and off).
- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfmto_capability`; `perfmto_now( DateTimeImmutable $now )`; `perfmto_rule( ?array $rule, WC_Product $product, int $quantity )`, where `$rule` is `null` or `[ 'from' => int, 'to' => int, 'when' => 'always'|'backorder', 'source' => string ]`, called after F1's table and before the *applies* check; it may return `null` or a changed array, whose values are checked again (1 to 250, to ≥ from; a result that fails means no estimate); a changed rule's `source` is recorded as returned, or as `filter` when the returned array has no `source` or the callback altered the days but left `source` unchanged; `perfmto_date_format( string $format )`; `perfmto_product_text( string $html, WC_Product $product )`, where `$html` is the whole escaped `<p>` element; `perfmto_closed_dates( array $entries )`, entries shaped like `perfmto_closed`'s (`[ 'from' => 'Y-m-d', 'to' => 'Y-m-d'|'', 'yearly' => bool ]`), applied when the list is read, so added entries are not stored and do not count toward the 100 cap, but are checked like stored ones and dropped when invalid. Action: `perfmto_order_estimated( WC_Order $order, string $ready_by )`, fired by F5 only when it adds a note (step 5).
- **Admin UI.** One submenu, WooCommerce → Made to Order (STANDARDS N2). Fields on the product, variation and category forms; one column in the orders list. No dashboard widget, no admin-bar item, no notice outside our screen.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Calendar.php`, `src/ClosedDates.php` | F2, F4, F5, F8 (Check a date) | administrator, shop_manager |
| `src/Settings.php`, `src/Admin/Screen.php` | F2, F8 | administrator, shop_manager, subscriber (refused) |
| `src/Rules.php` | F1, F3, F4, F5 | shop_manager, logged-out shopper |
| `src/Admin/ProductFields.php` | F1 | shop_manager |
| `src/CategoryRules.php` | F1 | shop_manager |
| `src/Wording.php` | F3, F4, F6 | logged-out shopper, customer |
| `src/Front/ProductLine.php`, `src/Front/Embed.php`, `blocks/made-to-order/` | F3 | logged-out shopper |
| `src/Cart/ItemData.php` | F4 | logged-out shopper, customer |
| `src/Order/Recorder.php` | F5 | logged-out shopper (guest checkout), customer |
| `src/Order/Display.php` | F6 | shop_manager, customer |
| `src/Overdue.php`, `src/Status.php` | F7, F8 | administrator, shop_manager |
| `src/Cli.php` | F8 | shell user |
| `src/Lifecycle.php` | §11, §14 | administrator, network administrator |
| `src/TermRules.php` (v0.2) | F9 | shop_manager |
| `src/TermLookup.php` (v0.2) | F9 | logged-out shopper |
| `src/Cart/OrderLine.php`, `assets/cart-order-line/` (v0.2) | F10 | logged-out shopper, customer |
| `src/Front/ArchiveLine.php` (v0.2) | F11 | logged-out shopper |
| `src/Admin/QuickEdit.php`, `assets/quick-edit/` (v0.2) | F12 | shop_manager |

## 10. Performance budget

**What counts as a query of ours:** a query whose call stack, recorded by the perf mu-plugin with `SAVEQUERIES`, has a function or method of `Performant\MadeToOrder` in it, except queries made inside WooCommerce's own product, cart and order functions, whose cost is WooCommerce's. Numbers are with no persistent object cache.

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end pages other than a single product, the cart and the checkout (active vs inactive) | +0 queries, and no script, style or markup of ours (PR gate); time judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| A single product page | 1 query of ours at most (the category rules, read only when `has_category_rules` is true); 2 for a variable product (its variations' meta, read in one query); one `<p>` of markup; no script or style | a test on the fixture's product pages |
| The cart page, the checkout page, and each Store API cart or checkout request | 2 queries of ours at most, however many items (closed dates and category rules, each read once per request) | a test with 1 item and with 50 |
| Placing an order | the reads above; our code calls `$order->save()` exactly once and `add_order_note()` at most once; no HTTP request; under 20 ms of our own time for 50 lines (nightly) | a test on the checkout request |
| Orders list, 20 orders | +2 queries at most against the plugin inactive, HPOS on and off | a test on the list |
| Our screen | 8 queries of ours at most; under 300 ms (nightly) | large fixture |
| Autoloaded options | `perfmto_settings` and `perfmto_db_version` together under 1,400 bytes with every field at its longest (text limits are counted in characters, `mb_strlen()`; the test fills them with 4-byte characters) | autoload test (STANDARDS §4.3) |
| Background work | none | — |

**Budgets added in v0.2** (counted as above; every v0.1 row still holds with its numbers, and the rows below apply only where a v0.2 setting or rule is in use).

| Context | Budget | How measured |
| --- | --- | --- |
| A single product page, a store with a tag, shipping class or attribute rule | 1 more query of ours than v0.1's row: one term lookup for tags, shipping classes and the attributes that have a rule, made at all only when the option holds one (so 2 at most for a simple product, 3 for a variable one); no markup beyond the one `<p>` | a test on the fixture's product pages |
| A single product page, a store with no such rule | the v0.1 row exactly | the same test |
| The cart page, the checkout page and each Store API cart or checkout request | 1 more query than v0.1's row, however many items (one term lookup for every item together), so 3 at most; the whole-order row adds none | a test with 1 item and with 50, setting on and off |
| Cart and checkout script (F10) | none while the setting is off; while on, one script of under 3 KB gzipped on the Cart and Checkout block pages only, no style, no outside host | the build's size check; the front-end check |
| Shop and archive pages (F11) | setting off: +0 queries, no markup; setting on: 2 queries of ours at most however many products (the option, and one term lookup for the page's products together); one `<p>` per product with a rule; no script or style | a test with 1 and with 24 products |
| The Products list (F12) | +0 queries of ours (the values are read from the product objects the list already holds); one script of under 2 KB gzipped on that screen only | a test on the list, 20 products |
| Autoloaded options | `perfmto_settings` and `perfmto_db_version` together still under 1,400 bytes with every field at its longest, the two new booleans included | the autoload test |
| Our screen | still 8 queries of ours at most (the two new fields add none) | large fixture |
| Background work | none | — |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix, with WooCommerce's current release and the one before it: WooCommerce 11.2 or newer; tested up to 11.3. When WooCommerce is not active or is older, the plugin says so on the Plugins screen (CORE C1) and does nothing else, keeping its block and shortcode registered and printing nothing; it never causes a fatal error.
- **HPOS:** declared compatible (`custom_order_tables`) through `FeaturesUtil::declare_compatibility` on `before_woocommerce_init` (§16). Orders are read and written only through `WC_Order` and its items, never through the posts API, except uninstall's deletes by meta key (§14). Every order test runs with HPOS on and off, and with compatibility mode (both stores in sync).
- **Cart and checkout blocks:** declared compatible (`cart_checkout_blocks`) the same way. The plugin adds item data through `woocommerce_get_item_data`, which the Store API passes to the blocks, and records the order on the Store API's own hook; it adds no script to those pages. Tested with the Cart, Checkout and Mini-Cart blocks and with the classic `[woocommerce_cart]` and `[woocommerce_checkout]` shortcodes.
- **Products:** simple products and variations of variable products. Grouped and external products get no estimate; a subscription or bundle product is treated as the product type it extends and is not tested in v0.1.
- **Stock:** read with `get_stock_status()`, `is_in_stock()` and `is_on_backorder()`; never written. Tested with stock managed and not, and with backorders "No", "Allow, but notify" and "Allow".
- **Taxes and rounding:** not touched; the plugin shows no price.
- **Page caches:** product pages hold no date, so a cached copy stays right until a making time changes or, for a rule that applies only on backorder, until stock changes (page caches that purge on stock change handle this); LiteSpeed Cache with page caching on is in the nightly conflict run. The owner clears the cache after changing a making time, as for any product change (the readme says so).
- **Time:** the site's time zone setting. A UTC-offset setting works and shows the amber line of F7.
- Themes and builders: a block theme (Twenty Twenty-Five with WooCommerce's templates), a classic theme (Storefront), Elementor (shortcode widget), and Oxygen (shortcode; checked by hand at release, QUALITY.md §7, not in CI).
- Multisite: supported, each site with its own settings and rules. There is no table to create, so new sites and sites that existed before network activation need nothing: `Lifecycle` sets `perfmto_db_version` the first time our screen is opened or a WP-CLI command of ours runs there. Network uninstall walks the sites 100 at a time, and each site's own `perfmto_keep_data` decides for that site.
- Translations: every string translatable, plural forms for `{days}`; RTL-safe markup (no CSS of ours).

## 12. Tests that prove it

**The made-to-order lab.** The plugin makes no outside call, so the lab stands in for time and the store, not for a network. A dev-only mu-plugin sets `perfmto_now` from a test header or a WP-CLI flag, captures every `wp_mail()` call, and logs every host the browser and the site contact (expected: none but the site). A page-cache stand-in stores the first logged-out response for a product page and serves that copy to later logged-out requests. The product fixture `tests/fixtures/made-to-order` sets the store to America/Toronto, the date format "F j, Y", Monday to Friday, no cut-off, closed 2026-12-24 to 2027-01-01 and 2026-07-01 every year, and creates:
- categories Furniture (rule 10–15, always) and Sale (rule 2, always);
- Oak table (simple, own 5–7, always); Walnut shelf (simple, in Furniture); Sofa (simple, in Furniture and Sale); Mug (simple, own 10, on backorder; stock managed, 2 in stock, backorders "Allow, but notify"); Gift card (simple, no rule, no category); Linen cushion (variable, own 3, always; variations Small "Same as the product", Large own 8, Sample "Not made to order"); a grouped product;
- for the large runs, 2,000 products with variations and 20,000 orders from QUALITY.md §4's large fixture, 500 category rules and 100 closed dates.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1 | PHPUnit `RulesTest`, `CategoryRulesTest`; Playwright `fields.spec` | every F1 criterion; each line of the rule table |
| P2 | `fresh-install.spec`; the build's readiness check | working days, cut-off, closed dates, variation rules and order display all work on a fresh install; nothing asks for an account, a key or a card; no licence code is in the build |
| P3, F2, Must never 3 | PHPUnit `CalendarTest` (W1 to W15 and the edge cases), `ClosedDatesTest` | every worked example; W5 and W7 fail if the code uses UTC or a fixed offset |
| P4, §11 | the WooCommerce matrix | every order criterion with HPOS on, off and in compatibility mode; the classic and block cart and checkout |
| P5, F5, F6 | PHPUnit `RecorderTest`, `DisplayTest`; Playwright `checkout.spec`, `orders.spec` | every F5 and F6 criterion |
| P6, F7 | PHPUnit `OverdueTest`, `StatusTest`; Playwright `screen.spec` | the overdue list and column; the status-header table |
| P7, Must never 1 | a string test over the `.pot` file; Playwright `product.spec` | no shipped string contains "guarantee", "will ship", "delivered by" or a countdown; every date shown is beside the cart label |
| Must never 2 | PHPUnit `RecorderTest`; a source scan in `bin/check` | order status, totals and product stock are equal with the plugin active and inactive; `src/` calls none of `set_status`, `update_status`, `wc_update_product_stock`, `set_stock_quantity`, `set_stock_status`, `set_backorders`, `set_price`, `set_regular_price`, `set_sale_price` |
| Must never 4 | Playwright `cache.spec` with the stand-in | every product page in the fixture contains no date; the cached copy of the Oak table's page served a day later on the lab clock is still true |
| Must never 5 | the lab's mail capture | with the setting off, the emails WooCommerce sends for a fixture order are byte-identical with the plugin active and inactive; the plugin itself never calls `wp_mail()` |
| Must never 6 | the request log; the org pain suite (`no-outbound.spec`) | no request to another host in any suite |
| Must never 7 | a database scan after `checkout.spec` | no option, transient, user meta or cookie of ours holds anything about a visitor; our only order data is F5's keys |
| Must never 8 | large fixture, nightly | every budget of §10 with 500 category rules, 100 closed dates and 50-item carts; the caps hold |
| F3 | Playwright `product.spec`, `embed.spec`, `a11y.spec` | every F3 criterion; classic and block themes; the block, the shortcode and automatic placement |
| F4 | Playwright `cart.spec` | every F4 criterion in the classic and block cart and checkout |
| F8 | Playwright `screen.spec`, `permissions.spec`; PHPUnit `CliTest` | the form's checks, "Check a date", 403 answers, exit codes, the diagnostics content |
| §14 | upgrade and uninstall suites (CORE C12, C14); PHPUnit `LifecycleTest` | the leftover scan is empty after uninstall: no options, product meta, order item meta or order meta of ours, in either order store; private notes remain. With "Keep data" ticked: uninstall, reinstall and activate, then at W1's moment `wp performant-mto estimate` gives the same `rule`, `source`, `earliest` and `latest` for every fixture product as before uninstalling (the Walnut shelf's category rule included), the F5 order's column shows the same date, and every option in §14's table is unchanged; deactivate and activate change no setting |

**Tests added in v0.2.** The lab and its fixture are as above, plus the fixture's tag "Handmade", the shipping class "Bulky" and the attribute "Finish" with the term "Lacquer" (F9's boxes), and for the large runs 500 more term rules of those kinds.

| Flow / rule | Test (type, file) | Passes when |
| --- | --- | --- |
| F9 | PHPUnit `TermRulesTest`, `RulesTest` (lines 5a and 5b); Playwright `fields.spec` (tag and attribute forms; the shipping class has none) | every F9 criterion; every v0.1 `RulesTest` case unchanged |
| F9, §14 | PHPUnit `LifecycleTest` | a v0.1 option upgrades with no change; uninstall leaves no `tag:`, `shipping_class:` or `attribute:` entry, with and without "Keep data"; the option list in §14 is unchanged |
| F10 | PHPUnit `OrderLineTest`; Playwright `cart.spec` (classic and block) | every F10 criterion; the cart's date equals F5's `_perfmto_ready_by`; no script with the setting off |
| F11 | PHPUnit `ArchiveLineTest`; Playwright `archive.spec`, `embed.spec` (the block in a Product Collection), `cache.spec` | every F11 criterion; no variable product prints; a cached archive served a day later is still true |
| F12 | PHPUnit `QuickEditTest`; Playwright `quickedit.spec` | every F12 criterion, with JavaScript on and (bulk) off |
| §10 v0.2 | PHPUnit and Playwright budget tests; the large fixture, nightly | every row of "Budgets added in v0.2" |
| Must never 1, 4, 6, 7, 8 | the existing string, cache, request-log, database-scan and cap tests, extended | no string of F10 or F11 says "guaranteed", "will ship", "delivered by" or counts down; no date on any archive page; no outside request from the new scripts; nothing about a visitor stored; the 500-entry cap of F9 holds |
| Must never 2 | the source scan of `bin/check`, unchanged | `src/` still calls none of the listed setters; F12 writes only our four product meta keys |

Edge cases added in v0.2: a tag, a shipping class and an attribute with the same rule (the tag wins); a term id that exists in two kinds (the key's prefix tells them apart); a product with a shipping class and no other rule (line 5a); a rule on a term the product loses later (the next estimate does not use it); the whole-order row with the cut-off passing between two requests (each request uses one moment); a bulk edit across 200 products (each saved through its object; WordPress's own page size bounds the batch); a Quick Edit with JavaScript blocked (fields empty, nothing saved for them).

Edge cases to test, each with its expected result: a rule of 250 (accepted) and 251 (refused); the cut-off at 00:00 (every order starts the next day, W14); an order at exactly the cut-off (after it); a closed range of 366 days counting both ends (accepted) and 367 (refused); two closed entries that overlap (both apply, no error); a closed date in the past (kept, ignored by the count); 29 February every year (F2); a product in a category whose parent has a rule but which has none itself (no rule from the parent); a variation of a product set to "Not made to order" whose own mode is `own` (the variation's rule, line 2 before line 3); a variable product whose only rules apply on backorder (no product-page sentence; the cart is exact); a quantity change in the block cart (the Store API answer has the new entry or none); a cart left open across midnight (the next request shows the new day's dates); an order whose items were refunded (its estimate unchanged); the product page text with HTML in it (escaped, shown as text); the site's time zone changed after orders were placed (recorded dates unchanged; overdue uses the new zone's "today").

## 13. Privacy, security and outside connections

- **External requests: none.** The plugin makes no HTTP request from the server and loads nothing from another host in the browser. The readme's "External services" section says so. Nothing is ever sent to us. No account with us, no card, no email address asked for.
- **Cookies:** none of ours.
- **Email:** the plugin sends none. With the owner's switch on, it adds one line per item to the order emails WooCommerce itself sends (F6).
- **Personal data stored:** none about a person. An order's estimate is two dates, a number of days and where the rule came from, stored on the order and its lines; it names no one and holds no address, IP address or account. When WooCommerce exports or erases a customer's orders, our dates are not personal data and are left as they are; no exporter or eraser of our own is registered. `Lifecycle` adds a privacy-policy suggestion (CORE C13) saying that the plugin stores estimated dates on orders and nothing else about shoppers. The overdue list shows the customer's name as WooCommerce's orders list does, to users who can manage the store.
- **Security beyond STANDARDS §3:** no public routes and no front-end input; the product page, cart and order code read only the store's own settings and the cart's own items. Texts the owner writes are stored as plain text and escaped when shown (`esc_html`; the `{days}` part is ours). Our screen and its action need `manage_woocommerce` and a nonce; product, variation and category fields are saved inside WooCommerce's and WordPress's own forms, after their own capability and nonce checks, with our values sanitised to whole numbers and the allowed slugs.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** adds `perfmto_db_version` and each default setting only where it is missing (the product page text and cart label are stored empty, meaning "the translated default", which the form shows and the front end uses until the owner saves their own), so deactivating and activating again changes no setting; works out `has_category_rules` again from `perfmto_category_rules`. Creates no table, schedules nothing, makes no request and shows no notice.
- **Upgrade:** versioned, idempotent migrations keyed on `perfmto_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** nothing runs in the background, so nothing stops; all data stays. Product pages, the cart and the checkout stop showing estimates; orders keep their notes. A page with the block shows nothing in its place; a page with the shortcode shows the shortcode's text, as WordPress does for any shortcode whose plugin is off (the readme says so).
- **Uninstall.** This is the one list; §9's last column points to it.

| What | Without "Keep data" | With "Keep data" |
| --- | --- | --- |
| Options `perfmto_settings`, `perfmto_closed`, `perfmto_category_rules`, `perfmto_events`, `perfmto_db_version`, `perfmto_keep_data` | deleted | kept |
| Product and variation meta `_perfmto_mode`, `_perfmto_from`, `_perfmto_to`, `_perfmto_when` | deleted by key from the posts meta table, then the object cache flushed for those products | kept |
| Order item meta `_perfmto_from_date`, `_perfmto_to_date`, `_perfmto_days`, `_perfmto_source` | deleted by key from WooCommerce's order item meta table | kept |
| Order meta `_perfmto_ready_by`, `_perfmto_computed_at` | deleted by key from the HPOS order meta table and from the posts meta table (both, so compatibility mode is clean) | kept |
| Transients `perfmto_err_*` | deleted | deleted |
| Private order notes | never touched (WooCommerce's) | never touched |

Every delete by key, product meta included, runs 1,000 rows per query until none remain. Because "Keep data" keeps every setting and rule, a reinstall gives the same estimates as before, with `has_category_rules` worked out again on activation.

- **v0.2:** adds no table, no option and no meta key and changes no uninstall row (§9, "Data, v0.2"). The upgrade bumps `perfmto_db_version` only and adds the two new booleans where missing, both off; deactivating and activating again changes no setting. Uninstalling removes the new term entries with the option they live in.

- **Multisite:** as §11.

## 15. Open questions

1. **The Store API's item data.** The Store API applies `woocommerce_get_item_data` and drops entries whose value is not a scalar, and its docblock asks for a `raw_key` (§16); the exact keys it reads for the label (`key` or `name`) and whether the Cart and Checkout blocks show every entry were not read from the source. *Answered: `cart.spec` shows the Cart and Checkout blocks print the entry's `key` as the label and its `value` as the text, so we keep `key`, with `raw_key` `perfmto_estimate`.*
2. **The order hooks.** `woocommerce_checkout_order_processed` fires after the classic checkout creates the order and before payment; `woocommerce_store_api_checkout_order_processed` fires after the Store API has populated and validated the order, before payment, and the code after it checks that the order was saved (§16). *Answered: `checkout.spec` places a block checkout of a product with one in stock and an estimate only on backorder, and the order has no estimate, so WooCommerce has not yet reduced stock when the Store API hook fires and the backorder check needs no adjustment there. The classic hook is not covered by a browser test; it fires before payment too, and `RecorderTest` calls the recorder directly. Our one `save()` in the Store API hook is made once per run and the block checkout completes.*
3. **The order details in block themes.** WooCommerce's email item template fires `woocommerce_order_item_meta_end` (§16). That its order details template does on the classic order-received page and My Account, and that the Order Confirmation blocks of a block theme do, was not read. *Answered: `orders.spec` shows the line on My Account → View order through `woocommerce_order_item_meta_end`, and `DisplayTest` shows it in WooCommerce's HTML and plain-text email item templates. `orders.spec` also opens the order-received page: on the block theme (Order Confirmation blocks) and on the classic test theme the line shows exactly once while the setting is on, and nothing shows while it is off. The blocks do fire `woocommerce_order_item_meta_end`, so the fallback through `woocommerce_order_item_get_formatted_meta_data` is not needed and not built.*
4. **The orders list column.** The HPOS screen's hooks `manage_woocommerce_page_wc-orders_columns` and `manage_woocommerce_page_wc-orders_custom_column` come from a tutorial, not WooCommerce's docs (§16); the posts screen's are `manage_edit-shop_order_columns` and `manage_shop_order_posts_custom_column`. Whether the list primes order meta (so the column adds no query) and whether `wc_get_orders()` honours `meta_query` on both stores was not tested. *Answered: WooCommerce's `src/Internal/Admin/Orders/ListTable.php` adds its columns on `manage_{$screen->id}_columns` and fires `manage_{$screen->id}_custom_column` with `( $column, $order )`, the screen id being `woocommerce_page_wc-orders`, so the HPOS hooks are `manage_woocommerce_page_wc-orders_columns` and `manage_woocommerce_page_wc-orders_custom_column`; the posts screen's are as above, with `( $column, $post_id )`. `Order\Display::register_list()` hooks all four in the admin. The HPOS list loads its page with one `wc_get_orders()`, which reads the orders' meta together, and the posts list's `WP_Query` primes post meta, so the column reads `_perfmto_ready_by` with no query of its own: `OrdersColumnTest` renders 20 orders both ways and allows at most 2 more queries than without the column. For F7's overdue list: HPOS honours `meta_query` in `wc_get_orders()` and orders by its named clause; the posts store (WooCommerce 9.2 and later) does not accept `meta_query` there and flags it, so `Overdue` passes the same clause and ordering to the posts store's `WP_Query` through WooCommerce's `woocommerce_order_data_store_cpt_get_orders_query` filter, for that one call only. Both stores then order by `_perfmto_ready_by`, so the PHP-sort fallback is not needed; `OverdueTest` covers both.*
5. **Block themes.** *Answered:* the Single Product template (`templates/templates/single-product.html`) holds one block, `woocommerce/legacy-template` with `{"template":"single-product"}`, WooCommerce's classic single-product block; the blockified template (`blockified/single-product.html`) instead holds `woocommerce/product-image-gallery`, `core/post-title`, `woocommerce/product-price`, `woocommerce/add-to-cart-form`, `woocommerce/product-meta` and the like. The classic block renders `content-single-product.php`, which fires `woocommerce_single_product_summary`, so automatic placement works there; in the blockified template WooCommerce's block-template compatibility layer fires it too, and automatic placement prints nothing there (#113); the owner adds the Made to Order block. F7's amber line uses these names.
6. **The admin order screen.** That `woocommerce_after_order_itemmeta` fires once per line on the order screen with HPOS on and off, and that our underscore keys would otherwise be listed raw. WooCommerce 11.0 stops saving item meta hidden through `woocommerce_hidden_order_itemmeta` from the "Add meta" button (§16), which is what we want for our keys. *Answered: `orders.spec` shows one line under the item on the order screen, and none of our raw keys listed, on the store the tests site uses; `DisplayTest` covers the action and the hidden keys, and the filter does not depend on the order store.*
7. **WooCommerce's version numbers** for the readme header. *Answered: requires at least 11.2, tested up to 11.3 (§11).*
8. **The classic checkout's refresh.** That `is_checkout()` is true during WooCommerce's checkout refresh request, so the review table keeps the entry. *Answered: not relied on. The context check (`Cart\ItemData::in_context()`) accepts the refresh request by its action name (`wc-ajax=update_order_review`) as well as `is_checkout()`, so the review table keeps the entry either way.*
9. **Brand, collection and visibility rules.** *Answered 2026-12-30 (issue #163; Mike and the lead). `get_taxonomy( 'product_brand' )` on the dev stack (WooCommerce 11.4.2) returns a taxonomy with `show_ui` true, so the generic `{taxonomy}_add_form_fields`, `_edit_form_fields`, `created_` and `edited_` hooks give brand the same three fields as a tag: brand is built in v0.3 as F9's fourth kind (§7 "Scope of v0.3"). Visibility is WooCommerce's catalog visibility setting, not a grouping that carries a making time, and WooCommerce has no collection taxonomy and no source defines the word: both are not doing (§4).*
10. **The taxonomy names (F9).** `product_tag` and `product_shipping_class` and the `pa_` prefix of global attributes are expected from WooCommerce's source but were not read for this spec; so was whether the shipping-class screen fires the generic `{taxonomy}_add_form_fields` and `{taxonomy}_edit_form_fields` hooks and the attribute-terms screen does too. *Answered, from WooCommerce 11.4.1 (`get_taxonomy()` on the dev stack): `product_tag` has `show_ui` true and the generic hooks fire on its screens; `product_shipping_class` has `show_ui` false, so it has no term screen and those hooks never fire (WooCommerce manages classes under Settings → Shipping → Classes). The `pa_` taxonomies of `wc_get_attribute_taxonomy_names()` have the standard terms screens. So `TermRules` builds the tag and attribute forms only; the `shipping_class:` kind stays in storage and in the 500 cap, with no form. Whether to build a shipping-class form on WooCommerce's own screen: decided 2026-12-26 (issue #141, Lead Decision 2026-12-26 05:25 Toronto), no form in v0.2; it returns as a later item if support requests ask for it.*
11. **The whole-order row (F10).** Which WooCommerce action puts a row in the classic cart's and checkout's totals tables, which registration gives the Store API extension data (and its schema), and how a script shows a line in the block totals without a build dependency we do not already have, were not read. If the blocks need more than a small script, F10 ships for the classic cart and checkout first and the blocks follow, and this question is answered in the PR that builds it. *Answered for the classic cart and checkout and the Store API, from WooCommerce 11.4.1: `templates/cart/cart-totals.php` fires `woocommerce_cart_totals_before_order_total` and `templates/checkout/review-order.php` fires `woocommerce_review_order_before_order_total`, each inside the totals table just before the Total row, so `Cart\OrderLine` prints `<tr class="perfmto-order-line"><th>label</th><td data-title="label">value</td></tr>` on both (the checkout's `update_order_review` refresh renders the same template), under `Cart\ItemData::in_context()`. The Store API data is registered with `woocommerce_store_api_register_endpoint_data()` (`src/StoreApi/functions.php`; endpoint `CartSchema::IDENTIFIER`, which is `cart`; namespace `performant-mto`; `schema_type` `ARRAY_A`) once `woocommerce_blocks_loaded` has fired; the data callback returns `{ label, value }` or an empty array, and the schema is two read-only strings. The date comes from the estimates `ItemData` worked out for the items' entries (`ItemData::estimates_for_cart()`, remembered by cart item key and quantity), so the row adds no query (`OrderLineTest`). Answered for the blocks, from WooCommerce 11.4.1: `Cart\OrderLine` implements `Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface` and registers itself on `woocommerce_blocks_cart_block_registration` and `woocommerce_blocks_checkout_block_registration` (fired by `IntegrationRegistry::initialize()` with each block type's `{block}_block` identifier), only while `show_order_line` is on. Its `initialize()` registers the script `perfmto-cart-order-line` (`assets/cart-order-line/index.js`, written by hand with `createElement`, no build step, as `blocks/made-to-order/`; dependencies in a hand-written `index.asset.php`: `wc-blocks-checkout`, `wc-blocks-components`, `wp-element`, `wp-plugins`), and the blocks add every integration's handles to their own front-end script's dependencies (`AbstractBlock::register_frontend_script_asset()`), so it loads on Cart and Checkout block pages only. No editor script and no script data. The script calls `wp.plugins.registerPlugin( 'performant-mto-order-line', { scope: 'woocommerce-checkout' } )` (both blocks render `<PluginArea scope="woocommerce-checkout">`) and fills `wc.blocksCheckout.ExperimentalOrderMeta`, whose slot in each block's order summary passes `{ extensions, cart, context }`; it reads `extensions['performant-mto']` and renders `TotalsWrapper` > `TotalsItem` (`wc.blocksComponents`) with the label and, wrapped in a `<span>`, the value (`TotalsItem` shows a non-element value only when it is a number, as a price), both as React text, inside `.perfmto-order-line`; nothing when either string is missing or empty. The row sits in the order-meta area under the totals of both blocks (provisional, planner 2026-12-25).*
12. **The archive loop (F11).** The loop action for "after title and price", how to tell the main loop from the related and upsell loops, and which context key tells the block the loop's product, were not read. *Answered, from WooCommerce's `includes/wc-template-hooks.php`: the sentence prints on `woocommerce_after_shop_loop_item_title` at priority 15 (the rating is at 5, the price at 10; the button is on `woocommerce_after_shop_loop_item`). The main loop is the one where `wc_get_loop_prop( 'name' )` is empty and `is_shop() || is_product_taxonomy()` is true and `is_search()` is not; related, up-sell and cross-sell loops set that name. The block reads the loop's product from its `postId` context (with `postType` `product`); it is in a loop when the page is not that product's own single page. The page's products' terms are primed on `woocommerce_before_shop_loop`.*
13. **Quick and bulk edit (F12).** Settled when F12 was built, from WooCommerce's `class-wc-admin-post-types.php`: the panels print our fields on `woocommerce_product_quick_edit_end` and `woocommerce_product_bulk_edit_end`; the save actions are `woocommerce_product_quick_edit_save` and `woocommerce_product_bulk_edit_save` (each passes the `WC_Product`, after WooCommerce's nonce and `edit_post` check). A row's values reach `assets/quick-edit/index.js` through a hidden `div#perfmto_inline_<id>` with `data-mode`, `data-from`, `data-to`, `data-when`, printed in the name column on `manage_product_posts_custom_column`; the script wraps `inlineEditPost.edit`. F1's checks and keys do not change.

## 16. Sources

- WPC Estimated Delivery Date for WooCommerce: https://id.wordpress.org/plugins/wpc-estimated-delivery-date/ (version 4.0.7, installs, ratings by star, free and premium features; read 2026-12-19). Its reviews: https://wordpress.org/support/plugin/wpc-estimated-delivery-date/reviews/ (read 2026-12-19). Its forum thread: https://wordpress.org/support/topic/error-in-delivery-date/ (2025; read 2026-12-19).
- Estimated delivery date per product for WooCommerce: https://hr.wordpress.org/plugins/estimate-delivery-date-for-woocommerce/ (version 4.11.63, installs, ratings by star, free and Pro features, the $34 price; page copy of 2026-10-29). Its forum list, with the thread titles cited in §3: https://wordpress.org/support/plugin/estimate-delivery-date-for-woocommerce/ (read 2026-12-19).
- Estimated Delivery for WooCommerce: https://wordpress.org/plugins/estimated-delivery-for-woocommerce/ (version 2.0.1, installs, ratings, features; page copy of 2026-12-05). Its thread: https://wordpress.org/support/topic/only-display-todays-date/ (2024; read 2026-12-19).
- QuickShipD: https://wordpress.org/plugins/quickshipd/ (version 1.0.11, installs, ratings, features; page copy of 2026-12-18).
- Product Lead Time: https://woocommerce.com/products/product-lead-time/ (price, rating, version, requirements, features; read 2026-12-19).
- Delivery Lead Time: https://woocommerce.com/products/delivery-lead-time/ (price, version, requirements, features; read 2026-12-19) and https://woocommerce.com/document/delivery-lead-time/ (rules, working days, cut-off, holidays counted as weekdays by default; read 2026-12-19).
- WooCommerce Lead Time: https://barn2.com/wordpress-plugins/woocommerce-lead-time/%20 (prices, features; read 2026-12-19).
- Stock Manager for WooCommerce: https://wordpress.org/plugins/woocommerce-stock-manager/ (read 2026-12-19). ATUM: https://wordpress.org/plugins/atum-stock-manager-for-woocommerce/ (read 2026-12-19). Pre-Orders for WooCommerce: https://wordpress.org/plugins/pre-orders-for-woocommerce/ (page copy of 2026-12-11). Installs and dates of 2026-12-06 in factory `research/performant-made-to-order.md`.
- WooCommerce forum threads: https://wordpress.org/support/topic/backorders-and-lead-times/ (2021) and the "estimated delivery" tag, https://wordpress.org/support/topic-tag/estimated-delivery/, with https://wordpress.org/support/topic/update-customer-with-changes-in-estimated-delivery-details/ (2015) (read 2026-12-19).
- Etsy, processing times and "ship by" dates (processing starts the day after purchase; only the days on the shop's schedule count; the shop's time zone; the longest processing time in an order sets its date): https://help.etsy.com/hc/en-us/articles/115015588087-How-to-Set-Processing-Times-and-Ship-By-Dates (page copy of 2026-12-03).
- WooCommerce, order statuses (Processing: paid, stock reduced, awaiting fulfilment; Completed: fulfilled): https://woocommerce.com/document/managing-orders/order-statuses/ (page copy of 2026-12-18).
- WooCommerce, adding a custom field to simple and variable products (`woocommerce_product_options_inventory_product_data`, `woocommerce_process_product_meta`, `woocommerce_variation_options_inventory`, `woocommerce_save_product_variation`, display on `woocommerce_single_product_summary` at 21): https://developer.woocommerce.com/docs/best-practices/data-management/adding-a-custom-field-to-variable-products (read 2026-12-19).
- WooCommerce, `WC_Product::is_on_backorder()`: https://wp-kama.com/plugin/woocommerce/function/WC_Product::is_on_backorder (a copy of WooCommerce's source, read 2026-12-19).
- WooCommerce, `CartItemSchema::get_item_data()` (applies `woocommerce_get_item_data`; scalar values only; `raw_key`; tags stripped): https://wp-kama.com/plugin/woocommerce/function/CartItemSchema::get_item_data (read 2026-12-19).
- WooCommerce, the Store API's `OrderController` (line items rebuilt through `create_order_line_items()` when the cart changes): https://woocommerce.github.io/code-reference/files/woocommerce-src-storeapi-utilities-ordercontroller.html (read 2026-12-19).
- WooCommerce, `WC_Checkout::process_checkout()` (`woocommerce_checkout_order_processed` after the order is created, before payment): https://wp-kama.com/plugin/woocommerce/function/WC_Checkout::process_checkout (read 2026-12-19). `woocommerce_store_api_checkout_order_processed` (since 7.2.0; before payment): https://wp-kama.com/plugin/woocommerce/hook/woocommerce_store_api_checkout_order_processed (page copy of 2026-12-10).
- WooCommerce, the email item template (`woocommerce_order_item_meta_start` and `_end` with `$plain_text`): https://woocommerce.github.io/code-reference/files/woocommerce-templates-emails-email-order-items.html (read 2026-12-19).
- WooCommerce, reserved order item meta in the admin (11.0): https://developer.woocommerce.com/2026/08/18/reserved-order-item-meta-admin/ (read 2026-12-19).
- WooCommerce, HPOS recipe book (`FeaturesUtil::declare_compatibility` on `before_woocommerce_init`; order meta through the order object): https://developer.woocommerce.com/docs/features/high-performance-order-storage/recipe-book/ (read 2026-12-19). `meta_query` in order queries: https://developer.woocommerce.com/docs/features/high-performance-order-storage/wc-order-query-improvements/ (page copy of 2026-12-18). The HPOS orders-list column hooks, from a tutorial: https://tychesoftwares.com/how-to-add-a-custom-filter-field-and-custom-column-in-woocommerce-admin-orders-page (read 2026-12-19).
- WooCommerce, configuring caching plugins (exclude cart, checkout and My Account): https://developer.woocommerce.com/docs/best-practices/performance/configuring-caching-plugins (page copy of 2026-12-19).
- WordPress, `wp_timezone_string()` (a city name, or a UTC offset such as `-06:30`): https://developer.wordpress.org/reference/functions/wp_timezone_string/ (page copy of 2026-09-26). The `{$taxonomy}_edit_form_fields` and `edited_{$taxonomy}` hooks: https://developer.wordpress.org/reference/hooks/taxonomy_edit_form_fields/ and https://developer.wordpress.org/reference/hooks/edited_taxonomy/ (listed in search results on 2026-12-19; not opened).
