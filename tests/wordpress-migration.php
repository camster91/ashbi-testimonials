<?php
/**
 * Legacy "abt" migration ownership checks. Run with wp eval-file on disposable WordPress:
 *   ASHBTE_DISPOSABLE_TEST=1 wp eval-file wp-content/plugins/ashbi-testimonials/tests/wordpress-migration.php
 *
 * The real v1.0.0 -> candidate path is covered by upgrade.yml. This file covers the cases a
 * real install cannot seed: another plugin that owns "abt_" names, and repeated runs.
 */
if ( ! defined( 'ABSPATH' ) || '1' !== getenv( 'ASHBTE_DISPOSABLE_TEST' ) || ! class_exists( 'ASHBTE_Migration' ) ) {
	exit( 1 );
}
global $wpdb;
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Migration: ' . $message );
	}
};
// Read rows directly so a cached value can never hide a rename or deletion.
$row = static function ( $name ) use ( $wpdb ) {
	return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
};
$post_meta = static function ( $id, $key ) use ( $wpdb ) {
	return $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $id, $key ) );
};
$done_flag      = 'ashbte_legacy_migrated';
$saved_settings = $row( ASHBTE_SETTINGS_OPTION );
$saved_cache    = get_option( ASHBTE_CACHE_OPTION );
$saved_flag     = $row( $done_flag );
$foreign        = array( 'api_label' => 'Another plugin owns this option' );
$foreign_keys   = array( 'abt_settings', 'abt_plugin_version', 'abt_cache_version', 'abt_design_presets', 'abt_request_foreign', 'abt_import_foreign', 'abt_unrelated_option', '_transient_abt_foreign', '_transient_abt_stats_legacy' );
$posts          = array();
$legacy_term    = 0;
$admin          = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) );
$user           = (int) $admin[0];

try {
	$wpdb->delete( $wpdb->options, array( 'option_name' => $done_flag ) );
	foreach ( $foreign_keys as $key ) {
		delete_option( $key );
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	/*
	 * (a) A fresh install on a site where another plugin owns "abt_" names. Nothing may be
	 * renamed, imported, deleted or flushed: none of it belongs to this plugin.
	 */
	update_option( ASHBTE_SETTINGS_OPTION, array( 'accent' => '#0a0b0c' ), false );
	add_option( 'abt_settings', $foreign, '', false );
	add_option( 'abt_plugin_version', '4.2.0', '', false );
	add_option( 'abt_cache_version', 'foreign-cache', '', false );
	add_option( 'abt_design_presets', 'foreign-presets', '', false );
	add_option( 'abt_request_foreign', 'foreign-request', '', false );
	add_option( 'abt_import_foreign', 'foreign-import', '', false );
	add_option( '_transient_abt_foreign', 'foreign-transient', '', false );
	$foreign_content = 'Another plugin documents the [ashbi_rating] shortcode here.';
	$posts['foreign'] = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Foreign meta owner', 'post_content' => $foreign_content ) );
	add_post_meta( $posts['foreign'], '_abt_foo', 'foreign meta' );
	add_post_meta( $posts['foreign'], '_elementor_element_cache', 'foreign element cache' );
	add_user_meta( $user, '_abt_foreign_preference', 'foreign user meta' );
	$cache_version = get_option( ASHBTE_CACHE_OPTION );
	wp_cache_set( 'probe', 'present', 'ashbte_migration_test' );

	$check( false === ASHBTE_Migration::maybe_run(), 'foreign "abt_" options do not start the migration' );
	$check( 'present' === wp_cache_get( 'probe', 'ashbte_migration_test' ), 'a foreign site\'s object cache is not flushed' );
	$check( maybe_serialize( $foreign ) === $row( 'abt_settings' ), 'the other plugin\'s abt_settings survives even though ashbte_settings exists' );
	$check( '4.2.0' === $row( 'abt_plugin_version' ) && 'foreign-cache' === $row( 'abt_cache_version' ) && 'foreign-presets' === $row( 'abt_design_presets' ), 'the other plugin\'s version, cache and preset options survive' );
	$check( 'foreign-request' === $row( 'abt_request_foreign' ) && 'foreign-import' === $row( 'abt_import_foreign' ) && null === $row( 'ashbte_request_foreign' ), 'the other plugin\'s abt_request_/abt_import_ options are not renamed' );
	$check( 'foreign-transient' === $row( '_transient_abt_foreign' ), 'the other plugin\'s transients are not deleted' );
	$check( array( 'accent' => '#0a0b0c' ) === get_option( ASHBTE_SETTINGS_OPTION ), 'foreign settings are not imported' );
	$check( 'foreign meta' === $post_meta( $posts['foreign'], '_abt_foo' ) && null === $post_meta( $posts['foreign'], '_ashbte_foo' ), 'foreign post meta on an ordinary post is not renamed' );
	$check( 'foreign element cache' === $post_meta( $posts['foreign'], '_elementor_element_cache' ), 'Elementor caches are not deleted' );
	$check( 'foreign user meta' === get_user_meta( $user, '_abt_foreign_preference', true ), 'foreign user meta is not renamed' );
	$check( $foreign_content === get_post_field( 'post_content', $posts['foreign'] ), 'saved content is not rewritten' );
	$check( $cache_version === get_option( ASHBTE_CACHE_OPTION ), 'the rating cache version is not bumped' );
	$check( null === $row( $done_flag ), 'no completion flag is recorded when nothing was migrated' );
	$check( false === ASHBTE_Migration::maybe_run() && maybe_serialize( $foreign ) === $row( 'abt_settings' ), 'every later request leaves the foreign option alone too' );

	/*
	 * (b) This plugin's own 1.x data: legacy testimonials and collections exist. Only those
	 * rows and the plugin's own options move; the other plugin's names still stay.
	 */
	foreach ( array( 'abt_cache_version', 'abt_design_presets', 'abt_request_foreign', 'abt_import_foreign' ) as $key ) {
		delete_option( $key );
	}
	register_post_type( 'abt_testimonial', array( 'public' => false ) );
	register_taxonomy( 'abt_collection', 'abt_testimonial', array( 'public' => false ) );
	$posts['legacy'] = wp_insert_post( array( 'post_type' => 'abt_testimonial', 'post_status' => 'publish', 'post_title' => 'Legacy migration reviewer', 'post_content' => 'Legacy migration review' ) );
	add_post_meta( $posts['legacy'], '_abt_rating', '5' );
	add_post_meta( $posts['legacy'], '_abt_email', 'legacy-migration@example.test' );
	$term = wp_insert_term( 'Legacy migration collection', 'abt_collection' );
	$check( ! is_wp_error( $term ), 'legacy collection fixture' );
	$legacy_term = (int) $term['term_id'];
	add_term_meta( $legacy_term, 'abt_layout', 'list' );
	wp_set_object_terms( $posts['legacy'], $legacy_term, 'abt_collection' );
	unregister_taxonomy( 'abt_collection' );
	unregister_post_type( 'abt_testimonial' );
	$posts['page'] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Legacy form page', 'post_content' => '[ashbi_testimonial_form collection="' . $legacy_term . '"]' ) );
	add_post_meta( $posts['page'], '_abt_review_form_collections', ',' . $legacy_term . ',' );
	add_user_meta( $user, '_abt_request_optout_' . get_current_blog_id(), '1' );
	add_option( 'abt_unrelated_option', 'not ours', '', false );
	add_option( '_transient_abt_stats_legacy', 'stale summary', '', false );
	delete_option( ASHBTE_SETTINGS_OPTION );
	update_option( 'abt_settings', array( 'accent' => '#345678', 'schema' => '0' ), false );
	update_option( 'abt_plugin_version', '1.1.2', false );
	wp_cache_delete( 'alloptions', 'options' );

	$check( true === ASHBTE_Migration::maybe_run(), 'this plugin\'s own legacy data is migrated' );
	clean_post_cache( $posts['legacy'] );
	$check( ASHBTE_Data::POST_TYPE === get_post_type( $posts['legacy'] ), 'legacy testimonials move to the current post type' );
	$check( '5' === $post_meta( $posts['legacy'], '_ashbte_rating' ) && null === $post_meta( $posts['legacy'], '_abt_rating' ), 'legacy testimonial meta is renamed' );
	$check( ',' . $legacy_term . ',' === $post_meta( $posts['page'], '_ashbte_review_form_collections' ), 'the review form page index is renamed' );
	$check( false !== strpos( get_post_field( 'post_content', $posts['page'] ), '[ashbte_form ' ), 'legacy shortcodes in content are migrated' );
	$check( 'foreign meta' === $post_meta( $posts['foreign'], '_abt_foo' ) && null === $post_meta( $posts['foreign'], '_ashbte_foo' ), 'post meta on posts that are not legacy testimonials is never renamed' );
	$taxonomy = $wpdb->get_var( $wpdb->prepare( "SELECT taxonomy FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $legacy_term ) );
	$check( ASHBTE_Data::TAXONOMY === $taxonomy, 'legacy collections move to the current taxonomy' );
	$check( 'list' === $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s", $legacy_term, 'ashbte_layout' ) ), 'collection term meta is renamed' );
	$check( '1' === get_user_meta( $user, '_ashbte_request_optout_' . get_current_blog_id(), true ), 'reminder opt-outs are renamed' );
	$check( 'foreign user meta' === get_user_meta( $user, '_abt_foreign_preference', true ), 'other user meta is never renamed' );
	$check( array( 'accent' => '#345678', 'schema' => '0' ) === get_option( ASHBTE_SETTINGS_OPTION ), 'legacy settings are imported when no current settings exist' );
	$check( null === $row( 'abt_settings' ) && null === $row( 'abt_plugin_version' ), 'migrated legacy options are removed' );
	$check( null === $row( '_transient_abt_stats_legacy' ), 'this plugin\'s legacy rating caches are dropped' );
	$check( 'not ours' === $row( 'abt_unrelated_option' ) && 'foreign-transient' === $row( '_transient_abt_foreign' ), 'abt_ options this plugin never used are left alone' );
	$check( null !== $row( $done_flag ), 'the completed migration is recorded' );

	/*
	 * (c) Once recorded, later requests are a no-op even when "abt_" options appear again.
	 */
	add_option( 'abt_settings', $foreign, '', false );
	add_option( 'abt_plugin_version', '4.2.0', '', false );
	$settings_now  = get_option( ASHBTE_SETTINGS_OPTION );
	$cache_version = get_option( ASHBTE_CACHE_OPTION );
	wp_cache_set( 'probe', 'present', 'ashbte_migration_test' );
	$check( false === ASHBTE_Migration::maybe_run(), 'a completed migration does not run again' );
	$check( false === ASHBTE_Migration::maybe_run(), 'repeated requests stay a no-op' );
	$check( maybe_serialize( $foreign ) === $row( 'abt_settings' ) && '4.2.0' === $row( 'abt_plugin_version' ), 'options created after the migration are not touched' );
	$check( $settings_now === get_option( ASHBTE_SETTINGS_OPTION ) && $cache_version === get_option( ASHBTE_CACHE_OPTION ), 'a repeated run changes no settings or cache version' );
	$check( 'present' === wp_cache_get( 'probe', 'ashbte_migration_test' ), 'a repeated run does not flush the object cache' );
} finally {
	foreach ( $posts as $id ) {
		if ( $id ) {
			$wpdb->delete( $wpdb->postmeta, array( 'post_id' => (int) $id ) );
			$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => (int) $id ) );
			$wpdb->delete( $wpdb->posts, array( 'ID' => (int) $id ) );
			clean_post_cache( (int) $id );
		}
	}
	if ( $legacy_term ) {
		$wpdb->delete( $wpdb->term_taxonomy, array( 'term_id' => $legacy_term ) );
		$wpdb->delete( $wpdb->termmeta, array( 'term_id' => $legacy_term ) );
		$wpdb->delete( $wpdb->terms, array( 'term_id' => $legacy_term ) );
		clean_term_cache( $legacy_term );
	}
	foreach ( array( '_abt_foreign_preference', '_ashbte_foreign_preference', '_abt_request_optout_' . get_current_blog_id(), '_ashbte_request_optout_' . get_current_blog_id() ) as $key ) {
		delete_user_meta( $user, $key );
	}
	foreach ( array_merge( $foreign_keys, array( 'ashbte_request_foreign', 'ashbte_import_foreign', $done_flag ) ) as $key ) {
		$wpdb->delete( $wpdb->options, array( 'option_name' => $key ) );
	}
	$wpdb->delete( $wpdb->options, array( 'option_name' => ASHBTE_SETTINGS_OPTION ) );
	if ( null !== $saved_settings ) {
		$wpdb->insert( $wpdb->options, array( 'option_name' => ASHBTE_SETTINGS_OPTION, 'option_value' => $saved_settings, 'autoload' => 'off' ) );
	}
	if ( null !== $saved_flag ) {
		$wpdb->insert( $wpdb->options, array( 'option_name' => $done_flag, 'option_value' => $saved_flag, 'autoload' => 'off' ) );
	}
	wp_cache_flush();
	update_option( ASHBTE_CACHE_OPTION, $saved_cache );
}
fwrite( STDOUT, "OK: legacy migration only touches this plugin's own data and runs once\n" );
