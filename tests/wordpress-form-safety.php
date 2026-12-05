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
$proxy_headers = array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'HTTP_FORWARDED' );
$send = static function ( $fields, $ip = '192.0.2.201', $headers = array() ) use ( $base, $proxy_headers ) {
	// A null value leaves the field out of the request entirely.
	$_POST = array_filter( array_merge( $base, $fields ), static fn( $value ) => null !== $value );
	$_SERVER['REMOTE_ADDR'] = $ip;
	foreach ( $proxy_headers as $header ) {
		unset( $_SERVER[ $header ] );
	}
	foreach ( $headers as $header => $value ) {
		$_SERVER[ $header ] = $value;
	}
	try {
		ASHBTE_Form::instance()->handle();
	} catch ( ASHBTE_Form_Test_Redirect $result ) {
		return $result->getMessage();
	} finally {
		foreach ( $proxy_headers as $header ) {
			unset( $_SERVER[ $header ] );
		}
	}
	throw new RuntimeException( 'Missing form response' );
};
class ASHBTE_Form_Test_Ajax_End extends RuntimeException {}
$ajax_end = static function () {
	return static function () {
		throw new ASHBTE_Form_Test_Ajax_End();
	};
};
/** Call the public, cache-safe refresh endpoint the way the script does and decode its JSON. */
$refresh = static function ( $post ) use ( $ajax_end ) {
	$_POST = array_merge( array( 'action' => 'ashbte_public_nonce' ), $post );
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $ajax_end );
	ob_start();
	try {
		ASHBTE_Render::instance()->ajax_public_nonce();
	} catch ( ASHBTE_Form_Test_Ajax_End $end ) {
		unset( $end ); // wp_send_json() always ends the request.
	} finally {
		$output = (string) ob_get_clean();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', $ajax_end );
		$_POST = array();
	}
	$json = json_decode( $output, true );
	if ( ! is_array( $json ) || empty( $json['success'] ) ) {
		throw new RuntimeException( 'Form safety: refresh endpoint returned ' . $output );
	}
	return $json['data'];
};
$count = static function ( $search ) use ( $data ) {
	$found = 0;
	foreach ( array( 'any', 'trash' ) as $status ) {
		$found += (int) $data->query( array( 'search' => $search, 'status' => $status ) )['total'];
	}
	return $found;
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

	// Bots that fill the hidden field get the normal thanks response, and nothing is stored or counted.
	$ip = '192.0.2.203';
	$check( 'thanks' === $send( array( 'ashbte_website' => 'https://spam.example', 'content' => 'Honeypot spam review' ), $ip ), 'honeypot submission receives the normal thanks response' );
	$check( 0 === $count( 'Honeypot spam review' ), 'honeypot submission saves no review in any status' );
	$check( false === get_transient( 'ashbte_rate_' . substr( wp_hash( $ip ), 0, 16 ) ), 'honeypot submission does not use the rate budget' );

	// The rate limit keys on REMOTE_ADDR only; spoofable proxy headers cannot buy a new budget.
	$ip = '192.0.2.204';
	foreach ( range( 1, 5 ) as $i ) {
		$spoofed = array(
			'HTTP_X_FORWARDED_FOR' => '198.51.100.' . $i . ', 203.0.113.' . $i,
			'HTTP_X_REAL_IP'       => '198.51.100.' . ( 50 + $i ),
			'HTTP_CLIENT_IP'       => '198.51.100.' . ( 100 + $i ),
			'HTTP_FORWARDED'       => 'for=198.51.100.' . ( 150 + $i ),
		);
		$check( 'thanks' === $send( array( 'content' => 'Spoofed proxy review ' . $i ), $ip, $spoofed ), 'review within the shared budget is accepted' );
	}
	$check( 'limit' === $send( array( 'content' => 'Spoofed proxy sixth' ), $ip, array( 'HTTP_X_FORWARDED_FOR' => '198.51.100.99' ) ), 'a new X-Forwarded-For value with the same REMOTE_ADDR shares the rate limit' );
	$check( 'limit' === $send( array( 'content' => 'Spoofed proxy seventh' ), $ip ), 'the same REMOTE_ADDR without proxy headers shares the rate limit' );
	$check( 0 === $count( 'Spoofed proxy sixth' ) + $count( 'Spoofed proxy seventh' ), 'rate-limited reviews are not stored' );

	// After WordPress salts change, a cached form's signed target must be recoverable without a cache purge.
	$ip = '192.0.2.205';
	$html = do_shortcode( '[ashbte_form collection="' . (int) $col['id'] . '"]' );
	$check( (bool) preg_match( '/name="ashbte_target" value="([^"]+)"/', $html, $rendered_target ) && (bool) preg_match( '/name="ashbte_token" value="([^"]+)"/', $html, $rendered_token ), 'form renders a signed target' );
	$check( 'thanks' === $send( array( 'ashbte_target' => $rendered_target[1], 'ashbte_token' => $rendered_token[1], 'content' => 'Rendered form review' ), $ip ), 'rendered form token is accepted before the salts change' );
	$rotate = static function ( $salt ) {
		return $salt . '|rotated-for-test';
	};
	add_filter( 'salt', $rotate );
	try {
		$fresh = $refresh( array( 'targets' => array( $rendered_target[1] ) ) );
		$check( ! empty( $fresh['nonce'] ) && (bool) wp_verify_nonce( $fresh['nonce'], ASHBTE_Render::NONCE ), 'refresh returns a nonce valid under the new salts' );
		$check( 'expired' === $send( array( 'ashbte_nonce' => $fresh['nonce'], 'ashbte_target' => $rendered_target[1], 'ashbte_token' => $rendered_token[1], 'content' => 'Salt rotation review' ), $ip ), 'the cached signature itself is no longer valid after the salts change' );
		$token = $fresh['tokens'][ $rendered_target[1] ] ?? '';
		$check( '' !== $token && $token !== $rendered_token[1], 'refresh re-signs the cached form target' );
		$check( 'thanks' === $send( array( 'ashbte_nonce' => $fresh['nonce'], 'ashbte_target' => $rendered_target[1], 'ashbte_token' => $token, 'content' => 'Salt rotation review' ), $ip ), 'a cached form submits successfully with the re-signed target' );
		$check( 1 === $count( 'Salt rotation review' ), 'the recovered submission is saved once' );
		$check( 'expired' === $send( array( 'ashbte_nonce' => $fresh['nonce'], 'ashbte_target' => $col['id'] . ':777', 'ashbte_token' => $token, 'content' => 'Moved target review' ), $ip ), 'a re-signed token stays bound to its own target' );

		// Only well-formed targets for existing collections are signed, and the list is bounded.
		$hostile = $refresh( array( 'targets' => array( '999999999:0', 'not-a-target', $col['id'] . ':0:2', $col['id'] . ':0:1:1', array( 'nested' ), str_repeat( '9', 60 ) . ':0' ) ) );
		$check( empty( $hostile['tokens'] ), 'malformed or unknown targets are never signed' );
		// Re-signing never downgrades a form: a no-star (:0) or legacy target, which accepts a review
		// without a rating, is only signed for a collection with a recorded no-star form.
		$star_only = $data->save_collection( array( 'name' => 'Refresh star-only collection' ) );
		do_shortcode( '[ashbte_form collection="' . $star_only['id'] . '"]' );
		$modes = $refresh( array( 'targets' => array( $star_only['id'] . ':0:1', $star_only['id'] . ':0:0', $star_only['id'] . ':0' ) ) );
		$check( array( $star_only['id'] . ':0:1' ) === array_keys( $modes['tokens'] ), 'a star form target is re-signed, but never as a no-star or legacy target' );
		$no_form = $data->save_collection( array( 'name' => 'Refresh collection without a form' ) );
		$none = $refresh( array( 'targets' => array( $no_form['id'] . ':0:1', $no_form['id'] . ':0:0', $no_form['id'] . ':0' ) ) );
		$check( array() === $none['tokens'], 'a collection with no recorded review form gets no signed targets' );
		$mixed = $refresh( array( 'targets' => array( $col['id'] . ':0:1', $col['id'] . ':0:0', $col['id'] . ':0' ) ) );
		$check( 3 === count( $mixed['tokens'] ), 'a collection with a recorded no-star form still re-signs its no-star and legacy targets' );
		// Pages cached before a form was rendered again are known from the page index.
		$indexed = $data->save_collection( array( 'name' => 'Refresh indexed page collection' ) );
		$indexed_page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Indexed star form', 'post_content' => '[ashbte_form collection="' . $indexed['id'] . '"]' ) );
		$check( ',' . $indexed['id'] . ',' === get_post_meta( $indexed_page, '_ashbte_review_form_collections', true ), 'saving the page records its review form' );
		$from_index = $refresh( array( 'targets' => array( $indexed['id'] . ':0:1', $indexed['id'] . ':0:0', $indexed['id'] . ':0' ) ) );
		$check( array( $indexed['id'] . ':0:1' ) === array_keys( $from_index['tokens'] ), 'an indexed star form is re-signed only with stars' );
		wp_update_post( array( 'ID' => $indexed_page, 'post_content' => '[ashbte_form collection="' . $indexed['id'] . '" rating="0"]' ) );
		$from_index = $refresh( array( 'targets' => array( $indexed['id'] . ':0:0' ) ) );
		$check( array( $indexed['id'] . ':0:0' ) === array_keys( $from_index['tokens'] ), 'an indexed no-star form re-signs its no-star target' );
		wp_delete_post( $indexed_page, true );
		$private = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'private', 'post_title' => 'Private product stand-in' ) );
		$public  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Public product stand-in' ) );
		$scoped  = $refresh( array( 'targets' => array( $col['id'] . ':' . $private, $col['id'] . ':' . $public, $col['id'] . ":0\n" ) ) );
		$check( array( $col['id'] . ':' . $public ) === array_keys( $scoped['tokens'] ), 'only targets a public page could render are signed' );
		wp_delete_post( $private, true );
		wp_delete_post( $public, true );
		$extra = array();
		foreach ( range( 1, 24 ) as $i ) {
			$bound   = $data->save_collection( array( 'name' => 'Refresh bound ' . $i ) )['id'];
			do_shortcode( '[ashbte_form collection="' . $bound . '" rating="0"]' );
			$extra[] = $bound . ':0';
		}
		$many = $refresh( array( 'targets' => $extra ) );
		$check( 20 === count( $many['tokens'] ), 'one refresh signs a bounded number of targets' );
		$plain = $refresh( array() );
		$check( ! empty( $plain['nonce'] ) && array() === $plain['tokens'], 'a refresh without targets still returns a nonce' );
	} finally {
		remove_filter( 'salt', $rotate );
	}
} finally {
	remove_filter( 'wp_redirect', $redirect, 1 );
	update_option( ASHBTE_SETTINGS_OPTION, $old_settings );
	$_POST = array();
	$_GET  = array();
	unset( $_SERVER['REMOTE_ADDR'] );
}
fwrite( STDOUT, "OK: public form validation, retries, honeypot, proxy-header rate limit and salt-rotation recovery passed\n" );
