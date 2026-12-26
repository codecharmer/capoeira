<?php
/**
 * Booking bar: on phones the header only has the logo and the menu, so the trial class stays one
 * tap away at the bottom of the pages that sell it. theme.js hides it while a booking button of
 * the page is on screen.
 *
 * @package Pura
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/** Pages that carry the bar, besides the front page. */
const PURA_THEME_BOOKING_BAR_PAGES = array( 'clases', 'trayectoria', 'galeria', 'contacto' );

/**
 * Price of the trial class in pesos, or null when it is not offered.
 */
function pura_theme_trial_price(): ?float {
	if ( ! function_exists( 'pura_inscription_plans' ) ) {
		return null;
	}

	foreach ( pura_inscription_plans( 'adult' ) as $plan ) {
		if ( 'trial' === $plan['id'] ) {
			return (float) $plan['amount'];
		}
	}

	return null;
}

function pura_theme_booking_bar(): void {
	if ( ! is_front_page() && ! is_page( PURA_THEME_BOOKING_BAR_PAGES ) ) {
		return;
	}

	$price = pura_theme_trial_price();
	if ( null === $price ) {
		return;
	}

	$url = add_query_arg( 'plan', 'trial', Pura\Core\Settings::page_url( 'inscriptions' ) );
	?>
	<div class="booking-bar" role="region" aria-label="<?php esc_attr_e( 'Reservar clase de prueba', 'pura' ); ?>" data-booking-bar>
		<p class="booking-bar__text">
			<?php esc_html_e( 'Clase de prueba', 'pura' ); ?>
			<strong><?php echo esc_html( pura_format_pesos( $price ) . ' ' . (string) pura_setting( 'currency', 'MXN' ) ); ?></strong>
		</p>
		<a class="btn btn--primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Agendar', 'pura' ); ?></a>
	</div>
	<?php
}
add_action( 'wp_footer', 'pura_theme_booking_bar', 9 );
