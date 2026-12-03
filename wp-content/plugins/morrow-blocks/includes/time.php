<?php
/**
 * How times are printed.
 *
 * A time is stored as "HH:MM". It is printed in the site's own time format
 * (Settings > General), so a site on the 12-hour clock says "8:10 PM" and one
 * on the 24-hour clock says "20:10", with no change to the data.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Whether the site's time format is a 12-hour one.
 *
 * In a PHP date format g and h are the 12-hour hours and a and A are am and pm;
 * a backslash before a letter makes it plain text.
 */
function uses_12_hour_clock(): bool {
	return 1 === preg_match( '/(?<!\\\\)[aAgh]/', (string) get_option( 'time_format' ) );
}

/**
 * A stored time as the site prints it. Empty when it is not a time.
 */
function show_time( string $time ): string {
	$minutes = Schedule::minutes( $time );

	if ( null === $minutes ) {
		return '';
	}

	// A time of day has no date or zone: format it as that many minutes into a UTC day.
	return (string) wp_date( (string) get_option( 'time_format' ), $minutes * MINUTE_IN_SECONDS, new \DateTimeZone( 'UTC' ) );
}
