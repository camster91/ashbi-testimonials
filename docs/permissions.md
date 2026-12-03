# Review-management permissions

Policy decided for T06 and enforced by `tests/wordpress-permissions.php` (WordPress 6.6 and latest, WooCommerce with and without HPOS, and multisite jobs in `.github/workflows/validate.yml`).

- **Review management** (read, save, trash, bulk actions, collections, picker, preview) needs `ashbte_capability()`: `edit_others_posts` by default, so editors and WooCommerce shop managers manage reviews.
- **Data transfer** (CSV import, CSV export with reviewer emails) needs `ashbte_capability()` **and** `manage_options`. On multisite that is the administrator of the current site (or a super admin).
- **Plugin settings and design presets** need `manage_options`.
- **Public output** (shortcodes, blocks, Load more, JSON-LD) only ever renders published reviews and public fields. It never includes reviewer emails, private custom answers, purchase evidence or unpublished text. The plugin stores no IP addresses (only a salted hash in a short-lived rate-limit transient), no consent record and no moderation notes.

## Matrix

| Actor | Read / save / trash / bulk / collections | Import | Export | Settings / presets | Anonymous-safe output only |
|---|---|---|---|---|---|
| Anonymous visitor | No | No | No | No | Yes |
| Subscriber | No | No | No | No | Yes |
| Author | No (block previews show public output only) | No | No | No | Yes |
| Editor | Yes | No | No | No | n/a |
| Shop manager (WooCommerce) | Yes | No | No | No | n/a |
| Administrator / site admin | Yes | Yes | Yes | Yes | n/a |
| Multisite non-member (incl. another site's admin) | No | No | No | No | Yes |

Every admin AJAX handler checks the `ashbte_admin` nonce before the capability. Export, settings and presets use `check_admin_referer()`. Missing, invalid, two-day-old and other users' nonces are rejected even for administrators.

## Endpoints

| Handler | Hook | Nonce | Capability | Object check |
|---|---|---|---|---|
| `ajax_list`, `ajax_get`, `ajax_save`, `ajax_delete`, `ajax_bulk`, `ajax_preview`, `ajax_search_posts` | `wp_ajax_ashbte_*` | `ashbte_admin` | `ashbte_capability()` | Post IDs must be `ashbte_testimonial`; picker hides private, draft and password-protected titles unless the user can edit them |
| `ajax_collection_save`, `ajax_collection_delete` | `wp_ajax_ashbte_*` | `ashbte_admin` | `ashbte_capability()` | Term IDs must be `ashbte_collection` |
| `ajax_import` | `wp_ajax_ashbte_import` | `ashbte_admin` | `ashbte_capability()` + `manage_options` | Rows always create new reviews |
| `export` | `admin_post_ashbte_export` | `ashbte_export` | `ashbte_capability()` + `manage_options` | Collection ID must be `ashbte_collection` |
| `save_settings` | `admin_post_ashbte_save_settings` | `ashbte_save_settings` | `manage_options` | n/a |
| `ASHBTE_Presets::handle` | `admin_post_ashbte_presets` | `ashbte_presets` | `manage_options` | n/a |
| `ajax_load_more` | `wp_ajax(_nopriv)_ashbte_load_more` | `ashbte_public` | none (public) | Published only; attributes allowlisted and bounded |
| `ASHBTE_Form::handle` | `admin_post(_nopriv)_ashbte_submit` | `ashbte_public` + signed target | none (public) | Always saved as pending |
| `ASHBTE_Purchase::nonce` | `wp_ajax_ashbte_purchase_nonce` | `ashbte_public` | logged in | Public WooCommerce product only |
| `ASHBTE_Requests::handle` / `stop` | `admin_post(_nopriv)_ashbte_request*` | `ashbte_request` / signed email link | order owner | Order must belong to the user |
| Block preview | core `/wp/v2/block-renderer` | REST cookie nonce | core `edit_posts` | Public output only |

The plugin registers no REST routes. The post type and taxonomy are not exposed through the REST API.

## Filters

- `ashbte_capability` can delegate review management to another capability. It never grants import, export or settings.
- WordPress capability filters (`user_has_cap`, `map_meta_cap`) apply as usual: granting `manage_options` allows data transfer; removing it blocks data transfer but keeps ordinary review access.

## Not covered

Browser QA of the hidden import/export menu for editors, concurrency or abuse testing, and custom roles beyond those listed.
