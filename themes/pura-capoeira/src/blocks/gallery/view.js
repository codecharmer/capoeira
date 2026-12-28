/**
 * Gallery: category filter and on-page video player. Cards are server-rendered links to the video
 * file; without this script they open the file directly.
 */

const OPEN = { duration: 340, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' };
const CLOSE = { duration: 220, easing: 'cubic-bezier(0.4, 0, 1, 1)' };

const find = ( name, root ) => root.querySelector( `[data-js="${ name }"]` );
const findAll = ( name, root ) =>
	Array.from( root.querySelectorAll( `[data-js="${ name }"]` ) );
const reducedMotion = () =>
	window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

function initFilters( root ) {
	const buttons = findAll( 'gallery-filter', root );
	const cards = Array.from( root.querySelectorAll( '.gallery-card' ) );

	buttons.forEach( ( button ) => {
		button.addEventListener( 'click', () => {
			const category = button.dataset.category || '';
			cards.forEach( ( card ) => {
				const slugs = ( card.dataset.category || '' ).split( /\s+/ );
				card.hidden = category !== '' && ! slugs.includes( category );
			} );
			buttons.forEach( ( other ) => {
				other.classList.toggle( 'is-active', other === button );
				other.setAttribute(
					'aria-pressed',
					String( other === button )
				);
			} );
		} );
	} );
}

function initPlayer( root ) {
	const dialog = find( 'gallery-player', root );
	if ( ! dialog || typeof dialog.showModal !== 'function' ) {
		return;
	}
	const panel = find( 'gallery-panel', dialog );
	const stage = find( 'gallery-stage', dialog );
	const video = find( 'gallery-video', dialog );
	const error = find( 'gallery-error', dialog );
	let opener = null;
	let motion = null;

	// Where the stage has to sit to cover the card it came from.
	function cardTransform() {
		const from = opener
			.querySelector( '.gallery-card__frame' )
			.getBoundingClientRect();
		const to = stage.getBoundingClientRect();
		const x = from.left + from.width / 2 - ( to.left + to.width / 2 );
		const y = from.top + from.height / 2 - ( to.top + to.height / 2 );
		return `translate(${ x }px, ${ y }px) scale(${
			from.width / to.width
		})`;
	}

	function open( link ) {
		const poster = link.querySelector( 'img' );
		const ratio = poster
			? poster.getAttribute( 'width' ) / poster.getAttribute( 'height' )
			: 16 / 9;

		opener = link;
		error.hidden = true;
		find( 'gallery-title', dialog ).textContent = link.dataset.title;
		find( 'gallery-meta', dialog ).textContent = link.dataset.meta;
		dialog.style.setProperty( '--ratio', ratio.toFixed( 4 ) );
		if ( poster ) {
			video.poster = poster.currentSrc || poster.src;
		}
		video.src = link.href;
		dialog.classList.remove( 'is-closing' );
		dialog.showModal();
		// Started inside the click so the browser allows sound. If it still refuses, the
		// controls are there to press play.
		video.play().catch( () => {} );

		if ( ! reducedMotion() ) {
			motion = stage.animate(
				[ { transform: cardTransform() }, { transform: 'none' } ],
				OPEN
			);
		}
	}

	function close() {
		video.pause();
		if ( reducedMotion() || dialog.classList.contains( 'is-closing' ) ) {
			dialog.close();
			return;
		}
		// Leave from wherever the stage is now, so closing mid-opening does not jump.
		const current = window.getComputedStyle( stage ).transform;
		motion?.cancel();
		dialog.classList.add( 'is-closing' );
		motion = stage.animate(
			[ { transform: current }, { transform: cardTransform() } ],
			{ ...CLOSE, fill: 'forwards' }
		);
		motion.onfinish = () => dialog.close();
	}

	root.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( '[data-js="gallery-play"]' );
		const newTab =
			event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;
		if ( link && ! newTab ) {
			event.preventDefault();
			open( link );
		}
	} );

	find( 'gallery-close', dialog ).addEventListener( 'click', close );
	dialog.addEventListener( 'click', ( event ) => {
		if ( event.target === dialog || event.target === panel ) {
			close();
		}
	} );
	dialog.addEventListener( 'cancel', ( event ) => {
		event.preventDefault();
		close();
	} );
	dialog.addEventListener( 'close', () => {
		motion?.cancel();
		motion = null;
		dialog.classList.remove( 'is-closing' );
		video.pause();
		video.removeAttribute( 'src' );
		video.removeAttribute( 'poster' );
		video.load();
		opener?.focus( { preventScroll: true } );
	} );
	video.addEventListener( 'error', () => {
		error.hidden = ! video.hasAttribute( 'src' );
	} );
}

document.querySelectorAll( '.wp-block-pura-gallery' ).forEach( ( root ) => {
	initFilters( root );
	initPlayer( root );
} );
