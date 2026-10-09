# Catalog Search for WooCommerce — user guide

Lightweight live search for WooCommerce products. It does not replace WordPress core search.

## Install

1. Activate WooCommerce, then Catalog Search for WooCommerce.
2. Tables are created on activation. The catalog is indexed a few seconds later (WP-Cron). Until then, the field may return nothing.
3. In the Site Editor, add the **Catalog Search for WooCommerce** block on the shop / product-archive template.
4. Open **Settings → Catalog Search for WooCommerce**.

The `[tllocs_search]` shortcode prints the same magnifier if you are not using a block theme.

## Settings

- **Layout** — vertical (full width, below the title) or horizontal (inline with neighbors). Place the block in the row you want; the plugin does not move other theme markup.
- **Opening** — overlay (dimmed page, centered field) or popover (panel under the icon).
- **Backdrop color** — `#RRGGBBAA`. The last two digits are opacity. The shop stays visible through the veil.
- **Statistics** — off by default. When on, only a commit is stored (Enter, result click, or a stable empty result). No IP, no account.

## Using the search

- Open with the magnifier.
- Close with the **×** in the panel, Escape, a click on the backdrop, or a second click on the magnifier.
- Type at least two characters. Results come from the product title, SKU (including variations), and category names.
- Each result is a row: product photo, name, and price. On sale, the regular price is struck through. A variable product shows its price range. Without a photo, an empty square keeps the rows aligned.
- Hidden and catalog-only products are not listed. Out-of-stock products follow the WooCommerce “hide out of stock” setting.

## Privacy

If statistics are on, a random `tllocs_vid` cookie (30 days, HttpOnly) deduplicates counts. Suggested wording is added under **Settings → Privacy**.
