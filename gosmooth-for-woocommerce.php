<?php
/**
 * Plugin Name: GoSmooth for WooCommerce
 * Description: Connect your WooCommerce store to GoSmooth, the AI sales agent for WhatsApp, Instagram and Messenger, and add an Order on WhatsApp button to your product pages.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: GoSmooth
 * Author URI: https://gosmooth.ai
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: gosmooth-for-woocommerce
 * Domain Path: /languages
 * WC requires at least: 9.0
 * WC tested up to: 11.2
 *
 * @package Gosmooth_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'GOSMOOTH_VERSION', '1.0.0' );
define( 'GOSMOOTH_PLUGIN_FILE', __FILE__ );
define( 'GOSMOOTH_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GOSMOOTH_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// GoSmooth's address. A developer can point a test store at another
// deployment by defining this constant in wp-config.php.
if ( ! defined( 'GOSMOOTH_APP_URL' ) ) {
	define( 'GOSMOOTH_APP_URL', 'https://app.gosmooth.ai' );
}

require_once GOSMOOTH_PLUGIN_DIR . 'includes/class-gosmooth-settings.php';
require_once GOSMOOTH_PLUGIN_DIR . 'includes/class-gosmooth-client.php';
require_once GOSMOOTH_PLUGIN_DIR . 'includes/class-gosmooth-admin.php';
require_once GOSMOOTH_PLUGIN_DIR . 'includes/class-gosmooth-button.php';

/**
 * Remembers that the plugin was just activated, so the welcome notice can be
 * shown once.
 *
 * @return void
 */
function gosmooth_activate() {
	set_transient( Gosmooth_Settings::TRANSIENT_ACTIVATION_NOTICE, 1, DAY_IN_SECONDS );
}
register_activation_hook( __FILE__, 'gosmooth_activate' );

/**
 * Tells WooCommerce this plugin works with High-Performance Order Storage and
 * with the cart and checkout blocks. The plugin reads no orders at all.
 *
 * @return void
 */
function gosmooth_declare_woocommerce_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'gosmooth_declare_woocommerce_compatibility' );

/**
 * Starts the plugin once every plugin is loaded. Without WooCommerce it does
 * nothing except explain itself on the Plugins screen.
 *
 * @return void
 */
function gosmooth_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'gosmooth_missing_woocommerce_notice' );
		return;
	}

	if ( is_admin() ) {
		$gosmooth_admin = new Gosmooth_Admin();
		$gosmooth_admin->register();
	}

	$gosmooth_button = new Gosmooth_Button();
	$gosmooth_button->register();
}
add_action( 'plugins_loaded', 'gosmooth_init' );

/**
 * Shown on the Plugins screen only, when WooCommerce is not active.
 *
 * @return void
 */
function gosmooth_missing_woocommerce_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-warning">
		<p><?php esc_html_e( 'GoSmooth for WooCommerce needs WooCommerce. Install and activate WooCommerce to use it.', 'gosmooth-for-woocommerce' ); ?></p>
	</div>
	<?php
}
