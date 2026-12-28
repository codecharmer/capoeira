<?php
/**
 * pura/gallery — server-rendered video cards that open in an on-page player.
 *
 * A card whose URL is a video file plays here (view.js); any other URL (iCloud, YouTube…) stays an
 * outgoing link. Without JavaScript every card is a plain link to its video.
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @package Pura
 */

declare( strict_types=1 );

$show_filters  = ! isset( $attributes['showFilters'] ) || ! empty( $attributes['showFilters'] );
$limit         = max( 1, min( 200, (int) ( $attributes['limit'] ?? 48 ) ) );
$fallback_url  = esc_url_raw( (string) ( $attributes['fallbackUrl'] ?? '' ) );
$fallback_text = (string) ( $attributes['fallbackText'] ?? '' );

$videos = post_type_exists( 'gallery_video' ) ? get_posts(
	array(
		'post_type'              => 'gallery_video',
		'post_status'            => 'publish',
		'posts_per_page'         => $limit,
		'orderby'                => 'date',
		'order'                  => 'DESC',
		'no_found_rows'          => true,
		'update_post_meta_cache' => true,
	)
) : array();

$terms = ( $show_filters && taxonomy_exists( 'gallery_category' ) ) ? get_terms(
	array(
		'taxonomy'   => 'gallery_category',
		'hide_empty' => true,
		'orderby'    => 'name',
	)
) : array();
// A filter that leaves a single card is not worth a tap; with fewer than two useful ones, show none.
$terms = array_filter( is_array( $terms ) ? $terms : array(), static fn ( $term ) => $term->count > 1 );
$terms = count( $terms ) > 1 ? $terms : array();

// Month names are spelled out here so they stay in Spanish whatever the site language is.
$months = array( 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );

// Same offer and link as the booking bar; without a trial price there is nothing to book.
$trial_price = pura_theme_trial_price();
$trial_url   = null === $trial_price ? '' : add_query_arg( 'plan', 'trial', Pura\Core\Settings::page_url( 'inscriptions' ) );

$player_title_id = wp_unique_id( 'gallery-player-title-' );
$has_player      = false;
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'gallery' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( $videos && $terms ) : ?>
		<div class="gallery-filters" role="group" aria-label="<?php esc_attr_e( 'Filtros de galería', 'pura' ); ?>">
			<button type="button" class="filter-pill is-active" data-js="gallery-filter" data-category="" aria-pressed="true"><?php esc_html_e( 'Todos', 'pura' ); ?></button>
			<?php foreach ( $terms as $term ) : ?>
				<button type="button" class="filter-pill" data-js="gallery-filter" data-category="<?php echo esc_attr( $term->slug ); ?>" aria-pressed="false"><?php echo esc_html( $term->name ); ?></button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( $videos ) : ?>
		<ul class="gallery-grid" role="list">
			<?php
			foreach ( $videos as $index => $video ) :
				$video_terms = get_the_terms( $video, 'gallery_category' );
				$video_terms = is_array( $video_terms ) ? $video_terms : array();
				$url         = (string) get_post_meta( $video->ID, 'pura_video_url', true );
				$file_type   = wp_check_filetype( (string) wp_parse_url( $url, PHP_URL_PATH ) );
				$plays_here  = in_array( $file_type['type'], array( 'video/mp4', 'video/webm', 'video/quicktime' ), true );
				$has_player  = $has_player || $plays_here;
				$title       = get_the_title( $video );
				$month       = $months[ (int) get_the_date( 'n', $video ) - 1 ] . ' de ' . get_the_date( 'Y', $video );
				$meta_line   = implode( ' · ', array_filter( array( $video_terms ? $video_terms[0]->name : '', $month ) ) );

				$poster_id = (int) get_post_thumbnail_id( $video );
				$poster    = $poster_id ? wp_get_attachment_image_src( $poster_id, 'large' ) : false;
				$portrait  = $poster && $poster[2] > $poster[1];
				?>
				<li class="gallery-card" data-category="<?php echo esc_attr( implode( ' ', wp_list_pluck( $video_terms, 'slug' ) ) ); ?>">
					<?php if ( '' !== $url ) : ?>
						<a class="gallery-card__link" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: video title. */ __( 'Ver video: %s', 'pura' ), $title ) ); ?>"
							<?php if ( $plays_here ) : ?>
								data-js="gallery-play" data-title="<?php echo esc_attr( $title ); ?>" data-meta="<?php echo esc_attr( $meta_line ); ?>"
							<?php else : ?>
								target="_blank" rel="noopener noreferrer"
							<?php endif; ?>
						>
					<?php else : ?>
						<div class="gallery-card__link">
					<?php endif; ?>
						<span class="gallery-card__frame<?php echo $portrait ? ' is-portrait' : ''; ?>">
							<?php
							if ( $poster_id ) {
								echo wp_get_attachment_image(
									$poster_id,
									'large',
									false,
									array(
										'alt'     => '',
										'class'   => 'gallery-card__poster',
										'loading' => 0 === $index ? 'eager' : 'lazy',
										'sizes'   => 0 === $index ? '(min-width: 900px) 66vw, 100vw' : '(min-width: 900px) 33vw, (min-width: 600px) 50vw, 100vw',
									)
								);
							}
							?>
							<?php if ( '' !== $url ) : ?>
								<span class="gallery-card__play" aria-hidden="true"></span>
							<?php endif; ?>
						</span>
						<span class="gallery-card__meta"><?php echo esc_html( $meta_line ); ?></span>
						<h2 class="gallery-card__title"><?php echo esc_html( $title ); ?></h2>
						<?php if ( '' !== $video->post_excerpt ) : ?>
							<span class="gallery-card__desc"><?php echo esc_html( $video->post_excerpt ); ?></span>
						<?php endif; ?>
					<?php echo '' !== $url ? '</a>' : '</div>'; ?>
				</li>
			<?php endforeach; ?>
			<?php if ( '' !== $trial_url ) : ?>
				<li class="gallery-trial">
					<h2 class="gallery-trial__title"><?php esc_html_e( 'Ahora te toca a ti', 'pura' ); ?></h2>
					<p class="gallery-trial__text"><?php echo esc_html( sprintf( /* translators: 1: price in pesos, 2: currency code. */ __( 'Clase de prueba: %1$s %2$s. No necesitas experiencia.', 'pura' ), pura_format_pesos( $trial_price ), (string) pura_setting( 'currency', 'MXN' ) ) ); ?></p>
					<a class="btn gallery-trial__btn" href="<?php echo esc_url( $trial_url ); ?>"><?php esc_html_e( 'Agenda tu clase de prueba', 'pura' ); ?></a>
				</li>
			<?php endif; ?>
		</ul>
	<?php elseif ( '' !== $fallback_url ) : ?>
		<div class="gallery-fallback">
			<h2 class="gallery-fallback__title"><?php esc_html_e( 'Nuestros videos están en iCloud', 'pura' ); ?></h2>
			<p><?php esc_html_e( 'Abre el álbum para ver clases, rodas, entrenamientos y eventos.', 'pura' ); ?></p>
			<a class="btn btn--blue" href="<?php echo esc_url( $fallback_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $fallback_text ); ?></a>
		</div>
	<?php endif; ?>

	<?php if ( $videos && '' !== $fallback_url ) : ?>
		<p class="gallery-album"><a href="<?php echo esc_url( $fallback_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $fallback_text ); ?> <span aria-hidden="true">↗</span></a></p>
	<?php endif; ?>

	<?php if ( $has_player ) : ?>
		<dialog class="gallery-player" data-js="gallery-player" aria-labelledby="<?php echo esc_attr( $player_title_id ); ?>">
			<div class="gallery-player__panel" data-js="gallery-panel">
				<div class="gallery-player__stage" data-js="gallery-stage">
					<video class="gallery-player__video" data-js="gallery-video" controls playsinline preload="none"></video>
					<p class="gallery-player__error" data-js="gallery-error" role="alert" hidden><?php esc_html_e( 'No se pudo cargar el video. Revisa tu conexión y vuelve a abrirlo.', 'pura' ); ?></p>
				</div>
				<div class="gallery-player__bar">
					<div class="gallery-player__text">
						<h2 class="gallery-player__title" id="<?php echo esc_attr( $player_title_id ); ?>" data-js="gallery-title"></h2>
						<p class="gallery-player__meta" data-js="gallery-meta"></p>
					</div>
					<?php if ( '' !== $trial_url ) : ?>
						<a class="btn btn--primary gallery-player__cta" href="<?php echo esc_url( $trial_url ); ?>"><?php esc_html_e( 'Agenda tu clase de prueba', 'pura' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
			<button type="button" class="gallery-player__close" data-js="gallery-close" aria-label="<?php esc_attr_e( 'Cerrar video', 'pura' ); ?>"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M5 5l14 14M19 5L5 19" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></button>
		</dialog>
	<?php endif; ?>
</div>
