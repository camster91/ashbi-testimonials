# Ashbi Testimonials

A free WordPress plugin for collecting, organising and displaying testimonials and reviews in your own database. Companion to [Ashbi Mega Menu](https://github.com/camster91/ashbi-mega-menu), with the same admin look and conventions. Licensed under GPL-2.0-or-later.

More free plugins from Ashbi: [docs/more-free-plugins.md](docs/more-free-plugins.md).

## Features

- **Collections** for store, product, software, service or general testimonials. Each has its own shortcode, default layout and accent colour.
- **Attach reviews** to a WooCommerce product, page or post, or a free-text label (plan, SKU, project).
- **Clean editor**: search, rating/status/product filters, bulk approve/feature/trash/restore, slide-in form with star picker, media-library avatar and product search. Press `N` to add a testimonial.
- **Six layouts**: grid, masonry, slider (scroll-snap, works without JS), list, spotlight, compact. Light, dark or auto theme.
- **Shortcode builder** with live preview.
- **Rating summary** with average, count and per-star breakdown, or an inline badge.
- **Review form** with moderation, honeypot, signed cache-safe token and rate limiting. Tokens are bound to the collection and product without a time expiry; submissions always require moderation. Purge page caches after rotating WordPress salts.
- **CSV import/export**: the browser sends large files in batches of 100 rows. Exports include collection names, slugs and display settings; imports restore missing collections by slug and keep existing settings. A selected import collection is added alongside the restored groups.
- **Structured data** for products and software only; optional **WooCommerce tab**. When the tab and schema are enabled, its ratings are combined with native WooCommerce ratings in the existing Product entity.

## Quick start

1. Click **Start collecting reviews** in the admin notice (or **Testimonials → Quick start**) and enter your business name.
2. **Create my pages** makes a draft "Leave a review" page and a draft "Reviews" page, then shows the link, a QR code drawn in your browser, and **Publish both**.
3. Share the link. New reviews wait in Pending until you approve them.

Setting up by hand still works: create a collection, then add the **Review Form**, **Testimonials** or **Rating Summary** block. A Testimonials block with no collection chosen shows every approved review. For Elementor or shortcode placement, open the collection's placement guide.

Schema is conservative: existing/manual/CSV reviews remain visible but need confirmed direct provenance before they can contribute to Ashbi aggregate markup. Public forms record direct collection; CSV files cannot grant that status automatically. Managers can confirm provenance in the review editor. External source links and sources other than Website/Email/Survey remain ineligible. A mixed-provenance view emits no Ashbi aggregate; WooCommerce retains its native aggregate. Shortcode markup requires a visible summary and an uncurated, item-specific view. IDs, minimum-rating, featured/verified filters, subject subsets and random showcases do not emit aggregates. Search engines decide eligibility and display.

## Free by design

All plugin features are free under GPL-2.0-or-later. No paid edition, licence key, mandatory account or forced attribution. The [professional product roadmap](tasks/plan.md) tracks the work toward broad adoption.

Form fields are validated on the server as well as in the browser. Exact retries from the same connection within an hour reuse the saved review. A short processing lock prevents simultaneous requests from racing the five-review limit. Shared connections share this limit; forwarded IP headers are not trusted.

## Privacy and retention

WordPress **Tools → Export Personal Data / Erase Personal Data** includes reviews matching the request email, including unpublished and trashed reviews. Requests use the native WordPress verification workflow. Erasure permanently deletes whole matching reviews and their metadata in batches of 100. Records without a matching email need manual review. Shared Media Library files are retained and reported for separate review; backups and external copies are outside this tool. Adapt the suggested privacy policy text to the site’s actual practices.

Deleting or deactivating the plugin keeps data by default, including for existing installations. Administrators may explicitly enable **Permanently delete this site’s plugin data** in Settings before deleting the plugin. Cleanup applies independently to each site on multisite and preserves Media Library files. Export a backup before enabling deletion.

## Reusable designs

Administrators can save, edit and transfer up to 30 designs in **Testimonials → Reusable designs**. Choose a preset in blocks or Elementor, or add `preset="your-key"` to a review shortcode. A selected preset overrides layout, columns, theme, look and accent.

**Looks** are the shared Ashbi styles: add `look="minimal"`, `"editorial"`, `"bold"` or `"glass"`, or pick one in the builder, block or Elementor widget. They change shape and depth only, so fonts still come from your theme. With no look set, reviews use Minimal. JSON transfers contain only validated design values; import adds designs and updates matching keys. Export a backup before import.

## Native editing

Use **Testimonials**, **Rating Summary** or **Review Form** in the WordPress block inserter. Choose a collection and adjust layout, columns, theme, colour and pagination in the block settings. Use `current` in Product/page ID for a template's current item. An unconfigured block renders nothing publicly. Existing shortcodes remain compatible.

With free Elementor installed, use **Ashbi Reviews** and choose Testimonials, Rating summary or Review form. It renders through the same model and layouts; Elementor Pro is not required. Frontend assets load only where the content is rendered.

## Shortcodes

```text
[ashbte_testimonials collection="store-reviews"]
[ashbte_testimonials product="current" layout="list" summary="1" load_more="1"]
[ashbte_testimonials collection="acme-crm" layout="slider" min_rating="4"]
[ashbte_rating collection="acme-crm" style="inline"]
[ashbte_form collection="store-reviews" product="current"]
```

Every attribute is listed in `readme.txt` and in the reference table under **Testimonials → Settings**.

Review dates must be today or earlier in the WordPress site time zone. Date-only entries use midnight so saving today never schedules them for noon.

## Storage

Testimonials are a private post type (`ashbte_testimonial`) grouped by a private taxonomy (`ashbte_collection`). Meta keys are prefixed `_ashbte_`. Rating stats use one grouped SQL query, cached in a transient that is invalidated on every change. Managing testimonials requires `edit_others_posts` by default (filter `ashbte_capability`); CSV import/export, settings and design presets also require `manage_options`. See [docs/permissions.md](docs/permissions.md) for the full role matrix.

## Hooks

- `ashbte_capability` — capability for managing testimonials.
- `ashbte_reviewable_post_types` — post types offered in the product picker.
- `ashbte_card_html` — filter a rendered card.
- `ashbte_schema` — filter structured data before output.
- `ashbte_submitted` — action after a public submission is saved.

## Requirements

WordPress 6.6+, PHP 8.2+. WooCommerce is optional.


### Custom collection questions

Collection settings include up to ten text, long-text, choice, checkbox or URL fields. Mark each answer private or public and optionally required. Public forms validate the current definitions on the server. Making a field private, removing its definition or changing its type hides old public answers. The review editor preserves answer snapshots; CSV export/import transfers definitions and answers, and WordPress privacy exports include private answers. Treat CSV files as personal data. Avoid collecting sensitive information you do not need.

### Verified purchase evidence

On product review forms, a signed-in customer's JavaScript submission can receive a separate **Verified purchase** badge when the account email matches and one of their 50 latest paid WooCommerce orders contains an unrefunded quantity of that product. It uses a fresh product-bound account nonce; public page caches never contain the account proof. Anonymous email claims, CSV imports and the manual Checked by site owner toggle do not create purchase evidence. Guest and non-JavaScript reviews remain accepted without this badge. Refunding/deleting the order, changing the account/email or changing the reviewed product removes eligibility at render time. Private order references appear in WordPress privacy exports, never in public cards or portable CSV files.

### Optional review reminders

Off by default. An administrator can enable reminders alongside the WooCommerce product tab and collection form. A signed-in customer then requests **one email** from their own completed order's account view. No customer is enrolled automatically and guest orders are not enrolled. WP-Cron queues it for seven days later; sites with little traffic should configure a system cron. The invitation asks for honest feedback, positive or negative, and includes a confirmation-based opt-out. Missing/deleted/refunded/cancelled orders, identity changes, existing reviews and disabled settings suppress delivery.

At most three retries apply before sending if WooCommerce is temporarily unavailable. An atomic claim permits one mail attempt per order: WordPress mail has no provider idempotency key, so a failed/ambiguous attempt is not automatically resent. “Accepted” means the mail transport accepted it, not that an inbox received it. A crash after claiming can leave an unsent reminder; avoid resetting claims unless you have verified the delivery outcome. Native privacy tools export request/consent state and erase pending records while retaining a minimal account suppression preference. Order privacy is managed separately by WooCommerce. No external delivery service, tracking pixel or Ashbi account is required.

## Support and release evidence

Download the install ZIP from [GitHub Releases](https://github.com/camster91/ashbi-testimonials/releases/latest). See [support](SUPPORT.md), [security reporting](SECURITY.md), [installation/upgrade/recovery](docs/OPERATIONS.md), [pilot protocol](docs/PILOT.md) and [connector prerequisites](docs/CONNECTOR-DECISION.md).

Public load-more accepts at most 100 IDs, 20 collections and 8 KiB of attributes; random/context-dependent requests and offsets beyond 10,000 displayed positions are rejected. Tied date/rating/featured ordering uses post IDs. Browse larger datasets through targeted collections/products or the manager UI.
