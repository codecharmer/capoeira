/**
 * Inscription form. Port of the static site's initInscription(): plans, group, add-on, trial
 * date, promo code, signed-in student session, summary, submit, and Stripe return handling.
 *
 * Prices come from the block's data-config (both groups) and from validate-promo responses;
 * nothing is hard-coded here. The server re-resolves pricing on submit.
 */

import { dayLabel, nextClassDays } from './trial-days';

const $ = ( sel, ctx = document ) => ctx.querySelector( sel );
const $$ = ( sel, ctx = document ) => Array.from( ctx.querySelectorAll( sel ) );

function restUrl( path ) {
	const base =
		( window.puraConfig && window.puraConfig.restUrl ) ||
		'/wp-json/pura/v1/';
	return base.replace( /\/?$/, '/' ) + path;
}

async function postJson( path, payload ) {
	const headers = {
		'Content-Type': 'application/json',
		Accept: 'application/json',
	};
	// Signed-in students authenticate the request with a REST nonce (see pura-auth.js).
	const nonce = window.puraAuth ? await window.puraAuth.nonce() : null;
	if ( nonce ) {
		headers[ 'X-WP-Nonce' ] = nonce;
	}
	const res = await fetch( restUrl( path ), {
		method: 'POST',
		credentials: 'same-origin',
		headers,
		body: JSON.stringify( payload ),
	} );
	let json = {};
	try {
		json = await res.json();
	} catch ( _err ) {
		json = {};
	}
	return { res, json };
}

/**
 * The schedule as it is now: the page itself may come from the server's page cache. The changing
 * parameter keeps this request out of that cache whatever its rules are.
 *
 * @return {Promise<Object|null>} Schedule, or null when it could not be read.
 */
async function fetchSchedule() {
	try {
		const url = new URL(
			restUrl( 'inscriptions/schedule' ),
			window.location.href
		);
		url.searchParams.set( 't', String( Date.now() ) );
		const res = await fetch( url, {
			credentials: 'omit',
			headers: { Accept: 'application/json' },
		} );
		const json = await res.json();
		return res.ok && json.ok && json.schedule?.classes
			? json.schedule
			: null;
	} catch ( _err ) {
		return null;
	}
}

const prefersReducedMotion = () =>
	!! window.matchMedia?.( '(prefers-reduced-motion: reduce)' ).matches;

/**
 * Count from the number on screen to a new one. Calling it again mid-way starts from wherever the
 * count is, so quick changes never queue up. The first value is shown without counting.
 *
 * @param {HTMLElement}                 el     Element that shows the number.
 * @param {( value: number ) => string} format Number to text.
 * @return {( value: number ) => void} Setter.
 */
function createCounter( el, format ) {
	const DURATION = 250;
	let shown = null;
	let frame = 0;
	let settle = 0;

	return ( target ) => {
		window.cancelAnimationFrame( frame );
		window.clearTimeout( settle );
		const finish = () => {
			window.cancelAnimationFrame( frame );
			shown = target;
			el.textContent = format( target );
		};
		if ( shown === null || shown === target || prefersReducedMotion() ) {
			finish();
			return;
		}
		const from = shown;
		const startedAt = window.performance.now();
		const step = ( now ) => {
			const t = Math.min( 1, Math.max( 0, now - startedAt ) / DURATION );
			const eased = 1 - Math.pow( 1 - t, 3 );
			shown = Math.round( from + ( target - from ) * eased );
			el.textContent = format( shown );
			if ( t < 1 ) {
				frame = window.requestAnimationFrame( step );
			}
		};
		frame = window.requestAnimationFrame( step );
		// The amount must end up right even where frames are paused (a background tab).
		settle = window.setTimeout( finish, DURATION + 50 );
	};
}

/**
 * Slide one highlight between the options of a radio group instead of repainting each card.
 *
 * @param {HTMLElement} container Element that holds the options and the highlight.
 * @param {HTMLElement} glider    The highlight.
 */
function initGlider( container, glider ) {
	const place = () => {
		const active = $( 'input:checked', container )?.closest( 'label' );
		if ( ! active || ! active.offsetWidth ) {
			return;
		}
		glider.style.width = `${ active.offsetWidth }px`;
		glider.style.height = `${ active.offsetHeight }px`;
		glider.style.transform = `translate(${ active.offsetLeft }px, ${ active.offsetTop }px)`;
		if ( ! container.classList.contains( 'has-glider' ) ) {
			container.classList.add( 'has-glider' );
			// Start sliding only after the first position is painted.
			window.requestAnimationFrame( () =>
				window.requestAnimationFrame( () =>
					glider.classList.add( 'is-ready' )
				)
			);
		}
	};
	container.addEventListener( 'change', place );
	if ( 'ResizeObserver' in window ) {
		new window.ResizeObserver( place ).observe( container );
	}
	place();
	return place;
}

function initInscription( root ) {
	const form = $( '[data-inscription-form]', root );
	if ( ! form ) {
		return;
	}

	let config = {
		currency: 'MXN',
		addon_amount: 1700,
		plans: { adult: [], kids: [] },
		schedule: null,
	};
	try {
		config = Object.assign(
			config,
			JSON.parse( root.dataset.config || '{}' )
		);
	} catch ( _err ) {
		// keep defaults
	}

	const addonWrap = $( '[data-inscription-addon]', root );
	const addonInput = addonWrap ? $( 'input', addonWrap ) : null;
	const promoInput = $( '[data-inscription-promo]', root );
	const promoApplyBtn = $( '[data-inscription-promo-apply]', root );
	const promoNote = $( '[data-inscription-promo-note]', root );
	const paymodeWrap = $( '[data-inscription-paymode]', root );
	const trialWrap = $( '[data-inscription-trial]', root );
	const trialFields = $( '[data-inscription-trial-fields]', root );
	const trialDays = $( '[data-inscription-trial-days]', root );
	const trialFallback = $( '[data-inscription-trial-fallback]', root );
	const trialInput = $( '[data-inscription-trial-input]', root );
	const othersWrap = $( '[data-inscription-others]', root );
	const moreBtn = $( '[data-inscription-more]', root );
	const groupBlock = $( '[data-inscription-group]', root );
	const groupOptions = $( '[data-inscription-group-options]', root );
	const glider = $( '[data-inscription-glider]', root );
	const addressField = $( '[data-inscription-address]', root );
	const studentWrap = $( '[data-inscription-student]', root );
	const modeWrap = $( '[data-inscription-mode]', root );
	const sessionWrap = $( '[data-inscription-session]', root );

	// Signed-in student (Mi cuenta) with a linked record: the server uses that record.
	let session = null;
	const summaryLabel = $( '[data-inscription-summary-label]', root );
	const summaryTotal = $( '[data-inscription-summary-total]', root );
	const resultEl = $( '[data-inscription-result]', root );
	const submitBtn = $( '[data-inscription-submit]', root );
	const submitLabel = $( '[data-inscription-submit-label]', root );
	const statusEl = $( '[data-inscription-status]', root );

	const currency = config.currency || 'MXN';
	const money = ( n ) =>
		new Intl.NumberFormat( 'es-MX', {
			style: 'currency',
			currency,
		} ).format( n ) +
		' ' +
		currency;

	const setTotal = summaryTotal
		? createCounter( summaryTotal, money )
		: () => {};

	const currentGroup = () =>
		$( 'input[name="inscription_group"]:checked', form )?.value || 'adult';
	const currentMode = () => ( session && session.student ? 'member' : 'new' );
	const selectedPlan = () => $( 'input[name="plan"]:checked', form );

	// Promo state for the current session. `plans` holds promo-priced plans for the group.
	const promoState = {
		type: 'none',
		free: false,
		paymentOptional: false,
		plans: null,
		monthly: null,
	};

	const basePlans = () =>
		config.plans[ currentGroup() ] || config.plans.adult || [];
	const effectivePlans = () =>
		promoState.type === 'current' && promoState.plans
			? promoState.plans
			: basePlans();

	function applyPlanPrices( plans ) {
		plans.forEach( ( plan ) => {
			const input = $( `input[name="plan"][value="${ plan.id }"]`, form );
			if ( input ) {
				input.setAttribute( 'data-amount', String( plan.amount ) );
				input.setAttribute(
					'data-allow-addon',
					plan.allow_addon ? '1' : '0'
				);
			}
			const priceEl = $( `[data-plan-price="${ plan.id }"]`, form );
			if ( priceEl ) {
				priceEl.textContent = money( plan.amount );
			}
			const noteEl = $( `[data-plan-note="${ plan.id }"]`, form );
			if ( noteEl && plan.note ) {
				noteEl.textContent = plan.note;
			}
		} );
	}

	function resetPromoPricing() {
		promoState.type = 'none';
		promoState.free = false;
		promoState.paymentOptional = false;
		promoState.plans = null;
		promoState.monthly = null;
		applyPlanPrices( effectivePlans() );
	}

	const payLaterSelected = () =>
		!! paymodeWrap &&
		! paymodeWrap.hidden &&
		$( 'input[name="payment_mode"]:checked', form )?.value === 'later';

	const requiredStudentInputs = studentWrap
		? $$(
				'input[required], select[required], textarea[required]',
				studentWrap
		  )
		: [];

	function updateModeUi() {
		const isMember = currentMode() === 'member';
		if ( studentWrap ) {
			studentWrap.hidden = isMember;
			requiredStudentInputs.forEach( ( input ) => {
				input.required = ! isMember;
			} );
			updateAddressUi();
		}
		if ( modeWrap ) {
			modeWrap.hidden = !! session;
		}
	}

	function applySession( data ) {
		session = data;
		if ( ! sessionWrap ) {
			updateModeUi();
			return;
		}
		const nameEl = $( '[data-inscription-session-name]', sessionWrap );
		const emailEl = $( '[data-inscription-session-email]', sessionWrap );
		const unlinkedEl = $(
			'[data-inscription-session-unlinked]',
			sessionWrap
		);
		const logoutEl = $( '[data-inscription-logout]', sessionWrap );
		const student = data.student;
		if ( nameEl ) {
			nameEl.textContent = student
				? `${ student.firstName } ${ student.lastName }`.trim()
				: data.user.displayName || '';
		}
		if ( emailEl ) {
			emailEl.textContent =
				( student && student.email ) || data.user.email || '';
		}
		if ( unlinkedEl ) {
			unlinkedEl.hidden = !! student;
		}
		if ( logoutEl && data.logoutUrl ) {
			logoutEl.href = data.logoutUrl;
		}
		if ( ! student && data.user.email && studentWrap ) {
			const emailField = $( 'input[name="email"]', studentWrap );
			if ( emailField && ! emailField.value ) {
				emailField.value = data.user.email;
			}
		}
		sessionWrap.hidden = false;
		updateModeUi();
		updateSummary();
	}

	const isTrial = () => selectedPlan()?.value === 'trial';

	/**
	 * Offer the next class days of the chosen group. Without a readable schedule the plain date
	 * field takes over; the server has the last word either way.
	 */
	function renderTrialDays() {
		if ( ! trialDays || ! trialInput || ! trialFallback ) {
			return;
		}
		const classes = config.schedule?.classes?.[ currentGroup() ] || [];
		const days = nextClassDays( {
			classes,
			closed: config.schedule?.closed || [],
			timezone: config.schedule?.timezone,
		} );
		const chosen = $( 'input:checked', trialDays )?.value;

		trialDays.replaceChildren(
			...days.map( ( { date, time } ) => {
				const label = dayLabel( date );
				const option = document.createElement( 'label' );
				option.className = 'day-option';
				const input = document.createElement( 'input' );
				input.type = 'radio';
				input.name = 'trial_date';
				input.value = date;
				input.required = true;
				input.checked = date === chosen;
				const body = document.createElement( 'span' );
				[
					[ 'day-option__weekday', label.weekday ],
					[ 'day-option__date', label.day ],
					[ 'day-option__time', time ],
				].forEach( ( [ className, text ], i ) => {
					const line = document.createElement( 'span' );
					line.className = className;
					// The space keeps the parts apart for screen readers.
					line.textContent = i ? ` ${ text }` : text;
					body.append( line );
				} );
				option.append( input, body );
				return option;
			} )
		);
		// The link can land here with the group choice scrolled away: say whose days these are.
		const groupTitle = $(
			'input[name="inscription_group"]:checked + .mode-option__body .mode-option__title',
			form
		);
		const groupName = $( '[data-inscription-trial-group]', trialFields );
		if ( groupName ) {
			groupName.textContent = groupTitle?.textContent || '';
		}
		trialDays.hidden = ! days.length;
		trialFallback.hidden = !! days.length;
		trialInput.disabled = !! days.length;
		trialInput.min = new Date().toISOString().slice( 0, 10 );
	}

	// The days in the page show at once; they only change when the server knows better.
	async function refreshSchedule() {
		const schedule = await fetchSchedule();
		if (
			schedule &&
			JSON.stringify( schedule ) !== JSON.stringify( config.schedule )
		) {
			config.schedule = schedule;
			renderTrialDays();
		}
	}

	function updateTrialUi() {
		if ( ! trialWrap || ! trialFields ) {
			return;
		}
		trialWrap.classList.toggle( 'is-open', isTrial() );
		// A disabled fieldset is neither required nor sent.
		trialFields.disabled = ! isTrial();
	}

	/** A trial class does not need the address; it is asked for when enrolling. */
	function updateAddressUi() {
		const input = addressField ? $( 'input', addressField ) : null;
		if ( ! input ) {
			return;
		}
		addressField.hidden = isTrial();
		input.required = ! isTrial() && currentMode() === 'new';
	}

	function setOthersOpen( open ) {
		if ( ! othersWrap || ! moreBtn ) {
			return;
		}
		othersWrap.classList.toggle( 'is-open', open );
		moreBtn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		moreBtn.textContent = open
			? 'Ocultar los otros paquetes'
			: 'Ver los otros paquetes';
	}

	function updatePaymodeUi() {
		if ( paymodeWrap ) {
			paymodeWrap.hidden = ! promoState.paymentOptional;
		}
		if ( submitLabel && ! submitBtn?.classList.contains( 'is-busy' ) ) {
			submitLabel.textContent = submitText();
		}
	}

	function submitText() {
		if ( ! promoState.free && ! payLaterSelected() ) {
			return 'Continuar al pago';
		}
		return isTrial() ? 'Reservar mi clase' : 'Registrar inscripción';
	}

	/**
	 * The button itself shows that the booking is on its way (the arrow turns into a spinner).
	 *
	 * @param {boolean} busy Whether a request is running.
	 */
	function setBusy( busy ) {
		if ( ! submitBtn ) {
			return;
		}
		submitBtn.disabled = busy;
		submitBtn.classList.toggle( 'is-busy', busy );
		const text = busy ? 'Un momento…' : submitText();
		if ( submitLabel ) {
			submitLabel.textContent = text;
		}
		if ( statusEl ) {
			statusEl.textContent = busy ? 'Procesando tu inscripción…' : '';
		}
	}

	function updateSummary() {
		const plan = selectedPlan();
		updateTrialUi();
		updateAddressUi();
		if ( ! plan ) {
			if ( summaryLabel ) {
				summaryLabel.textContent = '—';
			}
			setTotal( 0 );
			updatePaymodeUi();
			return;
		}
		const allowAddon = plan.getAttribute( 'data-allow-addon' ) === '1';
		if ( addonWrap ) {
			addonWrap.classList.toggle( 'is-open', allowAddon );
			if ( addonInput ) {
				addonInput.disabled = ! allowAddon;
				addonInput.checked = allowAddon && addonInput.checked;
			}
		}
		let amount = parseFloat( plan.getAttribute( 'data-amount' ) ) || 0;
		let label =
			$( '.plan-card__title', plan.closest( '.plan-card' ) )
				?.textContent || 'Paquete';
		if ( allowAddon && addonInput && addonInput.checked ) {
			amount += Number( config.addon_amount ) || 0;
			label += ' + inscripción';
		}
		if ( promoState.free ) {
			amount = 0;
			label += ' (beca 100%)';
		}
		if ( summaryLabel ) {
			summaryLabel.textContent = label;
		}
		setTotal( amount );
		updatePaymodeUi();
	}

	function updateGroup() {
		renderTrialDays();
		const code = ( promoInput?.value || '' ).trim();
		if ( code !== '' && promoState.type !== 'none' ) {
			applyPromo();
		} else {
			applyPlanPrices( effectivePlans() );
			updateSummary();
		}
	}

	form.addEventListener( 'change', ( e ) => {
		const name = e.target.name;
		if (
			name === 'plan' ||
			name === 'add_inscription' ||
			name === 'payment_mode'
		) {
			updateSummary();
		}
		if ( name === 'inscription_group' ) {
			updateGroup();
		}
	} );

	async function applyPromo() {
		if ( ! promoNote ) {
			return;
		}
		const code = ( promoInput?.value || '' ).trim();
		promoNote.hidden = false;
		promoNote.classList.remove( 'is-success' );

		if ( code === '' ) {
			resetPromoPricing();
			promoNote.textContent = 'Escribe un código para aplicarlo.';
			updateSummary();
			return;
		}

		promoNote.textContent = 'Validando código...';
		try {
			const { res, json } = await postJson(
				'inscriptions/validate-promo',
				{ promocode: code, group: currentGroup() }
			);
			if ( ! res.ok || ! json.ok ) {
				throw new Error(
					json.error || json.message || 'No se pudo validar el código'
				);
			}

			if ( ! json.valid ) {
				resetPromoPricing();
				promoNote.textContent =
					'Código no válido. Se aplican los precios normales.';
				updateSummary();
				return;
			}

			promoState.type = json.type;
			promoState.free = !! json.free;
			promoState.paymentOptional = !! json.payment_optional;
			promoState.plans =
				json.type === 'current' && Array.isArray( json.plans )
					? json.plans
					: null;
			promoState.monthly = json.type === 'current' ? json.monthly : null;

			applyPlanPrices( effectivePlans() );
			if ( json.type === 'beca' ) {
				promoNote.textContent =
					'¡Beca del 100% aplicada! Tu inscripción será gratuita.';
			} else if ( json.type === 'current' ) {
				promoNote.textContent =
					'¡Código de alumno aplicado! Mensualidad de ' +
					money( json.monthly ) +
					'. El pago es opcional: puedes pagar ahora o después.';
			}
			promoNote.classList.add( 'is-success' );
			updateSummary();
		} catch ( err ) {
			promoNote.textContent =
				'No se pudo validar el código. Intenta de nuevo.';
		}
	}

	if ( promoApplyBtn ) {
		promoApplyBtn.addEventListener( 'click', applyPromo );
	}

	if ( moreBtn && othersWrap ) {
		moreBtn.addEventListener( 'click', () =>
			setOthersOpen( ! othersWrap.classList.contains( 'is-open' ) )
		);
	}

	const showResult = ( msg, ok ) => {
		if ( ! resultEl ) {
			return;
		}
		resultEl.hidden = false;
		resultEl.textContent = msg;
		resultEl.classList.toggle( 'is-success', !! ok );
		resultEl.classList.toggle( 'is-error', ! ok );
		resultEl.scrollIntoView( {
			behavior: prefersReducedMotion() ? 'auto' : 'smooth',
			block: 'center',
		} );
	};

	form.addEventListener( 'submit', async ( e ) => {
		e.preventDefault();
		if ( ! form.reportValidity() ) {
			return;
		}

		const plan = selectedPlan();
		if ( ! plan ) {
			showResult( 'Selecciona un paquete para continuar.', false );
			return;
		}

		const isMember = currentMode() === 'member';
		const fd = new FormData( form );
		const payload = {
			plan: fd.get( 'plan' ),
			group: currentGroup(),
			add_inscription:
				addonInput && ! addonInput.disabled && addonInput.checked
					? 1
					: 0,
			promocode: ( fd.get( 'promocode' ) || '' ).toString().trim(),
			payment_mode: payLaterSelected() ? 'later' : 'now',
			trial_date: ( fd.get( 'trial_date' ) || '' ).toString().trim(),
			privacy_accepted: fd.get( 'privacy_accepted' ) ? 1 : 0,
			website: ( fd.get( 'website' ) || '' ).toString(),
		};

		if ( isMember ) {
			payload.member = true;
		} else {
			[
				'first_name',
				'last_name',
				'parent_name',
				'address',
				'email',
				'phone',
				'parent_phone',
				'emergency_phone',
				'dob',
			].forEach( ( key ) => {
				payload[ key ] = ( fd.get( key ) || '' ).toString().trim();
			} );
		}

		if ( resultEl ) {
			resultEl.hidden = true;
		}
		setBusy( true );

		try {
			const { res, json } = await postJson( 'inscriptions', payload );

			if ( json && json.login_required ) {
				showResult(
					( json.error || 'Tu sesión expiró.' ) +
						' Inicia sesión de nuevo para continuar.',
					false
				);
				if ( json.login_url ) {
					window.setTimeout( () => {
						window.location.href = json.login_url;
					}, 1500 );
				} else {
					setBusy( false );
				}
				return;
			}

			if ( ! res.ok || ! json.ok ) {
				throw new Error(
					json.error ||
						json.message ||
						'No se pudo procesar la solicitud'
				);
			}
			if ( json.redirect ) {
				window.location.href = json.redirect;
				return;
			}
			if ( json.free ) {
				showResult( json.message || '¡Inscripción registrada!', true );
				form.reset();
				resetPromoPricing();
				renderTrialDays();
				updateModeUi();
				setBusy( false );
				updateSummary();
				placeGlider();
				return;
			}
			if ( json.url ) {
				window.location.href = json.url;
				return;
			}
			throw new Error( 'Respuesta inesperada del servidor' );
		} catch ( err ) {
			showResult(
				err.message ||
					'No se pudo procesar la solicitud. Intenta de nuevo.',
				false
			);
			setBusy( false );
		}
	} );

	// Back from Stripe with the browser's back button: the page is restored as it was left.
	window.addEventListener( 'pageshow', ( e ) => {
		if ( e.persisted ) {
			setBusy( false );
			refreshSchedule();
		}
	} );

	// Return from Stripe Checkout.
	const params = new URLSearchParams( window.location.search );
	const status = params.get( 'inscription' );
	if ( status === 'success' ) {
		showResult(
			'¡Pago recibido! Tu inscripción quedó registrada. Te contactaremos pronto.',
			true
		);
	} else if ( status === 'cancel' ) {
		showResult(
			'El pago fue cancelado. Puedes intentarlo de nuevo cuando quieras.',
			false
		);
	}
	if ( status ) {
		params.delete( 'inscription' );
		params.delete( 'session_id' );
		const query = params.toString();
		window.history.replaceState(
			{},
			'',
			window.location.pathname + ( query ? `?${ query }` : '' )
		);
	}

	// The booking buttons link here with ?plan=trial&group=adult|kids: preselect that group and
	// package. Prices still come from the config and the server; nothing else changes.
	const presetGroup = params.get( 'group' );
	const presetPlan = params.get( 'plan' );
	let groupChosen = false;
	if ( presetGroup && /^[a-z_]+$/.test( presetGroup ) ) {
		const groupInput = $(
			`input[name="inscription_group"][value="${ presetGroup }"]`,
			form
		);
		if ( groupInput ) {
			groupInput.checked = true;
			groupChosen = true;
		}
	}
	if ( presetPlan && /^[a-z_]+$/.test( presetPlan ) ) {
		const planInput = $(
			`input[name="plan"][value="${ presetPlan }"]`,
			form
		);
		if ( planInput ) {
			planInput.checked = true;
		}
	}

	// What the link already chose is simply there on arrival; only later changes move.
	form.classList.add( 'is-arriving' );
	window.setTimeout( () => form.classList.remove( 'is-arriving' ), 100 );

	const placeGlider =
		groupOptions && glider ? initGlider( groupOptions, glider ) : () => {};
	renderTrialDays();
	updateModeUi();
	applyPlanPrices( effectivePlans() );
	updateSummary();
	refreshSchedule();

	// Someone who came to book a trial class starts at the form, with the other packages folded.
	if ( presetPlan === 'trial' && isTrial() ) {
		if ( moreBtn ) {
			moreBtn.hidden = false;
		}
		setOthersOpen( false );
		// With the group in the link, the next thing to choose is the day.
		const landing = groupChosen ? $( '.plan-trial', form ) : groupBlock;
		const [ navigation ] =
			window.performance.getEntriesByType( 'navigation' );
		if (
			landing &&
			! window.location.hash &&
			! status &&
			( ! navigation || navigation.type === 'navigate' )
		) {
			landing.scrollIntoView( {
				behavior: 'instant',
				block: 'start',
			} );
		}
	}

	if ( window.puraAuth ) {
		window.puraAuth
			.me()
			.then( ( { res, json } ) => {
				if ( res.ok && json.ok ) {
					applySession( json );
				}
			} )
			.catch( () => {} );
	}
}

document
	.querySelectorAll( '[data-inscription-root]' )
	.forEach( initInscription );
