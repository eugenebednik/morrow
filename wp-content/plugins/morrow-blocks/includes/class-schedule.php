<?php
/**
 * Timetable arithmetic.
 *
 * Nothing in this file calls WordPress, so it can be unit tested on its own
 * (see tests/ScheduleTest.php).
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

/**
 * Turns a list of routes (a train number and its stops) into what the blocks show:
 * a board per station, a timeline per route, and a route's summary facts.
 */
final class Schedule {

	private const DAY = 1440;

	/**
	 * Minutes since midnight for an "HH:MM" string, or null when it is not a time.
	 */
	public static function minutes( string $time ): ?int {
		if ( 1 !== preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( $time ), $m ) ) {
			return null;
		}

		return (int) $m[1] * 60 + (int) $m[2];
	}

	/**
	 * Sort key that puts the evening before the small hours.
	 *
	 * A night train's day starts at noon: 20:10 sorts before 00:12, which sorts
	 * before 07:02.
	 */
	public static function night_key( int $minutes ): int {
		return ( $minutes - 720 + self::DAY ) % self::DAY;
	}

	/**
	 * A key for a station name, safe for JSON object keys and HTML attributes.
	 * Letters with diacritics are kept: "Montréal Central" becomes "montréal-central".
	 */
	public static function slug( string $station ): string {
		$slug = preg_replace( '/[^\p{L}\p{N}]+/u', '-', mb_strtolower( trim( $station ) ) );

		return trim( (string) $slug, '-' );
	}

	/**
	 * Drops stops without a station name or without any valid time, and blanks invalid times.
	 *
	 * @param mixed $stops Raw stops, as stored in post meta.
	 * @return array<int, array{station: string, arrive: string, depart: string}>
	 */
	public static function clean_stops( $stops ): array {
		$clean = array();

		foreach ( is_array( $stops ) ? $stops : array() as $stop ) {
			if ( ! is_array( $stop ) ) {
				continue;
			}

			$station = trim( (string) ( $stop['station'] ?? '' ) );
			$arrive  = trim( (string) ( $stop['arrive'] ?? '' ) );
			$depart  = trim( (string) ( $stop['depart'] ?? '' ) );
			$arrive  = null === self::minutes( $arrive ) ? '' : self::format( (int) self::minutes( $arrive ) );
			$depart  = null === self::minutes( $depart ) ? '' : self::format( (int) self::minutes( $depart ) );

			if ( '' === $station || ( '' === $arrive && '' === $depart ) ) {
				continue;
			}

			$clean[] = compact( 'station', 'arrive', 'depart' );
		}

		return $clean;
	}

	/**
	 * "HH:MM" for minutes since midnight.
	 */
	public static function format( int $minutes ): string {
		$minutes = ( ( $minutes % self::DAY ) + self::DAY ) % self::DAY;

		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * The stops of one route with the day each event falls on.
	 *
	 * Day 0 is the day of departure. A time earlier than the one before it means
	 * the train has passed midnight.
	 *
	 * @param array<int, array{station: string, arrive: string, depart: string}> $stops Clean stops.
	 * @return array<int, array{station: string, arrive: string, depart: string, day: int, elapsed: int}>
	 */
	public static function timeline( array $stops ): array {
		$timeline = array();
		$day      = 0;
		$previous = null;
		$start    = null;

		foreach ( $stops as $stop ) {
			$stop_day = null;

			foreach ( array( 'arrive', 'depart' ) as $event ) {
				$minutes = self::minutes( $stop[ $event ] );

				if ( null === $minutes ) {
					continue;
				}
				if ( null !== $previous && $minutes < $previous ) {
					++$day;
				}

				$previous = $minutes;
				$start    = $start ?? $minutes;
				$stop_day = $stop_day ?? $day;
				$elapsed  = $day * self::DAY + $minutes - $start;
			}

			$timeline[] = array(
				'station' => $stop['station'],
				'arrive'  => $stop['arrive'],
				'depart'  => $stop['depart'],
				'day'     => $stop_day ?? $day,
				'elapsed' => $elapsed ?? 0,
			);
		}

		return $timeline;
	}

	/**
	 * Summary of one route: where from, where to, when, and how long.
	 *
	 * @param array<int, array{station: string, arrive: string, depart: string}> $stops Clean stops.
	 * @return array{origin: string, destination: string, departs: string, arrives: string, minutes: int, calls: int}|null
	 *         Null when the route has fewer than two stops.
	 */
	public static function summary( array $stops ): ?array {
		if ( count( $stops ) < 2 ) {
			return null;
		}

		$timeline = self::timeline( $stops );
		$first    = $timeline[0];
		$last     = $timeline[ count( $timeline ) - 1 ];

		return array(
			'origin'      => $first['station'],
			'destination' => $last['station'],
			'departs'     => '' !== $first['depart'] ? $first['depart'] : $first['arrive'],
			'arrives'     => '' !== $last['arrive'] ? $last['arrive'] : $last['depart'],
			'minutes'     => $last['elapsed'],
			'calls'       => count( $timeline ) - 2,
		);
	}

	/**
	 * Boards for every station the routes call at.
	 *
	 * @param array<int, array{train: string, url: string, stops: array}> $routes Routes with clean stops.
	 * @return array{stations: array<string, array{name: string, dep: array, arr: array}>, order: string[]}
	 *         `order` lists station keys, busiest first.
	 */
	public static function build( array $routes ): array {
		$stations = array();

		foreach ( $routes as $route ) {
			$stops = $route['stops'];
			$last  = count( $stops ) - 1;

			if ( $last < 1 ) {
				continue;
			}

			foreach ( $stops as $index => $stop ) {
				$key = self::slug( $stop['station'] );

				$stations[ $key ] = $stations[ $key ] ?? array(
					'name' => $stop['station'],
					'dep'  => array(),
					'arr'  => array(),
				);

				// A train departs from every stop but its last, toward its last.
				if ( $index < $last && '' !== $stop['depart'] ) {
					$stations[ $key ]['dep'][] = self::row( $stop['depart'], $stops[ $last ]['station'], $route );
				}
				// It arrives at every stop but its first, from its first.
				if ( $index > 0 && '' !== $stop['arrive'] ) {
					$stations[ $key ]['arr'][] = self::row( $stop['arrive'], $stops[0]['station'], $route );
				}
			}
		}

		foreach ( $stations as &$station ) {
			foreach ( array( 'dep', 'arr' ) as $board ) {
				usort(
					$station[ $board ],
					static fn( array $a, array $b ): int => array( self::night_key( $a['min'] ), $a['train'] ) <=> array( self::night_key( $b['min'] ), $b['train'] )
				);
			}
		}
		unset( $station );

		$order = array_keys( $stations );
		usort(
			$order,
			static fn( string $a, string $b ): int => array( count( $stations[ $b ]['dep'] ), $stations[ $a ]['name'] ) <=> array( count( $stations[ $a ]['dep'] ), $stations[ $b ]['name'] )
		);

		return compact( 'stations', 'order' );
	}

	/**
	 * "13 h 15 min", "9 h", "45 min".
	 */
	public static function duration_label( int $minutes ): string {
		$hours = intdiv( $minutes, 60 );
		$rest  = $minutes % 60;

		if ( 0 === $hours ) {
			return $rest . ' min';
		}

		return 0 === $rest ? $hours . ' h' : $hours . ' h ' . $rest . ' min';
	}

	/**
	 * One line of a board.
	 *
	 * @param string $time  "HH:MM".
	 * @param string $place The station the board names: the destination on a departure board, the origin on an arrival board.
	 * @param array  $route The route the train runs on.
	 */
	private static function row( string $time, string $place, array $route ): array {
		return array(
			'time'  => $time,
			'min'   => (int) self::minutes( $time ),
			'place' => $place,
			'train' => (string) $route['train'],
			'url'   => (string) $route['url'],
		);
	}
}
