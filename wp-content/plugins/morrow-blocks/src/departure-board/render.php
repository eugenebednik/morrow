<?php
/**
 * Front-end markup of the departure board.
 *
 * The server prints a complete, static board for the default station, so the
 * page works and can be cached without JavaScript. The board always has the
 * same number of rows: one without a train shows blank flaps, as a real board
 * does, so its height never changes. The whole timetable also
 * goes to the page as state; view.js repaints the rows from it when a visitor
 * switches station or board, and works out each train's status from the clock.
 *
 * @var array     $attributes Block attributes.
 * @var string    $content    Inner content (none).
 * @var \WP_Block $block      Block instance.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

$schedule = get_schedule();

if ( empty( $schedule['stations'] ) ) {
	return;
}

$stations = board_stations( $schedule, (array) ( $attributes['stations'] ?? array() ) );
$station  = Schedule::slug( (string) ( $attributes['station'] ?? '' ) );
$station  = isset( $schedule['stations'][ $station ] ) ? $station : $stations[0];
$mode     = 'arr' === ( $attributes['mode'] ?? 'dep' ) ? 'arr' : 'dep';
$rows     = max( 1, min( 12, (int) ( $attributes['rows'] ?? 6 ) ) );

if ( ! in_array( $station, $stations, true ) ) {
	array_unshift( $stations, $station );
}

$labels = array(
	'dep'      => __( 'Departures', 'morrow-blocks' ),
	'arr'      => __( 'Arrivals', 'morrow-blocks' ),
	'to'       => __( 'To', 'morrow-blocks' ),
	'from'     => __( 'From', 'morrow-blocks' ),
	/* translators: %s: station name. */
	'depFrom'  => __( 'Departures from %s', 'morrow-blocks' ),
	/* translators: %s: station name. */
	'arrAt'    => __( 'Arrivals at %s', 'morrow-blocks' ),
	'onTime'   => __( 'On time', 'morrow-blocks' ),
	'boarding' => __( 'Boarding', 'morrow-blocks' ),
	'departed' => __( 'Departed', 'morrow-blocks' ),
	'arriving' => __( 'Arriving', 'morrow-blocks' ),
	'arrived'  => __( 'Arrived', 'morrow-blocks' ),
	// For the clock, in the words WordPress already has translated.
	'am'       => $GLOBALS['wp_locale']->get_meridiem( 'AM' ),
	'pm'       => $GLOBALS['wp_locale']->get_meridiem( 'PM' ),
);

/*
 * State shared by every board on the page. Only the stations this board offers
 * are sent to the browser, and each row is cut to the number the board shows;
 * a second board on the page adds its own. The closures are the server's
 * version of the getters in view.js: they run while the directives below are
 * processed, and are not sent to the browser.
 */
$offered = array();

$sent    = array_flip( array( 'shown', 'said', 'min', 'place', 'train', 'url' ) );

foreach ( $stations as $key ) {
	$offered[ $key ] = array( 'name' => $schedule['stations'][ $key ]['name'] );

	foreach ( array( 'dep', 'arr' ) as $side ) {
		$offered[ $key ][ $side ] = array_map(
			static fn( array $row ): array => array_intersect_key( $row, $sent ),
			array_slice( $schedule['stations'][ $key ][ $side ], 0, $rows )
		);
	}
}

wp_interactivity_state(
	'morrow/departure-board',
	array(
		'schedule'         => $offered,
		'timeZone'         => wp_timezone_string(),
		'hour12'           => uses_12_hour_clock(),
		'labels'           => $labels,
		'now'              => null,
		'clock'            => '--:--',
		'isCurrentStation' => static function (): bool {
			$context = wp_interactivity_get_context();

			return ( $context['station'] ?? '' ) === ( $context['stationOption'] ?? null );
		},
		'isCurrentMode'    => static function (): bool {
			$context = wp_interactivity_get_context();

			return ( $context['mode'] ?? '' ) === ( $context['modeOption'] ?? null );
		},
		'placeLabel'       => static function () use ( $labels ): string {
			return 'arr' === ( wp_interactivity_get_context()['mode'] ?? 'dep' ) ? $labels['from'] : $labels['to'];
		},
		'caption'          => static function () use ( $labels, $schedule ): string {
			$context = wp_interactivity_get_context();
			$name    = $schedule['stations'][ $context['station'] ?? '' ]['name'] ?? '';

			return sprintf( 'arr' === ( $context['mode'] ?? 'dep' ) ? $labels['arrAt'] : $labels['depFrom'], $name );
		},
	)
);

$board = $schedule['stations'][ $station ][ $mode ];
?>
<div
	<?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>
	data-wp-interactive="morrow/departure-board"
	<?php
	echo wp_interactivity_data_wp_context( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
		array(
			'station' => $station,
			'mode'    => $mode,
		)
	);
	?>
	data-wp-init="callbacks.startClock"
>
	<div class="morrow-board__head">
		<div class="morrow-board__modes" role="group" aria-label="<?php esc_attr_e( 'Board', 'morrow-blocks' ); ?>">
			<?php foreach ( array( 'dep', 'arr' ) as $option ) : ?>
				<button
					type="button"
					class="morrow-board__button"
					<?php echo wp_interactivity_data_wp_context( array( 'modeOption' => $option ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					data-wp-on--click="actions.setMode"
					data-wp-bind--aria-pressed="state.isCurrentMode"
				><?php echo esc_html( $labels[ $option ] ); ?></button>
			<?php endforeach; ?>
		</div>
		<p class="morrow-board__clock">
			<span class="morrow-board__text"><?php esc_html_e( 'Station time', 'morrow-blocks' ); ?></span>
			<span data-wp-text="state.clock">--:--</span>
		</p>
	</div>

	<div class="morrow-board__stations" role="group" aria-label="<?php esc_attr_e( 'Station', 'morrow-blocks' ); ?>">
		<?php foreach ( $stations as $option ) : ?>
			<button
				type="button"
				class="morrow-board__button"
				<?php echo wp_interactivity_data_wp_context( array( 'stationOption' => $option ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				data-wp-on--click="actions.setStation"
				data-wp-bind--aria-pressed="state.isCurrentStation"
			><?php echo esc_html( $schedule['stations'][ $option ]['name'] ); ?></button>
		<?php endforeach; ?>
	</div>

	<table class="morrow-board__table">
		<caption class="morrow-board__text" aria-live="polite" data-wp-text="state.caption"></caption>
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Time', 'morrow-blocks' ); ?></th>
				<th scope="col" data-wp-text="state.placeLabel"></th>
				<th scope="col" data-column="train"><?php esc_html_e( 'Train', 'morrow-blocks' ); ?></th>
				<th scope="col" data-column="status"><?php esc_html_e( 'Status', 'morrow-blocks' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php for ( $index = 0; $index < $rows; $index++ ) : ?>
				<?php $row = $board[ $index ] ?? null; ?>
				<tr
					class="morrow-board__row"
					<?php echo wp_interactivity_data_wp_context( array( 'index' => $index ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					data-wp-watch="callbacks.paintRow"
					<?php echo $row ? '' : 'aria-hidden="true"'; ?>
				>
					<td data-column="time"><?php echo board_cell( 'time', $row['shown'] ?? '', $row['said'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td data-column="place"><?php echo board_cell( 'place', $row['place'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td data-column="train">
						<a class="morrow-board__link"<?php echo $row ? ' href="' . esc_url( $row['url'] ) . '"' : ''; ?>><?php echo board_cell( 'train', $row['train'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					</td>
					<td data-column="status"><?php echo board_cell( 'status', $row ? $labels['onTime'] : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
				</tr>
			<?php endfor; ?>
		</tbody>
	</table>
</div>
