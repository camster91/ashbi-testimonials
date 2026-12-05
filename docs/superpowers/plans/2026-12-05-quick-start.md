# Quick Start Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A new site goes from activation to a shareable review link in about 4 steps, with four looks only and blocks that show reviews by default.

**Architecture:** One new class `ASHBTE_Quick_Start` (includes/class-ashbte-quick-start.php) owns the notice, the screen, the create and publish actions, and a setup-state option. It reuses `ASHBTE_Data::save_collection()` and the block markup the plugin already writes. A small `assets/js/quick-start.js` handles Copy and draws the QR code with a vendored, MIT-licensed `qrcode-generator`.

**Tech Stack:** PHP 8.2, WordPress 6.6+, vanilla JS, wp-env CI (`wp eval-file` tests), `node --test`.

**Spec:** docs/superpowers/specs/2026-12-05-quick-start-design.md

## Global Constraints
- No remote calls, no tracking, no upsell; no activation redirect.
- No new review data, review meta, tables or migrations. A setup-state option (`ashbte_quick_start`) and a user-meta dismissal (`ashbte_qs_dismissed`) are the only new stored values.
- Prefix everything `ashbte` / `ASHBTE_`; every action checks a nonce and a capability.
- Pages are created as drafts; only "Publish both" publishes.
- Looks: minimal, editorial, bold, glass. An empty stored look renders as minimal; stored data is not rewritten.
- Every behaviour gets a test that fails first. Run the full suite in CI before each push. Final commit green.
- Version stays 1.3.1 on this branch; the 1.4.0 bump is a separate release PR.

## Review Focus
1. Business name empty, whitespace-only or containing HTML → falls back to the site title, stored as plain text (Task 3 test).
2. Quick start run twice, or after the owner deleted one of the created pages → reuses what still exists, recreates only what's missing, never duplicates (Task 3 test).
3. A collection named "Testimonials" already exists (slug clash) → the notice doesn't show; if run anyway, it reuses that collection rather than erroring (Task 3 test).
4. A user with the plugin's capability but without `publish_pages`/`manage_options` → can't see the notice, can't run it and can't publish (Task 3 test).
5. Classic Editor active → the created pages hold shortcodes, not block markup (Task 3 test).

---

### Task 1: Four looks only

**Files:**
- Modify: `includes/class-ashbte-shortcode.php:41-50,148` (empty look → `minimal`)
- Modify: `admin/views/collection.php:318`, `admin/views/presets.php:30`, `assets/js/blocks.js:49`, `includes/class-ashbte-elementor-widget.php:24` (remove the Classic option; default becomes minimal)
- Modify: `readme.txt:21` ("Four looks: Minimal, Editorial, Bold and Glass.")
- Test: `tests/wordpress-presets.php`, `tests/admin-regressions.test.cjs`

**Interfaces:** Produces `ASHBTE_Shortcode::looks()` unchanged (4 keys); rendered wrapper always carries `data-ashbte-look`.

- [ ] Step 1: In wordpress-presets.php, replace the "presets without a look keep the classic cards" assertion with `$check( false !== strpos( $html, 'data-ashbte-look="minimal"' ), 'no look renders as Minimal' );`. Keep the "unknown looks are ignored" case but expect `data-ashbte-look="minimal"` and no `<script>`.
- [ ] Step 2: In admin-regressions.test.cjs, add `test('no Classic look option remains')`: read blocks.js, presets.php, collection.php and the Elementor widget, and assert none contains `__('Classic'` / `__( 'Classic'` as a look label. The placement.php "Classic Editor" copy is allowed.
- [ ] Step 3: Push the test-only commit; CI must fail on both.
- [ ] Step 4: Implement. The collection.php picker's checked default becomes `minimal`.
- [ ] Step 5: CI green. Commit "Four looks only: empty look renders as Minimal".

### Task 2: Testimonials block shows all approved reviews by default

**Files:**
- Modify: `includes/class-ashbte-editors.php:58` (only `review-form` still requires a collection; `testimonials` with no collection and no product renders all approved reviews; `rating` stays as is, so no site-wide aggregate schema appears unasked)
- Modify: `assets/js/blocks.js:24-28,60` (`hasSource` true for testimonials; first option label "All collections")
- Test: `tests/wordpress-editors.php`, `tests/admin-regressions.test.cjs`

- [ ] Step 1: Test `ASHBTE_Editors::render( 'testimonials', array() )` contains the author of an approved fixture review from each of two collections and does not contain a pending fixture's author. Test that `render( 'rating', array() )` still returns `''`.
- [ ] Step 2: Node test: blocks.js contains `'All collections'`.
- [ ] Step 3: Red in CI, implement, green. Commit.

### Task 3: Quick start engine

**Files:**
- Create: `includes/class-ashbte-quick-start.php`
- Modify: main plugin file (require and `ASHBTE_Quick_Start::instance()` in admin), `uninstall.php` (delete option `ashbte_quick_start` and user meta `ashbte_qs_dismissed` when data cleanup is opted in)
- Test: create `tests/wordpress-quick-start.php`; add a `wp eval-file` step to `.github/workflows/validate.yml` after wordpress-editors.php

**Interfaces (produces):**
- `ASHBTE_Quick_Start::should_show_notice( int $user_id ): bool`: true only if the user can `manage_options` and `publish_pages`, no collection exists, and the user hasn't dismissed it.
- `ASHBTE_Quick_Start::run( string $business_name ): array|WP_Error`: returns `array( 'collection' => int, 'form_page' => int, 'wall_page' => int )` and stores it in option `ashbte_quick_start`. Idempotent: reuses any stored ID that still exists (post not trashed, term exists), else the existing collection with slug `testimonials`, else creates one. Collection: name = the business name (sanitized; empty → `get_bloginfo('name')`, then "Testimonials"), slug `testimonials`, type `general`, default layout. Pages are drafts titled `__( 'Leave a review' )` and `__( 'Reviews' )`. Content uses `ashbte/review-form` / `ashbte/testimonials` blocks with `collection` = term ID, or `[ashbte_form collection="ID"]` / `[ashbte_testimonials collection="ID"]` when `! use_block_editor_for_post_type( 'page' )`.
- `ASHBTE_Quick_Start::publish(): true|WP_Error`: publishes both stored pages if they are drafts and the current user can `publish_pages`.
- admin-post actions `ashbte_quick_start`, `ashbte_quick_start_publish`, `ashbte_qs_dismiss`, each with `check_admin_referer` and a capability check, then redirect to `admin.php?page=ashbte-quick-start`.

- [ ] Step 1: Write tests/wordpress-quick-start.php (style of wordpress-presets.php) covering:
  - the notice shows for an admin on a clean site, and not after a collection exists, after dismissal, or for an editor;
  - `run('Acme <b>Co</b>')` creates one collection named `Acme Co`, two draft pages with the right block and collection ID, and stores the option;
  - a second `run()` returns the same IDs;
  - after the wall page is deleted, `run()` recreates only that page;
  - an existing `testimonials` collection is reused;
  - with `use_block_editor_for_post_type` filtered to false, content is shortcodes;
  - `publish()` makes both pages `publish`, and is refused for a user without `publish_pages`;
  - the admin-post handlers die on a missing or bad nonce (wp_die_handler pattern).
- [ ] Step 2: Push the test and CI step. Red ("class missing").
- [ ] Step 3: Implement the class.
- [ ] Step 4: Green. Commit "Quick start engine: default collection and draft pages".

### Task 4: Quick start screen, notice, Copy and QR

**Files:**
- Modify: `includes/class-ashbte-quick-start.php` (hidden submenu page `ashbte-quick-start` under the Testimonials menu, `admin_notices` output, enqueue only on that page)
- Create: `admin/views/quick-start.php` (form state when the option is empty, done state otherwise, matching the approved sketch; the review link is the form page permalink, or its preview link while it's a draft, labelled as such)
- Create: `assets/js/vendor/qrcode.js` (qrcode-generator 1.4.4, readable source, MIT header kept; copy from the npm tarball and record its sha512 integrity in THIRD-PARTY-NOTICES)
- Create: `assets/js/quick-start.js` (Copy via `navigator.clipboard` with a select-text fallback; draws QR from `data-ashbte-qr-url` into a canvas; Download PNG via `canvas.toDataURL`)
- Create: `THIRD-PARTY-NOTICES.md` entry; Modify: `assets/css/admin.css`
- Test: `tests/admin-regressions.test.cjs`, `tests/browser-flows.cjs`

- [ ] Step 1: Node tests:
  - quick-start.js has no `fetch(`/`XMLHttpRequest`/`http` URLs;
  - the vendor file keeps its MIT licence header;
  - quick-start.js exports a pure `qrMatrix(url)` (via `module.exports` when present) that returns a square boolean matrix for `https://example.test/leave-a-review/`.
- [ ] Step 2: Browser flow:
  - on a clean site the notice appears on the Dashboard;
  - click through, submit;
  - the done screen shows the link, a canvas and the Publish both button;
  - Publish both → both pages are published and the link opens a page containing the review form.
- [ ] Step 3: Red, implement, green. Commit.

### Task 5: Advanced disclosure in the collection modal

**Files:** Modify `admin/views/collection-modal.php:36-62` (wrap layout, custom fields and slug in `<details class="ashbte-advanced"><summary>Advanced</summary>…</details>`; name, type and accent stay visible), `assets/css/admin.css`. Test `tests/admin-regressions.test.cjs`.

- [ ] Step 1: Node test: in collection-modal.php, the offsets of `name="layout"` and `name="slug"` fall between `<details class="ashbte-advanced"` and `</details>`, and `name="name"` falls before it.
- [ ] Step 2: Red, implement, green (existing admin.js save logic reads by name, so it's unchanged). Commit.

### Task 6: Docs and package check

**Files:** `readme.txt` (Installation: 3-line quick start; Changelog "= Unreleased =" isn't allowed by package.sh, so add the notes to `docs/OPERATIONS.md` "Next release" instead), `README.md`, `docs/OPERATIONS.md`.

- [ ] Step 1: Run `bash scripts/package.sh` and `scripts/check-package.sh` locally. They must pass, and the zip must contain the vendor file and quick-start files.
- [ ] Step 2: Full CI green on the final commit. Open the PR (merge only on Cameron's "merge").
