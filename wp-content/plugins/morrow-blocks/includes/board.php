<?php
/**
 * Markup helpers for the departure board, shared by its render file.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * How many flaps each column of the board has. The view script reads the same
 * numbers from the markup (one flap element per character).
 *
 * @return array<string, int>
 */
function board_columns(): array {
	return array(
		// "10:05P" on the 12-hour clock, "22:05" on the 24-hour one.
		'time'   => uses_12_hour_clock() ? 6 : 5,
		'place'  => 14,
		'train'  => 6,
		'status' => 8,
	);
}

/**
 * A time as the board's flaps show it, set to the right of its column:
 * " 8:10P" the way American station boards print it, or "20:10".
 */
function board_time( int $minutes ): string {
	if ( ! uses_12_hour_clock() ) {
		return Schedule::format( $minutes );
	}

	$hour = intdiv( $minutes, 60 ) % 12;

	return str_pad( sprintf( '%d:%02d%s', 0 === $hour ? 12 : $hour, $minutes % 60, $minutes < 720 ? 'A' : 'P' ), 6, ' ', STR_PAD_LEFT );
}

/**
 * One cell as a row of flaps, with the plain text beside it for screen readers.
 *
 * The flaps are decoration: a screen reader would read them letter by letter.
 *
 * @param string      $column Key of board_columns().
 * @param string      $text   What the flaps show.
 * @param string|null $said   What a screen reader hears, when it differs: "8:10 PM" for " 8:10P".
 */
function board_cell( string $column, string $text, ?string $said = null ): string {
	$length = board_columns()[ $column ];
	$chars  = array_pad( mb_str_split( mb_substr( mb_strtoupper( $text ), 0, $length ) ), $length, ' ' );
	$flaps  = '';

	foreach ( $chars as $char ) {
		$flaps .= '<span class="morrow-board__flap">' . esc_html( $char ) . '</span>';
	}

	return sprintf(
		'<span class="morrow-board__flaps" aria-hidden="true">%1$s</span><span class="morrow-board__text">%2$s</span>',
		$flaps,
		esc_html( $said ?? $text )
	);
}

/**
 * The stations offered as buttons: the editor's choice, or the busiest ones.
 *
 * @param array    $schedule Result of get_schedule().
 * @param string[] $chosen   Station keys picked in the editor.
 * @return string[] Station keys that exist in the schedule.
 */
function board_stations( array $schedule, array $chosen ): array {
	$chosen = array_values( array_filter( array_map( array( Schedule::class, 'slug' ), $chosen ), static fn( string $key ): bool => isset( $schedule['stations'][ $key ] ) ) );

	return $chosen ? $chosen : array_slice( $schedule['order'], 0, 5 );
}
