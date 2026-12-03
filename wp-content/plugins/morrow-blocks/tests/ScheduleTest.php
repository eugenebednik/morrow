<?php
/**
 * Tests for the timetable arithmetic.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks\Tests;

use Morrow\Blocks\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ScheduleTest extends TestCase {

	/** New York to Atlanta: leaves in the evening, arrives the next morning. */
	private const NEW_YORK_ATLANTA = array(
		array( 'station' => 'New York', 'arrive' => '', 'depart' => '20:10' ),
		array( 'station' => 'Philadelphia', 'arrive' => '21:38', 'depart' => '21:42' ),
		array( 'station' => 'Washington', 'arrive' => '23:38', 'depart' => '23:46' ),
		array( 'station' => 'Charlotte', 'arrive' => '05:20', 'depart' => '05:28' ),
		array( 'station' => 'Atlanta', 'arrive' => '09:25', 'depart' => '' ),
	);

	/** Raleigh to Cleveland: passes Washington just after midnight. */
	private const RALEIGH_CLEVELAND = array(
		array( 'station' => 'Raleigh', 'arrive' => '', 'depart' => '19:12' ),
		array( 'station' => 'Washington', 'arrive' => '00:02', 'depart' => '00:12' ),
		array( 'station' => 'Pittsburgh', 'arrive' => '05:14', 'depart' => '05:22' ),
		array( 'station' => 'Cleveland', 'arrive' => '07:48', 'depart' => '' ),
	);

	#[DataProvider( 'times' )]
	public function test_minutes_reads_a_clock_time( string $time, ?int $expected ): void {
		$this->assertSame( $expected, Schedule::minutes( $time ) );
	}

	public static function times(): array {
		return array(
			'evening'            => array( '20:10', 1210 ),
			'midnight'           => array( '00:00', 0 ),
			'last minute'        => array( '23:59', 1439 ),
			'one-digit hour'     => array( '7:05', 425 ),
			'padded with spaces' => array( ' 08:02 ', 482 ),
			'hour 24'            => array( '24:00', null ),
			'minute 60'          => array( '12:60', null ),
			'empty'              => array( '', null ),
			'words'              => array( 'soon', null ),
			'seconds'            => array( '08:02:30', null ),
		);
	}

	public function test_format_wraps_around_the_day(): void {
		$this->assertSame( '20:10', Schedule::format( 1210 ) );
		$this->assertSame( '00:00', Schedule::format( 1440 ) );
		$this->assertSame( '23:59', Schedule::format( -1 ) );
	}

	public function test_night_key_puts_the_evening_before_the_small_hours(): void {
		$evening  = Schedule::night_key( (int) Schedule::minutes( '20:10' ) );
		$midnight = Schedule::night_key( (int) Schedule::minutes( '00:12' ) );
		$morning  = Schedule::night_key( (int) Schedule::minutes( '07:02' ) );

		$this->assertLessThan( $midnight, $evening );
		$this->assertLessThan( $morning, $midnight );
		$this->assertSame( 0, Schedule::night_key( 720 ), 'The night-train day starts at noon.' );
		$this->assertSame( 1439, Schedule::night_key( 719 ) );
	}

	#[DataProvider( 'station_names' )]
	public function test_slug_keeps_letters_with_diacritics( string $name, string $expected ): void {
		$this->assertSame( $expected, Schedule::slug( $name ) );
	}

	public static function station_names(): array {
		return array(
			array( 'New York', 'new-york' ),
			array( '  West Palm Beach ', 'west-palm-beach' ),
			array( 'Washington, D.C.', 'washington-d-c' ),
			array( 'St. Louis', 'st-louis' ),
			array( 'Montréal Central', 'montréal-central' ),
		);
	}

	public function test_clean_stops_drops_what_cannot_be_shown(): void {
		$clean = Schedule::clean_stops(
			array(
				array( 'station' => ' New York ', 'arrive' => '', 'depart' => '7:05' ),
				array( 'station' => '', 'arrive' => '08:00', 'depart' => '08:02' ),
				array( 'station' => 'Nowhere', 'arrive' => '', 'depart' => '' ),
				array( 'station' => 'Philadelphia', 'arrive' => '25:00', 'depart' => '21:42' ),
				'not a stop',
				array( 'station' => 'Atlanta', 'arrive' => '09:25' ),
			)
		);

		$this->assertSame(
			array(
				array( 'station' => 'New York', 'arrive' => '', 'depart' => '07:05' ),
				array( 'station' => 'Philadelphia', 'arrive' => '', 'depart' => '21:42' ),
				array( 'station' => 'Atlanta', 'arrive' => '09:25', 'depart' => '' ),
			),
			$clean
		);
	}

	public function test_clean_stops_accepts_anything(): void {
		$this->assertSame( array(), Schedule::clean_stops( null ) );
		$this->assertSame( array(), Schedule::clean_stops( 'New York' ) );
		$this->assertSame( array(), Schedule::clean_stops( array() ) );
	}

	public function test_timeline_counts_the_day_after_midnight(): void {
		$timeline = Schedule::timeline( self::NEW_YORK_ATLANTA );

		$this->assertSame( array( 0, 0, 0, 1, 1 ), array_column( $timeline, 'day' ) );
		$this->assertSame( array( 0, 92, 216, 558, 795 ), array_column( $timeline, 'elapsed' ) );
		$this->assertSame( 'Charlotte', $timeline[3]['station'] );
	}

	public function test_timeline_when_midnight_passes_while_the_train_stands(): void {
		$timeline = Schedule::timeline(
			array(
				array( 'station' => 'A', 'arrive' => '', 'depart' => '22:00' ),
				array( 'station' => 'B', 'arrive' => '23:58', 'depart' => '00:04' ),
				array( 'station' => 'C', 'arrive' => '06:00', 'depart' => '' ),
			)
		);

		$this->assertSame( 0, $timeline[1]['day'], 'A stop is on the day the train arrives there.' );
		$this->assertSame( 124, $timeline[1]['elapsed'] );
		$this->assertSame( 1, $timeline[2]['day'] );
		$this->assertSame( 480, $timeline[2]['elapsed'] );
	}

	public function test_summary_of_a_route(): void {
		$this->assertSame(
			array(
				'origin'      => 'New York',
				'destination' => 'Atlanta',
				'departs'     => '20:10',
				'arrives'     => '09:25',
				'minutes'     => 795,
				'calls'       => 3,
			),
			Schedule::summary( self::NEW_YORK_ATLANTA )
		);
	}

	public function test_summary_needs_two_stops(): void {
		$this->assertNull( Schedule::summary( array() ) );
		$this->assertNull( Schedule::summary( array( self::NEW_YORK_ATLANTA[0] ) ) );
	}

	public function test_build_makes_a_board_for_every_station(): void {
		$schedule = Schedule::build( self::routes() );

		$this->assertSame(
			array( 'washington', 'charlotte', 'new-york', 'philadelphia', 'pittsburgh', 'raleigh', 'atlanta', 'cleveland' ),
			$schedule['order'],
			'Busiest first, then by name. A terminus has no departures, so it comes last.'
		);
		$this->assertSame( 'New York', $schedule['stations']['new-york']['name'] );
	}

	public function test_a_departure_board_names_the_destination_in_evening_order(): void {
		$washington = Schedule::build( self::routes() )['stations']['washington'];

		$this->assertSame(
			array(
				array( 'time' => '23:46', 'min' => 1426, 'place' => 'Atlanta', 'train' => 'MW 71', 'url' => '/routes/new-york-atlanta/' ),
				array( 'time' => '00:12', 'min' => 12, 'place' => 'Cleveland', 'train' => 'MW 82', 'url' => '/routes/raleigh-cleveland/' ),
			),
			$washington['dep']
		);
	}

	public function test_an_arrival_board_names_the_origin(): void {
		$schedule = Schedule::build( self::routes() );

		$this->assertSame( array( 'New York' ), array_column( $schedule['stations']['philadelphia']['arr'], 'place' ) );
		$this->assertSame(
			array( 'New York', 'Raleigh' ),
			array_column( $schedule['stations']['washington']['arr'], 'place' ),
			'23:38 from New York comes before 00:02 from Raleigh.'
		);
	}

	public function test_a_train_does_not_leave_its_last_stop_or_arrive_at_its_first(): void {
		$stations = Schedule::build( self::routes() )['stations'];

		$this->assertSame( array(), $stations['atlanta']['dep'] );
		$this->assertSame( array(), $stations['raleigh']['arr'] );
		$this->assertCount( 1, $stations['atlanta']['arr'] );
		$this->assertCount( 1, $stations['raleigh']['dep'] );
	}

	public function test_build_skips_a_route_with_one_stop(): void {
		$schedule = Schedule::build(
			array(
				array(
					'train' => 'MW 1',
					'url'   => '/routes/nowhere/',
					'stops' => array( self::NEW_YORK_ATLANTA[0] ),
				),
			)
		);

		$this->assertSame( array( 'stations' => array(), 'order' => array() ), $schedule );
	}

	#[DataProvider( 'durations' )]
	public function test_duration_label( int $minutes, string $expected ): void {
		$this->assertSame( $expected, Schedule::duration_label( $minutes ) );
	}

	public static function durations(): array {
		return array(
			array( 795, '13 h 15 min' ),
			array( 540, '9 h' ),
			array( 45, '45 min' ),
			array( 0, '0 min' ),
		);
	}

	private static function routes(): array {
		return array(
			array(
				'train' => 'MW 71',
				'url'   => '/routes/new-york-atlanta/',
				'stops' => self::NEW_YORK_ATLANTA,
			),
			array(
				'train' => 'MW 82',
				'url'   => '/routes/raleigh-cleveland/',
				'stops' => self::RALEIGH_CLEVELAND,
			),
		);
	}
}
