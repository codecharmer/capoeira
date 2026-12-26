<?php
/**
 * pura/inscription-form — the registration form. Plan cards and amounts come from the plugin
 * (both groups are inlined as data-config so the first render needs no request).
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @package Pura
 */

declare( strict_types=1 );

if ( ! function_exists( 'pura_inscription_plans' ) ) {
	if ( current_user_can( 'edit_posts' ) ) {
		echo '<p class="pura-notice">' . esc_html__( 'Activa el plugin Pura Capoeira Core para mostrar el formulario de inscripción.', 'pura' ) . '</p>';
	}
	return;
}

$pura_currency = (string) pura_setting( 'currency', 'MXN' );
$pura_plans    = array(
	'adult' => pura_inscription_plans( 'adult' ),
	'kids'  => pura_inscription_plans( 'kids' ),
);
$pura_addon    = (float) Pura\Core\Pricing::to_pesos( Pura\Core\Pricing::addon_cents() );
$pura_config   = array(
	'currency'     => $pura_currency,
	'addon_amount' => $pura_addon,
	'plans'        => $pura_plans,
	'schedule'     => function_exists( 'pura_trial_schedule' ) ? pura_trial_schedule() : null,
);
$pura_uid      = wp_unique_id( 'pura-ins-' );
$pura_text     = static fn ( string $key, string $default ) => (string) ( $attributes[ $key ] ?? $default );

$pura_money = static function ( float $pesos ) use ( $pura_currency ): string {
	return pura_format_pesos( $pesos ) . ' ' . $pura_currency;
};

// The trial class has its own card: it opens to show the class days.
$pura_is_trial    = static fn ( array $plan ): bool => 'trial' === $plan['id'];
$pura_trial_plans = array_filter( $pura_plans['adult'], $pura_is_trial );
$pura_other_plans = array_filter( $pura_plans['adult'], static fn ( array $plan ): bool => ! $pura_is_trial( $plan ) );

$pura_plan_card = static function ( array $plan ) use ( $pura_money ): void {
	?>
	<label class="plan-card">
		<input type="radio" name="plan" value="<?php echo esc_attr( $plan['id'] ); ?>" data-amount="<?php echo esc_attr( (string) $plan['amount'] ); ?>" data-allow-addon="<?php echo $plan['allow_addon'] ? '1' : '0'; ?>" required />
		<span class="plan-card__body">
			<span class="plan-card__title"><?php echo esc_html( $plan['label'] ); ?></span>
			<span class="plan-card__price" data-plan-price="<?php echo esc_attr( $plan['id'] ); ?>"><?php echo esc_html( $pura_money( (float) $plan['amount'] ) ); ?></span>
			<span class="plan-card__note" data-plan-note="<?php echo esc_attr( $plan['id'] ); ?>"><?php echo esc_html( $plan['note'] ); ?></span>
		</span>
	</label>
	<?php
};

$pura_account_url = function_exists( 'pura_account_url' ) ? pura_account_url() : home_url( '/cuenta/' );
$pura_login_url   = add_query_arg( 'redirect_to', rawurlencode( (string) get_permalink() ), $pura_account_url );

$wrapper = get_block_wrapper_attributes( array( 'class' => 'inscription-layout' ) );
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-inscription-root data-config="<?php echo esc_attr( (string) wp_json_encode( $pura_config ) ); ?>">
	<form class="inscription-form" data-inscription-form novalidate>
		<div class="inscription-session" data-inscription-session hidden>
			<p>
				<?php esc_html_e( 'Inscribiendo a', 'pura' ); ?> <strong data-inscription-session-name></strong>
				<span class="text-muted" data-inscription-session-email></span>
				· <a href="<?php echo esc_url( $pura_account_url ); ?>"><?php esc_html_e( 'Mi cuenta', 'pura' ); ?></a>
				· <a href="#" data-inscription-logout><?php esc_html_e( 'Cerrar sesión', 'pura' ); ?></a>
			</p>
			<p class="promo-note" data-inscription-session-unlinked hidden><?php esc_html_e( 'Tu cuenta aún no está vinculada a una ficha de alumno: completa tus datos abajo y la vincularemos con tu correo.', 'pura' ); ?></p>
		</div>

		<fieldset class="inscription-block inscription-mode" data-inscription-mode>
			<legend><?php esc_html_e( '¿Qué deseas hacer?', 'pura' ); ?></legend>
			<div class="mode-options">
				<label class="mode-option">
					<input type="radio" name="inscription_mode" value="new" checked />
					<span class="mode-option__body">
						<span class="mode-option__title"><?php echo esc_html( $pura_text( 'modeNewTitle', 'Quiero inscribirme' ) ); ?></span>
						<span class="mode-option__note"><?php echo esc_html( $pura_text( 'modeNewNote', '' ) ); ?></span>
					</span>
				</label>
				<a class="mode-option mode-option--link" href="<?php echo esc_url( $pura_login_url ); ?>">
					<span class="mode-option__body">
						<span class="mode-option__title"><?php echo esc_html( $pura_text( 'modeMemberTitle', 'Ya estoy inscrito' ) ); ?></span>
						<span class="mode-option__note"><?php echo esc_html( $pura_text( 'modeMemberNote', '' ) ); ?></span>
					</span>
				</a>
			</div>
		</fieldset>

		<fieldset class="inscription-block inscription-mode" data-inscription-group>
			<legend><?php esc_html_e( '¿Quién se inscribe?', 'pura' ); ?></legend>
			<div class="mode-options mode-options--group" data-inscription-group-options>
				<span class="mode-options__glider" aria-hidden="true" data-inscription-glider></span>
				<label class="mode-option">
					<input type="radio" name="inscription_group" value="adult" checked />
					<span class="mode-option__body">
						<span class="mode-option__title"><?php echo esc_html( $pura_text( 'groupAdultTitle', 'Adultos / mixto' ) ); ?></span>
						<span class="mode-option__note"><?php echo esc_html( $pura_text( 'groupAdultNote', '' ) ); ?></span>
					</span>
				</label>
				<label class="mode-option">
					<input type="radio" name="inscription_group" value="kids" />
					<span class="mode-option__body">
						<span class="mode-option__title"><?php echo esc_html( $pura_text( 'groupKidsTitle', 'Niños' ) ); ?></span>
						<span class="mode-option__note"><?php echo esc_html( $pura_text( 'groupKidsNote', '' ) ); ?></span>
					</span>
				</label>
			</div>
		</fieldset>

		<fieldset class="inscription-block">
			<legend><?php esc_html_e( '1. Elige tu paquete', 'pura' ); ?></legend>
			<?php foreach ( $pura_trial_plans as $pura_plan ) : ?>
				<div class="plan-trial">
					<?php $pura_plan_card( $pura_plan ); ?>
					<div class="expander" data-inscription-trial>
						<div class="expander__inner">
							<fieldset class="trial-days" data-inscription-trial-fields disabled>
								<legend><?php esc_html_e( '¿Qué día vienes? *', 'pura' ); ?> <span class="trial-days__group" data-inscription-trial-group></span></legend>
								<div class="day-options trial-days__options" data-inscription-trial-days></div>
								<label class="field" data-inscription-trial-fallback hidden>
									<span><?php esc_html_e( 'Fecha de tu clase de prueba *', 'pura' ); ?></span>
									<input type="date" name="trial_date" required disabled data-inscription-trial-input />
								</label>
							</fieldset>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
			<button type="button" class="plan-more" data-inscription-more aria-expanded="true" aria-controls="<?php echo esc_attr( $pura_uid ); ?>-plans" hidden><?php esc_html_e( 'Ver los otros paquetes', 'pura' ); ?></button>
			<div class="expander is-open" id="<?php echo esc_attr( $pura_uid ); ?>-plans" data-inscription-others>
				<div class="expander__inner">
					<div class="plan-grid">
						<?php array_map( $pura_plan_card, $pura_other_plans ); ?>
					</div>
				</div>
			</div>
			<div class="expander" data-inscription-addon>
				<div class="expander__inner">
					<label class="inscription-addon">
						<input type="checkbox" name="add_inscription" value="1" disabled />
						<span><?php echo esc_html( sprintf( __( 'Agregar inscripción (+%s) — para alumnos de nuevo ingreso.', 'pura' ), $pura_money( $pura_addon ) ) ); ?></span>
					</label>
				</div>
			</div>
		</fieldset>

		<fieldset class="inscription-block" data-inscription-student>
			<legend><?php esc_html_e( '2. Datos del alumno', 'pura' ); ?></legend>
			<div class="form-grid">
				<label class="field"><span><?php esc_html_e( 'Nombre(s) *', 'pura' ); ?></span><input type="text" name="first_name" autocomplete="given-name" required /></label>
				<label class="field"><span><?php esc_html_e( 'Apellidos *', 'pura' ); ?></span><input type="text" name="last_name" autocomplete="family-name" required /></label>
				<label class="field"><span><?php esc_html_e( 'Fecha de nacimiento *', 'pura' ); ?></span><input type="date" name="dob" required /></label>
				<label class="field"><span><?php esc_html_e( 'Nombre del padre/madre/tutor (si es menor de edad)', 'pura' ); ?></span><input type="text" name="parent_name" autocomplete="name" /></label>
				<label class="field field--full" data-inscription-address><span><?php esc_html_e( 'Dirección *', 'pura' ); ?></span><input type="text" name="address" autocomplete="street-address" required /></label>
				<label class="field"><span><?php esc_html_e( 'Correo electrónico *', 'pura' ); ?></span><input type="email" name="email" autocomplete="email" required /></label>
				<label class="field"><span><?php esc_html_e( 'Teléfono *', 'pura' ); ?></span><input type="tel" name="phone" autocomplete="tel" required /></label>
				<label class="field"><span><?php esc_html_e( 'Teléfono del padre/tutor', 'pura' ); ?></span><input type="tel" name="parent_phone" /></label>
				<label class="field"><span><?php esc_html_e( 'Teléfono de emergencia *', 'pura' ); ?></span><input type="tel" name="emergency_phone" required /></label>
			</div>
			<label class="field" style="position:absolute;left:-9999px;opacity:0;" aria-hidden="true" tabindex="-1"><span>Sitio web</span><input type="text" name="website" tabindex="-1" autocomplete="off" /></label>
		</fieldset>

		<fieldset class="inscription-block">
			<legend><?php esc_html_e( '3. Código promocional (opcional)', 'pura' ); ?></legend>
			<div class="promo-row">
				<input type="text" name="promocode" placeholder="<?php esc_attr_e( 'Ej. PCPC2026', 'pura' ); ?>" autocomplete="off" data-inscription-promo />
				<button type="button" class="btn btn--ghost" data-inscription-promo-apply><?php esc_html_e( 'Aplicar', 'pura' ); ?></button>
			</div>
			<p class="promo-note" data-inscription-promo-note hidden></p>
		</fieldset>

		<fieldset class="inscription-block inscription-paymode" data-inscription-paymode hidden>
			<legend><?php esc_html_e( '4. Forma de pago', 'pura' ); ?></legend>
			<div class="paymode-options">
				<label class="paymode-option"><input type="radio" name="payment_mode" value="now" checked /><span><?php esc_html_e( 'Pagar ahora con tarjeta (Stripe)', 'pura' ); ?></span></label>
				<label class="paymode-option"><input type="radio" name="payment_mode" value="later" /><span><?php esc_html_e( 'Registrarme y pagar después (en persona)', 'pura' ); ?></span></label>
			</div>
		</fieldset>

		<div class="inscription-summary">
			<div class="inscription-summary__line"><span><?php esc_html_e( 'Paquete', 'pura' ); ?></span><strong data-inscription-summary-label>—</strong></div>
			<div class="inscription-summary__line inscription-summary__line--total"><span><?php esc_html_e( 'Total a pagar', 'pura' ); ?></span><strong data-inscription-summary-total>$0.00 <?php echo esc_html( $pura_currency ); ?></strong></div>
		</div>

		<div class="inscription-result" data-inscription-result hidden role="status" aria-live="polite"></div>

		<div class="inscription-privacy">
			<input type="checkbox" id="<?php echo esc_attr( $pura_uid ); ?>-privacy" name="privacy_accepted" value="1" required />
			<span>
				<label for="<?php echo esc_attr( $pura_uid ); ?>-privacy"><?php esc_html_e( 'He leído y acepto el', 'pura' ); ?></label>
				<a href="<?php echo esc_url( function_exists( 'pura_theme_privacy_url' ) ? pura_theme_privacy_url() : home_url( '/aviso-de-privacidad/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Aviso de Privacidad', 'pura' ); ?></a> *
			</span>
		</div>

		<button type="submit" class="btn btn--primary inscription-submit" data-inscription-submit>
			<span data-inscription-submit-label><?php esc_html_e( 'Continuar al pago', 'pura' ); ?></span>
			<span class="btn-morph" aria-hidden="true">
				<svg class="btn-morph__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h15M13 6l6 6-6 6" /></svg>
				<svg class="btn-morph__spinner" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><circle cx="12" cy="12" r="9" stroke-dasharray="38 60" /></svg>
			</span>
		</button>
		<span class="visually-hidden" role="status" data-inscription-status></span>
		<p class="store-footnote"><?php echo esc_html( $pura_text( 'footnote', '' ) ); ?></p>
	</form>
</div>
