=== Performant Made to Order for WooCommerce ===
Contributors: performantweb
Tags: lead time, made to order, processing time, backorder, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show how long made-to-order products take: working days on the product page, an estimated ready-to-ship date in the cart and on the order.

== Description ==

Performant Made to Order for WooCommerce is in development and not yet released.

Set a making time on a product under Product data → Inventory, or on each variation: choose "Set a making time", enter the working days (one number or a range), and update the product. "Not made to order" turns the rules off for that product. A making time can also be set on a product category (Products → Categories).

Under WooCommerce → Made to Order you set the working days, the cut-off time, closed dates, a store default making time, and the texts shoppers see.

In the cart and at checkout, each item with a making time shows its estimated ready-to-ship date beside it, in the classic cart and checkout and in the Cart and Checkout blocks.

The estimate shown at checkout is stored on the order, on each line and for the whole order, with one private order note. Nothing is emailed to the customer.

= External services =

This plugin connects to no external service. It makes no request from your site's server to another site, loads nothing from another site in the browser, and sends nothing to us.

== Frequently Asked Questions ==

= How do I ask for help? =

Under WooCommerce → Made to Order, copy the text under Copy diagnostics and paste it into your support request. It holds no customer data.

= Where are the settings? =

Under WooCommerce → Made to Order.

= How do I see how a date is worked out? =

Under WooCommerce → Made to Order, use "Check a date": enter a date, a time and a making time, and it lists every day from day zero to the latest date, marking closed days and days not worked. It changes nothing.

= Is there a WP-CLI command? =

Yes. `wp performant-mto estimate <product-id> [--qty=<n>] [--at=<datetime>] [--format=table|json]` works out the estimate for a product and records nothing. `wp performant-mto rules [--format=table|json|csv]` lists every product, variation and category with its own making time. `wp performant-mto overdue [--format=table|json|csv]` lists every overdue order. The commands change nothing.

= Why do product pages show working days and not a date? =

Product pages are often kept by a page cache, and a date on a cached page would go out of date. Working days stay true. If you use a page cache, clear it after you change a making time.

= How do I show the making time on a block theme? =
Edit the Single Product template and add the Made to Order block where you want the line. On a classic theme the line appears by itself, or you can put the shortcode `[performant_made_to_order]` in a product's description. Add `id="123"` to show another product's line. The line shows once per product on a page. If you deactivate the plugin, WordPress shows the shortcode as plain text and the block shows nothing.

= Can customers see the estimate on their order and in emails? =

Not unless you switch it on. Under WooCommerce → Made to Order, tick "Show the estimate on the customer's order and in WooCommerce's order emails". The line then appears under each item on the order page and in WooCommerce's own order emails. The plugin never sends an email itself. On the order screen in the admin, you always see the estimate recorded at checkout.

= What happens to my data when I delete the plugin? =

Deleting the plugin removes its settings, closed dates, category and product making times, and the estimates recorded on orders and order lines. Your private order notes stay, as they are WooCommerce's. To keep everything, tick "Keep data when the plugin is deleted" under WooCommerce → Made to Order first: installing the plugin again then gives the same estimates as before. On a network, each site's own choice applies.

== Changelog ==

= 0.3.0 =
* In development.
* Product brands (Products → Brands) can have a making time, like tags and attribute terms. The status line, `wp performant-mto rules` and Copy diagnostics count them.

= 0.2.0 =
* In development.
* The status line, `wp performant-mto rules` and Copy diagnostics count tag, shipping class and attribute making times as well as products, variations and categories.
* Settings → "Show on shop and category pages" and "Show one date for the whole order in the cart and checkout", both off by default. Upgrading from 0.1 keeps every setting as it was.
* With "Show one date for the whole order in the cart and checkout" on and two or more made-to-order items in the cart, the classic cart and checkout show "Estimated ready to ship (all made-to-order items)" with the latest of the items' dates, just before the Total. The Store API cart response carries the same label and value for the Cart and Checkout blocks.
* The Cart and Checkout blocks show the same row under their totals, through a small script (under 3 KB) loaded only on those pages and only while the setting is on.
* With "Show on shop and category pages" on, classic themes show the making time (working days, never a date) under each simple product's price on the shop and category pages; not in related products or search results, and not for variable, grouped or external products. The Made to order block inside a product loop follows the same rules.

= 0.1.0 =
* In development.
* A variation's "Made to order" fields show whether or not the variation manages stock (they were hidden unless "Manage stock?" was ticked).
* Settings → Privacy suggests a paragraph for your privacy policy: the plugin stores estimated dates on orders and nothing else about shoppers. The readme says the plugin uses no external service.
* Product tags and global attribute terms can have a making time (add and edit forms). Shipping classes have no term screen in WooCommerce, so they have no form.
* The orders list shows a "Ready to ship (est.)" column after Status, with "Overdue" in bold for an order still Processing past its date.
* WooCommerce → Made to Order lists overdue orders (still Processing past their ready-to-ship date), the 20 earliest first, with how many more there are.
* WooCommerce → Made to Order and Tools → Site Health → Info show the plugin's settings and recent events as text to copy into a support request. It holds no customer data.
* Deleting the plugin removes its data on each site, in batches, unless that site ticked "Keep data when the plugin is deleted".
