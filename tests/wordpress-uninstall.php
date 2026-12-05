<?php
/**
 * Uninstall test. Destructive: only for a disposable site.
 *   ASHBTE_DISPOSABLE_TEST=1 wp eval-file wp-content/plugins/ashbi-testimonials/tests/wordpress-uninstall.php
 *
 * Checks default retention, site-specific cleanup and complete opt-in cleanup, both as an
 * administrator and with no logged-in user (`wp plugin uninstall` without --user). Cleanup
 * must remove every kind of plugin-owned data and leave unrelated data alone.
 *
 * @package Ashbi_Testimonials
 */

if ( ! defined( 'ABSPATH' ) || '1' !== getenv( 'ASHBTE_DISPOSABLE_TEST' ) ) {
	fwrite( STDERR, "Set ASHBTE_DISPOSABLE_TEST=1 and run with wp eval-file on a disposable site.\n" );
	exit( 1 );
}

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'blog_id' => get_main_site_id() ) );
$admin  = $admins ? (int) $admins[0]->ID : 1;
wp_set_current_user( $admin );
if ( is_multisite() ) {
	grant_super_admin( $admin );
	if ( count( get_sites() ) < 2 ) {
		wpmu_create_blog( wp_parse_url( home_url(), PHP_URL_HOST ), '/second/', 'Second', $admin );
	}
}

$sites     = is_multisite() ? get_sites( array( 'fields' => 'ids' ) ) : array( 0 );
$cron_args = array( 991, $admin );
$keep_hook = 'unrelated_test_keep_hook';
$keep_meta = 'unrelated_test_keep_meta';

// Unrelated data that every uninstall must leave alone, one page per site.
$pages = array();

$seed = static function () use ( $admin, $cron_args, $keep_hook, &$pages ) {
	ASHBTE_Data::instance()->register();
	$col = ASHBTE_Data::instance()->save_collection( array( 'name' => 'Uninstall me', 'type' => 'store' ) );
	ASHBTE_Data::instance()->save( array( 'author' => 'A', 'content' => 'b', 'rating' => 5, 'collections' => array( $col['id'] ) ) );
	ASHBTE_Data::instance()->stats( array( 'collection' => $col['id'] ) );
	update_option( ASHBTE_SETTINGS_OPTION, array( 'schema' => '0' ) );

	// Reminder state, opt-out preference and the scheduled reminder itself.
	update_option( ASHBTE_Requests::key( $cron_args[0], $admin ), array( 'state' => 'queued', 'user_id' => $admin ), false );
	update_user_meta( $admin, '_ashbte_request_optout_' . get_current_blog_id(), (string) time() );
	// Quick start state and the per-site notice dismissal.
	update_option( 'ashbte_quick_start', array( 'collection' => $col['id'], 'form_page' => 0, 'wall_page' => 0 ) );
	update_user_meta( $admin, '_ashbte_qs_dismissed_' . get_current_blog_id(), '1' );
	wp_clear_scheduled_hook( ASHBTE_Requests::HOOK, $cron_args );
	wp_schedule_single_event( time() + DAY_IN_SECONDS, ASHBTE_Requests::HOOK, $cron_args );

	// A normal page that hosts a review form keeps existing; only the plugin's meta on it goes.
	$blog = get_current_blog_id();
	if ( empty( $pages[ $blog ] ) || ! get_post( $pages[ $blog ] ) ) {
		$pages[ $blog ] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Review form host', 'post_content' => '[ashbte_form]' ) );
	}
	update_post_meta( $pages[ $blog ], '_ashbte_review_form_collections', ',' . $col['id'] . ',' );
	update_post_meta( $pages[ $blog ], 'unrelated_keep_meta', 'keep' );
	update_option( 'unrelated_keep_option', 'keep' );
	if ( ! wp_next_scheduled( $keep_hook ) ) {
		wp_schedule_single_event( time() + DAY_IN_SECONDS, $keep_hook );
	}
};

/** Counts of plugin-owned data on the current site. */
$state = static function () {
	global $wpdb;
	$blog = get_current_blog_id();
	return array(
		'posts'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", 'ashbte_testimonial' ) ),
		'meta'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_ashbte\\_%'" ),
		'form meta' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", '_ashbte_review_form_collections' ) ),
		'terms'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'ashbte_collection' ) ),
		'options'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'ashbte\\_%' OR option_name LIKE '\\_transient\\_ashbte\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ashbte\\_%'" ),
		'requests'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'ashbte\\_request\\_%'" ),
		'opt-outs'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s", '_ashbte_request_optout_' . $blog ) ),
		'qs dismissals' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s", '_ashbte_qs_dismissed_' . $blog ) ),
	);
};

/** Scheduled reminder events on the current site (read fresh, not from a cached cron array). */
$reminders = static function () use ( $cron_args ) {
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'cron', 'options' );
	return false !== wp_next_scheduled( ASHBTE_Requests::HOOK, $cron_args );
};

/** Unrelated data must survive every uninstall, opted in or not. */
$unrelated_intact = static function ( $label ) use ( $admin, $keep_hook, $keep_meta, &$pages ) {
	$blog = get_current_blog_id();
	wp_cache_flush();
	$page = get_post( $pages[ $blog ] );
	if ( ! $page || 'page' !== $page->post_type || 'keep' !== get_post_meta( $page->ID, 'unrelated_keep_meta', true ) ) {
		throw new RuntimeException( "FAILED: {$label}: uninstall removed an unrelated page or its meta on site {$blog}" );
	}
	if ( 'keep' !== get_option( 'unrelated_keep_option' ) ) {
		throw new RuntimeException( "FAILED: {$label}: uninstall removed an unrelated option on site {$blog}" );
	}
	if ( ! wp_next_scheduled( $keep_hook ) ) {
		throw new RuntimeException( "FAILED: {$label}: uninstall unscheduled an unrelated cron event on site {$blog}" );
	}
	if ( 'keep' !== get_user_meta( $admin, $keep_meta, true ) || ! get_userdata( $admin ) ) {
		throw new RuntimeException( "FAILED: {$label}: uninstall removed unrelated user data" );
	}
};

$each_site = static function ( callable $callback ) use ( $sites ) {
	foreach ( $sites as $site ) {
		if ( $site ) {
			switch_to_blog( $site );
		}
		$callback( $site );
		if ( $site ) {
			restore_current_blog();
		}
	}
};

$uninstall = static function ( $actor ) use ( $admin ) {
	// Core only loads uninstall.php from delete_plugins(); WP-CLI runs it with whoever --user names, or nobody.
	wp_set_current_user( $actor );
	if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
		define( 'WP_UNINSTALL_PLUGIN', 'ashbi-testimonials/ashbi-testimonials.php' );
	}
	include ASHBTE_PLUGIN_DIR . 'uninstall.php';
	wp_set_current_user( $admin );
};

update_user_meta( $admin, $keep_meta, 'keep' );

foreach ( array( 'no logged-in user' => 0, 'administrator' => $admin ) as $label => $actor ) {
	wp_set_current_user( $admin );
	$each_site(
		static function ( $site ) use ( $seed, $state, $reminders, $label ) {
			$seed();
			$before = $state();
			foreach ( $before as $what => $count ) {
				if ( ! $count ) {
					throw new RuntimeException( "FAILED: {$label}: seeding {$what} on site {$site}" );
				}
			}
			if ( ! $reminders() ) {
				throw new RuntimeException( "FAILED: {$label}: seeding the scheduled reminder on site {$site}" );
			}
		}
	);

	$uninstall( $actor );

	// Existing sites without a deletion preference must retain all plugin data.
	$each_site(
		static function ( $site ) use ( $sites, $state, $reminders, $unrelated_intact, $label ) {
			wp_cache_flush();
			foreach ( $state() as $what => $count ) {
				if ( ! $count ) {
					throw new RuntimeException( "FAILED: {$label}: default uninstall removed {$what} on site {$site}" );
				}
			}
			// The plugin is going away, so its reminder events never outlive it.
			if ( $reminders() ) {
				throw new RuntimeException( "FAILED: {$label}: default uninstall left review reminders scheduled on site {$site}" );
			}
			$unrelated_intact( $label . ' default' );
			$settings                        = get_option( ASHBTE_SETTINGS_OPTION, array() );
			$settings['delete_on_uninstall'] = $site === $sites[0] ? '1' : '0';
			update_option( ASHBTE_SETTINGS_OPTION, $settings );
		}
	);

	$uninstall( $actor );

	// One site's opt-in must not authorize deleting another site's data.
	$each_site(
		static function ( $site ) use ( $sites, $state, $unrelated_intact, $label ) {
			wp_cache_flush();
			foreach ( $state() as $what => $count ) {
				if ( $site === $sites[0] && 0 !== $count ) {
					throw new RuntimeException( "FAILED: {$label}: opted-in cleanup left {$count} {$what} on site {$site}" );
				}
				if ( $site !== $sites[0] && ! $count ) {
					throw new RuntimeException( "FAILED: {$label}: another site's opt-in removed {$what} on site {$site}" );
				}
			}
			$unrelated_intact( $label . ' site-specific' );
			update_option( ASHBTE_SETTINGS_OPTION, array( 'delete_on_uninstall' => '1' ) );
		}
	);

	$uninstall( $actor );

	$each_site(
		static function ( $site ) use ( $state, $reminders, $unrelated_intact, $label ) {
			wp_cache_flush();
			foreach ( $state() as $what => $count ) {
				if ( 0 !== $count ) {
					throw new RuntimeException( "FAILED: {$label}: {$count} {$what} left on site {$site}" );
				}
			}
			if ( $reminders() ) {
				throw new RuntimeException( "FAILED: {$label}: review reminders still scheduled on site {$site}" );
			}
			$unrelated_intact( $label . ' full cleanup' );
		}
	);
}

fwrite( STDOUT, 'OK: uninstall retained by default and explicitly removed only plugin data on ' . count( $sites ) . " site(s), with and without a logged-in user\n" );
