<?php
/**
 * Shared REST plumbing: namespace, legacy-compatible responses, public-route protection.
 *
 * @package Pura\Core
 */

declare( strict_types=1 );

namespace Pura\Core\Rest;

use Pura\Core\Rate_Limiter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

abstract class Base_Controller {

	public const NAMESPACE = 'pura/v1';

	abstract public function register_routes(): void;

	/**
	 * `{ok:true, ...}` with optional headers.
	 *
	 * @param array<string, mixed>  $data    Payload.
	 * @param array<string, string> $headers Extra headers.
	 */
	protected function ok( array $data = array(), int $status = 200, array $headers = array() ): WP_REST_Response {
		$response = new WP_REST_Response( array_merge( array( 'ok' => true ), $data ), $status );
		foreach ( $headers as $name => $value ) {
			$response->header( $name, $value );
		}

		return $response;
	}

	/**
	 * `{ok:false, error}` — the legacy error shape. Extra keys (e.g. not_registered) are merged in.
	 *
	 * @param array<string, mixed> $extra Extra keys.
	 */
	protected function error( string $message, int $status = 400, array $extra = array() ): WP_REST_Response {
		return new WP_REST_Response(
			array_merge(
				array(
					'ok'    => false,
					'error' => $message,
				),
				$extra
			),
			$status
		);
	}

	/**
	 * Permission callback factory for public POST routes: JSON content type, honeypot, rate limit.
	 *
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	protected function public_permission( string $bucket, int $limit, int $window = 600 ): callable {
		return static function ( WP_REST_Request $request ) use ( $bucket, $limit, $window ) {
			$json = self::require_json( $request );
			if ( is_wp_error( $json ) ) {
				return $json;
			}

			$honeypot = $request->get_param( 'website' );
			if ( 'POST' === $request->get_method() && is_string( $honeypot ) && '' !== trim( $honeypot ) ) {
				return new WP_Error( 'pura_rejected', 'Solicitud rechazada.', array( 'status' => 400 ) );
			}

			return self::rate_limit( $bucket, Rate_Limiter::client_key(), $limit, $window );
		};
	}

	/**
	 * A POST must carry a JSON body.
	 *
	 * @return true|WP_Error
	 */
	protected static function require_json( WP_REST_Request $request ) {
		if ( 'POST' !== $request->get_method() ) {
			return true;
		}
		if ( false !== stripos( (string) $request->get_header( 'content-type' ), 'application/json' ) ) {
			return true;
		}

		return new WP_Error( 'pura_bad_content_type', 'Se esperaba application/json.', array( 'status' => 415 ) );
	}

	/**
	 * Count one request against a bucket for a caller (client IP key, or a user key).
	 *
	 * @return true|WP_Error
	 */
	protected static function rate_limit( string $bucket, string $key, int $limit, int $window = 600 ) {
		if ( Rate_Limiter::check( $bucket, $key, $limit, $window ) ) {
			return true;
		}

		return new WP_Error( 'pura_rate_limited', 'Demasiadas solicitudes. Intenta de nuevo en unos minutos.', array( 'status' => 429 ) );
	}

	/**
	 * @return callable(): bool
	 */
	protected function admin_permission(): callable {
		return static fn (): bool => current_user_can( 'manage_options' );
	}

	/**
	 * Route argument: a single-line text field cut to a maximum length.
	 *
	 * @return array<string, mixed>
	 */
	protected function text_arg( int $max ): array {
		return array(
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => static fn ( $value ) => mb_substr( sanitize_text_field( (string) $value ), 0, $max ),
		);
	}

	/**
	 * True for a real calendar date written as YYYY-MM-DD.
	 */
	protected function valid_date( string $date ): bool {
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );

		return $parsed instanceof \DateTimeImmutable && $parsed->format( 'Y-m-d' ) === $date;
	}

	/**
	 * A WP_Error from a payment or fulfilment client, in the legacy `{ok:false, error}` shape.
	 */
	protected function from_error( WP_Error $error ): WP_REST_Response {
		return $this->error( $error->get_error_message(), self::error_status( $error, 502 ) );
	}

	/**
	 * HTTP status carried by a WP_Error, or the fallback when it has none.
	 */
	private static function error_status( WP_Error $error, int $fallback ): int {
		$data = $error->get_error_data();

		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : $fallback;
	}

	/**
	 * Errors raised by permission callbacks or arg validation come back as WP_Error; keep the
	 * legacy `{ok:false, error}` shape on those too.
	 */
	public static function shape_wp_error( $response, $handler, WP_REST_Request $request ) {
		if ( ! $response instanceof WP_Error || ! str_starts_with( $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			return $response;
		}

		return new WP_REST_Response(
			array(
				'ok'    => false,
				'error' => $response->get_error_message(),
				'code'  => $response->get_error_code(),
			),
			self::error_status( $response, 400 )
		);
	}
}
