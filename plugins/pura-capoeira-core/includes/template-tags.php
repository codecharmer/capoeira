<?php
/**
 * Global helpers for themes. A theme checks function_exists() on one of them to know the plugin
 * is active.
 *
 * @package Pura\Core
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * @return array<string, mixed>
 */
function pura_settings(): array {
	return Pura\Core\Settings::all();
}

/**
 * @param mixed $fallback Fallback value.
 * @return mixed
 */
function pura_setting( string $key, $fallback = null ) {
	return Pura\Core\Settings::get( $key, $fallback );
}

/**
 * Plans for display, amounts in pesos.
 *
 * @return array<int, array{id:string,label:string,note:string,amount:float,allow_addon:bool}>
 */
function pura_inscription_plans( string $group = 'adult' ): array {
	return Pura\Core\Pricing::plans_in_pesos( Pura\Core\Pricing::group( $group ) );
}

/**
 * "$1,150" or "$2,932.50" from a peso amount.
 */
function pura_format_pesos( float $pesos ): string {
	return Pura\Core\Pricing::format_pesos( (int) round( $pesos * 100 ) );
}

/**
 * Schedule rows, optionally filtered by group.
 *
 * @return array<int, array{group:string,day:string,start:string,end:string}>
 */
function pura_schedule( ?string $group = null ): array {
	$rows = Pura\Core\Settings::get( 'schedule', array() );
	$rows = is_array( $rows ) ? $rows : array();

	if ( null === $group ) {
		return $rows;
	}

	return array_values(
		array_filter(
			$rows,
			static fn ( $row ) => is_array( $row ) && ( $row['group'] ?? '' ) === $group
		)
	);
}

/**
 * What the browser needs to offer the next class days of a trial class. The dates themselves are
 * worked out in the browser: the page cache would serve yesterday's.
 *
 * @return array{classes:array<string,array<int,array{weekday:int,start:string,end:string}>>,closed:string[],timezone:string}
 */
function pura_trial_schedule(): array {
	return array(
		'classes'  => array(
			'adult' => Pura\Core\Schedule::classes( 'adult' ),
			'kids'  => Pura\Core\Schedule::classes( 'kids' ),
		),
		'closed'   => Pura\Core\Schedule::closed_dates(),
		'timezone' => wp_timezone_string(),
	);
}

function pura_whatsapp_url( string $text = '' ): string {
	return Pura\Core\Settings::whatsapp_url( $text );
}

/**
 * URL of the Aviso de Privacidad.
 */
function pura_privacy_url(): string {
	return Pura\Core\Settings::privacy_url();
}

/**
 * URL of the "Mi cuenta" page.
 */
function pura_account_url(): string {
	return Pura\Core\Settings::page_url( 'account' );
}

/**
 * Configured sign-in providers for the front end.
 *
 * @return array<int, array{id:string,label:string,startUrl:string}>
 */
function pura_auth_providers(): array {
	return Pura\Core\Auth\Providers::configured();
}
