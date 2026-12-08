=== Stale Order Cleaner for WooCommerce ===
Contributors: amazingplugins
Tags: woocommerce, orders, cleanup, delete orders, stale orders
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find and delete stale WooCommerce orders - pending, failed, cancelled, draft, and trashed - in one click. Declutter your orders table.

== Description ==

If you've been running a WooCommerce store for a while, your orders table is probably full of junk - pending payments that never arrived, failed orders, cancelled carts, and trashed records. This plugin helps you clean it up safely.

**No more scrolling through hundreds of dead orders to find the real ones.**

= Features =

* **Summary dashboard** - See how many stale orders you have, broken down by status, right on the plugin page.
* **Smart filters** - Filter by order status (Pending, Failed, Cancelled, Draft, Trashed) and minimum age (7, 14, 30, 60, 90, 180, or 365 days).
* **Dry-run scan** - See how many orders match your filters before deleting anything, with a paged list of the matching orders (number, date, status, customer, total) and a link to each one.
* **CSV export** - Download the matching orders as a CSV file before you delete them: order number, date, status, total, currency, payment method and customer name. No email address, phone number or street address.
* **Trash first** - Move the matching orders to the WooCommerce trash so you can restore them, or delete them permanently. Moving to the trash is the default. It needs the WordPress trash to be on (EMPTY_TRASH_DAYS above 0); if the trash is off, the plugin says so and offers permanent delete only.
* **Bulk delete in batches** - Trash or delete matching orders 100 at a time, with a progress line and a Stop button, so large stores do not hit PHP's memory or time limit.
* **Stale statuses only** - Only touches orders in stale statuses. Never touches completed, processing, or on-hold orders.
* **HPOS compatible** - Works with both legacy WooCommerce order tables and High-Performance Order Storage.
* **Free, no ads, no upsells** - Just a clean, useful tool.

= Who needs this? =

* **Store owners** whose orders list is cluttered with old pending and failed payments.
* **Agencies** managing multiple WooCommerce stores that accumulate junk orders.
* **Developers** who want a clean orders table without writing SQL.

= It's free. Really. =

No "Pro" version nagging you. No crippled free tier. Just a solid plugin that does one thing well.

== Installation ==

1. Upload the `stale-order-cleaner-for-woocommerce` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen.
3. Go to WooCommerce → Order Cleaner to scan and clean your orders table.

== Frequently Asked Questions ==

= Which order statuses does this clean? =

Pending Payment, Failed, Cancelled, Draft, and Trashed. It will never touch Completed, Processing, or On Hold orders.

= Can I undo a deletion? =

It depends on the option you pick. "Move to the trash" (the default) puts Pending, Failed, Cancelled and Draft orders in the WooCommerce trash. Restore them from WooCommerce > Orders > Trash, using the Restore bulk action, before WooCommerce empties the trash (30 days by default). "Delete permanently" cannot be undone. Orders that are already in the trash can only be deleted permanently. Use the Scan button first: it shows how many orders match your filters and lists them, 25 per page. Take a database backup before deleting permanently.

= What if the trash is turned off on my site? =

If EMPTY_TRASH_DAYS is set to 0 in wp-config.php, WordPress and WooCommerce have no working trash. The plugin then disables the "Move to the trash" option, says why, and refuses a trash request without changing anything. You can delete permanently, or turn the trash on in wp-config.php.

= Does this work with HPOS (High-Performance Order Storage)? =

Yes. It detects HPOS automatically and works with both legacy tables and custom order tables.

= Will this delete my customer data? =

When an order is deleted, the order record is removed but the customer account remains intact.

= What does the CSV export contain? =

One row per matching order: order number, date created, status, total, currency, payment method and customer name. It leaves out email addresses, phone numbers and street addresses. It uses the statuses and age from your last scan. Text that a spreadsheet could read as a formula (starting with =, +, - or @) is saved as plain text.

= Can I stop a delete halfway? =

Yes. Press "Stop after this batch". The batch in progress finishes, and the page tells you how many orders were handled and how many are still waiting. Run a new scan to see the rest. If a request fails, the run stops the same way and nothing is retried.

= Does it work on a store with a lot of stale orders? =

On a test store, trashing 21,000 orders and deleting 20,000 worked within a 256 MB PHP limit. Each request handles 100 orders, so a large cleanup takes many requests and several minutes. Keep the page open while it runs. It has not been tested on a real production store.

= Is there a premium version? =

No. This plugin is and will remain 100% free.

== Screenshots ==

1. The Stale Order Cleaner admin page showing summary cards and scan controls.

== Changelog ==

= 1.3.0 =
* Changed: groundwork for a WordPress.org listing. The text domain is now the plugin slug (`stale-order-cleaner-for-woocommerce`), and every class, constant, AJAX action, form field, script handle, CSS class and element id uses the longer `soclean` prefix instead of `soc`. Nothing about how the plugin works changes, and it stores no settings, so there is nothing to migrate. A browser tab left open on the Order Cleaner screen while you update needs a reload.
* Changed: the readme lists five tags, the Plugin URI points to the live plugin page, the unused `Domain Path` header and the translation-loading call are gone, and the CSV download writes its byte order mark with `echo` instead of `fwrite`/`fclose`.

= 1.2.0 =
* New: moving to the trash and deleting now run in batches of 100 orders. The page shows progress ("300 orders moved to the trash so far, 950 left") and has a Stop button. Stopping, or a failed request, tells you how many orders were handled and how many are still waiting.
* Changed: the age cutoff is fixed when a run starts, so an order that becomes old enough halfway, or a new order a customer places meanwhile, is never picked up by the same run. With no age filter, orders created after the run started are left alone.
* Changed: a batch that makes no progress ends the run with a message instead of repeating.
* Improved: on a test store, trashing 21,000 orders and deleting 20,000 stayed near 125 MB peak memory under a 256 MB PHP limit. The old delete ran out of memory on the same data.

= 1.1.1 =
* Fix: a request with a malformed status list (a single value or a nested list instead of a list of statuses) is now answered with "Select at least one order status" instead of a PHP error.
* Fix: with the trash turned off (EMPTY_TRASH_DAYS is 0) the disabled "Move to the trash" option no longer says "can be restored for 0 day".

= 1.1.0 =
* New: move to the trash. Matching orders can be moved to the WooCommerce trash (the default) and restored from WooCommerce > Orders > Trash, or deleted permanently. Orders already in the trash are reported and left as they are. If the trash is off (EMPTY_TRASH_DAYS is 0) the option is disabled and a trash request is refused without changing anything.
* New: after a scan, a paged list of the matching orders (order number, date, status, customer name, total) with a link to each order.
* New: Export CSV button. Downloads the matching orders (order number, date, status, total, currency, payment method, customer name) in batches, so large stores work. No email, phone or address.
* Improved: scanning and counting no longer load every matching order into memory, so they work on stores with tens of thousands of stale orders. The delete step is unchanged.
* Changed: the delete button now says how many orders it will delete, and the confirmation prompt repeats the number.
* Changed: after a delete the page updates the summary cards in place instead of reloading.

= 1.0.1 =
* Fix: the plugin now initialises. In 1.0.0 the admin page and scan and delete actions never loaded.
* Fix: Draft orders are now counted, scanned and deleted (WooCommerce stores them as checkout-draft).
* Declare compatibility with High-Performance Order Storage.

= 1.0.0 =
* Initial release.
