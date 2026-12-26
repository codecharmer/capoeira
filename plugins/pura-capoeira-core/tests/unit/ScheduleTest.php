<?php
/**
 * @package Pura\Core\Tests
 */

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;
use Pura\Core\Schedule;

final class ScheduleTest extends TestCase {

	protected function setUp(): void {
		pura_test_settings();
	}

	/** Friday 25 December 2026, 12:00 in Cuernavaca. */
	private function now( string $time = '2026-12-25 12:00' ): DateTimeImmutable {
		return new DateTimeImmutable( $time, new DateTimeZone( 'America/Mexico_City' ) );
	}

	public function test_day_names_match_with_or_without_accents(): void {
		$this->assertSame( 3, Schedule::weekday( 'Miércoles ' ) );
		$this->assertSame( 3, Schedule::weekday( 'miercoles' ) );
		$this->assertSame( 6, Schedule::weekday( 'SÁBADO' ) );
		$this->assertSame( 0, Schedule::weekday( 'Martes y jueves' ) );
	}

	public function test_only_the_days_of_the_group_can_be_booked(): void {
		// 2026-12-28 is a Monday.
		$this->assertStringContainsString( 'no hay clase de tu grupo', Schedule::trial_date_error( '2026-12-28', 'adult', $this->now() ) );
		$this->assertSame( '', Schedule::trial_date_error( '2026-12-29', 'adult', $this->now() ) );
		$this->assertStringContainsString( 'no hay clase de tu grupo', Schedule::trial_date_error( '2026-12-29', 'kids', $this->now() ) );
		$this->assertSame( '', Schedule::trial_date_error( '2026-12-30', 'kids', $this->now() ) );
	}

	public function test_past_dates_and_classes_that_already_started_are_rejected(): void {
		$this->assertStringContainsString( 'anterior a hoy', Schedule::trial_date_error( '2026-12-24', 'adult', $this->now() ) );
		$this->assertSame( '', Schedule::trial_date_error( '2026-12-25', 'kids', $this->now( '2026-12-25 16:59' ) ) );
		$this->assertStringContainsString( 'ya empezó', Schedule::trial_date_error( '2026-12-25', 'kids', $this->now( '2026-12-25 17:00' ) ) );
	}

	public function test_closed_dates_are_rejected(): void {
		pura_test_settings( array( 'closed_dates' => "2027-01-01\nmañana\n2026-12-31\n2027-02-30\n2027-01-01" ) );

		$this->assertSame( array( '2026-12-31', '2027-01-01' ), Schedule::closed_dates() );
		$this->assertStringContainsString( 'no hay clase', Schedule::trial_date_error( '2027-01-01', 'kids', $this->now() ) );
		$this->assertSame( '', Schedule::trial_date_error( '2027-01-06', 'kids', $this->now() ) );
	}

	public function test_an_unreadable_schedule_never_blocks_a_booking(): void {
		pura_test_settings(
			array(
				'schedule' => array(
					array(
						'group' => 'adult',
						'day'   => 'Martes y jueves',
						'start' => '17:30',
						'end'   => '19:30',
					),
				),
			)
		);

		$this->assertSame( array(), Schedule::classes( 'adult' ) );
		$this->assertSame( '', Schedule::trial_date_error( '2026-12-28', 'adult', $this->now() ) );
	}
}
