<?php
/**
 * Class schedule: which weekdays each group trains, and whether a date can be booked for a trial
 * class. Rows are typed by hand in Ajustes → Horarios ("adult | Martes | 17:30 | 19:30").
 *
 * @package Pura\Core
 */

declare( strict_types=1 );

namespace Pura\Core;

defined( 'ABSPATH' ) || exit;

final class Schedule {

	/** Normalized day name => ISO weekday (1 = Monday). */
	private const WEEKDAYS = array(
		'lunes'     => 1,
		'martes'    => 2,
		'miercoles' => 3,
		'jueves'    => 4,
		'viernes'   => 5,
		'sabado'    => 6,
		'domingo'   => 7,
	);

	/**
	 * Rows of a group, as saved.
	 *
	 * @return array<int, array{group?:string,day?:string,start?:string,end?:string}>
	 */
	public static function rows( string $group ): array {
		$rows = Settings::get( 'schedule', array() );

		return array_values( array_filter( is_array( $rows ) ? $rows : array(), static fn ( $row ) => is_array( $row ) && ( $row['group'] ?? '' ) === $group ) );
	}

	/**
	 * ISO weekday of a day name, or 0. Case, spaces and accents do not matter: "Miércoles " → 3.
	 */
	public static function weekday( string $day ): int {
		$day = strtr(
			mb_strtolower( trim( $day ) ),
			array(
				'á' => 'a',
				'é' => 'e',
				'í' => 'i',
				'ó' => 'o',
				'ú' => 'u',
			)
		);

		return self::WEEKDAYS[ $day ] ?? 0;
	}

	/**
	 * Classes of a group whose day name is recognized. Empty means the schedule cannot tell which
	 * days have class, so callers must not reject dates because of it.
	 *
	 * @return array<int, array{weekday:int,start:string,end:string}>
	 */
	public static function classes( string $group ): array {
		$classes = array();
		foreach ( self::rows( $group ) as $row ) {
			$weekday = self::weekday( (string) ( $row['day'] ?? '' ) );
			if ( $weekday ) {
				$classes[] = array(
					'weekday' => $weekday,
					'start'   => (string) ( $row['start'] ?? '' ),
					'end'     => (string) ( $row['end'] ?? '' ),
				);
			}
		}

		return $classes;
	}

	/**
	 * Dates without class (holidays, trips), from Ajustes → Horarios.
	 *
	 * @return string[] Y-m-d.
	 */
	public static function closed_dates(): array {
		return self::parse_dates( (string) Settings::get( 'closed_dates', '' ) );
	}

	/**
	 * Valid, unique, sorted Y-m-d dates found in a text, one per line.
	 *
	 * @return string[]
	 */
	public static function parse_dates( string $text ): array {
		$dates = array();
		foreach ( preg_split( '/[\s,;]+/', $text ) ?: array() as $value ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
			if ( $date && $date->format( 'Y-m-d' ) === $value ) {
				$dates[] = $value;
			}
		}
		$dates = array_values( array_unique( $dates ) );
		sort( $dates );

		return $dates;
	}

	/**
	 * Why a trial class cannot be booked on a date, or '' when it can.
	 *
	 * @param string             $date  Valid Y-m-d.
	 * @param string             $group adult|kids.
	 * @param \DateTimeImmutable $now   Current time in the site's timezone.
	 */
	public static function trial_date_error( string $date, string $group, \DateTimeImmutable $now ): string {
		$today = $now->format( 'Y-m-d' );
		if ( $date < $today ) {
			return 'La fecha de la clase de prueba no puede ser anterior a hoy.';
		}
		if ( in_array( $date, self::closed_dates(), true ) ) {
			return 'Ese día no hay clase. Elige otra fecha para tu clase de prueba.';
		}

		$classes = self::classes( $group );
		if ( ! $classes ) {
			return '';
		}

		$weekday = (int) ( new \DateTimeImmutable( $date ) )->format( 'N' );
		$on_day  = array_filter( $classes, static fn ( $row ) => $row['weekday'] === $weekday );
		if ( ! $on_day ) {
			return 'Ese día no hay clase de tu grupo. Elige otra fecha para tu clase de prueba.';
		}

		if ( $date === $today ) {
			$time     = $now->format( 'H:i' );
			$upcoming = array_filter( $on_day, static fn ( $row ) => '' === $row['start'] || self::minutes( $row['start'] ) > self::minutes( $time ) );
			if ( ! $upcoming ) {
				return 'La clase de hoy ya empezó. Elige otra fecha para tu clase de prueba.';
			}
		}

		return '';
	}

	/**
	 * Minutes since midnight for "17:30" or "9:00".
	 */
	private static function minutes( string $time ): int {
		$parts = array_map( 'intval', explode( ':', $time ) );

		return $parts[0] * 60 + ( $parts[1] ?? 0 );
	}
}
