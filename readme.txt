=== Tryvertising Daily Digest ===
Contributors: zentraglow
Tags: woocommerce, digest, orders, sales summary, daily email
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

One email each morning with yesterday's orders, even on zero-order days.

== Description ==

A small store owner does not want to log in every morning to check yesterday's sales. Tryvertising Daily Digest sends one email each morning with yesterday's orders: count, total, and the order list with status. Low-stock lists, pending counts, and a sales summary with refunds are Pro features, not free features — they are listed as Pro below and are not included in the free version.

Free features: yesterday's orders digest (count, total, order list with status), sent daily at a set time, even on zero-order days with an explicit "no orders" line instead of silence.

Pro features (paid, not in the free version): sales summary (gross, refunds, net), low-stock list per product/variation, current pending/on-hold counts, top products, weekly digest, multiple/per-role recipients, and a CSV attachment. Cancelled and failed orders are excluded from all counts and totals; a refunded order is counted at full value in the free total, and the Pro summary corrects it with its refunds line.

This plugin is built to be small, admin-only, and clear about its limits, including email delivery, which depends on the mail setup on your site.

== Installation ==

1. Upload the plugin and activate it.
2. Go to WooCommerce > Daily Digest and set the send time and recipient.
3. Use "Send yesterday's digest now" to check the content before the first scheduled send.

== Frequently Asked Questions ==

= What happens on a day with no orders? =
The digest is still sent, with an explicit "No orders yesterday." line. Silence on zero-order days is a bug this plugin fixes, not a feature.

= What time is the digest sent? =
At the time you set, in the site timezone. "Yesterday" means the previous calendar day in that timezone.

= Will the email definitely arrive? =
Delivery depends on the mail setup on your site. On a local test site with no mail transport, sending fails and the digest is logged as not sent. Test delivery on a real host before relying on it.

== Changelog ==

= 1.0.1 =
* Renamed to Tryvertising Daily Digest for WordPress.org review compliance: distinctive brand name, 4+ character code prefixes, Requires Plugins header, cancelled/failed orders excluded from counts.

= 1.0.0 =
* First version: yesterday's orders digest, daily schedule, zero-order line, recent-digests log.
