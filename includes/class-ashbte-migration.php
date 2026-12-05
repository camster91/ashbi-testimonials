<?php
/**
 * One-time migration from the pre-1.2 "abt" storage names to the "ashbte" prefix.
 *
 * Releases before 1.2.0 stored data under a three-letter prefix. This renames the
 * plugin's own rows in place (no content is deleted) and rewrites the plugin's
 * shortcodes and blocks in saved content so existing sites keep working.
 *
 * @package Ashbi_Testimonials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ASHBTE_Migration {

	/** Legacy storage prefix used by 1.0.0 – 1.1.2. Only read here, never registered. */
	const LEGACY = 'abt';

	/** Lock option so two PHP workers cannot migrate at the same time. */
	const LOCK = 'ashbte_migration_lock';

	/** Legacy shortcode/block names => current names, applied in saved content. */
	const CONTENT = array(
		'[ashbi_testimonial_form'        => '[ashbte_form',
		'[ashbi_testimonials'            => '[ashbte_testimonials',
		'[ashbi_rating'                  => '[ashbte_rating',
		'<!-- wp:ashbi/testimonials'     => '<!-- wp:ashbte/testimonials',
		'<!-- wp:ashbi/rating'           => '<!-- wp:ashbte/rating',
		'<!-- wp:ashbi/review-form'      => '<!-- wp:ashbte/review-form',
		'<!-- /wp:ashbi/testimonials'    => '<!-- /wp:ashbte/testimonials',
		'<!-- /wp:ashbi/rating'          => '<!-- /wp:ashbte/rating',
		'<!-- /wp:ashbi/review-form'     => '<!-- /wp:ashbte/review-form',
	);

	/** Records that this site's own legacy data was migrated, so later requests never repeat it. */
	const DONE = 'ashbte_legacy_migrated';

	/** Legacy post type and taxonomy. Only this plugin ever registered them. */
	const LEGACY_TYPE     = self::LEGACY . '_testimonial';
	const LEGACY_TAXONOMY = self::LEGACY . '_collection';

	/**
	 * Whether this site holds data that this plugin stored under the legacy names.
	 *
	 * Generic option names such as abt_settings could belong to another plugin, so they are
	 * never proof on their own. The migration needs abt_plugin_version plus either legacy
	 * testimonials or collections (whose post type and taxonomy names only this plugin used),
	 * or a completed earlier migration when our own 1.0 – 1.1 release was put back
	 * (a rollback re-creates its default options under the legacy names).
	 */
	public static function needed() {
		global $wpdb;
		$version = get_option( self::LEGACY . '_plugin_version' );
		if ( false === $version ) {
			return false;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Indexed existence checks; they only run while abt_plugin_version exists.
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 1", self::LEGACY_TYPE ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s LIMIT 1", self::LEGACY_TAXONOMY ) ) ) {
			return true;
		}
		// phpcs:enable
		return false !== get_option( self::DONE ) && is_string( $version ) && 1 === preg_match( '/^1\.[01]\.\d+$/D', $version );
	}

	/** Run once per site when this plugin's legacy data is present. Safe to call on every load. */
	public static function maybe_run() {
		if ( ! self::needed() ) {
			return false;
		}
		$owner = ( time() + 300 ) . ':' . wp_generate_uuid4();
		if ( ! ASHBTE_Atomic::insert( self::LOCK, $owner ) ) {
			$held = get_option( self::LOCK );
			if ( ! is_string( $held ) || (int) $held >= time() ) {
				return false;
			}
			delete_option( self::LOCK );
			if ( ! ASHBTE_Atomic::insert( self::LOCK, $owner ) ) {
				return false;
			}
		}
		try {
			self::run();
		} finally {
			delete_option( self::LOCK );
		}
		return true;
	}

	private static function run() {
		global $wpdb;
		$old = self::LEGACY;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time rename of plugin-owned rows; caches are flushed below.

		// Testimonial post meta (_abt_*, including purchase evidence) on legacy testimonials only,
		// renamed before the post type changes so other posts' meta is never touched.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id SET pm.meta_key = CONCAT(%s, SUBSTRING(pm.meta_key, %d)) WHERE p.post_type = %s AND pm.meta_key LIKE %s", '_ashbte_', strlen( '_' . $old . '_' ) + 1, self::LEGACY_TYPE, $wpdb->esc_like( '_' . $old . '_' ) . '%' ) );
		// The review form page index is stored on pages under one exact key.
		$wpdb->update( $wpdb->postmeta, array( 'meta_key' => '_ashbte_review_form_collections' ), array( 'meta_key' => '_' . $old . '_review_form_collections' ) );

		// Collection term meta on legacy collections only, then the taxonomy itself.
		foreach ( array( 'type', 'layout', 'accent', 'fields' ) as $key ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id SET tm.meta_key = %s WHERE tt.taxonomy = %s AND tm.meta_key = %s", 'ashbte_' . $key, self::LEGACY_TAXONOMY, $old . '_' . $key ) );
		}

		// Testimonials and collections.
		$wpdb->update( $wpdb->posts, array( 'post_type' => ASHBTE_Data::POST_TYPE ), array( 'post_type' => self::LEGACY_TYPE ) );
		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => ASHBTE_Data::TAXONOMY ), array( 'taxonomy' => self::LEGACY_TAXONOMY ) );

		// Review reminder opt-out preferences (_abt_request_optout_{blog_id}).
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->usermeta} SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s", '_ashbte_request_optout_', strlen( '_' . $old . '_request_optout_' ) + 1, $wpdb->esc_like( '_' . $old . '_request_optout_' ) . '%' ) );

		// Single options this plugin stored. When a current value already exists (for example after
		// a temporary rollback to 1.1.x re-created empty legacy defaults), the current value wins.
		foreach ( array( 'settings', 'cache_version', 'design_presets' ) as $key ) {
			$legacy  = $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $old . '_' . $key ) );
			$current = $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", 'ashbte_' . $key ) );
			if ( $legacy && $current ) {
				$wpdb->delete( $wpdb->options, array( 'option_id' => (int) $legacy ) );
			} elseif ( $legacy ) {
				$wpdb->update( $wpdb->options, array( 'option_name' => 'ashbte_' . $key ), array( 'option_id' => (int) $legacy ) );
			}
		}

		// Reminder records, their claims and import receipts.
		foreach ( array( 'request_', 'import_' ) as $group ) {
			$wpdb->query( $wpdb->prepare( "UPDATE IGNORE {$wpdb->options} SET option_name = CONCAT(%s, SUBSTRING(option_name, %d)) WHERE option_name LIKE %s", 'ashbte_' . $group, strlen( $old . '_' . $group ) + 1, $wpdb->esc_like( $old . '_' . $group ) . '%' ) );
		}

		// Short-lived data this plugin created is safe to drop: rating caches, rate limits,
		// retry receipts and submission locks. Other "abt_" transients are left alone.
		$prefixes = array( $old . '_submit_lock_' );
		foreach ( array( 'stats_', 'rate_', 'retry_' ) as $transient ) {
			$prefixes[] = '_transient_' . $old . '_' . $transient;
			$prefixes[] = '_transient_timeout_' . $old . '_' . $transient;
		}
		foreach ( $prefixes as $prefix ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		}

		// Saved shortcodes and blocks in posts, revisions and Elementor data. Elementor rebuilds
		// its element cache, which is dropped only for documents whose data was rewritten.
		$elementor = array();
		foreach ( self::CONTENT as $from => $to ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s", $from, $to, '%' . $wpdb->esc_like( $from ) . '%' ) );
			$elementor = array_merge( $elementor, $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s", '_elementor_data', '%' . $wpdb->esc_like( $from ) . '%' ) ) );
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(meta_value, %s, %s) WHERE meta_key = %s AND meta_value LIKE %s", $from, $to, '_elementor_data', '%' . $wpdb->esc_like( $from ) . '%' ) );
		}
		foreach ( array_unique( array_map( 'intval', $elementor ) ) as $post_id ) {
			$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $post_id, 'meta_key' => '_elementor_element_cache' ) );
		}

		$wpdb->delete( $wpdb->options, array( 'option_name' => $old . '_plugin_version' ) );

		// phpcs:enable

		wp_cache_flush();

		// Serialized widget settings must be rewritten through PHP to keep string lengths valid.
		foreach ( array( 'widget_text', 'widget_block', 'widget_custom_html' ) as $option ) {
			$value = get_option( $option );
			if ( is_array( $value ) ) {
				$updated = self::replace_deep( $value );
				if ( $updated !== $value ) {
					update_option( $option, $updated );
				}
			}
		}

		// Pending review reminders keep their original due time and arguments.
		$cron = _get_cron_array();
		foreach ( is_array( $cron ) ? $cron : array() as $timestamp => $hooks ) {
			foreach ( $hooks[ $old . '_review_request' ] ?? array() as $event ) {
				$args = (array) ( $event['args'] ?? array() );
				wp_unschedule_event( (int) $timestamp, $old . '_review_request', $args );
				if ( ! wp_next_scheduled( ASHBTE_Requests::HOOK, $args ) ) {
					wp_schedule_single_event( (int) $timestamp, ASHBTE_Requests::HOOK, $args );
				}
			}
		}

		update_option( ASHBTE_CACHE_OPTION, wp_generate_uuid4() );
		update_option( self::DONE, ASHBTE_VERSION, false );
	}

	/** Apply the content renames to every string inside a widget settings array. */
	private static function replace_deep( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'replace_deep' ), $value );
		}
		return is_string( $value ) ? strtr( $value, self::CONTENT ) : $value;
	}
}
