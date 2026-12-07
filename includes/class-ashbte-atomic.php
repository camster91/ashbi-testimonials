<?php
/** Atomic inserts for plugin-owned leases and at-most-once claims.
 * @package Ashbi_Testimonials
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class ASHBTE_Atomic {
	/** Server text of MySQL/MariaDB error 1213 (ER_LOCK_DEADLOCK); wpdb exposes the message, not the code. */
	const DEADLOCK = 'Deadlock found when trying to get lock';
	/** Total tries for a statement InnoDB rolled back as a deadlock victim. */
	const ATTEMPTS = 3;

	/** Core add_option() can upsert after a stale notoptions cache; never use it as a mutex. */
	public static function insert( $key, $value ) {
		global $wpdb;
		if ( ! is_string( $key ) || 0 !== strpos( $key, 'ashbte_' ) || strlen( $key ) > 191 ) { return false; }
		$result = self::query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, maybe_serialize( $value ) ) );
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return 1 === $result;
	}
	/** Never resurrect an erased or cancelled record after an in-flight operation. */
	public static function replace( $key, array $expected, array $next ) {
		global $wpdb;
		$result = self::query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize( $next ), $key, maybe_serialize( $expected ) ) );
		wp_cache_delete( $key, 'options' ); wp_cache_delete( 'notoptions', 'options' );
		return 1 === $result;
	}
	/**
	 * Run one single-statement write, retrying only when InnoDB chose it as a deadlock victim.
	 *
	 * Workers racing for one key deadlock when a release commits while two inserts wait on the
	 * row: the server rolls one statement back and asks the client to run it again. A retry gets
	 * the real answer (duplicate, or the free key). Any other error, or a deadlock that persists,
	 * is reported as wpdb normally would.
	 */
	public static function query( $sql ) {
		global $wpdb;
		for ( $attempt = 1; ; ++$attempt ) {
			$suppressed = $wpdb->suppress_errors( true );
			$result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Callers pass statements built with $wpdb->prepare(); unique-index writes without upsert are required for cross-worker mutual exclusion.
			$wpdb->suppress_errors( $suppressed );
			$deadlock = false === $result && 0 === strpos( (string) $wpdb->last_error, self::DEADLOCK );
			if ( ! $deadlock || $attempt >= self::ATTEMPTS ) { break; }
			usleep( wp_rand( 2000, 20000 ) * $attempt );
		}
		if ( false === $result ) {
			$wpdb->print_error( $wpdb->last_error );
		}
		return $result;
	}
}
