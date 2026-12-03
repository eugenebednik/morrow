<?php
/**
 * GET /wp-json/morrow/v1/schedule: the boards of every station.
 *
 * The departure board block uses it to preview itself in the editor. It is
 * public because it holds only what the site already prints.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'morrow/v1',
			'/schedule',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static fn(): \WP_REST_Response => rest_ensure_response( get_schedule() ),
			)
		);
	}
);
