=== tlloancy Catalog Search for WooCommerce ===
Contributors: tlloancy
Tags: woocommerce, search, product search, live search, shop
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight WooCommerce product search. Inverted index, discreet overlay, search-term stats.

== Description ==

tlloancy Catalog Search for WooCommerce is a small WooCommerce product search for shops that do not need a heavy search engine.

It builds a compact inverted index (title, parent and variation SKUs, product category) and answers from a REST route. No external service, no jQuery.

The overlay is a real veil: the shop stays visible under a semi-transparent backdrop. A close control sits in the panel. Hidden and catalog-only products stay out of the index, same as WooCommerce search.

**Search UI**

* Overlay (default): dimmed backdrop, centered field, close button
* Popover: panel under the magnifier, no backdrop
* Each result shows a thumbnail, the product name, and the price. A sale shows the regular price struck through. A variable product shows the price range.
* Horizontal or vertical placement (Settings, not shortcode attributes)

**What it does not do**

* It does not replace WordPress core search
* It does not count keystrokes — only a commit (Enter, result click, or a stable empty result)
* It does not store IP addresses or WordPress accounts

Insert the Catalog Search for WooCommerce block on the shop / product archive template. Settings live under Settings → Catalog Search for WooCommerce.

== Installation ==

1. Install and activate WooCommerce
2. Upload the `tlloancy-catalog-search-for-woocommerce` folder to `/wp-content/plugins/`
3. Activate the plugin (tables are created immediately; the catalog is indexed a few seconds later via WP-Cron)
4. In the Site Editor, add the Catalog Search for WooCommerce block on the shop template (same row as category filters if you want)
5. Open Settings → Catalog Search for WooCommerce to choose layout, overlay or popover, and optionally enable stats

== Frequently Asked Questions ==

= Does it replace WordPress search? =

No. It searches published, searchable products through its own index and REST route.

= Which products are indexed? =

Published products that WooCommerce would show in search: not hidden, not catalog-only. Variation SKUs are included. Out-of-stock products are skipped when WooCommerce is set to hide them.

= How are searches counted? =

Statistics are off until you enable them. Then only a commit is stored: submit, click on a result, or a stable empty result after 600 ms. The same query from the same visitor within 30 seconds counts once.

= Is a visitor identifier stored? =

Only if statistics are on. A random UUID cookie (`tllocs_vid`, 30 days, HttpOnly) is used to dedupe stats. No IP, no user login. The suggested privacy-policy text is added under Settings → Privacy.

= How large a catalog can it handle? =

The index lives in two dedicated database tables. Saving a product updates that document only. A full rebuild (activation, schema bump) runs in paged batches through WP-Cron.

= Where do I put the magnifier? =

Use the Catalog Search for WooCommerce block. Layout (vertical / horizontal) is a setting, so the same block works on a row of filters or below the title. You can also use the `[tllocs_search]` shortcode.

= What does a result look like? =

A row with the product photo, the name, and the price. On sale, the regular price is struck through. A variable product shows its price range. Products with no photo keep an empty square so the rows stay aligned.

== Privacy ==

Optional search-term stats (off by default) store normalized queries and counters in a dedicated table. The visitor cookie is a random UUID for deduplication only.

== Changelog ==

= 1.1.0 =
* Live results show a thumbnail, the product name, and the price.
* A sale shows the regular price struck through. A variable product shows the price range.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.0 =
Search results show a thumbnail and the price.

= 1.0.0 =
Initial release.
