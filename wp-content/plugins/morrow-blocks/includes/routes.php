<?php
/**
 * The route post type and its fields.
 *
 * A route is one train: a number, a fare, a distance and an ordered list of
 * stops. Everything else the site shows about it (origin, destination, times,
 * duration, the station boards) is worked out from the stops, so there is one
 * place to edit and nothing to keep in step.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

const ROUTE_POST_TYPE = 'morrow_route';

add_action( 'init', __NAMESPACE__ . '\register_route_post_type' );
add_action( 'pre_get_posts', __NAMESPACE__ . '\order_route_archive' );

/**
 * Registers the post type and its meta, exposed to the REST API for the editor.
 */
function register_route_post_type(): void {
	register_post_type(
		ROUTE_POST_TYPE,
		array(
			'labels'       => array(
				'name'          => __( 'Routes', 'morrow-blocks' ),
				'singular_name' => __( 'Route', 'morrow-blocks' ),
				'add_new_item'  => __( 'Add route', 'morrow-blocks' ),
				'edit_item'     => __( 'Edit route', 'morrow-blocks' ),
				'all_items'     => __( 'All routes', 'morrow-blocks' ),
				'search_items'  => __( 'Search routes', 'morrow-blocks' ),
				'not_found'     => __( 'No routes found.', 'morrow-blocks' ),
			),
			'public'       => true,
			'show_in_rest' => true,
			'has_archive'  => 'routes',
			'rewrite'      => array(
				'slug'       => 'routes',
				'with_front' => false,
			),
			'menu_icon'    => 'dashicons-location-alt',
			// "custom-fields" is what lets the editor read and write the meta below.
			'supports'     => array( 'title', 'editor', 'excerpt', 'custom-fields', 'revisions' ),
			// A new route starts with the journey block, where the stops are entered.
			'template'     => array(
				array( 'morrow/journey' ),
				array( 'core/paragraph', array( 'placeholder' => __( 'Describe the journey.', 'morrow-blocks' ) ) ),
			),
		)
	);

	$can_edit = static fn( bool $allowed, string $meta_key, int $post_id ): bool => current_user_can( 'edit_post', $post_id );

	register_post_meta(
		ROUTE_POST_TYPE,
		'morrow_train',
		array(
			'type'              => 'string',
			'description'       => __( 'Train number, for example "MW 71".', 'morrow-blocks' ),
			'single'            => true,
			'default'           => '',
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => $can_edit,
		)
	);

	foreach ( array(
		'morrow_fare'     => __( 'Lowest fare in dollars.', 'morrow-blocks' ),
		'morrow_distance' => __( 'Length of the route in miles.', 'morrow-blocks' ),
	) as $key => $description ) {
		register_post_meta(
			ROUTE_POST_TYPE,
			$key,
			array(
				'type'              => 'integer',
				'description'       => $description,
				'single'            => true,
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => $can_edit,
			)
		);
	}

	register_post_meta(
		ROUTE_POST_TYPE,
		'morrow_stops',
		array(
			'type'              => 'array',
			'description'       => __( 'The stations the train calls at, in order, with arrival and departure times.', 'morrow-blocks' ),
			'single'            => true,
			'default'           => array(),
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'station' => array( 'type' => 'string' ),
							'arrive'  => array( 'type' => 'string' ),
							'depart'  => array( 'type' => 'string' ),
						),
					),
				),
			),
			'sanitize_callback' => __NAMESPACE__ . '\sanitize_stops',
			'auth_callback'     => $can_edit,
		)
	);
}

/**
 * Keeps station names as plain text and lets through only well-formed times.
 *
 * Half-filled rows are kept, so an editor can save while still typing a stop;
 * get_stops() leaves them out of what the site shows.
 *
 * @param mixed $stops Value sent by the editor.
 * @return array<int, array{station: string, arrive: string, depart: string}>
 */
function sanitize_stops( $stops ): array {
	$clean = array();

	foreach ( is_array( $stops ) ? $stops : array() as $stop ) {
		if ( ! is_array( $stop ) ) {
			continue;
		}

		$row = array( 'station' => sanitize_text_field( (string) ( $stop['station'] ?? '' ) ) );

		foreach ( array( 'arrive', 'depart' ) as $event ) {
			$minutes       = Schedule::minutes( (string) ( $stop[ $event ] ?? '' ) );
			$row[ $event ] = null === $minutes ? '' : Schedule::format( $minutes );
		}

		$clean[] = $row;
	}

	return $clean;
}

/**
 * The stops of a route that are complete enough to show.
 *
 * @return array<int, array{station: string, arrive: string, depart: string}>
 */
function get_stops( int $post_id ): array {
	return Schedule::clean_stops( get_post_meta( $post_id, 'morrow_stops', true ) );
}

/**
 * Every published route, as the schedule builder wants it.
 *
 * @return array<int, array{id: int, train: string, url: string, stops: array}>
 */
function get_routes(): array {
	static $routes = null;

	if ( null !== $routes ) {
		return $routes;
	}

	$ids = get_posts(
		array(
			'post_type'              => ROUTE_POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => 200,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);

	$routes = array();

	foreach ( $ids as $id ) {
		$routes[] = array(
			'id'    => (int) $id,
			'train' => (string) get_post_meta( $id, 'morrow_train', true ),
			'url'   => (string) get_permalink( $id ),
			'stops' => get_stops( (int) $id ),
		);
	}

	return $routes;
}

/**
 * The boards for every station, built once per request.
 *
 * Each row also gets its time as text: `shown` for the board's flaps and
 * `said` in the site's time format.
 *
 * @return array{stations: array, order: string[], columns: array<string, int>}
 */
function get_schedule(): array {
	static $schedule = null;

	if ( null !== $schedule ) {
		return $schedule;
	}

	$schedule            = Schedule::build( get_routes() );
	$schedule['columns'] = board_columns();

	foreach ( $schedule['stations'] as &$station ) {
		foreach ( array( 'dep', 'arr' ) as $board ) {
			foreach ( $station[ $board ] as &$row ) {
				$row['shown'] = board_time( $row['min'] );
				$row['said']  = show_time( $row['time'] );
			}
			unset( $row );
		}
	}
	unset( $station );

	return $schedule;
}

/**
 * The route index lists every route by name, on one page.
 *
 * @param \WP_Query $query The query about to run.
 */
function order_route_archive( \WP_Query $query ): void {
	if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive( ROUTE_POST_TYPE ) ) {
		return;
	}

	$query->set( 'orderby', 'title' );
	$query->set( 'order', 'ASC' );
	$query->set( 'posts_per_page', 100 );
	$query->set( 'no_found_rows', true );
}
