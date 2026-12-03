<?php
/**
 * Copies the image's seeded database over the live one.
 *
 *   php install-seed.php <seed.sqlite> <live.sqlite> fresh|replace
 *
 * Uses SQLite's online backup API instead of copying the file: the copy is one
 * transaction on the live database, so php-fpm may keep serving while it runs
 * and the write-ahead log stays consistent. Called through install_seed() in
 * docker/lib.sh, by the entrypoint (first start) and by bin/reseed.
 *
 * "replace" keeps one thing from the old database: the password hash of each
 * user that also exists in the seed, so a reset does not lock the owner out.
 */

if ( 'cli' !== PHP_SAPI || 4 !== $argc || ! in_array( $argv[3], array( 'fresh', 'replace' ), true ) ) {
	fwrite( STDERR, "usage: php install-seed.php <seed.sqlite> <live.sqlite> fresh|replace\n" );
	exit( 2 );
}
list( , $seed_path, $live_path, $mode ) = $argv;

if ( 'fresh' === $mode && is_file( $live_path ) && filesize( $live_path ) > 0 ) {
	fwrite( STDERR, "install-seed: $live_path already exists; refusing to overwrite it without \"replace\"\n" );
	exit( 1 );
}

try {
	$seed = new SQLite3( $seed_path, SQLITE3_OPEN_READONLY );
	$live = new SQLite3( $live_path );
	$seed->enableExceptions( true );
	$live->enableExceptions( true );
	// Wait for requests that are writing instead of failing at once.
	$live->busyTimeout( 15000 );

	$passwords = array();
	if ( 'replace' === $mode && $live->querySingle( "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'wp_users'" ) ) {
		$rows = $live->query( 'SELECT user_login, user_pass FROM wp_users' );
		while ( $row = $rows->fetchArray( SQLITE3_ASSOC ) ) {
			$passwords[ $row['user_login'] ] = $row['user_pass'];
		}
	}

	if ( ! $seed->backup( $live ) ) {
		throw new RuntimeException( 'backup failed: ' . $live->lastErrorMsg() );
	}

	$update = $live->prepare( 'UPDATE wp_users SET user_pass = :pass WHERE user_login = :login' );
	foreach ( $passwords as $login => $hash ) {
		$update->bindValue( ':pass', $hash, SQLITE3_TEXT );
		$update->bindValue( ':login', $login, SQLITE3_TEXT );
		$update->execute();
		$update->reset();
	}

	$check = $live->querySingle( 'PRAGMA integrity_check' );
	if ( 'ok' !== $check ) {
		throw new RuntimeException( "integrity_check: $check" );
	}
} catch ( Throwable $e ) {
	fwrite( STDERR, 'install-seed: ' . $e->getMessage() . "\n" );
	exit( 1 );
}

// Only the web user reads the database.
@chmod( $live_path, 0600 );
