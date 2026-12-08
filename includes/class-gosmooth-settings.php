<?php
/**
 * Stored settings and the stored GoSmooth connection.
 *
 * @package Gosmooth_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, cleans and writes the plugin's two options.
 */
class Gosmooth_Settings {

	/**
	 * Button settings, one array.
	 */
	const OPTION_SETTINGS = 'gosmooth_settings';

	/**
	 * The GoSmooth connection, one array. Not autoloaded: it holds the
	 * signing secret and is only needed in wp-admin.
	 */
	const OPTION_CONNECTION = 'gosmooth_connection';

	/**
	 * Result of the last status call, kept 10 minutes.
	 */
	const TRANSIENT_STATUS = 'gosmooth_status_check';

	/**
	 * Set on activation, removed when the welcome notice has been shown.
	 */
	const TRANSIENT_ACTIVATION_NOTICE = 'gosmooth_activation_notice';

	/**
	 * Prefix of the per-user state made for one Connect attempt.
	 */
	const TRANSIENT_STATE_PREFIX = 'gosmooth_connect_state_';

	/**
	 * Shortest and longest phone number, in digits, that wa.me accepts.
	 */
	const NUMBER_MIN_DIGITS = 8;
	const NUMBER_MAX_DIGITS = 15;

	/**
	 * Longest button label kept.
	 */
	const LABEL_MAX_LENGTH = 60;

	/**
	 * Default button settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_settings() {
		return array(
			'enable_product'      => true,
			'enable_cart'         => false,
			'use_gosmooth_number' => true,
			'whatsapp_number'     => '',
			'label'               => '',
			'position'            => 'after',
		);
	}

	/**
	 * An empty connection.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_connection() {
		return array(
			'install_id'      => '',
			'signing_secret'  => '',
			'workspace_name'  => '',
			'store_name'      => '',
			'whatsapp_number' => '',
			'app_url'         => '',
			'connected_at'    => 0,
		);
	}

	/**
	 * The button settings, with defaults filled in.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_settings() {
		$stored = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return self::sanitize_settings( wp_parse_args( $stored, self::default_settings() ) );
	}

	/**
	 * Cleans and stores the button settings.
	 *
	 * @param array<string,mixed> $input Raw settings.
	 * @return array<string,mixed> What was stored.
	 */
	public static function update_settings( $input ) {
		$clean = self::sanitize_settings( $input );
		update_option( self::OPTION_SETTINGS, $clean );

		return $clean;
	}

	/**
	 * Cleans a settings array. Unknown keys are dropped, missing keys get
	 * their default.
	 *
	 * @param mixed $input Raw settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize_settings( $input ) {
		$defaults = self::default_settings();
		$input    = is_array( $input ) ? $input : array();
		$input    = wp_parse_args( $input, $defaults );

		$label = sanitize_text_field( (string) $input['label'] );
		$label = mb_substr( $label, 0, self::LABEL_MAX_LENGTH );

		return array(
			'enable_product'      => ! empty( $input['enable_product'] ),
			'enable_cart'         => ! empty( $input['enable_cart'] ),
			'use_gosmooth_number' => ! empty( $input['use_gosmooth_number'] ),
			'whatsapp_number'     => self::digits_only( $input['whatsapp_number'] ),
			'label'               => $label,
			'position'            => self::sanitize_position( $input['position'] ),
		);
	}

	/**
	 * Keeps the position inside the two allowed values.
	 *
	 * @param mixed $position Raw position.
	 * @return string 'after' or 'before'.
	 */
	public static function sanitize_position( $position ) {
		$position = sanitize_key( (string) $position );

		return in_array( $position, array( 'after', 'before' ), true ) ? $position : 'after';
	}

	/**
	 * Keeps the digits of a phone number and nothing else.
	 *
	 * @param mixed $value Raw phone number.
	 * @return string
	 */
	public static function digits_only( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$digits = preg_replace( '/[^0-9]/', '', (string) $value );
		$digits = is_string( $digits ) ? $digits : '';

		// A few spare characters so a mistyped number can be shown back to
		// the seller; it is not used until it is the right length.
		return substr( $digits, 0, self::NUMBER_MAX_DIGITS + 5 );
	}

	/**
	 * Whether a number can be used in a wa.me link.
	 *
	 * @param mixed $number Digits.
	 * @return bool
	 */
	public static function is_usable_number( $number ) {
		if ( ! is_string( $number ) || '' === $number || ! ctype_digit( $number ) ) {
			return false;
		}

		$length = strlen( $number );

		return $length >= self::NUMBER_MIN_DIGITS && $length <= self::NUMBER_MAX_DIGITS;
	}

	/**
	 * The button label: the seller's, or the translated default.
	 *
	 * @return string
	 */
	public static function get_label() {
		$settings = self::get_settings();
		if ( '' !== $settings['label'] ) {
			return $settings['label'];
		}

		return __( 'Order on WhatsApp', 'gosmooth-for-woocommerce' );
	}

	/**
	 * The number the button opens: the GoSmooth number when connected and
	 * chosen, else the typed number. Empty when neither is usable.
	 *
	 * @return string Digits, or ''.
	 */
	public static function get_button_number() {
		$settings = self::get_settings();

		if ( $settings['use_gosmooth_number'] && self::is_connected() ) {
			$connection = self::get_connection();
			if ( self::is_usable_number( $connection['whatsapp_number'] ) ) {
				return $connection['whatsapp_number'];
			}
		}

		return self::is_usable_number( $settings['whatsapp_number'] ) ? $settings['whatsapp_number'] : '';
	}

	/**
	 * The stored connection, with defaults filled in.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_connection() {
		$stored = get_option( self::OPTION_CONNECTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$connection                    = wp_parse_args( $stored, self::default_connection() );
		$connection['install_id']      = (string) $connection['install_id'];
		$connection['signing_secret']  = (string) $connection['signing_secret'];
		$connection['workspace_name']  = (string) $connection['workspace_name'];
		$connection['store_name']      = (string) $connection['store_name'];
		$connection['whatsapp_number'] = self::digits_only( $connection['whatsapp_number'] );
		$connection['app_url']         = (string) $connection['app_url'];
		$connection['connected_at']    = absint( $connection['connected_at'] );

		return $connection;
	}

	/**
	 * Whether this store holds a GoSmooth connection.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$connection = self::get_connection();

		return '' !== $connection['install_id'] && '' !== $connection['signing_secret'];
	}

	/**
	 * Stores a new connection from GoSmooth's exchange answer.
	 *
	 * @param array<string,mixed> $data The decoded answer.
	 * @return bool False when the answer has no install id or secret.
	 */
	public static function save_connection( $data ) {
		$install_id = isset( $data['install_id'] ) && is_string( $data['install_id'] ) ? sanitize_text_field( $data['install_id'] ) : '';
		$secret     = isset( $data['signing_secret'] ) && is_string( $data['signing_secret'] ) ? sanitize_text_field( $data['signing_secret'] ) : '';

		if ( '' === $install_id || '' === $secret ) {
			return false;
		}

		$connection                   = array_merge( self::default_connection(), self::sanitize_details( $data ) );
		$connection['install_id']     = $install_id;
		$connection['signing_secret'] = $secret;
		$connection['connected_at']   = time();

		// Autoload off: the secret is not loaded on storefront requests
		// unless the button asks for the connected number.
		update_option( self::OPTION_CONNECTION, $connection, false );
		delete_transient( self::TRANSIENT_STATUS );

		return true;
	}

	/**
	 * Refreshes the names, number and link of a stored connection from a
	 * status answer. The install id and secret are never changed here.
	 *
	 * @param array<string,mixed> $data The decoded answer.
	 * @return void
	 */
	public static function update_connection_details( $data ) {
		if ( ! self::is_connected() ) {
			return;
		}

		$connection = array_merge( self::get_connection(), self::sanitize_details( $data ) );
		update_option( self::OPTION_CONNECTION, $connection, false );
	}

	/**
	 * Forgets the connection.
	 *
	 * @return void
	 */
	public static function clear_connection() {
		delete_option( self::OPTION_CONNECTION );
		delete_transient( self::TRANSIENT_STATUS );
	}

	/**
	 * Cleans the display fields GoSmooth sends about a connection.
	 *
	 * @param array<string,mixed> $data The decoded answer.
	 * @return array<string,string>
	 */
	private static function sanitize_details( $data ) {
		$data = is_array( $data ) ? $data : array();

		return array(
			'workspace_name'  => isset( $data['workspace_name'] ) && is_string( $data['workspace_name'] ) ? sanitize_text_field( $data['workspace_name'] ) : '',
			'store_name'      => isset( $data['store_name'] ) && is_string( $data['store_name'] ) ? sanitize_text_field( $data['store_name'] ) : '',
			'whatsapp_number' => isset( $data['whatsapp_number'] ) ? self::digits_only( $data['whatsapp_number'] ) : '',
			'app_url'         => isset( $data['app_url'] ) && is_string( $data['app_url'] ) ? esc_url_raw( $data['app_url'], array( 'http', 'https' ) ) : '',
		);
	}

	/**
	 * GoSmooth's address, without a trailing slash.
	 *
	 * @return string
	 */
	public static function app_url() {
		return untrailingslashit( esc_url_raw( GOSMOOTH_APP_URL, array( 'http', 'https' ) ) );
	}

	/**
	 * The host of GoSmooth's address.
	 *
	 * @return string
	 */
	public static function app_host() {
		$host = wp_parse_url( self::app_url(), PHP_URL_HOST );

		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * The link behind "Open GoSmooth": the workspace link GoSmooth sent when
	 * it is on GoSmooth's own host, else GoSmooth's address.
	 *
	 * @return string
	 */
	public static function open_app_url() {
		$connection = self::get_connection();
		$host       = '' !== $connection['app_url'] ? wp_parse_url( $connection['app_url'], PHP_URL_HOST ) : '';

		if ( is_string( $host ) && '' !== $host && strtolower( $host ) === self::app_host() ) {
			return $connection['app_url'];
		}

		return self::app_url();
	}

	/**
	 * The store's address as sent to GoSmooth: the origin of home_url().
	 *
	 * @return string For example https://shop.example
	 */
	public static function store_url() {
		$parts = wp_parse_url( home_url() );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$origin = strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] );
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . absint( $parts['port'] );
		}

		return esc_url_raw( $origin, array( 'http', 'https' ) );
	}
}
