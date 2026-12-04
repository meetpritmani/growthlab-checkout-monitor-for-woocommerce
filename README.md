# GrowthLab Checkout Monitor for WooCommerce

Logs every failed WooCommerce checkout attempt (validation errors, payment declines, Store API errors, failed orders, and checkout JavaScript crashes) and shows how much revenue they cost and how much came back.

| | |
| --- | --- |
| **Requires** | WordPress 6.4+, WooCommerce 8.0+, PHP 7.4+ |
| **Tested with** | WordPress 7.1.5 and 7.2 RC4, WooCommerce 11.3.1, HPOS on and off |
| **Depends on** | WooCommerce only. No build step, no bundled libraries, no external requests |
| **License** | GPL-2.0-or-later |

## How it works

| # | Source | Checkout | Hook |
| --- | --- | --- | --- |
| 1 | Error notices during checkout | Classic | `wc_ajax_checkout` / `woocommerce_before_checkout_process` flag + `woocommerce_add_error` filter |
| 2 | Store API error responses | Block | `rest_post_dispatch` on `/wc/store/v1/checkout` |
| 3 | Orders moved to Failed (redirect / webhook) | Both | `woocommerce_order_status_failed`, logged at shutdown if nothing else did |
| 4 | Visible notices + JS errors | Both | `assets/js/glcmwc-checkout.js` → `POST /wp-json/glcmwc/v1/event` |

Recovery: `woocommerce_order_status_changed` to processing / completed / on-hold marks the same session's failures from the last hour as recovered.

Data lives in two tables, `{prefix}glcmwc_events` and `{prefix}glcmwc_issues`. All SQL is in `includes/class-glcmwc-event-repository.php`.

## Development

```bash
composer install
composer lint      # WordPress Coding Standards + PHP 7.4 compatibility
```

Build the WordPress.org zip (excludes everything in `.distignore`):

```bash
rsync -a --exclude-from=.distignore ./ /tmp/build/growthlab-checkout-monitor-for-woocommerce/
cd /tmp/build && zip -r growthlab-checkout-monitor-for-woocommerce.zip growthlab-checkout-monitor-for-woocommerce
```

`.wordpress-org/` holds the banner, icon and screenshots for the SVN `assets/` folder.

## Filters

| Filter | Default | Purpose |
| --- | --- | --- |
| `glcmwc_should_log` | `true` | Return false to skip an event |
| `glcmwc_recovery_window` | `3600` | Seconds within which a later order counts as a recovery |
| `glcmwc_success_statuses` | processing, completed, on-hold | Order statuses that count as a successful checkout |
