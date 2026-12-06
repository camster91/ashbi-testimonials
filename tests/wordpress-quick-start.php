<?php
/**
 * Quick start: default collection, draft pages, publish, notice and handler guards.
 *
 *   ASHBTE_DISPOSABLE_TEST=1 wp eval-file wp-content/plugins/ashbi-testimonials/tests/wordpress-quick-start.php
 */
if ( ! defined( 'ABSPATH' ) || '1' !== getenv( 'ASHBTE_DISPOSABLE_TEST' ) ) {
	fwrite( STDERR, "Set ASHBTE_DISPOSABLE_TEST=1 and run with wp eval-file on a disposable site.\n" );
	exit( 1 );
}
$check = static function ( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( 'Quick start: ' . $message ); } };
$check( class_exists( 'ASHBTE_Quick_Start' ), 'quick start class is loaded' );

// A clean site: no collections, no stored quick start.
foreach ( get_terms( array( 'taxonomy' => ASHBTE_Data::TAXONOMY, 'hide_empty' => false, 'fields' => 'ids' ) ) as $term_id ) {
	wp_delete_term( $term_id, ASHBTE_Data::TAXONOMY );
}
delete_option( 'ashbte_quick_start' );

$admin  = wp_insert_user( array( 'user_login' => 'ashbte_qs_admin', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) );
$editor = wp_insert_user( array( 'user_login' => 'ashbte_qs_editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$author = wp_insert_user( array( 'user_login' => 'ashbte_qs_author', 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$check( ! is_wp_error( $admin ) && ! is_wp_error( $editor ) && ! is_wp_error( $author ), 'fixture users created' );

// Notice.
$check( ASHBTE_Quick_Start::should_show_notice( $admin ), 'admin on a clean site sees the notice' );
$check( ! ASHBTE_Quick_Start::should_show_notice( $editor ), 'editors never see the notice' );
update_user_meta( $admin, '_ashbte_qs_dismissed_' . get_current_blog_id(), '1' );
$check( ! ASHBTE_Quick_Start::should_show_notice( $admin ), 'a dismissed notice stays hidden' );
delete_user_meta( $admin, '_ashbte_qs_dismissed_' . get_current_blog_id() );

wp_set_current_user( $admin );

// First run: name is cleaned, one collection, two draft pages with the right content.
$made = ASHBTE_Quick_Start::run( "  Acme <b>Co</b>\n" );
$check( is_array( $made ) && $made['collection'] && $made['form_page'] && $made['wall_page'], 'run returns the three IDs' );
$term = get_term( $made['collection'], ASHBTE_Data::TAXONOMY );
$check( $term instanceof WP_Term && 'Acme Co' === $term->name, 'business name is stored as plain text' );
$check( 1 === count( ASHBTE_Data::instance()->collections() ), 'exactly one collection exists' );
$form = get_post( $made['form_page'] );
$wall = get_post( $made['wall_page'] );
$check( 'page' === $form->post_type && 'draft' === $form->post_status && 'Leave a review' === $form->post_title, 'review form page is a draft' );
$check( 'page' === $wall->post_type && 'draft' === $wall->post_status && 'Reviews' === $wall->post_title, 'wall page is a draft' );
$check( false !== strpos( $form->post_content, '<!-- wp:ashbte/review-form {"collection":"' . $made['collection'] . '"} /-->' ), 'form page holds the review form block for the collection' );
$check( false !== strpos( $wall->post_content, '<!-- wp:ashbte/testimonials {"collection":"' . $made['collection'] . '"} /-->' ), 'wall page holds the testimonials block for the collection' );
$check( get_option( 'ashbte_quick_start' ) === $made, 'state is stored' );
$check( ! ASHBTE_Quick_Start::should_show_notice( $admin ), 'notice disappears once a collection exists' );

$render = static function () { ob_start(); ASHBTE_Quick_Start::instance()->render_page(); return ob_get_clean(); };
$check( ASHBTE_Quick_Start::is_ready() && false !== strpos( $render(), 'Publish both' ), 'a complete setup shows the done screen' );

// Running again never duplicates.
$again = ASHBTE_Quick_Start::run( 'Something else' );
$check( $again === $made, 'second run returns the same IDs' );
$check( 1 === count( ASHBTE_Data::instance()->collections() ), 'second run makes no new collection' );

// A deleted page is recreated; the rest is reused.
wp_delete_post( $made['wall_page'], true );
$check( ! ASHBTE_Quick_Start::is_ready() && false !== strpos( $render(), 'Create my pages' ), 'a deleted reviews page brings back the create button' );
$repaired = ASHBTE_Quick_Start::run( 'Acme Co' );
$check( $repaired['collection'] === $made['collection'] && $repaired['form_page'] === $made['form_page'], 'what still exists is reused' );
$check( $repaired['wall_page'] && $repaired['wall_page'] !== $made['wall_page'] && 'draft' === get_post_status( $repaired['wall_page'] ), 'only the missing page is recreated' );
wp_trash_post( $repaired['form_page'] );
$untrashed = ASHBTE_Quick_Start::run( 'Acme Co' );
$check( $untrashed['form_page'] !== $repaired['form_page'], 'a trashed page counts as missing' );

// A deleted collection is not "ready" either: the screen offers setup again.
wp_delete_term( $untrashed['collection'], ASHBTE_Data::TAXONOMY );
$check( ! ASHBTE_Quick_Start::is_ready() && false !== strpos( $render(), 'Create my pages' ), 'a deleted collection brings back the create button' );

// Pages are titled in the site's language even when the admin's profile language differs.
delete_option( 'ashbte_quick_start' );
$switched_to = array();
$record = static function ( $locale ) use ( &$switched_to ) { $switched_to[] = $locale; };
add_action( 'switch_locale', $record );
update_user_meta( $admin, 'locale', 'de_DE' );
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
set_current_screen( 'dashboard' );
$check( 'de_DE' === determine_locale(), 'fixture: the admin screen uses the profile language' );
ASHBTE_Quick_Start::run( 'Locale Co' );
remove_action( 'switch_locale', $record );
$check( in_array( get_locale(), $switched_to, true ), 'page creation switches to the site language' );
$check( ! is_locale_switched() && 'de_DE' === determine_locale(), 'the admin language is restored afterwards' );
delete_user_meta( $admin, 'locale' );
$GLOBALS['current_screen'] = null;

// An existing "testimonials" collection is reused instead of erroring.
delete_option( 'ashbte_quick_start' );
foreach ( ASHBTE_Data::instance()->collections() as $existing ) {
	wp_delete_term( $existing['id'], ASHBTE_Data::TAXONOMY );
}
$prior = ASHBTE_Data::instance()->save_collection( array( 'name' => 'Our testimonials', 'slug' => 'testimonials' ) );
$reuse = ASHBTE_Quick_Start::run( 'Acme Co' );
$check( ! is_wp_error( $reuse ) && $reuse['collection'] === $prior['id'], 'an existing testimonials collection is reused' );

// Empty names fall back to the site title.
delete_option( 'ashbte_quick_start' );
wp_delete_term( $prior['id'], ASHBTE_Data::TAXONOMY );
update_option( 'blogname', 'Fallback Site' );
$fallback = ASHBTE_Quick_Start::run( '   ' );
$check( 'Fallback Site' === get_term( $fallback['collection'], ASHBTE_Data::TAXONOMY )->name, 'an empty name falls back to the site title' );

// Classic Editor: shortcodes instead of blocks.
delete_option( 'ashbte_quick_start' );
wp_delete_term( $fallback['collection'], ASHBTE_Data::TAXONOMY );
add_filter( 'use_block_editor_for_post_type', '__return_false', 100 );
$classic = ASHBTE_Quick_Start::run( 'Classic Co' );
remove_filter( 'use_block_editor_for_post_type', '__return_false', 100 );
$check( '[ashbte_form collection="' . $classic['collection'] . '"]' === get_post( $classic['form_page'] )->post_content, 'classic editor form page uses the shortcode' );
$check( '[ashbte_testimonials collection="' . $classic['collection'] . '"]' === get_post( $classic['wall_page'] )->post_content, 'classic editor wall page uses the shortcode' );

// Publishing needs publish_pages; then both pages go live.
wp_set_current_user( $author );
$check( is_wp_error( ASHBTE_Quick_Start::publish() ), 'users without publish_pages cannot publish' );
$check( is_wp_error( ASHBTE_Quick_Start::run( 'Nope' ) ), 'users without manage_options cannot run quick start' );
$check( 'draft' === get_post_status( $classic['form_page'] ), 'refused publish leaves drafts' );
wp_set_current_user( $admin );
$check( true === ASHBTE_Quick_Start::publish(), 'admin can publish both' );
$check( 'publish' === get_post_status( $classic['form_page'] ) && 'publish' === get_post_status( $classic['wall_page'] ), 'both pages are published' );
$check( '' !== ASHBTE_Admin::instance()->review_form_page_url( $classic['collection'] ), 'the published form page is found as the collection review link' );

// Admin-post handlers die on a missing or wrong nonce.
class ASHBTE_QS_Denied extends RuntimeException {}
$die = static fn() => static function ( $message ) { throw new ASHBTE_QS_Denied( is_string( $message ) ? $message : 'denied' ); };
add_filter( 'wp_die_handler', $die, 9999 );
add_filter( 'wp_doing_ajax', '__return_false' );
foreach ( array( 'handle_create', 'handle_publish', 'handle_dismiss' ) as $handler ) {
	foreach ( array( null, 'not-a-nonce' ) as $nonce ) {
		$_POST = $_REQUEST = null === $nonce ? array() : array( '_wpnonce' => $nonce );
		$denied = false;
		try { ASHBTE_Quick_Start::instance()->$handler(); } catch ( ASHBTE_QS_Denied $error ) { $denied = true; }
		$check( $denied, $handler . ' refuses a ' . ( null === $nonce ? 'missing' : 'bad' ) . ' nonce' );
	}
}
remove_filter( 'wp_die_handler', $die, 9999 );
$_POST = $_REQUEST = array();
echo "Quick start: all checks passed\n";
