# Testimonials on the shared kit — Implementation Plan

> For agentic workers: execute inline (superpowers:executing-plans), test-first.

**Goal:** Testimonials' four looks and three themes come from the shared Ashbi UI kit (prefix `ashbte`), not hand-written rules.

**Architecture:** Vendor `assets/ashbi-ui/front.css` (kit 1.0.0) as a dependency of `ashbte-frontend`. The layout wrapper gets `ashbte-ui` + `data-ashbte-theme` next to the existing classes. Testimonials' internal tokens that clash with kit names in meaning are renamed; kit token names keep the kit's meaning, so owner overrides on `.ashbte` still win.

**Spec:** ../ashbi-mega-menu/docs/superpowers/specs/2026-12-08-family-looks-design.md (Testimonials section). Cameron chose "1, rename inside" on 2026-12-08.

## Global Constraints
- Kit 1.0.0, unchanged; build with `node kit/build.js --prefix ashbte` from ashbi-mega-menu; ship only `front.css` + `VERSION` (as Mega Menu does).
- Empty/unknown look renders as Minimal (existing behaviour).
- Every look × theme meets WCAG AA (axe), including Bold with a light accent.
- Keep Testimonials-only tokens: stars, verified badge, action text, control border.
- WP 6.6 / PHP 8.2 minimums; no remote calls.

## Token decisions
- `--ashbte-card-border` now means a full border (kit meaning). The old colour use becomes `--ashbte-line` (#e6e9f0 light, #2a3142 dark).
- Cards, and the summary/form panels, use kit tokens `--ashbte-card-bg|border|radius|shadow|pad`.
- Panel defaults (white bg, 1px line border, 14px radius, soft shadow) live in `:where(.ashbte:not(.ashbte-ui))`, so standalone forms/summaries look as today and never override kit looks.
- `--ashbte-accent-ink` = `--ashbte-action-text`; editorial quote uses `--ashbte-quote-size`.
- Kit component leaks neutralised: `.ashbte-stars{letter-spacing:normal}`; image avatars keep their size.

## Review Focus
1. A theme that set `.ashbte{--ashbte-card-border:#ccc}` loses card borders (meaning changed) — listed in changelog.
2. Standalone form/summary (no look) must look as before in light and dark.
3. Bold with a light accent: text on accent stays readable (axe).
4. Auto theme in a dark OS: cards readable (axe under emulated dark).
5. Admin preview loads the kit CSS too.

## Task 1: Vendor kit, wrapper markup, enqueue
Tests first: `tests/family-kit.test.cjs` (kit file header 1.0.0, `:where(.ashbte-ui)`, VERSION); `tests/wordpress-presets.php` asserts wrapper has `ashbte-ui`, `data-ashbte-theme="<theme>"`, and `ashbte-frontend` depends on registered `ashbte-ui`; `check-package.sh` requires `assets/ashbi-ui/front.css`.
Then: build kit, register `ashbte-ui`, add markup in `ASHBTE_Render::layout`, admin enqueue dep.

## Task 2: Replace hand-written looks with the kit
Tests first (same .cjs): frontend.css has no `[data-ashbte-look="minimal|glass"]` rules, no bare-colour `--ashbte-card-border`, card rule uses `--ashbte-card-radius` and `--ashbte-card-border`; panel defaults only under `:where(.ashbte:not(.ashbte-ui))`.
Then rewrite frontend.css tokens and remove lines ≈507–565, keeping Bold's Testimonials-only token overrides and forced-colors.

## Task 3: Browser proof
Fixture adds a page with 4 looks × 3 themes + Bold `#ffd400`; browser-flows runs axe on it in light and emulated-dark, screenshots each to `browser-results/looks-*.png`. Before shots come from main.

## Task 4: Notes
readme/CHANGELOG Unreleased: kit looks, the `--ashbte-card-border` meaning change, 1.4.0 note for deadlock fix.
