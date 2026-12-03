<?php
/** Disposable WordPress integration regression for public form input/retries. */
if ( ! defined( 'ABSPATH' ) || ! class_exists( 'ASHBTE_Form' ) ) {
	exit( 1 );
}
class ASHBTE_Form_Test_Redirect extends RuntimeException {}
$redirect = static function ( $url ) {
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	throw new ASHBTE_Form_Test_Redirect( $query['ashbte_status'] ?? 'missing' );
};
add_filter( 'wp_redirect', $redirect, 1 );
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Form safety: ' . $message );
	}
};
$old_settings = get_option( ASHBTE_SETTINGS_OPTION );
update_option( ASHBTE_SETTINGS_OPTION, array( 'notify_email' => '' ) );
$data = ASHBTE_Data::instance();
$col = $data->save_collection( array( 'name' => 'Safe submissions' ) );
$target = $col['id'] . ':0';
$time = time();
$base = array( 'ashbte_nonce' => wp_create_nonce( ASHBTE_Render::NONCE ), 'ashbte_target' => $target, 'ashbte_token' => $time . '.' . substr( wp_hash( 'ashbte_form|' . $time . '|' . $target ), 0, 20 ), 'author' => 'Safety reviewer', 'email' => 'safe@example.test', 'content' => 'A valid personal review.', 'rating' => '5', 'consent' => '1' );
$send = static function ( $fields, $ip = '192.0.2.201' ) use ( $base ) {
	// A null value leaves the field out of the request entirely.
	$_POST = array_filter( array_merge( $base, $fields ), static fn( $value ) => null !== $value );
	$_SERVER['REMOTE_ADDR'] = $ip;
	try {
		ASHBTE_Form::instance()->handle();
	} catch ( ASHBTE_Form_Test_Redirect $result ) {
		return $result->getMessage();
	}
	throw new RuntimeException( 'Missing form response' );
};
try {
	$check( 'expired' === $send( array( 'ashbte_nonce' => '' ) ), 'missing nonce is rejected' );
	$check( 'expired' === $send( array( 'ashbte_nonce' => 'not-a-nonce' ) ), 'invalid nonce is rejected' );
	$check( 'expired' === $send( array( 'ashbte_nonce' => wp_create_nonce( 'ashbte_other_action' ) ) ), 'nonce for another action is rejected' );
	foreach ( array( 'ashbte_form', 'ashbte_target', 'ashbte_token', 'author', 'email', 'content', 'rating', 'consent', 'company' ) as $field ) {
		$check( 'invalid' === $send( array( $field => array( 'malformed' ) ) ), 'array rejected for ' . $field );
	}
	foreach ( array( 'author' => 120, 'email' => 190, 'role' => 120, 'company' => 120, 'location' => 120, 'headline' => 160, 'content' => 5000 ) as $field => $limit ) {
		$check( 'invalid' === $send( array( $field => str_repeat( 'x', $limit + 1 ) ) ), 'server enforces length of ' . $field );
	}
	foreach ( array( '6', '-1', '2.5', 'five' ) as $rating ) {
		$check( 'invalid' === $send( array( 'rating' => $rating ) ), 'invalid rating rejected' );
	}
	$check( 'invalid' === $send( array( 'consent' => 'false' ) ), 'consent requires exact opt-in' );
	$check( 0 === $data->query( array( 'collection' => $col['id'], 'status' => 'pending' ) )['total'], 'invalid input never creates reviews' );
	$check( 'thanks' === $send( array() ), 'valid review is accepted immediately' );
	$check( 'thanks' === $send( array() ), 'exact retry receives success' );
	$check( 1 === $data->query( array( 'collection' => $col['id'], 'status' => 'pending' ) )['total'], 'exact retry does not duplicate the review' );
	foreach ( range( 2, 5 ) as $i ) {
		$check( 'thanks' === $send( array( 'content' => 'Distinct review ' . $i ) ), 'new reviews within rate budget are accepted' );
	}
	$check( 'limit' === $send( array( 'content' => 'Sixth new review' ) ), 'sixth new review is rejected' );
	$check( 'thanks' === $send( array() ), 'retry stays successful after rate budget is exhausted' );
	$check( 5 === $data->query( array( 'collection' => $col['id'], 'status' => 'pending' ) )['total'], 'only five distinct reviews were stored' );
	$ip = '192.0.2.202';
	$lock = 'ashbte_submit_lock_' . substr( wp_hash( $ip ), 0, 16 );
	add_option( $lock, ( time() + 30 ) . ':another-worker', '', false );
	// A second worker may have cached absence before another worker acquired the lease.
	wp_cache_set( 'notoptions', array( $lock => true ), 'options' );
	$check( 'busy' === $send( array( 'content' => 'Contended review' ), $ip ), 'contended request gives an honest retry response' );
	delete_option( $lock );
	add_option( $lock, ( time() - 60 ) . ':expired-worker', '', false );
	$check( 'thanks' === $send( array( 'content' => 'Recovered review' ), $ip ), 'expired lease recovers' );
	$check( false === get_option( $lock ), 'lease is removed after saving' );
	$block_save = static fn() => true;
	add_filter( 'wp_insert_post_empty_content', $block_save );
	$check( 'error' === $send( array( 'content' => 'Temporarily failed review' ), $ip ), 'save failure is reported without success' );
	remove_filter( 'wp_insert_post_empty_content', $block_save );
	$check( false === get_option( $lock ), 'save failure releases its lease' );
	$check( 'thanks' === $send( array( 'content' => 'Temporarily failed review' ), $ip ), 'failed save can be retried successfully' );

	// Star rating: required whenever the rendered form shows stars; never stored when it does not.
	$render = static function ( $atts = '' ) use ( $col ) {
		$html = do_shortcode( '[ashbte_form collection="' . $col['id'] . '"' . $atts . ']' );
		preg_match( '/name="ashbte_target" value="([^"]*)"/', $html, $target_match );
		preg_match( '/name="ashbte_token" value="([^"]*)"/', $html, $token_match );
		return array(
			'html'   => $html,
			'fields' => array(
				'ashbte_target' => html_entity_decode( $target_match[1] ?? '' ),
				'ashbte_token'  => html_entity_decode( $token_match[1] ?? '' ),
			),
		);
	};
	$pending_by = static function ( $author ) use ( $data, $col ) {
		return $data->query( array( 'collection' => $col['id'], 'status' => 'pending', 'search' => $author ) )['items'];
	};
	$stars = $render();
	$check( '' !== $stars['fields']['ashbte_token'], 'star form renders a signed token' );
	$check( 5 === preg_match_all( '/<input type="radio"[^>]*name="rating"[^>]*\srequired/', $stars['html'] ), 'every star radio is required' );
	$check( 0 === preg_match( '/<input type="radio"[^>]*name="rating"[^>]*checked/', $stars['html'] ), 'no star is preselected, so the visitor must choose one' );
	$check( 1 === preg_match( '/<fieldset[^>]*class="ashbte-form__rating"[^>]*aria-required="true"/', $stars['html'] ), 'star group is announced as required' );
	$check( 1 === preg_match( '/<fieldset[^>]*class="ashbte-form__rating"[^>]*aria-describedby="([^"]+)"/', $stars['html'], $described ) && false !== strpos( $stars['html'], 'id="' . $described[1] . '"' ), 'star group points at its error message element' );
	$stars_ip = '192.0.2.211';
	$check( 'rating' === $send( array_merge( $stars['fields'], array( 'rating' => null, 'author' => 'Missing rating reviewer' ) ), $stars_ip ), 'stars shown and no rating is rejected with the rating error' );
	$check( array() === $pending_by( 'Missing rating reviewer' ), 'a missing rating saves no pending review' );
	foreach ( array( '', '0', '6', 'x' ) as $rating ) {
		$check( 'rating' === $send( array_merge( $stars['fields'], array( 'rating' => $rating, 'author' => 'Bad rating reviewer' ) ), $stars_ip ), 'stars shown and rating "' . $rating . '" is rejected with the rating error' );
	}
	foreach ( array( '-1', '2.5', 'five', '10' ) as $rating ) {
		$check( 'thanks' !== $send( array_merge( $stars['fields'], array( 'rating' => $rating, 'author' => 'Bad rating reviewer' ) ), $stars_ip ), 'stars shown and rating "' . $rating . '" is rejected' );
	}
	$check( array() === $pending_by( 'Bad rating reviewer' ), 'invalid ratings save no pending review' );
	// A fresh collection keeps the first rendered form ID predictable for the no-JavaScript notice.
	$notice_col = $data->save_collection( array( 'name' => 'Rating notice submissions' ) );
	$_GET = array( 'ashbte_notice' => wp_create_nonce( 'ashbte_form_status' ), 'ashbte_status' => 'rating', 'ashbte_form' => 'ashbte-form-' . $notice_col['id'] );
	$notice = do_shortcode( '[ashbte_form collection="' . $notice_col['id'] . '"]' );
	$_GET = array();
	$check( false !== strpos( $notice, 'role="alert"' ) && false !== strpos( $notice, esc_html__( 'Choose a star rating from 1 to 5.', 'ashbi-testimonials' ) ), 'the rating error is shown as a translatable alert without JavaScript' );
	foreach ( array( '1', '3', '5' ) as $rating ) {
		$check( 'thanks' === $send( array_merge( $stars['fields'], array( 'rating' => $rating, 'author' => 'Rated reviewer ' . $rating ) ), $stars_ip ), 'stars shown and rating ' . $rating . ' is accepted' );
		$saved = $pending_by( 'Rated reviewer ' . $rating );
		$check( 1 === count( $saved ) && (int) $rating === $saved[0]['rating'], 'rating ' . $rating . ' is stored on the pending review' );
	}
	$tampered = $stars['fields'];
	$tampered['ashbte_target'] = preg_replace( '/:1$/', ':0', $tampered['ashbte_target'] );
	$check( $tampered['ashbte_target'] !== $stars['fields']['ashbte_target'], 'star form target carries its rating mode' );
	$check( 'expired' === $send( array_merge( $tampered, array( 'rating' => null, 'author' => 'Tampered rating reviewer' ) ), '192.0.2.212' ), 'switching a star form to no-star mode breaks its signature' );
	$plain = $render( ' rating="0"' );
	$check( false === strpos( $plain['html'], 'name="rating"' ), 'form without stars renders no rating field' );
	$plain_ip = '192.0.2.213';
	$check( 'thanks' === $send( array_merge( $plain['fields'], array( 'rating' => null, 'author' => 'Unrated reviewer' ) ), $plain_ip ), 'stars hidden and no rating is accepted' );
	$saved = $pending_by( 'Unrated reviewer' );
	$check( 1 === count( $saved ) && 0 === $saved[0]['rating'], 'stars hidden saves the review without a rating' );
	$check( 'thanks' === $send( array_merge( $plain['fields'], array( 'rating' => '4', 'author' => 'Injected rating reviewer' ) ), $plain_ip ), 'stars hidden ignores a posted rating' );
	$saved = $pending_by( 'Injected rating reviewer' );
	$check( 1 === count( $saved ) && 0 === $saved[0]['rating'], 'stars hidden never stores a posted rating' );
} finally {
	remove_filter( 'wp_redirect', $redirect, 1 );
	update_option( ASHBTE_SETTINGS_OPTION, $old_settings );
	$_POST = array();
	$_GET  = array();
}
fwrite( STDOUT, "OK: public form validation and retries passed\n" );
