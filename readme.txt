=== GrowthLab Checkout Monitor for WooCommerce ===
Contributors: meetgrowthlab
Tags: checkout, failed orders, payment errors, conversion, woocommerce
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See every WooCommerce checkout that failed, why it failed, and how much revenue it cost you.

== Description ==

A shopper clicks **Place order** and sees "Your card was declined", "Please enter a valid address", or nothing at all because a script crashed. They leave. No order is created, so WooCommerce never tells you it happened.

**GrowthLab Checkout Monitor** records every failed checkout attempt and shows you the errors behind them, the revenue they cost, and how much of it came back.

= What it captures =

* **Checkout errors** on the classic (shortcode) checkout: missing or invalid fields, coupon and stock errors, session expiry, and gateway messages.
* **Block checkout errors** from the Store API, including payment failures.
* **Failed orders** reported later by a gateway redirect or webhook.
* **What the shopper actually saw**: error notices and block checkout field errors that never reach the server.
* **JavaScript errors** on the cart and checkout pages.

= What you see =

* **Dashboard**: failed attempts, lost revenue, recovered revenue, failure rate and a daily chart, for the last 24 hours, 7 days or 30 days.
* **Issues**: identical errors grouped into one row with a count, lost revenue, and first and last seen dates. Mark them resolved or ignored; a resolved issue reopens if it comes back.
* **Event log**: every attempt with filters by date, source, payment method, checkout type and outcome, plus a timeline of each shopper's attempts.
* **Recovered vs lost**: when the same shopper places an order within an hour of a failure, the attempt is marked recovered and linked to the order.
* **CSV export** of any filtered view.

= Alerts =

* An email when failures spike (default: 5 failed attempts in 15 minutes), so a broken gateway or plugin update is caught in minutes, not days.
* An email when a new kind of checkout error appears.
* Each alert type sends at most once an hour.

= Built for the current WooCommerce =

* Works with the classic checkout and the Cart and Checkout blocks.
* Compatible with High-Performance Order Storage (HPOS).
* Your own test orders stay out of the data: administrators and shop managers are ignored by default.

= Private by design =

* Everything stays in your own database. No external requests, no telemetry, no account to create.
* Card numbers, email addresses and phone numbers are masked before anything is saved.
* IP addresses are never stored. Guests are identified only by a one-way hash of their shopping session.
* Old data is deleted automatically after the retention period you choose (default 30 days).
* Integrates with the WordPress personal data export and erase tools.

= Lightweight =

* Nothing runs on a successful checkout. The plugin only writes when something fails.
* The browser script loads on the cart and checkout pages only, is about 2 KB compressed, uses no jQuery, and does nothing until an error or error message appears.
* No build step, no bundled libraries.

== Installation ==

1. Install and activate WooCommerce.
2. Install **GrowthLab Checkout Monitor for WooCommerce** from Plugins → Add New, or upload the plugin folder to `/wp-content/plugins/`.
3. Activate the plugin.
4. Go to **WooCommerce → Checkout Monitor**. Monitoring starts straight away.
5. Optional: under **Settings**, set the alert email and threshold, and click **Send test failure** to see how an event appears.

== Frequently Asked Questions ==

= I placed a test order that failed but nothing shows up. Why? =

Administrators and shop managers are ignored by default so your own tests do not skew the numbers. Log out and test as a guest, change **Ignore these roles** in Settings, or click **Send test failure**.

= Does it work with the block checkout? =

Yes. Store API errors are captured on the server, and field errors that the block checkout shows before anything is sent to the server are captured in the browser.

= Which payment gateways does it support? =

All of them. Failures are captured from WooCommerce itself (error notices, Store API responses and the Failed order status), not from a gateway-specific integration.

= How is lost revenue calculated? =

It is the cart total at the moment of failure, counted once per attempt, for attempts that were not followed by an order from the same shopper within one hour. JavaScript errors and ignored issues are not counted.

= What counts as one attempt? =

One click of Place order. If that click produces three field errors, you see three events but one failed attempt.

= Does it slow down my checkout? =

No. Server-side capture only runs when an error happens, and the browser script is about 2 KB compressed, does no work until an error appears, and sends its reports in the background.

= Is any data sent outside my site? =

No. Nothing leaves your server.

= What personal data does it store? =

The error message (with card numbers, emails and phone numbers masked), the payment method, cart total and item count, browser family and version, and the page path. For logged-in customers the user ID is stored; for guests only a hash of the session. The plugin adds suggested text to your privacy policy page and supports WordPress's personal data export and erase tools.

= What happens to the data when I delete the plugin? =

By default the data is kept, in case you reinstall. Tick **Delete all Checkout Monitor data when the plugin is deleted** in Settings to remove everything on uninstall.

= Can I change how long the recovery window is? =

Yes, with the `glcmwc_recovery_window` filter (seconds, default 3600).

== Screenshots ==

1. Dashboard with failed attempts, lost and recovered revenue, failure rate and daily chart.
2. Issues: identical errors grouped with counts and lost revenue.
3. Event log with filters and per-attempt outcome.
4. A shopper's session timeline, from failed attempts to the recovered order.
5. Settings: retention, browser capture, ignored roles and alerts.

== Changelog ==

= 1.0.1 =
* Fix: on the block checkout, a field error that was already showing when Place order was clicked is now recorded.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.1 =
Records block checkout field errors that were already on screen when Place order was clicked.
