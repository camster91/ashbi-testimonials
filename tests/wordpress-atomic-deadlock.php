<?php
/**
 * Reproduces the InnoDB deadlock that concurrent review submissions can hit on the lease row.
 *
 * One worker deletes its lease (release()) while two others wait to INSERT IGNORE the same key.
 * When the delete commits, both waiters hold a shared lock on the removed row and both need an
 * insert lock, so MySQL/MariaDB kills one with error 1213 "Deadlock found ... try restarting
 * transaction". This fixture builds exactly that: a child process holds the uncommitted DELETE,
 * a raw connection and ASHBTE_Atomic::insert() wait behind it, then the child commits.
 *
 * Only execute in the disposable CI WordPress environment.
 */
if ( ! defined( 'ABSPATH' ) || '1' !== getenv( 'ASHBTE_DISPOSABLE_TEST' ) || ! class_exists( 'ASHBTE_Atomic' ) ) {
	exit( 1 );
}
global $wpdb;
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Atomic deadlock: ' . $message );
	}
};
$check( function_exists( 'proc_open' ) && class_exists( 'mysqli' ), 'the fixture needs proc_open and mysqli' );
mysqli_report( MYSQLI_REPORT_OFF );
list( $host, $port, $socket ) = $wpdb->parse_db_host( DB_HOST );
$credentials = array( $host, DB_USER, DB_PASSWORD, DB_NAME, $port ? (int) $port : 3306, $socket ? $socket : '' );
$connect = static function () use ( $credentials, $check ) {
	$db = mysqli_init();
	$check( $db->real_connect( $credentials[0], $credentials[1], $credentials[2], $credentials[3], $credentials[4], '' !== $credentials[5] ? $credentials[5] : null ), 'raw connection failed' );
	return $db;
};
// The child holds the DELETE open for 600 ms, long enough for both inserts to start waiting.
$holder = <<<'PHP'
mysqli_report( MYSQLI_REPORT_OFF );
$c = json_decode( $argv[1], true );
$db = mysqli_init();
if ( ! $db->real_connect( $c[0], $c[1], $c[2], $c[3], $c[4], '' !== $c[5] ? $c[5] : null ) ) { fwrite( STDOUT, "connect-failed\n" ); exit( 1 ); }
$db->query( 'START TRANSACTION' );
$db->query( 'DELETE FROM `' . $c[6] . '` WHERE option_name = \'' . $db->real_escape_string( $c[7] ) . '\'' );
fwrite( STDOUT, ( 1 === $db->affected_rows ? 'locked' : 'not-locked' ) . "\n" );
usleep( 600000 );
$db->query( 'COMMIT' );
PHP;

$log = wp_tempnam( 'ashbte-deadlock' );
$previous_log = ini_set( 'error_log', $log );
$rounds = 12;
$deadlocks = 0;
try {
	for ( $round = 1; $round <= $rounds; ++$round ) {
		$key = 'ashbte_deadlock_test_' . $round . '_' . wp_generate_password( 8, false );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, 'old-lease', 'no')", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$child = proc_open( array( PHP_BINARY, '-r', $holder, wp_json_encode( array_merge( $credentials, array( $wpdb->options, $key ) ) ) ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		$check( is_resource( $child ), 'could not start the lease holder' );
		stream_set_timeout( $pipes[1], 10 );
		$ready = trim( (string) fgets( $pipes[1] ) );
		if ( 'locked' !== $ready ) {
			// Reading stderr waits for the child to exit, so only do it once it has already failed.
			$check( false, 'lease holder did not lock the row: ' . $ready . ' ' . stream_get_contents( $pipes[2] ) );
		}

		// First waiter: another worker on its own connection.
		$other = $connect();
		$other->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, 'other-worker', 'no')", $key ), MYSQLI_ASYNC ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		usleep( 150000 );

		// Second waiter: the plugin. Blocks until the holder commits, then races the other worker.
		$attempts = 0;
		$count = static function ( $query ) use ( $key, &$attempts ) {
			if ( 0 === strpos( $query, 'INSERT IGNORE' ) && false !== strpos( $query, $key ) ) {
				++$attempts;
			}
			return $query;
		};
		add_filter( 'query', $count );
		ob_start();
		$won = ASHBTE_Atomic::insert( $key, 'plugin-worker' );
		$printed = (string) ob_get_clean();
		remove_filter( 'query', $count );

		$links = array( $other );
		$errors = array();
		$reject = array();
		$check( 1 === mysqli_poll( $links, $errors, $reject, 10 ), 'other worker never finished' );
		$other->reap_async_query();
		$other_errno = $other->errno;
		$other_won = 0 === $other_errno && 1 === $other->affected_rows;
		$other->close();
		foreach ( $pipes as $pipe ) {
			fclose( $pipe );
		}
		proc_close( $child );

		if ( 1213 === $other_errno || $attempts > 1 ) {
			++$deadlocks;
		}
		$check( 0 === $other_errno || 1213 === $other_errno, 'other worker failed with MySQL error ' . $other_errno );
		$check( $won xor $other_won, "round $round: exactly one worker holds the lease (plugin " . var_export( $won, true ) . ', other ' . var_export( $other_won, true ) . ')' );
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$check( ( $won ? 'plugin-worker' : 'other-worker' ) === $stored, "round $round: the stored lease belongs to the winner" );
		$logged = (string) file_get_contents( $log );
		$check( '' === $printed && '' === $logged, "round $round: a deadlock on the lease was reported as a database error: " . trim( $printed . ' ' . $logged ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	// Only deadlocks are retried quietly: any other failure runs once and is still reported.
	$tries = 0;
	$count_all = static function ( $query ) use ( &$tries ) {
		if ( false !== strpos( $query, 'ashbte_missing_table' ) ) {
			++$tries;
		}
		return $query;
	};
	add_filter( 'query', $count_all );
	ob_start();
	$broken = ASHBTE_Atomic::query( "DELETE FROM {$wpdb->prefix}ashbte_missing_table WHERE 1 = 0" );
	ob_end_clean();
	remove_filter( 'query', $count_all );
	$check( false === $broken && 1 === $tries, 'a non-deadlock error is not retried' );
	$check( false !== strpos( (string) file_get_contents( $log ), 'ashbte_missing_table' ), 'a non-deadlock error is still logged' );
} finally {
	ini_set( 'error_log', false === $previous_log ? '' : $previous_log );
	wp_delete_file( $log );
}
// Without a single deadlock the fixture proved nothing; fail rather than pass vacuously.
$check( $deadlocks > 0, "no deadlock in $rounds rounds, so the race was not exercised" );
fwrite( STDOUT, "OK: lease insert survived $deadlocks InnoDB deadlock(s) in $rounds rounds without a database error\n" );
