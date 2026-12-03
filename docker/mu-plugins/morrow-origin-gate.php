<?php
/**
 * Plugin Name: Morrow origin gate (REST backstop)
 * Description: Refuses REST API requests that did not pass nginx's gate.
 *
 * nginx serves /wp-json/ only to requests with the right X-Origin-Auth header
 * and tells PHP the outcome in MORROW_GATE (docker/nginx/snippets/
 * fastcgi-wordpress.conf). But WordPress also answers the REST API on
 * /?rest_route=/..., which nginx can only recognise by pattern. Here WordPress
 * itself has decided that the request is a REST request, so there is nothing
 * left to spell differently.
 *
 * wp-login.php and wp-admin need no such check: nginx picks those scripts by
 * their exact path.
 *
 * @package Morrow
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'parse_request',
	static function ( $wp ) {
		if ( empty( $wp->query_vars['rest_route'] ) ) {
			return;
		}
		// WP-CLI has no gate. For php-fpm the value is nginx's, not the client's.
		if ( 'cli' === PHP_SAPI || '1' === ( $_SERVER['MORROW_GATE'] ?? '' ) ) {
			return;
		}
		status_header( 404 );
		nocache_headers();
		exit;
	},
	0 // Before rest_api_loaded().
);
