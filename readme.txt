=== Stale Order Cleaner for WooCommerce ===
Contributors: amazingplugins
Tags: woocommerce, orders, cleanup, pending, failed, cancelled, delete orders
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.1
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
* **Bulk delete** - Permanently remove matching orders with one click.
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

No - deleted orders are permanently removed. Always use the Scan button first. It shows how many orders match your filters and lists them, 25 per page, so you can check what will go. Take a database backup before deleting.

= Does this work with HPOS (High-Performance Order Storage)? =

Yes. It detects HPOS automatically and works with both legacy tables and custom order tables.

= Will this delete my customer data? =

When an order is deleted, the order record is removed but the customer account remains intact.

= Is there a premium version? =

No. This plugin is and will remain 100% free.

== Screenshots ==

1. The Stale Order Cleaner admin page showing summary cards and scan controls.

== Changelog ==

= Unreleased =
* New: after a scan, a paged list of the matching orders (order number, date, status, customer name, total) with a link to each order.
* Improved: scanning and counting no longer load every matching order into memory, so they work on stores with tens of thousands of stale orders. The delete step is unchanged.
* Changed: the delete button now says how many orders it will delete, and the confirmation prompt repeats the number.

= 1.0.1 =
* Fix: the plugin now initialises. In 1.0.0 the admin page and scan and delete actions never loaded.
* Fix: Draft orders are now counted, scanned and deleted (WooCommerce stores them as checkout-draft).
* Declare compatibility with High-Performance Order Storage.

= 1.0.0 =
* Initial release.
