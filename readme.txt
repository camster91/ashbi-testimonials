=== Ashbi Testimonials ===
Contributors: camster91
Tags: testimonials, reviews, product reviews, star rating, shortcode
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.4.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Collect, organise and display testimonials and reviews for your store, products, software or services with a clean editor and simple shortcodes.

== Description ==

Ashbi Testimonials collects, organises and displays directly collected reviews in your WordPress database. All features are free; no licence key, Ashbi account, telemetry or mandatory public credit.

* Collections group reviews: store reviews, product reviews, software reviews, service reviews or general testimonials. Create as many as you need.
* Attach any review to a WooCommerce product, page or post, or to a free-text label such as a plan name or SKU.
* A clean editor with search, rating and status filters, bulk approve, feature, trash and restore, and a slide-in form.
* Six layouts: grid, masonry, slider, list, spotlight and compact. Light, dark or automatic themes and an accent colour.
* Seven looks: Minimal, Editorial, Bold, Glass, Glow, Brutal and Aura. The same looks as every Ashbi plugin, and they use your theme's fonts unless you choose another.
* Corners: keep the look's own corners, or choose Sharp, Soft or Round.
* Shadow (None, Soft or Hard) and Font (Serif, Grotesk or Mono, all built into devices, so nothing is downloaded).
* Match my site: one click fills in your theme's accent, corners and light or dark setting.
* A visual shortcode builder with a live preview.
* Rating summaries with average stars, review count and a five-to-one star breakdown.
* A public review form. Submissions wait for your approval and can email you.
* CSV import in batches (thousands of rows) and CSV export, including portable collection assignments and settings. Import and export are limited to site administrators because exports contain reviewer emails.
* Optional review structured data for products and software, and an optional WooCommerce product tab.

Testimonials are stored as a private post type, so large collections use the WordPress database indexes. Rating summaries are calculated with a single grouped query and cached until something changes.

== Shortcodes ==

`[ashbte_testimonials collection="store-reviews"]`
`[ashbte_testimonials product="current" layout="list" summary="1" load_more="1"]`
`[ashbte_testimonials collection="acme-crm" layout="slider" min_rating="4" show="avatar,rating,company"]`
`[ashbte_rating collection="acme-crm" style="inline"]`
`[ashbte_form collection="store-reviews"]`

Attributes for ashbte_testimonials: collection, product (ID or current), subject, ids, layout, columns, limit, orderby (date, rating, featured, random), order, min_rating, featured, verified, show, words, summary, load_more, theme (light, dark, auto), look (minimal, editorial, bold, glass, glow, brutal, aura), corners (sharp, soft, round), shadow (none, soft, hard; look for none of the preset's), font (serif, grotesk, mono; theme for your theme's font), accent, heading, schema, schema_name, class, label.

Theme developers can call `ashbte_render_testimonials( array( 'collection' => 'store-reviews' ) )`.

== Installation ==

1. Upload the plugin ZIP through Plugins, Add New, Upload Plugin and activate it.
2. Click "Start collecting reviews" in the notice (or Testimonials, Quick start), enter your business name and click "Create my pages". This makes a "Leave a review" page and a "Reviews" page as drafts.
3. Click "Publish both", then share the link or QR code. New reviews wait in Pending until you approve them.

Prefer to set things up yourself? Open Testimonials, create a collection, then place the Review Form and Testimonials blocks (or the Ashbi Reviews widget in Elementor) where you want them. The collection's placement guide has shortcodes and a live preview.

== Frequently Asked Questions ==

= Can I show reviews for one product among thousands? =
Yes. Attach each review to its product, then use product="current" on your product template or product="123" anywhere. Reviews without a page can use a label: subject="SKU-1042".

= Does the form work on cached pages? =
Yes. Each submission is checked with a WordPress nonce, which the form refreshes in the background before sending so long-cached pages keep working. A signed target-bound token, a hidden honeypot field and a limit of five submissions per hour per connection address add further protection. Visitors on a shared connection may share this limit. Every submission is held as pending.

= Will it add star ratings in search results? =
For directly collected product/software reviews, it can add AggregateRating structured data when the aggregate is visible and the view is not curated. Existing/manual/CSV reviews stay visible but require a manager to confirm direct provenance. External source links/platform reviews are excluded; a mixed-provenance view adds no Ashbi aggregate. It never adds review markup for store, service or general collections, which describe your own business and which search engines ignore. A view filtered to one collection describes a product only when it shows all of that product's published reviews. For a WooCommerce product, the plugin never prints a second Product entity on other pages; when the WooCommerce testimonials tab is enabled, eligible directly collected ratings are combined with native ratings in the existing Product schema. Whether stars appear is decided by the search engine.

= What happens when I delete the plugin? =
Deactivation and deletion keep reviews, collections and settings by default, including on existing installations. An administrator can enable permanent deletion in Testimonials > Settings before deleting the plugin. This preference applies separately to each multisite site. Media Library files are kept. Export a CSV backup before enabling deletion.

= Can I change the corners without changing the look? =
Yes. Choose Corners in the block, the Elementor widget, the shortcode builder or a design preset, or add corners="round" (or sharp, soft) to the shortcode. Leave it on Look default to keep the look's own corners. A placement with no corners uses its design preset's.

= Can I change the shadow or the font? =
Yes. Choose Shadow and Font in the block, the Elementor widget, the shortcode builder or a design preset, or add shadow="hard" or font="mono" to the shortcode. With a preset, a placement's own choice wins; font="theme" goes back to your theme's font and shadow="look" to the look's own shadow.

= How do privacy requests work? =
Use WordPress Tools > Export Personal Data or Erase Personal Data with the email stored on the review. Published, pending, draft and trashed matching reviews are included. Erasure permanently removes entire matching reviews and their metadata. Media Library files, backups and external copies need separate review. The plugin adds suggested text to the WordPress privacy policy guide for administrators to adapt.

== Changelog ==

= Unreleased =
* Three new looks from the shared Ashbi UI kit 1.1.0: Glow, Brutal and Aura.
* New Corners option (Sharp, Soft or Round) in the block, Elementor widget, shortcode builder and design presets. Displays without it look exactly as before.
* New Shadow (None, Soft or Hard) and Font (Serif, Grotesk or Mono) options in the same places. Unset, nothing changes.
* New Match my site button in the shortcode builder and design presets.

= 1.5.0 =
* The four looks and the light, dark and auto themes now come from the shared Ashbi UI kit, the same one Ashbi Mega Menu uses, so the plugins match. Small visible changes: Minimal cards get a faint tint on dark, Glass borders are a little stronger, and Editorial's top spacing is 18px.
* Bold is easier to read: the rating summary, secondary text and slider arrows now use the readable text colour on the accent. Auto on a dark system now keeps Bold and Glass the same as Dark.
* The keyboard focus ring now uses the text colour, so it shows on every background, and sits inside buttons on the accent colour.
* For theme developers: --ashbte-card-border is now a full border, for example "1px solid #ccc", as in the kit. If your theme set it to a colour, set --ashbte-line instead (or give the full border).

= 1.4.0 =
* New Quick start: enter your business name and the plugin makes a "Leave a review" page and a "Reviews" page as drafts, then shows the review link, a QR code you can download, and a button to publish both pages. Open it from the admin notice or Testimonials, Quick start. Running it again reuses what it already made.
* The QR code is drawn in your browser by the bundled qrcode-generator library (MIT licence). No network requests.
* A newly added Testimonials block shows all approved reviews until you choose a collection, and has a "Show all collections" button. Blocks already on your pages are not changed.
* Four looks: Minimal, Editorial, Bold and Glass. Classic is gone, and reviews with no look set now use Minimal. No stored data changes.
* The collection form is shorter: layout, custom fields and slug are under Advanced, which opens by itself when a collection has custom fields.
* When many reviews are sent at the same moment, a rare database deadlock no longer stops one of them from saving: the plugin retries it.

= 1.3.1 =
* Upgrading from 1.1.x now only moves this plugin's own data. Settings or data from another plugin that also uses "abt" names are never renamed or deleted.
* Declares compatibility with WooCommerce High-Performance Order Storage.
* Review forms that show stars can no longer be sent without a rating by altering the form.
* Privacy exports now include earlier versions (revisions) of a review.
* Editing a design preset keeps its look, and saving settings while WooCommerce is inactive keeps the WooCommerce options.
* Translation fixes: the Review Form block uses the translated title and button text, and every block has its own description.
* Deleting or trashing other posts no longer clears the cached rating summaries.

= 1.3.0 =
* When the review form shows stars, a 1 to 5 star rating is now required, and no star is preselected. Forms without stars never store a rating.
* Only administrators can import or export reviews, because exports include reviewer email addresses. Editors and shop managers can still read, edit and moderate reviews. The Import / export menu is hidden from users who cannot use it.
* Review forms on cached pages keep working after the site's security keys change.
* Deleting the plugin removes its data, when that option is chosen, even when the uninstall runs without a logged-in user (for example from WP-CLI).
* Structured data: WooCommerce product pages are left to WooCommerce's own review markup, a filtered set of reviews is never published as a product's overall rating, and store, service and general collections no longer output review markup.
* Deleting a collection with an invalid ID now reports an error instead of success.

= 1.2.0 =
* All plugin names now use the unique ashbte prefix. Shortcodes are now [ashbte_testimonials], [ashbte_rating] and [ashbte_form]; blocks use the ashbte/ namespace; theme helpers are ashbte_get_testimonials() and ashbte_render_testimonials().
* Existing sites are migrated automatically on update: reviews, collections, settings, presets, reminders and saved shortcodes/blocks in posts, widgets and Elementor are renamed in place. Back up before updating; rolling back to 1.1.x after this update requires restoring that backup. Update any shortcodes typed into theme templates or other page builders by hand. Reminder stop links emailed before this update no longer work; customers can stop reminders from their order page.
* Nonce verification for the public review form, Load more, purchase proof, reminder preferences and admin navigation.

= 1.1.2 =
* Simplify testimonial editing, protect unsaved changes, and label publishing actions clearly.
* Create a prefilled review form page and share its link after publishing. Save existing pages with embedded review forms once to register their links.
* Identify rejected custom answers while preserving visitor input when JavaScript is enabled.
* Keep keyboard focus in the moderation flow and simplify editor controls.

= 1.1.1 =
* Protect reviews shared across collections and prevent accidental permanent deletion when WordPress Trash is disabled.
* Prevent duplicate CSV batches after interrupted requests and reject malformed custom-field data.
* Restrict privacy exports to information attributable to the requesting reviewer.
* Fix collection references, repeated form IDs, large excerpts and dynamically inserted testimonial controls.
* Multisite: clear cached review-form pages after updating. Existing reminder opt-out links use the previous signature. Signed-in customers can manage reminders from their order page.

= 1.1.0 =
* Refreshed WordPress workspace with a first-review guide, moderation shortcuts, and a placement guide for blocks, Elementor and shortcodes.
* Configure native blocks directly in the editor and preview the selected collection. Invalid product scopes no longer fall back to all reviews.
* Improved responsive review layouts and keyboard and no-JavaScript display behaviour.
* Free native Testimonials, Rating Summary and Review Form blocks and an optional free Elementor widget.
* Reusable design presets with validated JSON portability; custom collection questions with private/public answer controls and CSV round trips.
* Native WordPress privacy export/erasure, default data retention on deletion and explicit per-site cleanup.
* Reliable form outcomes, bounded inputs, concurrent rate protection, exact retry deduplication and accessible browser recovery.
* Conservative review provenance and schema eligibility; deterministic bounded public pagination.
* Separate order-backed Verified purchase badge and default-off customer-requested WooCommerce reminder workflow.
* Expanded real WordPress, WooCommerce HPOS/legacy, Elementor, multisite, browser/accessibility and upgrade/rollback checks.


= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.5.0 =
Looks now come from the shared Ashbi UI kit. Theme developers: --ashbte-card-border is now a full border; use --ashbte-line for the line colour.

= 1.4.0 =
Adds a Quick start that sets up review pages and a QR code in a few clicks. Reviews with no look set now use the Minimal look.

= 1.3.1 =
Safer upgrades from 1.1.x, WooCommerce order storage compatibility, and privacy, settings and translation fixes.

= 1.3.0 =
Star ratings are now required on review forms that show stars, and only administrators can import or export reviews.

= 1.2.0 =
Renames stored data and shortcodes to the ashbte prefix automatically. Back up your database before updating.

== Third-party code ==

The QR code on the Quick start screen is drawn in your browser by qrcode-generator 1.4.4 by Kazuhiko Arase (MIT licence), included unmodified in assets/js/vendor/qrcode.js. It makes no network requests.

== Support and privacy ==

All features are free, without an Ashbi account or forced credit. Start with https://github.com/camster91/ashbi-testimonials/blob/main/docs/OPERATIONS.md for installation, privacy, import recovery and rollback. For non-sensitive support, use the plugin support forum on WordPress.org. Never post customer data, credentials or signed preference links. Security reporting: https://github.com/camster91/ashbi-testimonials/blob/main/SECURITY.md . Private diagnostics in Settings contain versions and configuration flags only and are never sent automatically.

The optional reminder workflow is off by default and requires both administrator configuration and explicit customer opt-in. WordPress mail acceptance does not guarantee inbox delivery. No external review connector or million-site performance claim is included.
