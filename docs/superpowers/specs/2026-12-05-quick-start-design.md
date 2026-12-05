# Quick start: "Start collecting in 60 seconds" (design)

Approved by Cameron, 5 Dec 2026.

## Why
Market research (5 Dec 2026) found the plugin needs ~13 steps from activation to the first review on screen; Senja / Testimonial.to need ~4. Our features are stronger than the free competitors; setup is the gap. The plugin is in WordPress.org review, so this change touches screens only, not how reviews are stored.

## Goals
- A new site goes from activation to a shareable review link in about 4 steps.
- Blocks and shortcodes show something useful by default instead of nothing.
- Four looks only (Minimal, Editorial, Bold, Glass), matching the family.

## Non-goals
- No new review data, tables, meta or migrations. No photos, video, importers or email actions (later, after approval).
- No redirect on activation (WordPress.org guideline: no hijacking the admin).

## Anti-goals
- Nothing goes live without the owner clicking "Publish".
- No remote calls (QR code is drawn in the browser), no tracking, no upsell.
- Existing sites are not nagged: no setup notice if any collection exists.

## Approaches considered
1. **One-screen quick start that creates a default collection + two draft pages** (picked). Fewest steps, screen-only change, safe during review.
2. Multi-step setup wizard (name → layout → look → fields → pages). More control, but recreates today's friction.
3. Only better empty states and docs. Cheapest, but leaves ~10 steps.

## Design (as approved)
- **Notice:** a dismissible admin notice, shown to users with `manage_options` only, only while no collection exists: "Start collecting reviews" → button.
- **Quick start screen:** one field, Business name (prefilled with the site title). Lists what will be created. Button "Create my pages" (nonce + capability checked).
- **On submit:** create a default collection with sensible defaults (layout, slug, fields and look chosen for the user; editable later under Advanced), a draft "Leave a review" page holding the review form, and a draft "Reviews" page holding the testimonials wall for that collection. Running it twice must not create duplicates.
- **Done screen:** the review page link with Copy, a QR code drawn in the browser with Download (PNG), "Publish both" and "Preview" buttons, and a line saying new reviews wait in Pending.
- **Block / shortcode / Elementor default:** with no collection chosen, show all approved reviews (all collections) instead of an empty placeholder.
- **Looks:** remove "Classic" from every picker (collection, designs, block, Elementor, readme). A stored empty look renders as Minimal; no stored data is rewritten. Changelog says so.
- **Advanced:** layout, slug and custom fields in the collection modal move under an "Advanced" disclosure.

## Builder's calls (Claude's, not Cameron's)
- QR code: vendor the MIT-licensed `qrcode-generator` (readable source) with a third-party notice, instead of writing an encoder.
- Page titles "Leave a review" and "Reviews", translatable.
- Version: ships in 1.4.0 after the 1.3.1 tag.
- Test-first for every behaviour above (PHP integration tests in `tests/wordpress-*.php`, JS tests in `tests/*.test.cjs`, browser flow in `tests/browser-flows.cjs`).
