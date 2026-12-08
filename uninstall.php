<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Tells GoSmooth the plugin is gone (best effort), then removes everything
 * the plugin stored.
 *
 * Multisite: only the site the plugin is deleted from is cleaned. Other
 * sites of the network keep their options until the plugin is removed
 * there, and their GoSmooth connections can be removed in GoSmooth.
 *
 * @package Gosmooth_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The main plugin file is not loaded during uninstall.
if ( ! defined( 'GOSMOOTH_APP_URL' ) ) {
	define( 'GOSMOOTH_APP_URL', 'https://app.gosmooth.ai' );
}

require_once __DIR__ . '/includes/class-gosmooth-settings.php';
require_once __DIR__ . '/includes/class-gosmooth-client.php';

if ( Gosmooth_Settings::is_connected() ) {
	// Best effort, 5 seconds: the uninstall goes on whatever GoSmooth says.
	Gosmooth_Client::disconnect( Gosmooth_Settings::get_connection(), 'uninstall', 5 );
}

delete_option( Gosmooth_Settings::OPTION_SETTINGS );
delete_option( Gosmooth_Settings::OPTION_CONNECTION );

delete_transient( Gosmooth_Settings::TRANSIENT_STATUS );
delete_transient( Gosmooth_Settings::TRANSIENT_ACTIVATION_NOTICE );

// A Connect state lives one hour and is keyed by user. The current user's is
// removed here; any other expires on its own within the hour.
delete_transient( Gosmooth_Settings::TRANSIENT_STATE_PREFIX . get_current_user_id() );
