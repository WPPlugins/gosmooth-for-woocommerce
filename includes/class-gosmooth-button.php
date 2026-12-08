<?php
/**
 * The "Order on WhatsApp" button on the storefront.
 *
 * @package Gosmooth_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints a link to wa.me on product pages and, when chosen, on the cart.
 * Nothing is sent anywhere by this class: the link opens in the visitor's
 * own browser when they tap it.
 */
class Gosmooth_Button {

	/**
	 * Where the button prints on a product page. These two hooks sit right
	 * around the add to cart form itself, so the button stays next to it in
	 * classic themes and in block themes (the Add to Cart block prints the
	 * same form).
	 */
	const HOOK_BEFORE = 'woocommerce_before_add_to_cart_form';
	const HOOK_AFTER  = 'woocommerce_after_add_to_cart_form';

	/**
	 * Hooks the button in, when it is switched on.
	 *
	 * @return void
	 */
	public function register() {
		$settings = Gosmooth_Settings::get_settings();

		if ( ! $settings['enable_product'] && ! $settings['enable_cart'] ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		if ( $settings['enable_product'] ) {
			$hook = 'before' === $settings['position'] ? self::HOOK_BEFORE : self::HOOK_AFTER;
			add_action( $hook, array( $this, 'render_product_button' ) );
		}

		if ( $settings['enable_cart'] ) {
			add_action( 'woocommerce_proceed_to_checkout', array( $this, 'render_cart_button' ), 30 );
		}
	}

	/**
	 * Registers the stylesheet, and loads it only on a page where the button
	 * will be printed.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		wp_register_style( 'gosmooth-button', GOSMOOTH_PLUGIN_URL . 'assets/css/gosmooth-button.css', array(), GOSMOOTH_VERSION );

		$settings = Gosmooth_Settings::get_settings();
		$context  = '';

		if ( $settings['enable_product'] && function_exists( 'is_product' ) && is_product() ) {
			$context = 'product';
		} elseif ( $settings['enable_cart'] && function_exists( 'is_cart' ) && is_cart() ) {
			$context = 'cart';
		}

		if ( '' !== $context && '' !== $this->get_number( $context ) ) {
			wp_enqueue_style( 'gosmooth-button' );
		}
	}

	/**
	 * Prints the button on a product page.
	 *
	 * @return void
	 */
	public function render_product_button() {
		global $product;

		if ( ! is_a( $product, 'WC_Product' ) ) {
			return;
		}

		$label = Gosmooth_Settings::get_label();
		$lines = array(
			$this->opening_line(),
			$this->plain_text( $product->get_name() ),
			(string) get_permalink( $product->get_id() ),
		);

		$this->render( 'product', $label, implode( "\n", $lines ), $product );
	}

	/**
	 * Prints the button on the cart page, under the checkout button.
	 *
	 * @return void
	 */
	public function render_cart_button() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		$label = Gosmooth_Settings::get_label();
		$lines = array( $this->opening_line() );

		foreach ( WC()->cart->get_cart() as $item ) {
			if ( empty( $item['data'] ) || ! is_a( $item['data'], 'WC_Product' ) ) {
				continue;
			}

			$lines[] = sprintf(
				/* translators: 1: product name, 2: quantity in the cart */
				__( '%1$s x %2$s', 'gosmooth-for-woocommerce' ),
				$this->plain_text( $item['data']->get_name() ),
				isset( $item['quantity'] ) ? (string) absint( $item['quantity'] ) : '1'
			);
		}

		$lines[] = (string) wc_get_cart_url();

		$this->render( 'cart', $label, implode( "\n", $lines ), null );
	}

	/**
	 * The first line of the message the buyer sends, in the site's language.
	 *
	 * @return string
	 */
	private function opening_line() {
		return __( 'Hello, I would like to order:', 'gosmooth-for-woocommerce' );
	}

	/**
	 * The number the button opens in this context, after the filter.
	 *
	 * @param string $context 'product' or 'cart'.
	 * @return string Digits, or '' when there is no usable number.
	 */
	private function get_number( $context ) {
		/**
		 * Filters the WhatsApp number the button opens.
		 *
		 * @param string $number  Digits with the country code, or ''.
		 * @param string $context 'product' or 'cart'.
		 */
		$number = apply_filters( 'gosmooth_whatsapp_number', Gosmooth_Settings::get_button_number(), $context );
		$number = Gosmooth_Settings::digits_only( $number );

		return Gosmooth_Settings::is_usable_number( $number ) ? $number : '';
	}

	/**
	 * Turns a product name into plain text for a chat message.
	 *
	 * @param string $text A product name.
	 * @return string
	 */
	private function plain_text( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Prints the link. Prints nothing when there is no usable number.
	 *
	 * @param string          $context 'product' or 'cart'.
	 * @param string          $label   The button text.
	 * @param string          $message The message WhatsApp opens with.
	 * @param WC_Product|null $product The product, on a product page.
	 * @return void
	 */
	private function render( $context, $label, $message, $product ) {
		$number = $this->get_number( $context );
		if ( '' === $number ) {
			return;
		}

		/**
		 * Filters the message WhatsApp opens with.
		 *
		 * @param string          $message The message.
		 * @param string          $context 'product' or 'cart'.
		 * @param WC_Product|null $product The product, on a product page.
		 */
		$message = apply_filters( 'gosmooth_whatsapp_message', $message, $context, $product );
		$message = is_string( $message ) ? $message : '';

		// The message is printed apart from the address: esc_url() removes
		// encoded line breaks (%0A), and the message needs them. It is
		// percent-encoded first, then escaped for the attribute.
		$query = '' !== $message ? '?text=' . rawurlencode( $message ) : '';

		// Covers places the page check in enqueue_assets() cannot see, such
		// as a product printed by a shortcode. A no-op when already loaded.
		wp_enqueue_style( 'gosmooth-button' );
		?>
		<div class="gosmooth-whatsapp gosmooth-whatsapp--<?php echo esc_attr( $context ); ?>">
			<a class="gosmooth-whatsapp-button" href="<?php echo esc_url( 'https://wa.me/' . $number ); ?><?php echo esc_attr( $query ); ?>" target="_blank" rel="noopener noreferrer">
				<svg class="gosmooth-whatsapp-button__icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
				<span class="gosmooth-whatsapp-button__label"><?php echo esc_html( $label ); ?></span>
			</a>
		</div>
		<?php
	}
}
