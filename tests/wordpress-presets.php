<?php
/** Reusable design preset portability/security fixtures. */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$check = static function ( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( 'Presets: ' . $message ); } };
$check( class_exists( 'ASHBTE_Presets' ), 'preset provider is registered' );
class ASHBTE_Preset_Denied extends RuntimeException {}
$die = static fn() => static function ( $message ) { throw new ASHBTE_Preset_Denied( (string) $message ); };
$actor = wp_insert_user( array( 'user_login' => 'ashbte_preset_editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$old_user = get_current_user_id();
wp_set_current_user( $actor );
add_filter( 'wp_die_handler', $die, 9999 );
$denied = false;
try { ASHBTE_Presets::handle(); } catch ( ASHBTE_Preset_Denied $error ) { $denied = false !== strpos( $error->getMessage(), 'permission' ); }
remove_filter( 'wp_die_handler', $die, 9999 );
wp_set_current_user( $old_user );
$check( $denied, 'editors cannot manage administrator design transfers' );
$before = get_option( 'ashbte_design_presets', array() );
$valid = array( 'version' => 1, 'presets' => array( 'clean' => array( 'name' => 'Clean editorial', 'layout' => 'grid', 'columns' => '2', 'theme' => 'light', 'accent' => '#123456' ) ) );
try {
	$check( true === ASHBTE_Presets::import_json( wp_json_encode( $valid ) ), 'portable preset imports' );
	$attrs = ASHBTE_Presets::apply( array( 'preset' => 'clean', 'layout' => 'list' ) );
	$check( 'grid' === $attrs['layout'] && '2' === $attrs['columns'] && '#123456' === $attrs['accent'], 'saved preset applies consistently' );
	$json = ASHBTE_Presets::export_json();
	delete_option( 'ashbte_design_presets' );
	$check( true === ASHBTE_Presets::import_json( $json ) && 'Clean editorial' === ASHBTE_Presets::all()['clean']['name'], 'export restores on another clean site' );
	foreach ( array( array( 'version' => 999, 'presets' => array() ), array( 'version' => 1, 'presets' => array( 'evil' => array( 'name' => 'Evil', 'layout' => 'grid', 'css' => 'body{display:none}' ) ) ), array( 'version' => 1, 'presets' => array(), 'notify_email' => 'injected@example.test' ) ) as $bad ) {
		$check( is_wp_error( ASHBTE_Presets::import_json( wp_json_encode( $bad ) ) ), 'unknown versions and executable/unrelated fields fail safely' );
		$check( isset( ASHBTE_Presets::all()['clean'] ), 'invalid import cannot destroy saved presets' );
	}
	$check( is_wp_error( ASHBTE_Presets::import_json( str_repeat( 'x', 65537 ) ) ), 'oversized transfer is rejected' );
	$col = ASHBTE_Data::instance()->save_collection( array( 'name' => 'Preset fixture' ) );
	ASHBTE_Data::instance()->save( array( 'author' => 'Preset reviewer', 'rating' => 5, 'collections' => array( $col['id'] ) ) );
	$html = ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'preset' => 'clean' ) );
	$check( false !== strpos( $html, 'ashbte--grid' ) && false !== strpos( $html, '--ashbte-cols:2' ) && false !== strpos( $html, '#123456' ), 'native adapters use the saved design' );
	$check( false !== strpos( $html, 'data-ashbte-look="minimal"' ), 'no look renders as Minimal' );
	$look_html = ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'look' => 'bold' ) );
	$check( false !== strpos( $look_html, 'data-ashbte-look="bold"' ), 'look attribute reaches the wrapper' );
	$check( 1 === preg_match( '/<section class="ashbte [^"]*\bashbte-ui\b[^"]*"[^>]*data-ashbte-theme="light"/', $look_html ), 'the wrapper carries the shared kit class and theme' );
	$dark_html = ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'theme' => 'dark' ) );
	$check( false !== strpos( $dark_html, 'data-ashbte-theme="dark"' ) && false !== strpos( $dark_html, 'ashbte--theme-dark' ), 'dark keeps its old class and gains the kit theme' );
	ASHBTE_Render::instance()->register_assets();
	$frontend_style = wp_styles()->registered['ashbte-frontend'] ?? null;
	$check( wp_style_is( 'ashbte-ui', 'registered' ) && $frontend_style && in_array( 'ashbte-ui', $frontend_style->deps, true ), 'the kit stylesheet loads before the front-end stylesheet' );
	$bad_look = ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'look' => 'neon"><script>' ) );
	$check( false !== strpos( $bad_look, 'data-ashbte-look="minimal"' ) && false === strpos( $bad_look, '<script>' ), 'unknown looks fall back to Minimal' );
	$with_look = array( 'version' => 1, 'presets' => array( 'glassy' => array( 'name' => 'Glassy', 'layout' => 'grid', 'columns' => '3', 'theme' => 'dark', 'look' => 'glass', 'accent' => '' ) ) );
	$check( true === ASHBTE_Presets::import_json( wp_json_encode( $with_look ) ) && 'glass' === ASHBTE_Presets::all()['glassy']['look'], 'presets can save a look' );
	$check( is_wp_error( ASHBTE_Presets::import_json( wp_json_encode( array( 'version' => 1, 'presets' => array( 'x' => array( 'name' => 'X', 'look' => 'neon' ) ) ) ) ) ), 'unknown looks in presets are rejected' );
	// Editing a preset in the admin form keeps its look: the form offers and preselects it.
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) );
	$editor_user = get_current_user_id();
	wp_set_current_user( (int) $admins[0] );
	$old_get = $_GET;
	$_GET = array( '_ashbte_nav' => wp_create_nonce( ASHBTE_Admin::NAV_NONCE ), 'preset' => 'glassy' );
	ob_start();
	include ASHBTE_PLUGIN_DIR . 'admin/views/presets.php';
	$view = (string) ob_get_clean();
	$_GET = $old_get;
	$check( 1 === preg_match( '/<select name="look">(.*?)<\/select>/s', $view, $look_select ), 'the preset form has a look field' );
	$check( 1 === preg_match( '/<option value="glass"\s+selected=([\'"])selected\1/', $look_select[1] ), 'editing a preset preselects its saved look' );
	$check( false === strpos( $look_select[1], '<option value=""' ), 'the look field no longer offers Classic' );
	foreach ( ASHBTE_Shortcode::looks() as $look ) {
		$check( false !== strpos( $look_select[1], 'value="' . $look . '"' ), 'the look field offers ' . $look );
	}
	// Saving the edit form unchanged (as the browser posts it) keeps the look.
	$posted = array( 'operation' => 'save', 'preset_key' => 'glassy', 'name' => 'Glassy', 'layout' => 'grid', 'columns' => '3', 'theme' => 'dark', 'look' => 'glass', 'accent' => '#2457ff' );
	preg_match_all( '/<(?:input|select)[^>]*name="([a-z_]+)"/', substr( $view, strpos( $view, 'value="save"' ) ), $names );
	$check( in_array( 'look', $names[1], true ), 'the save form posts the look' );
	$_POST = array_merge( $posted, array( '_wpnonce' => wp_create_nonce( 'ashbte_presets' ) ) );
	$_REQUEST = $_POST;
	$stop = static function () { throw new ASHBTE_Preset_Denied( 'redirect' ); };
	add_filter( 'wp_redirect', $stop );
	try { ASHBTE_Presets::handle(); } catch ( ASHBTE_Preset_Denied $end ) { unset( $end ); }
	remove_filter( 'wp_redirect', $stop );
	$_POST = array();
	$_REQUEST = array();
	wp_set_current_user( $editor_user );
	$check( 'glass' === ( ASHBTE_Presets::all()['glassy']['look'] ?? '' ), 'saving an edited preset keeps its look' );
	// Corners round-trip through the same admin form, and choosing Look default removes them.
	$check( in_array( 'corners', $names[1], true ), 'the save form posts the corners' );
	$ashbte_save_corners = static function ( string $corners ) use ( $posted, $admins, $editor_user ) {
		wp_set_current_user( (int) $admins[0] );
		$_POST    = array_merge( $posted, array( 'corners' => $corners, '_wpnonce' => wp_create_nonce( 'ashbte_presets' ) ) );
		$_REQUEST = $_POST;
		$stop     = static function () { throw new ASHBTE_Preset_Denied( 'redirect' ); };
		add_filter( 'wp_redirect', $stop );
		try { ASHBTE_Presets::handle(); } catch ( ASHBTE_Preset_Denied $end ) { unset( $end ); }
		remove_filter( 'wp_redirect', $stop );
		$_POST    = array();
		$_REQUEST = array();
		wp_set_current_user( $editor_user );
	};
	$ashbte_save_corners( 'round' );
	$check( 'round' === ( ASHBTE_Presets::all()['glassy']['corners'] ?? '' ), 'saving a preset with Round corners keeps them' );
	$check( 'glass' === ( ASHBTE_Presets::all()['glassy']['look'] ?? '' ), 'saving corners keeps the look' );
	$ashbte_save_corners( '' );
	$check( ! isset( ASHBTE_Presets::all()['glassy']['corners'] ), 'Look default removes the preset\'s corners' );
	// Kit 1.1.0: Glow, Brutal and Aura, and Corners.
	$check( array( 'minimal', 'editorial', 'bold', 'glass', 'glow', 'brutal', 'aura' ) === ASHBTE_Shortcode::looks(), 'the looks come from the kit list, in order' );
	foreach ( array( 'glow', 'brutal', 'aura' ) as $new_look ) {
		$check( false !== strpos( ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'look' => $new_look ) ), 'data-ashbte-look="' . $new_look . '"' ), "the $new_look look reaches the wrapper" );
	}
	$plain   = ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'look' => 'bold' ) );
	$emptied = ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'look' => 'bold', 'corners' => '' ) );
	$check( false === strpos( $plain, 'data-ashbte-corners' ) && $plain === $emptied, 'no corners: no attribute, the same markup as before' );
	$check( false !== strpos( ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'corners' => 'round' ) ), 'data-ashbte-corners="round"' ), 'corners reach the wrapper' );
	$swiss = ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'look' => 'swiss', 'corners' => 'swiss' ) );
	$check( false !== strpos( $swiss, 'data-ashbte-look="minimal"' ) && false === strpos( $swiss, 'data-ashbte-corners' ), 'unknown looks and corners fall back quietly' );
	$with_corners = array( 'version' => 1, 'presets' => array( 'soft-aura' => array( 'name' => 'Soft aura', 'layout' => 'grid', 'columns' => '3', 'theme' => 'light', 'look' => 'aura', 'corners' => 'soft', 'accent' => '' ) ) );
	$check( true === ASHBTE_Presets::import_json( wp_json_encode( $with_corners ) ) && 'soft' === ( ASHBTE_Presets::all()['soft-aura']['corners'] ?? '' ), 'presets can save corners' );
	$check( is_wp_error( ASHBTE_Presets::import_json( wp_json_encode( array( 'version' => 1, 'presets' => array( 'x' => array( 'name' => 'X', 'corners' => 'swiss' ) ) ) ) ) ), 'unknown corners in presets are rejected' );
	$preset_html = ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'preset' => 'soft-aura' ) );
	$check( false !== strpos( $preset_html, 'data-ashbte-look="aura"' ) && false !== strpos( $preset_html, 'data-ashbte-corners="soft"' ), 'a placement using a preset gets its look and corners' );
	$no_corners_preset = ASHBTE_Editors::render( 'testimonials', array( 'collection' => (string) $col['id'], 'preset' => 'glassy', 'corners' => 'round' ) );
	$check( false !== strpos( $no_corners_preset, 'data-ashbte-corners="round"' ), 'a preset without corners leaves the placement\'s corners' );
} finally { update_option( 'ashbte_design_presets', $before, false ); }
fwrite( STDOUT, "OK: preset validation, portability and rendering passed\n" );
