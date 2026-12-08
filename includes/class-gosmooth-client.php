<?php
/**
 * The three requests this plugin makes to GoSmooth.
 *
 * @package Gosmooth_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to GoSmooth with the WordPress HTTP API.
 *
 * Every method answers either a WP_Error (the request could not be made) or
 * an array with 'status' (the HTTP status code) and 'data' (the decoded JSON
 * body, an empty array when there is none).
 */
class Gosmooth_Client {

	/**
	 * Seconds to wait for GoSmooth on a normal request.
	 */
	const TIMEOUT = 15;

	/**
	 * Swaps the one-time code from the Connect return for the connection.
	 * Not signed: the code itself is the proof.
	 *
	 * @param string $code The gosmooth_code query value.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function exchange( $code ) {
		$body = wp_json_encode(
			array(
				'code'           => (string) $code,
				'store_url'      => Gosmooth_Settings::store_url(),
				'plugin_version' => self::plugin_version(),
				'wp_version'     => (string) get_bloginfo( 'version' ),
				'wc_version'     => defined( 'WC_VERSION' ) ? (string) WC_VERSION : '',
			)
		);

		return self::post( '/api/woocommerce/plugin/exchange', $body, array(), self::TIMEOUT );
	}

	/**
	 * Asks GoSmooth whether the connection still stands.
	 *
	 * @param array<string,mixed> $connection The stored connection.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function status( $connection ) {
		$body = wp_json_encode(
			array(
				'plugin_version' => self::plugin_version(),
			)
		);

		return self::signed_post( $connection, 'status', $body, self::TIMEOUT );
	}

	/**
	 * Tells GoSmooth the seller disconnected or removed the plugin.
	 *
	 * @param array<string,mixed> $connection The stored connection.
	 * @param string              $reason     'disconnect' or 'uninstall'.
	 * @param int                 $timeout    Seconds to wait.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function disconnect( $connection, $reason, $timeout = self::TIMEOUT ) {
		$reason = 'uninstall' === $reason ? 'uninstall' : 'disconnect';
		$body   = wp_json_encode(
			array(
				'reason' => $reason,
			)
		);

		return self::signed_post( $connection, 'disconnect', $body, $timeout );
	}

	/**
	 * Sends a signed call for this install.
	 *
	 * @param array<string,mixed> $connection The stored connection.
	 * @param string              $endpoint   'status' or 'disconnect'.
	 * @param string|false        $body       The JSON body.
	 * @param int                 $timeout    Seconds to wait.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function signed_post( $connection, $endpoint, $body, $timeout ) {
		$install_id = isset( $connection['install_id'] ) ? (string) $connection['install_id'] : '';
		$secret     = isset( $connection['signing_secret'] ) ? (string) $connection['signing_secret'] : '';

		if ( '' === $install_id || '' === $secret || ! is_string( $body ) ) {
			return new WP_Error( 'gosmooth_not_connected', 'No GoSmooth connection to sign with.' );
		}

		$headers = self::signature_headers( $secret, $body );
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}

		$path = '/api/woocommerce/plugin/' . rawurlencode( $install_id ) . '/' . $endpoint;

		return self::post( $path, $body, $headers, $timeout );
	}

	/**
	 * Standard Webhooks headers for one body.
	 *
	 * The key is the secret after "whsec_", base64-decoded. The signature is
	 * the base64 of the raw HMAC-SHA256 over "{id}.{timestamp}.{body}".
	 * base64 is used here because the signing scheme asks for it, not to
	 * hide anything.
	 *
	 * @param string $secret The signing secret. Never printed or logged.
	 * @param string $body   The exact bytes that will be sent.
	 * @return array<string,string>|WP_Error
	 */
	private static function signature_headers( $secret, $body ) {
		$encoded = 0 === strpos( $secret, 'whsec_' ) ? substr( $secret, 6 ) : $secret;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Standard Webhooks key format.
		$key = base64_decode( strtr( $encoded, '-_', '+/' ), true );
		if ( false === $key || '' === $key ) {
			return new WP_Error( 'gosmooth_bad_secret', 'The stored GoSmooth secret cannot be used.' );
		}

		$id        = wp_generate_uuid4();
		$timestamp = (string) time();
		$digest    = hash_hmac( 'sha256', $id . '.' . $timestamp . '.' . $body, $key, true );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Standard Webhooks signature format.
		$signature = base64_encode( $digest );

		return array(
			'webhook-id'        => $id,
			'webhook-timestamp' => $timestamp,
			'webhook-signature' => 'v1,' . $signature,
		);
	}

	/**
	 * POSTs a JSON body to GoSmooth.
	 *
	 * @param string               $path    Path under GoSmooth's address.
	 * @param string|false         $body    The JSON body, sent as is.
	 * @param array<string,string> $headers Extra headers.
	 * @param int                  $timeout Seconds to wait.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function post( $path, $body, $headers, $timeout ) {
		if ( ! is_string( $body ) ) {
			return new WP_Error( 'gosmooth_bad_body', 'The request body could not be encoded.' );
		}

		$response = wp_remote_post(
			Gosmooth_Settings::app_url() . $path,
			array(
				'timeout'     => max( 1, absint( $timeout ) ),
				'redirection' => 0,
				'headers'     => array_merge(
					array(
						'Content-Type' => 'application/json',
						'Accept'       => 'application/json',
					),
					$headers
				),
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'data'   => is_array( $data ) ? $data : array(),
		);
	}

	/**
	 * The plugin version, when the main file is loaded (it is not during
	 * uninstall, where no call needs it).
	 *
	 * @return string
	 */
	private static function plugin_version() {
		return defined( 'GOSMOOTH_VERSION' ) ? (string) GOSMOOTH_VERSION : '';
	}
}
