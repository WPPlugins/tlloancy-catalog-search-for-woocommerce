# Catalog Search for WooCommerce — user guide

Lightweight live search for WooCommerce products: a compact index in two database tables, ranked results, typo correction, and a panel that stays out of the way.

## Install

1. Activate WooCommerce, then Catalog Search for WooCommerce.
2. Tables are created on activation. The catalog is indexed a few seconds later (WP-Cron). Until then, the field may return nothing.
3. In the Site Editor, add the **Catalog Search for WooCommerce** block on the shop / product-archive template.
4. Open **Settings → Catalog Search for WooCommerce**.

The `[tllocs_search]` shortcode prints the same magnifier if you are not using a block theme.

### Placing the block

- The magnifier is drawn in the text color it inherits. On a dark theme, pick a text color on the block itself: select the block → Styles → Color → Text. A background color turns the icon into a round badge.
- Inside a **Row** block (next to the result count, a sort menu, another search field…), the block sits inline whatever the Layout setting says, so it never pushes its neighbors off the screen.
- Margin and padding are available on the block.

## Settings

### Display

- **Layout** — vertical (full width, below the title) or horizontal (inline with neighbors). Place the block in the row you want; the plugin does not move other theme markup.
- **Opening** — overlay (dimmed page, centered field) or popover (panel under the icon).
- **Backdrop color** — `#RRGGBBAA`. The last two digits are opacity. The shop stays visible through the veil.
- **Results shown** — how many suggestions the panel lists (4 to 20). When there are more matches, a “See all N results” link follows.

### Search

- **Also search in** — title, SKU (parent and variations) and categories are always indexed. Tick tags, brands, attribute values (color, size, material…) and/or the first 60 words of the short description to add them. Saving reindexes the catalog in the background. Fewer fields keep the index smaller and the matches tighter.
- **Typos** — when nothing matches, the closest indexed word is tried (one letter off, two from seven letters). The panel then shows “Results for ‘…’” with the spelling it used.
- **Recent searches** — the visitor's last five searches appear when the field is empty. Kept in the browser (localStorage) only; nothing is sent to the server. The visitor can clear them from the panel.
- **Results page** — Enter in the panel goes to the WooCommerce product search page. With this on, that page lists the same products in the same order as the suggestions, and typo correction applies there too. If the visitor picks a sort (price, date…), that sort is kept.

### Index

Below the form: number of products indexed, number of index entries, date of the last full rebuild, and a **Rebuild index** button. A rebuild keeps the current index answering until the new one is ready. Products are reindexed automatically when they are saved (editor, REST, WP-CLI, CSV import), when their stock status or visibility changes, when a variation changes, and when a category, tag, brand or attribute term is renamed or deleted. Use the button after a bulk import or if a product seems missing.

### Statistics

Off by default. When on, only a commit is stored: Enter, a click on a result, or a query that stays without results. No IP, no account. Two tables appear below: most searched terms, and terms searched with no results — a good list of products to add or words to put in a tag or a short description.

## Using the search

- Open with the magnifier. Close with the **×**, Escape, a click on the backdrop, or a second click on the magnifier.
- Type at least two characters. Every typed word must match. At most six words are used. Short words (the, and, de, la…) are ignored unless they are all there is.
- Results are ranked: exact SKU first, then exact title word, then a word that starts the title, then prefixes in the title, then categories, brands, tags, attributes and description. Equal scores go to best sellers.
- Each result is a row: photo, name with the typed letters in bold, SKU (when that is what matched) and category, price. On sale, the regular price is struck through. A variable product shows its price range.
- **↓ / ↑** move through results, **Enter** opens the highlighted product, **Home / End** jump to the first or last one.
- **Enter** with nothing highlighted goes to the results page.
- SKUs match with or without separators: “abc123” finds “ABC-123”.
- Hidden and catalog-only products are not listed. Out-of-stock products follow the WooCommerce “hide out of stock” setting.

## Multilingual

With Polylang or WPML, each product is indexed with its language and the panel only lists products in the visitor's current language. Filters for other setups: `tllocs_doc_lang( $lang, $product_id )` and `tllocs_current_lang( $lang )`.

## Filters for developers

- `tllocs_stopwords( array $words )` — short words ignored in queries.
- `tllocs_is_searchable( bool $searchable, int $product_id, WC_Product $product )` — exclude or include a product.
- `tllocs_doc_lang`, `tllocs_current_lang` — see above.

REST route: `GET /wp-json/tllocs/v1/q?q=…` returns `{ "items": [...], "total": n, "q": "corrected query" | null }`. Each item has `t` (title), `u` (URL), and optionally `i` (thumbnail), `p` (price), `r` (regular price when on sale), `c` (category), `k` (SKU).

## Privacy

If statistics are on, a random `tllocs_vid` cookie (30 days, HttpOnly) deduplicates counts. Suggested wording is added under **Settings → Privacy**. Recent searches never leave the browser.
