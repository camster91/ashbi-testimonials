<?php
/** Permission regressions; run with wp eval-file on disposable WordPress. */
if ( ! defined( 'ABSPATH' ) || ! class_exists( 'ASHBTE_Admin' ) ) {
	exit( 1 );
}
if ( ! defined( 'DOING_AJAX' ) ) {
	define( 'DOING_AJAX', true );
}
class ASHBTE_Permissions_Response extends RuntimeException {}
$die_handler = static function () {
	return static function ( $message = '' ) {
		throw new ASHBTE_Permissions_Response( is_wp_error( $message ) ? $message->get_error_message() : (string) $message );
	};
};
add_filter( 'wp_die_ajax_handler', $die_handler );
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Permissions: ' . $message );
	}
};
$admin = ASHBTE_Admin::instance();
/** A nonce for $action: valid, missing, invalid, stale (two days old) or minted for another user ID. */
$nonce_value = static function ( $action, $mode ) {
	if ( 'missing' === $mode ) {
		return null;
	}
	if ( 'invalid' === $mode ) {
		return 'invalid';
	}
	if ( is_int( $mode ) ) {
		$previous = get_current_user_id();
		wp_set_current_user( $mode );
		$value = wp_create_nonce( $action );
		wp_set_current_user( $previous );
		return $value;
	}
	if ( 'stale' === $mode ) {
		$uid = get_current_user_id();
		$tick = wp_nonce_tick( $action ) - 4;
		return substr( wp_hash( $tick . '|' . $action . '|' . $uid . '|' . wp_get_session_token(), 'nonce' ), -12, 10 );
	}
	return wp_create_nonce( $action );
};
$call = static function ( $object, $method, $post = array(), $nonce = 'valid' ) use ( $nonce_value ) {
	$old_post = $_POST;
	$old_request = $_REQUEST;
	$_POST = $post;
	$value = $nonce_value( 'public' === $nonce ? ASHBTE_Render::NONCE : 'ashbte_admin', 'public' === $nonce ? 'valid' : $nonce );
	if ( null !== $value ) {
		$_POST['nonce'] = $value;
	}
	$_REQUEST = $_POST;
	$message = '';
	ob_start();
	try {
		$object->$method();
	} catch ( ASHBTE_Permissions_Response $end ) {
		$message = $end->getMessage();
	} finally {
		$output = ob_get_clean();
		$_POST = $old_post;
		$_REQUEST = $old_request;
	}
	return array( 'json' => json_decode( $output, true ), 'message' => $message, 'output' => $output );
};
/** Call an admin-post handler (check_admin_referer reads _wpnonce). Redirects end the call like wp_die. */
$admin_post = static function ( callable $handler, $action, $nonce = 'valid', $get = array(), $post = array() ) use ( $nonce_value ) {
	$saved = array( $_GET, $_POST, $_REQUEST );
	$_GET = $get;
	$_POST = $post;
	$value = $nonce_value( $action, $nonce );
	if ( null !== $value ) {
		$_POST['_wpnonce'] = $value;
	}
	$_REQUEST = array_merge( $_GET, $_POST );
	$out = array( 'return' => null, 'message' => '' );
	ob_start();
	try {
		$out['return'] = $handler();
	} catch ( ASHBTE_Permissions_Response $end ) {
		$out['message'] = $end->getMessage();
	} finally {
		ob_end_clean();
		list( $_GET, $_POST, $_REQUEST ) = $saved;
	}
	return $out;
};
$stop_redirect = static function ( $location ) {
	throw new ASHBTE_Permissions_Response( 'redirect:' . $location );
};
$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
$administrator = (int) $admins[0]->ID;
$users = array( 'visitor' => 0 );
$fixture_roles = array( 'subscriber', 'author', 'editor' );
if ( get_role( 'shop_manager' ) ) {
	$fixture_roles[] = 'shop_manager';
}
foreach ( $fixture_roles as $role ) {
	$id = wp_insert_user( array( 'user_login' => 'ashbte_permissions_' . $role, 'user_pass' => wp_generate_password(), 'role' => $role ) );
	$check( ! is_wp_error( $id ), 'create ' . $role . ' fixture' );
	$users[ $role ] = $id;
}
wp_set_current_user( $administrator );
$data = ASHBTE_Data::instance();
$review = $data->save( array( 'author' => 'Permission reviewer', 'content' => 'Public permission fixture', 'email' => 'PRIVATE-EMAIL@example.test', 'rating' => 5 ) );
$pending = $data->save( array( 'author' => 'Pending identity', 'content' => 'PRIVATE PENDING REVIEW TEXT', 'rating' => 1, 'status' => 'pending' ) );
$post = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Original unrelated page', 'post_status' => 'publish' ) );
$methods = array( 'ajax_list', 'ajax_get', 'ajax_save', 'ajax_delete', 'ajax_bulk', 'ajax_collection_save', 'ajax_collection_delete', 'ajax_search_posts', 'ajax_import', 'ajax_preview' );
foreach ( array( 'visitor', 'subscriber', 'author' ) as $role ) {
	wp_set_current_user( $users[ $role ] );
	foreach ( $methods as $method ) {
		$result = $call( $admin, $method, array( 'id' => $review ) );
		$check( isset( $result['json']['success'] ) && false === $result['json']['success'], $role . ' rejected by ' . $method );
	}
	foreach ( array( 'save_settings' ) as $method ) {
		$result = $call( $admin, $method );
		$check( false !== strpos( $result['message'], 'permission' ), $role . ' rejected by ' . $method );
	}
	$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export' );
	$check( null === $result['return'] && false !== strpos( $result['message'], 'permission' ), $role . ' rejected by export' );
}
wp_set_current_user( $administrator );
foreach ( array( 'missing', 'invalid' ) as $nonce ) {
	foreach ( $methods as $method ) {
		$result = $call( $admin, $method, array( 'id' => $review ), $nonce );
		$check( '-1' === $result['message'], $nonce . ' nonce rejected by ' . $method );
	}
}
wp_set_current_user( $users['editor'] );
$result = $call( $admin, 'ajax_get', array( 'id' => $review ) );
$check( true === $result['json']['success'] && 'Permission reviewer' === $result['json']['data']['author'], 'editor can read reviews' );
$result = $call( $admin, 'ajax_save', array( 'item' => wp_json_encode( array( 'id' => $review, 'author' => 'Editor update', 'rating' => 4 ) ) ) );
$check( true === $result['json']['success'] && 'Editor update' === get_post( $review )->post_title, 'editor can save reviews' );
$result = $call( $admin, 'save_settings' );
$check( false !== strpos( $result['message'], 'permission' ), 'editor cannot change administrator settings' );
$result = $call( $admin, 'ajax_save', array( 'item' => wp_json_encode( array( 'id' => $post, 'author' => 'Injected title', 'rating' => 5 ) ) ) );
$check( false === $result['json']['success'] && 'Original unrelated page' === get_post( $post )->post_title, 'review save cannot mutate another post type' );
$call( $admin, 'ajax_delete', array( 'ids' => wp_json_encode( array( $post ) ) ) );
$check( 'publish' === get_post_status( $post ), 'review trash cannot mutate another post type' );
$public_second = $data->save( array( 'author' => 'Second public reviewer', 'content' => 'Second public permission text', 'email' => 'PRIVATE-EMAIL@example.test', 'rating' => 5 ) );
wp_set_current_user( 0 );
$result = $call( ASHBTE_Shortcode::instance(), 'ajax_load_more', array( 'page' => '2', 'atts' => wp_json_encode( array( 'ids' => "$review,$pending,$public_second", 'limit' => 1, 'show' => 'email,content' ) ) ), 'public' );
$check( true === $result['json']['success'] && false !== strpos( $result['json']['data']['html'], 'Second public permission text' ) && false === strpos( $result['output'], 'PRIVATE PENDING REVIEW TEXT' ) && false === strpos( $result['output'], 'PRIVATE-EMAIL' ), 'anonymous load-more excludes unpublished text and email' );

$denied = $call( ASHBTE_Shortcode::instance(), 'ajax_load_more', array( 'page' => '2', 'atts' => wp_json_encode( array( 'ids' => "$review,$public_second", 'limit' => 1 ) ) ), 'missing' );
$check( true !== ( $denied['json']['success'] ?? null ) && false === strpos( $denied['output'], 'Second public permission text' ), 'load-more without a nonce is rejected' );
$old_get = $_GET;
$_GET = array( 'collection' => 'all' );
$check( '' === ASHBTE_Admin::nav_arg( 'collection' ), 'admin navigation argument without a nonce is ignored' );
$_GET['_ashbte_nav'] = wp_create_nonce( ASHBTE_Admin::NAV_NONCE );
$check( '' === ASHBTE_Admin::nav_arg( 'collection' ), 'admin navigation argument is ignored for users who cannot manage testimonials' );
wp_set_current_user( $administrator );
$_GET = array( 'collection' => 'all', '_ashbte_nav' => wp_create_nonce( ASHBTE_Admin::NAV_NONCE ) );
$check( 'all' === ASHBTE_Admin::nav_arg( 'collection' ), 'signed admin navigation argument is honoured for managers' );
wp_set_current_user( 0 );
$_GET = $old_get;

$bad_public = ASHBTE_Shortcode::instance()->public_page( wp_json_encode( array( 'status' => 'pending', 'post_status' => 'any' ) ), '2' );
$check( is_wp_error( $bad_public ), 'public status injection is rejected before querying' );

// A custom testimonial capability does not grant access to private pages.
wp_set_current_user( $administrator );
$picker_ids = array();
foreach ( array( 'publish', 'private', 'draft', 'password' ) as $visibility ) {
	$picker_ids[ $visibility ] = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'ASHBTE picker permission ' . $visibility, 'post_status' => 'password' === $visibility ? 'publish' : $visibility, 'post_password' => 'password' === $visibility ? 'secret' : '', 'post_author' => $administrator ) );
}
$custom_cap = static fn() => 'read';
add_filter( 'ashbte_capability', $custom_cap );
// WooCommerce limits the picker to products; this section is about page visibility.
$picker_types = static fn() => array( 'page' );
add_filter( 'ashbte_reviewable_post_types', $picker_types );
wp_set_current_user( $users['subscriber'] );
$result = $call( $admin, 'ajax_search_posts', array( 'q' => 'ASHBTE picker permission' ) );
$found = array_map( 'intval', array_column( $result['json']['data'], 'id' ) );
$check( in_array( $picker_ids['publish'], $found, true ), 'custom testimonial manager can find public pages' );
foreach ( array( 'private', 'draft', 'password' ) as $visibility ) {
	$check( ! in_array( $picker_ids[ $visibility ], $found, true ), 'custom testimonial manager cannot discover ' . $visibility . ' page titles' );
}
wp_set_current_user( $administrator );
$result = $call( $admin, 'ajax_search_posts', array( 'q' => 'ASHBTE picker permission' ) );
$check( 4 === count( $result['json']['data'] ), 'administrators retain private picker entries' );
remove_filter( 'ashbte_capability', $custom_cap );
remove_filter( 'ashbte_reviewable_post_types', $picker_types );
fwrite( STDOUT, "OK: management permission regressions passed\n" );

/*
 * T06 role/object matrix: data portability (export, import) and settings are administrator-only
 * (manage_options on this site). Editors and shop managers keep ordinary review read/save.
 */
$editor_like = array_values( array_intersect( array( 'editor', 'shop_manager' ), $fixture_roles ) );
$old_settings = get_option( ASHBTE_SETTINGS_OPTION );
$import_rows = static fn( $author ) => wp_json_encode( array( array( 'author' => $author, 'content' => 'Imported by permission fixture', 'rating' => 4 ) ) );
$titled = static fn( $title ) => get_posts( array( 'post_type' => ASHBTE_Data::POST_TYPE, 'post_status' => 'any', 'title' => $title, 'fields' => 'ids', 'numberposts' => 5 ) );
foreach ( $editor_like as $index => $role ) {
	wp_set_current_user( $users[ $role ] );
	$result = $call( $admin, 'ajax_list', array( 'collection' => 0 ) );
	$check( true === $result['json']['success'], $role . ' can list reviews' );
	$result = $call( $admin, 'ajax_save', array( 'item' => wp_json_encode( array( 'id' => $review, 'author' => 'Saved by ' . $role, 'rating' => 5 ) ) ) );
	$check( true === $result['json']['success'] && 'Saved by ' . $role === get_post( $review )->post_title, $role . ' can save reviews' );
	$result = $call( $admin, 'ajax_import', array( 'rows' => $import_rows( 'Import by ' . $role ), 'file' => str_pad( (string) ( $index + 1 ), 16, '0', STR_PAD_LEFT ), 'offset' => '0' ) );
	$check( false === ( $result['json']['success'] ?? null ) && ! $titled( 'Import by ' . $role ), $role . ' cannot import reviews' );
	$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export' );
	$check( null === $result['return'] && false !== strpos( $result['message'], 'permission' ), $role . ' cannot export reviewer emails' );
	$result = $admin_post( array( $admin, 'save_settings' ), 'ashbte_save_settings', 'valid', array(), array( 'accent' => '#000001' ) );
	$check( false !== strpos( $result['message'], 'permission' ) && get_option( ASHBTE_SETTINGS_OPTION ) === $old_settings, $role . ' cannot change plugin settings' );
	$result = $admin_post( array( 'ASHBTE_Presets', 'handle' ), 'ashbte_presets', 'valid', array(), array( 'operation' => 'export' ) );
	$check( false !== strpos( $result['message'], 'permission' ), $role . ' cannot transfer design presets' );
}
fwrite( STDOUT, 'OK: ' . implode( ', ', $editor_like ) . " keep review read/save but cannot import, export or change settings\n" );

// Administrators can import and export, and every privileged handler rejects bad nonces.
wp_set_current_user( $administrator );
$result = $call( $admin, 'ajax_import', array( 'rows' => $import_rows( 'Import by administrator' ), 'file' => 'fedcba9876543210', 'offset' => '0' ) );
$check( true === $result['json']['success'] && 1 === $result['json']['data']['created'] && $titled( 'Import by administrator' ), 'administrator can import reviews' );
$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export' );
$check( is_array( $result['return'] ) && 0 === $result['return']['collection'], 'administrator can export all reviews' );
$category = wp_insert_term( 'ASHBTE unrelated category', 'category' );
$check( ! is_wp_error( $category ), 'create unrelated category fixture' );
$category = (int) $category['term_id'];
$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export', 'valid', array( 'collection' => (string) $category ) );
$check( null === $result['return'] && false !== strpos( $result['message'], 'not found' ), 'export rejects a term from another taxonomy' );
add_filter( 'wp_redirect', $stop_redirect );
$result = $admin_post( array( $admin, 'save_settings' ), 'ashbte_save_settings', 'valid', array(), array( 'schema' => '1', 'accent' => '#123456' ) );
$check( 0 === strpos( $result['message'], 'redirect:' ) && '#123456' === ashbte_settings()['accent'], 'administrator can change settings' );
if ( ! ASHBTE_WooCommerce::active() ) {
	// The WooCommerce controls are not shown while WooCommerce is inactive, so saving must keep them.
	update_option( ASHBTE_SETTINGS_OPTION, array_merge( ashbte_settings(), array( 'woo_tab' => '1', 'woo_collection' => '42', 'review_requests' => '1' ) ), false );
	$result = $admin_post( array( $admin, 'save_settings' ), 'ashbte_save_settings', 'valid', array(), array( 'schema' => '1', 'accent' => '#123457' ) );
	$kept = ashbte_settings();
	$check( 0 === strpos( $result['message'], 'redirect:' ) && '#123457' === $kept['accent'], 'settings save while WooCommerce is inactive' );
	$check( '1' === $kept['woo_tab'] && '42' === $kept['woo_collection'] && '1' === $kept['review_requests'], 'saving settings while WooCommerce is inactive keeps the WooCommerce tab, collection and reminder choices' );
}
update_option( ASHBTE_SETTINGS_OPTION, $old_settings, false );
foreach ( array( 'missing', 'invalid', 'stale', $users['editor'] ) as $mode ) {
	$label = is_int( $mode ) ? 'another user\'s' : $mode;
	foreach ( array( 'ajax_get', 'ajax_save', 'ajax_import', 'ajax_bulk' ) as $method ) {
		$result = $call( $admin, $method, array( 'id' => $review ), $mode );
		$check( '-1' === $result['message'], $label . ' nonce rejected by ' . $method );
	}
	$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export', $mode );
	$check( null === $result['return'] && false !== strpos( $result['message'], 'expired' ), $label . ' nonce rejected by export' );
	$result = $admin_post( array( $admin, 'save_settings' ), 'ashbte_save_settings', $mode, array(), array( 'accent' => '#000002' ) );
	$check( 0 !== strpos( $result['message'], 'redirect:' ) && get_option( ASHBTE_SETTINGS_OPTION ) === $old_settings, $label . ' nonce rejected by settings' );
	$result = $admin_post( array( 'ASHBTE_Presets', 'handle' ), 'ashbte_presets', $mode, array(), array( 'operation' => 'delete', 'preset_key' => 'x' ) );
	$check( 0 !== strpos( $result['message'], 'redirect:' ), $label . ' nonce rejected by presets' );
}
remove_filter( 'wp_redirect', $stop_redirect );
fwrite( STDOUT, "OK: administrators import/export; missing, invalid, stale and other-user nonces are rejected\n" );

// Capability filters: WordPress capabilities decide; the testimonial capability never grants data portability.
$editor_id = $users['editor'];
$grant = static function ( $allcaps, $caps, $args, $user ) use ( $editor_id ) {
	if ( (int) $user->ID === $editor_id ) {
		$allcaps['manage_options'] = true;
	}
	return $allcaps;
};
add_filter( 'user_has_cap', $grant, 10, 4 );
wp_set_current_user( $editor_id );
$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export' );
$check( is_array( $result['return'] ), 'a capability filter granting manage_options allows export' );
remove_filter( 'user_has_cap', $grant, 10 );
// map_meta_cap also applies to multisite super administrators, unlike user_has_cap.
$revoke = static function ( $caps, $cap, $user_id ) use ( $administrator ) {
	return 'manage_options' === $cap && (int) $user_id === $administrator ? array( 'do_not_allow' ) : $caps;
};
add_filter( 'map_meta_cap', $revoke, 10, 3 );
wp_set_current_user( $administrator );
$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export' );
$check( null === $result['return'] && false !== strpos( $result['message'], 'permission' ), 'removing manage_options blocks export' );
$result = $call( $admin, 'ajax_import', array( 'rows' => $import_rows( 'Import without manage_options' ), 'file' => 'aaaaaaaaaaaaaaaa', 'offset' => '0' ) );
$check( false === ( $result['json']['success'] ?? null ) && ! $titled( 'Import without manage_options' ), 'removing manage_options blocks import' );
$result = $call( $admin, 'ajax_get', array( 'id' => $review ) );
$check( true === $result['json']['success'], 'removing manage_options keeps ordinary review access' );
remove_filter( 'map_meta_cap', $revoke, 10 );
add_filter( 'ashbte_capability', $custom_cap );
wp_set_current_user( $users['subscriber'] );
$result = $call( $admin, 'ajax_get', array( 'id' => $review ) );
$check( true === $result['json']['success'], 'ashbte_capability can delegate review access' );
$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export' );
$check( null === $result['return'], 'ashbte_capability never grants export' );
$result = $call( $admin, 'ajax_import', array( 'rows' => $import_rows( 'Import by delegated subscriber' ), 'file' => 'bbbbbbbbbbbbbbbb', 'offset' => '0' ) );
$check( false === ( $result['json']['success'] ?? null ) && ! $titled( 'Import by delegated subscriber' ), 'ashbte_capability never grants import' );
remove_filter( 'ashbte_capability', $custom_cap );
$deny = static fn() => 'do_not_allow';
add_filter( 'ashbte_capability', $deny );
wp_set_current_user( $administrator );
$result = $call( $admin, 'ajax_get', array( 'id' => $review ) );
$check( false === $result['json']['success'], 'a site can withdraw review management from administrators' );
$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export' );
$check( null === $result['return'], 'withdrawn review management also blocks export' );
remove_filter( 'ashbte_capability', $deny );
fwrite( STDOUT, "OK: capability filters grant and remove access as documented\n" );

// Object IDs from other post types and taxonomies are never read or changed through review handlers.
$page_id = $post;
$result = $call( $admin, 'ajax_get', array( 'id' => $page_id ) );
$check( false === $result['json']['success'] && false === strpos( $result['output'], 'Original unrelated page' ), 'review read rejects another post type' );
foreach ( array( array( 'status', 'draft' ), array( 'featured', '1' ), array( 'purge', '' ), array( 'add_collection', '1' ) ) as $bulk ) {
	$result = $call( $admin, 'ajax_bulk', array( 'ids' => wp_json_encode( array( $page_id ) ), 'bulk' => $bulk[0], 'value' => $bulk[1] ) );
	$check( 0 === $result['json']['data']['updated'] && 'publish' === get_post_status( $page_id ) && '' === get_post_meta( $page_id, ASHBTE_Data::META['featured'], true ), 'bulk ' . $bulk[0] . ' cannot mutate another post type' );
}
$result = $call( $admin, 'ajax_bulk', array( 'ids' => wp_json_encode( array( $review ) ), 'bulk' => 'add_collection', 'value' => (string) $category ) );
$check( ! has_term( $category, 'category', $review ) && ! wp_get_object_terms( $review, ASHBTE_Data::TAXONOMY ), 'bulk collection assignment ignores another taxonomy' );
$result = $call( $admin, 'ajax_collection_save', array( 'collection' => wp_json_encode( array( 'id' => $category, 'name' => 'Hijacked category' ) ) ) );
$check( false === $result['json']['success'] && 'ASHBTE unrelated category' === get_term( $category, 'category' )->name, 'collection save cannot rename another taxonomy term' );
$result = $call( $admin, 'ajax_collection_delete', array( 'id' => $category ) );
$check( false === $result['json']['success'] && get_term( $category, 'category' ) instanceof WP_Term, 'collection delete rejects another taxonomy term' );
fwrite( STDOUT, "OK: foreign post and term IDs are rejected\n" );

// Anonymous output: no route, JSON-LD or block preview exposes emails or unpublished reviews.
$software = $data->save_collection( array( 'name' => 'ASHBTE permission software', 'type' => 'software' ) );
$data->save( array( 'author' => 'Schema reviewer', 'content' => 'Public schema text', 'email' => 'SCHEMA-SECRET@example.test', 'rating' => 5, 'origin' => 'direct', 'collections' => array( $software['id'] ) ) );
$data->save( array( 'author' => 'Schema pending', 'content' => 'PENDING SCHEMA TEXT', 'email' => 'PENDING-SECRET@example.test', 'rating' => 1, 'origin' => 'direct', 'status' => 'pending', 'collections' => array( $software['id'] ) ) );
// Earlier suites in the same job may have switched structured data off.
update_option( ASHBTE_SETTINGS_OPTION, array_merge( is_array( $old_settings ) ? $old_settings : array(), array( 'schema' => '1' ) ), false );
wp_set_current_user( 0 );
$html = ASHBTE_Shortcode::instance()->testimonials( array( 'collection' => (string) $software['id'], 'summary' => '1', 'show' => 'email,avatar,rating,date,source,product,verified,location' ) );
ob_start();
ASHBTE_Render::instance()->print_schema();
$schema = ob_get_clean();
$check( false !== strpos( $html, 'Public schema text' ) && false !== strpos( $schema, 'SoftwareApplication' ), 'anonymous fixture renders cards and JSON-LD' );
update_option( ASHBTE_SETTINGS_OPTION, $old_settings, false );
foreach ( array( 'SCHEMA-SECRET', 'PENDING-SECRET', 'PENDING SCHEMA TEXT', '@example.test' ) as $secret ) {
	$check( false === strpos( $html . $schema, $secret ), 'anonymous shortcode and JSON-LD omit ' . $secret );
}
$routes = array_keys( rest_get_server()->get_routes() );
$check( ! preg_grep( '/ashbte/', $routes ), 'no plugin REST routes expose testimonials' );
$check( 404 === rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . ASHBTE_Data::POST_TYPE ) )->get_status(), 'testimonial post type is not in the REST API' );
$preview = static function () use ( $software ) {
	$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/ashbte/testimonials' );
	$request->set_param( 'context', 'edit' );
	$request->set_param( 'attributes', array( 'collection' => (string) $software['id'], 'summary' => '1', 'show' => 'email,rating' ) );
	return rest_do_request( $request );
};
$response = $preview();
$check( in_array( $response->get_status(), array( 401, 403 ), true ), 'anonymous block preview is rejected' );
wp_set_current_user( $users['author'] );
$response = $preview();
$rendered = wp_json_encode( $response->get_data() );
$check( 200 === $response->get_status() && false !== strpos( $rendered, 'Public schema text' ) && false === strpos( $rendered, 'SECRET' ) && false === strpos( $rendered, 'PENDING SCHEMA TEXT' ), 'author block preview shows only published public fields' );
fwrite( STDOUT, "OK: anonymous shortcode, JSON-LD and REST output omit privileged review data\n" );

// Multisite: membership and role are per site; the site administrator owns export on that site only.
if ( is_multisite() ) {
	$network = get_network();
	$site = wp_insert_site( array( 'domain' => $network->domain, 'path' => $network->path . 'ashbte-permissions-' . strtolower( wp_generate_password( 6, false ) ) . '/' ) );
	$check( ! is_wp_error( $site ), 'create second site' );
	$outsider = wpmu_create_user( 'ashbte_permissions_outsider', wp_generate_password(), 'ashbte-outsider@example.test' );
	$check( $outsider && ! is_wp_error( add_user_to_blog( $site, $outsider, 'administrator' ) ), 'create administrator of the second site only' );
	wp_set_current_user( $outsider );
	$check( ! is_user_member_of_blog( $outsider ) && ! is_super_admin( $outsider ), 'outsider is not a member of the main site' );
	foreach ( array( 'ajax_list', 'ajax_get', 'ajax_save', 'ajax_bulk', 'ajax_import', 'ajax_collection_delete' ) as $method ) {
		$result = $call( $admin, $method, array( 'id' => $review ) );
		$check( false === ( $result['json']['success'] ?? null ), 'non-member rejected by ' . $method );
	}
	$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export' );
	$check( null === $result['return'] && false !== strpos( $result['message'], 'permission' ), 'non-member cannot export the main site' );
	$result = $admin_post( array( $admin, 'save_settings' ), 'ashbte_save_settings' );
	$check( false !== strpos( $result['message'], 'permission' ), 'non-member cannot change main site settings' );
	switch_to_blog( $site );
	wp_set_current_user( $outsider );
	$result = $admin_post( array( $admin, 'export_request' ), 'ashbte_export' );
	$check( is_array( $result['return'] ), 'site administrator can export their own site' );
	wp_set_current_user( $users['editor'] );
	$result = $call( $admin, 'ajax_list', array( 'collection' => 0 ) );
	$check( false === $result['json']['success'], 'main-site editor is rejected on a site they do not belong to' );
	restore_current_blog();
	wp_set_current_user( $administrator );
	// Later suites in this job seed every site; leave the network as it was.
	wp_delete_site( $site );
	fwrite( STDOUT, "OK: multisite non-members and other-site administrators are rejected\n" );
}
wp_set_current_user( 0 );

remove_filter( 'wp_die_ajax_handler', $die_handler );

$ashbte_diag_admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( 0 );
if ( ASHBTE_Admin::diagnostics() ) { throw new RuntimeException( 'Anonymous diagnostics exposed.' ); }
$ashbte_diag_suffix = strtolower( wp_generate_password( 8, false ) );
$ashbte_diag_editor = wp_insert_user( array( 'user_login' => 'diag_' . $ashbte_diag_suffix, 'user_email' => 'diag-' . $ashbte_diag_suffix . '@example.test', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$ashbte_diag_user = new WP_User( $ashbte_diag_editor ); $ashbte_diag_user->set_role( 'editor' ); wp_set_current_user( $ashbte_diag_editor );
if ( ASHBTE_Admin::diagnostics() ) { throw new RuntimeException( 'Editor accessed administrator diagnostics.' ); }
wp_set_current_user( $ashbte_diag_admin->ID );
$ashbte_diag = ASHBTE_Admin::diagnostics();
if ( ASHBTE_VERSION !== $ashbte_diag['plugin'] || false !== strpos( wp_json_encode( $ashbte_diag ), 'http' ) || false !== strpos( wp_json_encode( $ashbte_diag ), '@' ) ) { throw new RuntimeException( 'Diagnostics contains unexpected data.' ); }
fwrite( STDOUT, "OK: diagnostics are minimal and administrator-only\n" );
