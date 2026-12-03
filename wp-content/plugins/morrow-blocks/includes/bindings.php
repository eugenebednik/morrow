<?php
/**
 * Block bindings: lets core blocks show a route's facts.
 *
 * A paragraph or heading in a template can be bound to "morrow/route" with a
 * key ("times", "duration", "fare", ...) and shows that fact for the route it
 * is rendered for. Templates and query loops then need no custom block to
 * print a field.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\register_route_binding' );
add_action( 'init', __NAMESPACE__ . '\register_network_binding' );
add_action( 'rest_api_init', __NAMESPACE__ . '\register_route_facts_field' );

/**
 * The keys a block can bind to, with the label the editor shows for each.
 *
 * @return array<string, string>
 */
function route_fact_labels(): array {
	return array(
		'train'       => __( 'Train number', 'morrow-blocks' ),
		'origin'      => __( 'Origin', 'morrow-blocks' ),
		'destination' => __( 'Destination', 'morrow-blocks' ),
		'departs'     => __( 'Departure time', 'morrow-blocks' ),
		'arrives'     => __( 'Arrival time', 'morrow-blocks' ),
		'times'       => __( 'Departure and arrival', 'morrow-blocks' ),
		'duration'    => __( 'Journey time', 'morrow-blocks' ),
		'calls'       => __( 'Stops on the way', 'morrow-blocks' ),
		'distance'    => __( 'Distance', 'morrow-blocks' ),
		'fare'        => __( 'Lowest fare', 'morrow-blocks' ),
	);
}

/**
 * A route's facts as display strings. Empty strings for facts it does not have.
 *
 * @return array<string, string>
 */
function route_facts( int $post_id ): array {
	$facts   = array_fill_keys( array_keys( route_fact_labels() ), '' );
	$summary = Schedule::summary( get_stops( $post_id ) );

	$facts['train'] = (string) get_post_meta( $post_id, 'morrow_train', true );

	if ( null !== $summary ) {
		$facts['origin']      = $summary['origin'];
		$facts['destination'] = $summary['destination'];
		$facts['departs']     = show_time( $summary['departs'] );
		$facts['arrives']     = show_time( $summary['arrives'] );
		/* translators: 1: departure time, 2: arrival time. */
		$facts['times']    = sprintf( __( '%1$s – %2$s', 'morrow-blocks' ), $facts['departs'], $facts['arrives'] );
		$facts['duration'] = Schedule::duration_label( $summary['minutes'] );
		$facts['calls']    = sprintf(
			/* translators: %s: number of stops between the first and the last station. */
			_n( '%s stop on the way', '%s stops on the way', $summary['calls'], 'morrow-blocks' ),
			number_format_i18n( $summary['calls'] )
		);
	}

	$distance = (int) get_post_meta( $post_id, 'morrow_distance', true );
	$fare     = (int) get_post_meta( $post_id, 'morrow_fare', true );

	if ( $distance > 0 ) {
		/* translators: %s: distance in miles. */
		$facts['distance'] = sprintf( __( '%s mi', 'morrow-blocks' ), number_format_i18n( $distance ) );
	}
	if ( $fare > 0 ) {
		/* translators: %s: fare in dollars. */
		$facts['fare'] = sprintf( __( 'from $%s', 'morrow-blocks' ), number_format_i18n( $fare ) );
	}

	return $facts;
}

/**
 * The keys of the "morrow/network" source: totals over the whole timetable.
 *
 * @return array<string, string>
 */
function network_fact_labels(): array {
	return array(
		'trains'     => __( 'Number of trains', 'morrow-blocks' ),
		'stations'   => __( 'Number of stations', 'morrow-blocks' ),
		'summary'    => __( 'Trains and stations, as a sentence', 'morrow-blocks' ),
		'all_trains' => __( 'Link text to all trains', 'morrow-blocks' ),
	);
}

/**
 * Totals over the whole timetable, as display strings.
 *
 * They are counted, never typed: publish a route and "See all 12 trains"
 * becomes "See all 13 trains" wherever it is printed.
 *
 * @return array<string, string>
 */
function network_facts(): array {
	$schedule = get_schedule();
	$trains   = count( array_filter( get_routes(), static fn( array $route ): bool => count( $route['stops'] ) > 1 ) );
	$stations = count( $schedule['stations'] );

	/* translators: %s: number of trains. */
	$trains_text = sprintf( _n( '%s train', '%s trains', $trains, 'morrow-blocks' ), number_format_i18n( $trains ) );
	/* translators: %s: number of stations. */
	$stations_text = sprintf( _n( '%s station', '%s stations', $stations, 'morrow-blocks' ), number_format_i18n( $stations ) );

	return array(
		'trains'     => number_format_i18n( $trains ),
		'stations'   => number_format_i18n( $stations ),
		/* translators: 1: number of trains, for example "12 trains". 2: number of stations, for example "22 stations". */
		'summary'    => sprintf( __( '%1$s every night, calling at %2$s.', 'morrow-blocks' ), $trains_text, $stations_text ),
		/* translators: %s: number of trains. */
		'all_trains' => sprintf( _n( 'See the %s train', 'See all %s trains', $trains, 'morrow-blocks' ), number_format_i18n( $trains ) ),
	);
}

/**
 * Registers the "morrow/network" source.
 */
function register_network_binding(): void {
	register_block_bindings_source(
		'morrow/network',
		array(
			'label'              => __( 'Timetable totals', 'morrow-blocks' ),
			'get_value_callback' => static fn( array $source_args ): ?string => network_facts()[ (string) ( $source_args['key'] ?? '' ) ] ?? null,
		)
	);
}

/**
 * Registers the "morrow/route" source.
 */
function register_route_binding(): void {
	register_block_bindings_source(
		'morrow/route',
		array(
			'label'              => __( 'Route details', 'morrow-blocks' ),
			'uses_context'       => array( 'postId', 'postType' ),
			'get_value_callback' => static function ( array $source_args, \WP_Block $block ): ?string {
				$post_id = (int) ( $block->context['postId'] ?? 0 );
				$key     = (string) ( $source_args['key'] ?? '' );

				if ( 0 === $post_id || ROUTE_POST_TYPE !== get_post_type( $post_id ) ) {
					return null;
				}

				return route_facts( $post_id )[ $key ] ?? null;
			},
		)
	);
}

/**
 * Gives the editor the same strings the front end prints, so a bound block
 * previews its real value there.
 */
function register_route_facts_field(): void {
	register_rest_field(
		ROUTE_POST_TYPE,
		'morrow_facts',
		array(
			'get_callback' => static fn( array $post ): array => route_facts( (int) $post['id'] ),
			'schema'       => array(
				'description'          => __( 'Display strings for the route, worked out from its stops.', 'morrow-blocks' ),
				'type'                 => 'object',
				'context'              => array( 'view', 'edit' ),
				'readonly'             => true,
				'additionalProperties' => array( 'type' => 'string' ),
			),
		)
	);
}
