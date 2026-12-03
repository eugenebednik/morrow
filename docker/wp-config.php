<?php
/**
 * WordPress configuration for the Morrow image.
 *
 * Installed one level above the web root (/var/www/wp-config.php). It holds no
 * secrets: the site address comes from the environment and the salts from the
 * data volume. The same file is used while the image is built and at runtime.
 */

/*
 * Site address. SITE_URL is the public origin, without a trailing slash:
 * http://localhost:8090 locally, https://morrow.example in production. php-fpm
 * passes it through (docker/php/php-fpm.conf); the entrypoint validates it.
 */
$morrow_site_url = rtrim( (string) getenv( 'SITE_URL' ), '/' );
if ( '' === $morrow_site_url ) {
	$morrow_site_url = 'http://localhost:8080';
}
define( 'WP_HOME', $morrow_site_url );
define( 'WP_SITEURL', $morrow_site_url );

/*
 * TLS ends at the proxy (Fly, Cloudflare); the request reaches nginx as plain
 * HTTP with X-Forwarded-Proto. Without this WordPress would redirect every
 * https request to https again, for ever. Only the first value counts, the one
 * nginx uses for its cache key (docker/nginx/nginx.conf, $forwarded_scheme).
 */
if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
	$morrow_forwarded = explode( ',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] );
	if ( 'https' === strtolower( trim( $morrow_forwarded[0] ) ) ) {
		$_SERVER['HTTPS'] = 'on';
	}
	unset( $morrow_forwarded );
}

// Log in over https only, and mark the login cookies "secure", when the site is https.
define( 'FORCE_SSL_ADMIN', 0 === strpos( $morrow_site_url, 'https://' ) );
unset( $morrow_site_url );

/*
 * Database: SQLite through the "SQLite Database Integration" drop-in
 * (wp-content/db.php). The file lives on the data volume, outside the web root.
 * DB_NAME only labels the emulated MySQL schema; the other three are unused but
 * WordPress and WP-CLI expect them to exist.
 */
define( 'DB_ENGINE', 'sqlite' );
define( 'DB_PATH', '/data/database/morrow.sqlite' );
define( 'DB_NAME', 'morrow' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
$table_prefix = 'wp_';

/*
 * Keys and salts: generated once per volume by the entrypoint and kept there,
 * so a restart or a deploy does not log anyone out. Never in the image or in
 * git. A missing file is a fatal error on purpose.
 */
require '/data/salts.php';

/*
 * Code comes from the repository: no plugin or theme installs, updates or edits
 * from wp-admin, and no automatic updates. A new WordPress version is a new image.
 */
define( 'DISALLOW_FILE_EDIT', true );
define( 'DISALLOW_FILE_MODS', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );

// No cron on page views: public pages come from nginx's cache, so page views
// would be an unreliable clock, and /wp-cron.php is closed. The container runs
// the due events itself, through WP-CLI (docker/cron-runner.sh).
define( 'DISABLE_WP_CRON', true );

define( 'WP_POST_REVISIONS', 5 );

// One request may not take more than half of a small machine (WordPress asks for 256M in wp-admin).
define( 'WP_MAX_MEMORY_LIMIT', '128M' );

define( 'WP_DEBUG', false );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', false );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/var/www/html/' );
}

require_once ABSPATH . 'wp-settings.php';
