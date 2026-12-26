/**
 * Pura Capoeira theme behaviour.
 *
 * Reveal-on-scroll and the mobile booking bar live here. Navigation, overlay menu, active link, and the footer year
 * are handled by core blocks; interactive features are per-block view scripts.
 */

/* global IntersectionObserver */
const REVEAL_SELECTOR = '.reveal';
const VISIBLE_CLASS = 'is-visible';

function revealAll( elements ) {
	elements.forEach( ( el ) => el.classList.add( VISIBLE_CLASS ) );
}

function initReveal() {
	const elements = Array.from( document.querySelectorAll( REVEAL_SELECTOR ) );
	if ( ! elements.length ) {
		return;
	}

	const reduceMotion = window.matchMedia?.(
		'(prefers-reduced-motion: reduce)'
	).matches;
	if ( reduceMotion || ! ( 'IntersectionObserver' in window ) ) {
		revealAll( elements );
		return;
	}

	const observer = new IntersectionObserver(
		( entries ) => {
			entries.forEach( ( entry ) => {
				if ( entry.isIntersecting ) {
					entry.target.classList.add( VISIBLE_CLASS );
					observer.unobserve( entry.target );
				}
			} );
		},
		{ threshold: 0.12 }
	);

	elements.forEach( ( el ) => observer.observe( el ) );
}

/**
 * Mobile booking bar: shown only while none of the page's own trial-class buttons is on screen, so
 * the same action never appears twice.
 */
function initBookingBar() {
	const bar = document.querySelector( '[data-booking-bar]' );
	if ( ! bar || ! ( 'IntersectionObserver' in window ) ) {
		return;
	}

	const visible = new Set();
	const observer = new IntersectionObserver( ( entries ) => {
		entries.forEach( ( { target, isIntersecting } ) =>
			isIntersecting ? visible.add( target ) : visible.delete( target )
		);
		bar.classList.toggle( 'is-visible', visible.size === 0 );
	} );

	const buttons = document.querySelectorAll( 'main a[href*="plan=trial"]' );
	buttons.forEach( ( button ) => observer.observe( button ) );
	if ( ! buttons.length ) {
		bar.classList.add( 'is-visible' );
	}
}

function init() {
	initReveal();
	initBookingBar();
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', init );
} else {
	init();
}
