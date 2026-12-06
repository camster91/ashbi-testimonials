<?php
/** Native block rendering contract on disposable WordPress. */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$check = static function ( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( 'Editors: ' . $message ); } };
$registry = WP_Block_Type_Registry::get_instance();
foreach ( array( 'ashbte/testimonials', 'ashbte/rating', 'ashbte/review-form' ) as $name ) {
	$check( $registry->is_registered( $name ), $name . ' registered' );
}
$data = ASHBTE_Data::instance();
$col = $data->save_collection( array( 'name' => 'Editor fixtures' ) );
$id = $data->save( array( 'author' => 'Editor public review', 'content' => 'Public editor text', 'rating' => 5, 'email' => 'SECRET-EDITOR@example.test', 'collections' => array( $col['id'] ) ) );
$attrs = array( 'collection' => (string) $col['id'], 'layout' => 'list', 'summary' => '1', 'schema' => '0' );
$html = render_block( array( 'blockName' => 'ashbte/testimonials', 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
$check( false !== strpos( $html, 'Editor public review' ) && false !== strpos( $html, 'ashbte-summary' ) && false === strpos( $html, 'SECRET-EDITOR' ), 'native block renders public review and summary without email' );
// A new Testimonials block shows every approved review until a collection is chosen.
$col_b = $data->save_collection( array( 'name' => 'Editor fixtures B' ) );
$data->save( array( 'author' => 'Second collection review', 'content' => 'From B', 'rating' => 4, 'collections' => array( $col_b['id'] ) ) );
$data->save( array( 'author' => 'Pending editor review', 'content' => 'Not yet', 'rating' => 5, 'status' => 'pending', 'collections' => array( $col['id'] ) ) );
// Only blocks inserted as "All collections" (scope=all) show everything; older empty placeholders stay hidden.
$check( isset( $registry->get_registered( 'ashbte/testimonials' )->attributes['scope'] ), 'testimonials block has a scope attribute' );
$check( '' === ASHBTE_Editors::render( 'testimonials', array() ), 'an existing unconfigured block still shows nothing after updating' );
$check( '' === ASHBTE_Editors::render( 'testimonials', array( 'collection' => '', 'product' => '  ' ) ), 'blank product scope does not expose all reviews' );
$all = ASHBTE_Editors::render( 'testimonials', array( 'scope' => 'all' ) );
$check( false !== strpos( $all, 'Editor public review' ) && false !== strpos( $all, 'Second collection review' ), 'an All collections block shows approved reviews from every collection' );
$check( false === strpos( $all, 'Pending editor review' ) && false === strpos( $all, 'SECRET-EDITOR' ), 'an All collections block never shows pending reviews or emails' );
$check( '' === ASHBTE_Editors::render( 'testimonials', array( 'scope' => 'everything' ) ), 'unknown scope values show nothing' );
$check( '' === ASHBTE_Editors::render( 'rating', array() ), 'an unconfigured rating block still shows nothing' );
$check( '' === ASHBTE_Editors::render( 'testimonials', array( 'product' => 'invalid' ) ), 'invalid product scope does not expose all reviews' );
$check( '' === ASHBTE_Editors::render( 'review-form', array( 'product' => 'current' ) ), 'a product alone cannot configure a form' );
$shortcodes = ASHBTE_Shortcode::instance();
$check( '' === $shortcodes->rating( array( 'product' => '-1' ) ), 'invalid product scope cannot fall back to the aggregate across all reviews' );
$check( is_wp_error( $shortcodes->public_page( '{"product":"invalid"}', '2' ) ), 'pagination rejects invalid product scope' );
$check( is_wp_error( $shortcodes->public_page( '{"collection":"ashbte-no-such-collection"}', '2' ) ), 'pagination rejects unresolved collection scope' );
$rating = ASHBTE_Editors::render( 'rating', $attrs );
$check( false !== strpos( $rating, 'ashbte-summary' ), 'rating renderer reuses the canonical summary' );
$form = ASHBTE_Editors::render( 'review-form', $attrs );
$check( false !== strpos( $form, 'name="ashbte_target" value="' . $col['id'] . ':0:1"' ), 'form renderer binds to the selected collection' );
$check( ! wp_script_is( 'ashbte-block-editor', 'enqueued' ), 'editor script is not enqueued on the frontend' );

// A form block that does not set its own title or button text uses the site's translation,
// exactly like the shortcode. Nothing visible (including the honeypot label) is hard-coded English.
$translate = static function ( $translation, $text, $domain ) {
	if ( 'ashbi-testimonials' !== $domain ) {
		return $translation;
	}
	return array( 'Leave a review' => 'Laissez un avis', 'Submit review' => 'Envoyer mon avis', 'Website' => 'Site internet' )[ $text ] ?? $translation;
};
add_filter( 'gettext', $translate, 10, 3 );
try {
	$translated = do_blocks( '<!-- wp:ashbte/review-form {"collection":"' . $col['id'] . '"} /-->' );
	$check( false !== strpos( $translated, 'Laissez un avis' ) && false !== strpos( $translated, 'Envoyer mon avis' ) && false === strpos( $translated, 'Leave a review' ) && false === strpos( $translated, 'Submit review' ), 'review form block uses the translated default title and button' );
	$check( false !== strpos( $translated, 'Site internet <input' ) && false === strpos( $translated, 'Website <input' ), 'the honeypot label is translatable' );
	$custom = do_blocks( '<!-- wp:ashbte/review-form {"collection":"' . $col['id'] . '","title":"Tell us more","button":"Send it"} /-->' );
	$check( false !== strpos( $custom, 'Tell us more' ) && false !== strpos( $custom, 'Send it' ), 'custom block title and button text are kept' );
	$untitled = do_blocks( '<!-- wp:ashbte/review-form {"collection":"' . $col['id'] . '","title":""} /-->' );
	$check( false === strpos( $untitled, 'ashbte-form__title' ), 'an intentionally empty block title still hides the heading' );
} finally {
	remove_filter( 'gettext', $translate, 10 );
}
$descriptions = array();
foreach ( array( 'ashbte/testimonials', 'ashbte/rating', 'ashbte/review-form' ) as $name ) {
	$descriptions[] = (string) $registry->get_registered( $name )->description;
}
$check( 3 === count( array_unique( $descriptions ) ), 'each block has its own description' );

$admin = ASHBTE_Admin::instance();
$block = '<!-- wp:ashbte/review-form {"collection":"' . $col['id'] . '"} /-->';
$page_id = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Review link lifecycle', 'post_content' => $block, 'post_status' => 'draft' ), true );
$check( is_int( $page_id ) && $page_id > 0, 'form page fixture created' );
$check( '' === $admin->review_form_page_url( $col['id'] ), 'draft form page has no share link' );
wp_update_post( array( 'ID' => $page_id, 'post_status' => 'publish' ) );
$check( get_permalink( $page_id ) === $admin->review_form_page_url( $col['id'] ), 'published form page is shareable' );
wp_update_post( array( 'ID' => $page_id, 'post_password' => 'test-password' ) );
$check( '' === $admin->review_form_page_url( $col['id'] ), 'password-protected page is excluded' );
wp_update_post( array( 'ID' => $page_id, 'post_status' => 'draft', 'post_password' => '' ) );
$check( '' === $admin->review_form_page_url( $col['id'] ), 'unpublishing the page removes its share link' );
wp_update_post( array( 'ID' => $page_id, 'post_status' => 'publish', 'post_content' => '[ashbte_form collection="' . $col['id'] . '"]' ) );
$check( get_permalink( $page_id ) === $admin->review_form_page_url( $col['id'] ), 'published Classic Editor form is shareable' );
wp_update_post( array( 'ID' => $page_id, 'post_content' => 'The form has been removed.' ) );
$check( '' === $admin->review_form_page_url( $col['id'] ), 'removing the form removes its share link' );
$check( '' === get_post_meta( $page_id, '_ashbte_review_form_collections', true ), 'removing the form clears the page index' );

fwrite( STDOUT, "OK: native editor registration/rendering passed\n" );
