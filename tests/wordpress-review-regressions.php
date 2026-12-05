<?php
/** Regression checks for the v1.0.0 release review. Run on disposable WordPress. */
if ( ! defined( 'ABSPATH' ) || ! class_exists( 'ASHBTE_Data' ) ) {
	exit( 1 );
}

$failures = array();
$check = static function ( $condition, $message ) use ( &$failures ) {
	if ( ! $condition ) {
		$failures[] = $message;
	}
};
$data = ASHBTE_Data::instance();
$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admins[0]->ID );
$collection = $data->save_collection( array( 'name' => 'Review regressions', 'type' => 'product' ) );
$review = $data->save( array( 'author' => 'Alice Example', 'content' => 'A helpful product.', 'rating' => 5, 'collections' => array( $collection['id'] ) ) );

// Avatar initials continue to render in WordPress.
try {
	$html = do_shortcode( '[ashbte_testimonials ids="' . $review . '"]' );
	$check( false !== strpos( $html, '>AE</span>' ), 'initials render in WordPress' );
} catch ( Throwable $error ) {
	$failures[] = 'initials render in WordPress: ' . $error->getMessage();
}

foreach ( array( 'draft', 'private', 'password', 'publish' ) as $visibility ) {
	$title = 'Confidential product ' . $visibility;
	$product = wp_insert_post( array( 'post_type' => 'page', 'post_title' => $title, 'post_status' => 'password' === $visibility ? 'publish' : $visibility, 'post_password' => 'password' === $visibility ? 'secret' : '' ) );
	$item = $data->save( array( 'origin' => 'direct', 'author' => 'Reviewer', 'content' => 'Useful.', 'rating' => 5, 'product_id' => $product, 'collections' => array( $collection['id'] ) ) );
	$check( false !== strpos( $data->get( $item )['product_title'], $title ), 'administrators retain product details for ' . $visibility );
	wp_set_current_user( 0 );
	$html = do_shortcode( '[ashbte_testimonials summary="1" product="' . $product . '" show="product" schema="1"]' );
	ob_start();
	ASHBTE_Render::instance()->print_schema();
	$schema = ob_get_clean();
	if ( 'publish' === $visibility ) {
		$check( false !== strpos( $html, $title ) && false !== strpos( $schema, $title ), 'public product title and schema remain available' );
	} else {
		$check( false === strpos( $html . $schema, $title ), 'public output hides ' . $visibility . ' product titles' );
	}
	wp_set_current_user( $admins[0]->ID );
}

wp_set_current_user( 0 );
$check( '' === do_shortcode( '[ashbte_rating collection="missing-review-regression"]' ), 'invalid rating collection renders nothing for visitors' );
$check( '' !== do_shortcode( '[ashbte_rating collection="' . $collection['slug'] . '"]' ), 'valid rating collection still renders' );
wp_set_current_user( $admins[0]->ID );
$check( false !== strpos( do_shortcode( '[ashbte_rating collection="missing-review-regression"]' ), 'ashbte-notice' ), 'invalid rating collection explains the problem to editors' );

// Intercept redirects so the real public submission handler can run without exiting.
class ASHBTE_Regression_Redirect extends RuntimeException {}
$redirect = static function ( $location ) {
	throw new ASHBTE_Regression_Redirect( $location );
};
$old_post = $_POST;
$old_server = $_SERVER;
$old_settings = get_option( ASHBTE_SETTINGS_OPTION );
update_option( ASHBTE_SETTINGS_OPTION, array( 'notify_email' => '' ) );
wp_set_current_user( 0 );
add_filter( 'wp_redirect', $redirect, 1 );
$rate_key = 'ashbte_rate_' . substr( wp_hash( '192.0.2.123' ), 0, 16 );
delete_transient( $rate_key );
try {
	$target = $collection['id'] . ':0';
	$time = time() - 3 * DAY_IN_SECONDS;
	$token = $time . '.' . substr( wp_hash( 'ashbte_form|' . $time . '|' . $target ), 0, 20 );
	$_SERVER['REMOTE_ADDR'] = '192.0.2.123';
	$_POST = array( 'ashbte_nonce' => wp_create_nonce( ASHBTE_Render::NONCE ), 'ashbte_target' => $target, 'ashbte_token' => $token, 'ashbte_form' => 'ashbte-form-' . $collection['id'], 'author' => 'Cached form reviewer', 'email' => 'reviewer@example.test', 'content' => 'Sent from an old cached page.', 'rating' => '5', 'consent' => '1' );
	foreach ( array( false, true ) as $tampered ) {
		if ( $tampered ) {
			$_POST['ashbte_target'] = $collection['id'] . ':12345';
		}
		try {
			ASHBTE_Form::instance()->handle();
		} catch ( ASHBTE_Regression_Redirect $result ) {
			$check( false !== strpos( $result->getMessage(), 'ashbte_status=' . ( $tampered ? 'expired' : 'thanks' ) ), $tampered ? 'tampered target is rejected' : 'old cached form is accepted' );
		}
	}
	$check( 1 === $data->query( array( 'search' => 'Cached form reviewer', 'status' => 'pending' ) )['total'], 'cached submission is saved once and held for moderation' );
	$check( 0 === $data->query( array( 'search' => 'Cached form reviewer' ) )['total'], 'cached submission is never auto-published' );
	$time = time();
	$_POST['ashbte_target'] = $target;
	$_POST['ashbte_token'] = $time . '.' . substr( wp_hash( 'ashbte_form|' . $time . '|' . $target ), 0, 20 );
	$_POST['author'] = 'Fast form reviewer';
	try {
		ASHBTE_Form::instance()->handle();
	} catch ( ASHBTE_Regression_Redirect $result ) {
		$check( false !== strpos( $result->getMessage(), 'ashbte_status=thanks' ), 'valid fast form submission is accepted' );
	}
	$check( 1 === $data->query( array( 'search' => 'Fast form reviewer', 'status' => 'pending' ) )['total'], 'a success notice for a fast submission requires a saved pending review' );

} finally {
	remove_filter( 'wp_redirect', $redirect, 1 );
	$_POST = $old_post;
	$_SERVER = $old_server;
	update_option( ASHBTE_SETTINGS_OPTION, $old_settings );
	delete_transient( $rate_key );
}

// Rating caches depend only on testimonials: other post types must not invalidate them.
$unrelated = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Unrelated cache post' ) );
$cache_token = get_option( ASHBTE_CACHE_OPTION );
wp_trash_post( $unrelated );
$check( $cache_token === get_option( ASHBTE_CACHE_OPTION ), 'trashing an unrelated post keeps cached rating summaries' );
wp_untrash_post( $unrelated );
$check( $cache_token === get_option( ASHBTE_CACHE_OPTION ), 'restoring an unrelated post keeps cached rating summaries' );
wp_delete_post( $unrelated, true );
$check( $cache_token === get_option( ASHBTE_CACHE_OPTION ), 'deleting an unrelated post keeps cached rating summaries' );
$cached_review = $data->save( array( 'author' => 'Cache token reviewer', 'content' => 'Cache token review.', 'rating' => 4, 'collections' => array( $collection['id'] ) ) );
foreach ( array( 'trashing' => 'wp_trash_post', 'restoring' => 'wp_untrash_post' ) as $label => $change ) {
	$cache_token = get_option( ASHBTE_CACHE_OPTION );
	$change( $cached_review );
	$check( $cache_token !== get_option( ASHBTE_CACHE_OPTION ), $label . ' a testimonial invalidates cached rating summaries' );
}
$cache_token = get_option( ASHBTE_CACHE_OPTION );
wp_delete_post( $cached_review, true );
$check( $cache_token !== get_option( ASHBTE_CACHE_OPTION ), 'deleting a testimonial invalidates cached rating summaries' );

if ( $failures ) {
	throw new RuntimeException( "Review regressions:\n" . implode( "\n", $failures ) );
}
fwrite( STDOUT, "OK: release review regressions passed\n" );
