<?php
/**
 * The GoSmooth page under WooCommerce, and its handlers.
 *
 * @package Gosmooth_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page: connect, status, disconnect and the button settings.
 */
class Gosmooth_Admin {

	/**
	 * Page slug, as in admin.php?page=gosmooth.
	 */
	const PAGE_SLUG = 'gosmooth';

	/**
	 * Who may see the page and use its handlers.
	 */
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * How long one Connect attempt may take.
	 */
	const STATE_LIFETIME = HOUR_IN_SECONDS;

	/**
	 * How long a status answer is trusted.
	 */
	const STATUS_LIFETIME = 600;

	/**
	 * Hook suffix of the page, set when the menu is added.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * A notice decided while the page loads, shown with the page.
	 *
	 * @var string
	 */
	private $load_notice = '';

	/**
	 * Hooks everything in.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'activation_notice' ) );
		add_action( 'admin_post_gosmooth_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_gosmooth_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'admin_post_gosmooth_save_settings', array( $this, 'handle_save_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GOSMOOTH_PLUGIN_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * The page's address in wp-admin. Also the return_url sent to GoSmooth.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * Adds the page under WooCommerce.
	 *
	 * @return void
	 */
	public function add_menu() {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'GoSmooth for WooCommerce', 'gosmooth-for-woocommerce' ),
			__( 'GoSmooth', 'gosmooth-for-woocommerce' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);

		if ( is_string( $hook ) && '' !== $hook ) {
			$this->page_hook = $hook;
			add_action( 'load-' . $hook, array( $this, 'on_load' ) );
		}
	}

	/**
	 * Loads the page's small stylesheet, on this page only.
	 *
	 * @param string $hook_suffix The current admin page.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( '' === $this->page_hook || $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style( 'gosmooth-admin', GOSMOOTH_PLUGIN_URL . 'assets/css/gosmooth-admin.css', array(), GOSMOOTH_VERSION );
	}

	/**
	 * Adds "Settings" to the plugin's row on the Plugins screen.
	 *
	 * @param array<int|string,string> $links The row's links.
	 * @return array<int|string,string>
	 */
	public function action_links( $links ) {
		$settings = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( self::page_url() ),
			esc_html__( 'Settings', 'gosmooth-for-woocommerce' )
		);

		array_unshift( $links, $settings );

		return $links;
	}

	/**
	 * The one notice shown outside the plugin's page: once, on the Plugins
	 * screen the seller lands on after activating, then never again. No
	 * other admin screen ever shows a notice from this plugin.
	 *
	 * @return void
	 */
	public function activation_notice() {
		if ( ! get_transient( Gosmooth_Settings::TRANSIENT_ACTIVATION_NOTICE ) || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		// Opening the plugin's own page first makes the notice pointless.
		if ( '' !== $this->page_hook && $screen->id === $this->page_hook ) {
			delete_transient( Gosmooth_Settings::TRANSIENT_ACTIVATION_NOTICE );
			return;
		}

		if ( 'plugins' !== $screen->id ) {
			return;
		}

		delete_transient( Gosmooth_Settings::TRANSIENT_ACTIVATION_NOTICE );
		?>
		<div class="notice notice-info is-dismissible">
			<p>
				<?php esc_html_e( 'GoSmooth for WooCommerce is active. Add your WhatsApp button or connect your store to GoSmooth.', 'gosmooth-for-woocommerce' ); ?>
				<a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Open settings', 'gosmooth-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Runs before the page prints: finishes a Connect that is coming back
	 * from GoSmooth, then refreshes the status.
	 *
	 * @return void
	 */
	public function on_load() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$this->handle_connect_return();
		$this->refresh_status();
	}

	/**
	 * Whether GoSmooth will accept this store: both the store address and
	 * the wp-admin return address must be HTTPS.
	 *
	 * @return bool
	 */
	private function is_https_ready() {
		$store_scheme  = wp_parse_url( Gosmooth_Settings::store_url(), PHP_URL_SCHEME );
		$return_scheme = wp_parse_url( self::page_url(), PHP_URL_SCHEME );

		return 'https' === $store_scheme && 'https' === $return_scheme;
	}

	/**
	 * Name of the transient holding the current user's Connect state.
	 *
	 * @return string
	 */
	private function state_key() {
		return Gosmooth_Settings::TRANSIENT_STATE_PREFIX . get_current_user_id();
	}

	/**
	 * Sends the browser to the page with one notice to show.
	 *
	 * @param string $notice A key of notices().
	 * @return void
	 */
	private function redirect_to_page( $notice ) {
		wp_safe_redirect( add_query_arg( 'gosmooth_notice', sanitize_key( $notice ), self::page_url() ) );
		exit;
	}

	/**
	 * Stops a handler when the user may not manage WooCommerce.
	 *
	 * @return void
	 */
	private function require_capability() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die(
				esc_html__( 'You are not allowed to change these settings.', 'gosmooth-for-woocommerce' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Lets wp_safe_redirect() send the browser to GoSmooth's own host.
	 *
	 * @param string[] $hosts Hosts WordPress may redirect to.
	 * @return string[]
	 */
	public function allow_app_redirect_host( $hosts ) {
		$host = Gosmooth_Settings::app_host();
		if ( '' !== $host ) {
			$hosts[] = $host;
		}

		return $hosts;
	}

	/**
	 * Connect, step 1: the seller pressed "Connect to GoSmooth". Makes a
	 * state for this attempt and sends the browser to GoSmooth.
	 *
	 * @return void
	 */
	public function handle_connect() {
		$this->require_capability();
		check_admin_referer( 'gosmooth_connect' );

		if ( ! $this->is_https_ready() ) {
			$this->redirect_to_page( 'https_required' );
		}

		$state = wp_generate_password( 40, false );
		set_transient( $this->state_key(), $state, self::STATE_LIFETIME );

		$args = array(
			'store_url'  => Gosmooth_Settings::store_url(),
			'return_url' => self::page_url(),
			'state'      => $state,
			'v'          => GOSMOOTH_VERSION,
		);
		$url  = add_query_arg( array_map( 'rawurlencode', $args ), Gosmooth_Settings::app_url() . '/woocommerce/link' );

		add_filter( 'allowed_redirect_hosts', array( $this, 'allow_app_redirect_host' ) );
		wp_safe_redirect( esc_url_raw( $url, array( 'http', 'https' ) ) );
		exit;
	}

	/**
	 * Connect, step 2: GoSmooth sent the browser back to this page.
	 *
	 * This is a GET that starts on GoSmooth, so it cannot carry a WordPress
	 * nonce. It is protected instead by the capability check and by the
	 * state: a random value made in handle_connect(), kept one hour for this
	 * WordPress user only, compared in constant time and usable once.
	 *
	 * @return void
	 */
	private function handle_connect_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Protected by the per-user state, see above.
		if ( ! isset( $_GET['gosmooth_state'] ) && ! isset( $_GET['gosmooth_code'] ) && ! isset( $_GET['gosmooth_error'] ) ) {
			return;
		}

		$state = isset( $_GET['gosmooth_state'] ) ? sanitize_text_field( wp_unslash( $_GET['gosmooth_state'] ) ) : '';
		$code  = isset( $_GET['gosmooth_code'] ) ? sanitize_text_field( wp_unslash( $_GET['gosmooth_code'] ) ) : '';
		$error = isset( $_GET['gosmooth_error'] ) ? sanitize_key( wp_unslash( $_GET['gosmooth_error'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$expected = get_transient( $this->state_key() );
		delete_transient( $this->state_key() );

		if ( ! is_string( $expected ) || '' === $expected || '' === $state || ! hash_equals( $expected, $state ) ) {
			$this->redirect_to_page( 'state_mismatch' );
		}

		if ( '' !== $error ) {
			$this->redirect_to_page( 'cancelled' === $error ? 'cancelled' : 'connect_failed' );
		}

		if ( '' === $code ) {
			$this->redirect_to_page( 'connect_failed' );
		}

		$result = Gosmooth_Client::exchange( $code );

		if ( is_wp_error( $result ) ) {
			$this->redirect_to_page( 'connect_failed' );
		}

		if ( 200 === $result['status'] && Gosmooth_Settings::save_connection( $result['data'] ) ) {
			set_transient( Gosmooth_Settings::TRANSIENT_STATUS, 'ok', self::STATUS_LIFETIME );
			$this->redirect_to_page( 'connected' );
		}

		if ( 410 === $result['status'] ) {
			$this->redirect_to_page( 'connect_expired' );
		}

		if ( 429 === $result['status'] ) {
			$this->redirect_to_page( 'rate_limited' );
		}

		$this->redirect_to_page( 'connect_failed' );
	}

	/**
	 * Asks GoSmooth for the connection's status, at most once every 10
	 * minutes. 410 forgets the connection; 401 or no answer keeps it and the
	 * page shows what it last knew.
	 *
	 * @return void
	 */
	private function refresh_status() {
		if ( ! Gosmooth_Settings::is_connected() || false !== get_transient( Gosmooth_Settings::TRANSIENT_STATUS ) ) {
			return;
		}

		$result = Gosmooth_Client::status( Gosmooth_Settings::get_connection() );

		if ( ! is_wp_error( $result ) && 410 === $result['status'] ) {
			Gosmooth_Settings::clear_connection();
			$this->load_notice = 'gone';
			return;
		}

		$fresh = ! is_wp_error( $result ) && 200 === $result['status'];
		if ( $fresh ) {
			Gosmooth_Settings::update_connection_details( $result['data'] );
		}

		set_transient( Gosmooth_Settings::TRANSIENT_STATUS, $fresh ? 'ok' : 'stale', self::STATUS_LIFETIME );
	}

	/**
	 * The seller confirmed Disconnect.
	 *
	 * GoSmooth answering 200, or 410 (already removed), ends the connection
	 * here too. 401 means GoSmooth no longer accepts this store's secret, so
	 * the plugin's side is cleared and the seller is told to check GoSmooth.
	 * Anything else keeps the connection so the seller can try again.
	 *
	 * @return void
	 */
	public function handle_disconnect() {
		$this->require_capability();
		check_admin_referer( 'gosmooth_disconnect' );

		if ( ! Gosmooth_Settings::is_connected() ) {
			$this->redirect_to_page( 'disconnected' );
		}

		$result = Gosmooth_Client::disconnect( Gosmooth_Settings::get_connection(), 'disconnect' );
		$status = is_wp_error( $result ) ? 0 : $result['status'];

		if ( 200 === $status || 410 === $status ) {
			Gosmooth_Settings::clear_connection();
			$this->redirect_to_page( 'disconnected' );
		}

		if ( 401 === $status ) {
			Gosmooth_Settings::clear_connection();
			$this->redirect_to_page( 'disconnected_here' );
		}

		$this->redirect_to_page( 'disconnect_failed' );
	}

	/**
	 * Saves the button settings form.
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		$this->require_capability();
		check_admin_referer( 'gosmooth_save_settings' );

		$current = Gosmooth_Settings::get_settings();

		// The "use my GoSmooth number" box is only on the form when the
		// store is connected. When it was not shown, keep what was stored.
		$use_gosmooth_number = Gosmooth_Settings::is_connected()
			? isset( $_POST['gosmooth_use_gosmooth_number'] )
			: $current['use_gosmooth_number'];

		$saved = Gosmooth_Settings::update_settings(
			array(
				'enable_product'      => isset( $_POST['gosmooth_enable_product'] ),
				'enable_cart'         => isset( $_POST['gosmooth_enable_cart'] ),
				'use_gosmooth_number' => $use_gosmooth_number,
				'whatsapp_number'     => isset( $_POST['gosmooth_whatsapp_number'] ) ? sanitize_text_field( wp_unslash( $_POST['gosmooth_whatsapp_number'] ) ) : '',
				'label'               => isset( $_POST['gosmooth_label'] ) ? sanitize_text_field( wp_unslash( $_POST['gosmooth_label'] ) ) : '',
				'position'            => isset( $_POST['gosmooth_position'] ) ? sanitize_key( wp_unslash( $_POST['gosmooth_position'] ) ) : 'after',
			)
		);

		$typed_is_wrong = '' !== $saved['whatsapp_number'] && ! Gosmooth_Settings::is_usable_number( $saved['whatsapp_number'] );

		$this->redirect_to_page( $typed_is_wrong ? 'saved_number_invalid' : 'saved' );
	}

	/**
	 * Every notice the page can show: type and text.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private function notices() {
		return array(
			'connected'            => array( 'success', __( 'Your store is connected to GoSmooth.', 'gosmooth-for-woocommerce' ) ),
			'cancelled'            => array( 'warning', __( 'The connection was cancelled. Nothing was changed.', 'gosmooth-for-woocommerce' ) ),
			'connect_failed'       => array( 'error', __( 'GoSmooth could not connect your store. Please try again.', 'gosmooth-for-woocommerce' ) ),
			'connect_expired'      => array( 'error', __( 'This connection attempt expired or was already used. Press Connect to start again.', 'gosmooth-for-woocommerce' ) ),
			'rate_limited'         => array( 'error', __( 'Too many tries. Wait a few minutes, then press Connect again.', 'gosmooth-for-woocommerce' ) ),
			'state_mismatch'       => array( 'error', __( 'This return from GoSmooth could not be matched to your Connect request. Press Connect to start again.', 'gosmooth-for-woocommerce' ) ),
			'https_required'       => array( 'error', __( 'GoSmooth can only connect to a store that uses HTTPS.', 'gosmooth-for-woocommerce' ) ),
			'disconnected'         => array( 'success', __( 'Your store is disconnected from GoSmooth.', 'gosmooth-for-woocommerce' ) ),
			'disconnected_here'    => array( 'warning', __( 'The connection was removed from this site, but GoSmooth did not confirm it. Check in GoSmooth that the store is disconnected.', 'gosmooth-for-woocommerce' ) ),
			'disconnect_failed'    => array( 'error', __( 'GoSmooth could not be reached, so your store is still connected. Please try again.', 'gosmooth-for-woocommerce' ) ),
			'gone'                 => array( 'info', __( 'This store was disconnected in GoSmooth. Press Connect to link it again.', 'gosmooth-for-woocommerce' ) ),
			'saved'                => array( 'success', __( 'Settings saved.', 'gosmooth-for-woocommerce' ) ),
			'saved_number_invalid' => array( 'warning', __( 'Settings saved. The WhatsApp number needs 8 to 15 digits, with the country code. The button stays hidden until it does.', 'gosmooth-for-woocommerce' ) ),
		);
	}

	/**
	 * Prints the notice asked for by the URL or decided while loading.
	 *
	 * @return void
	 */
	private function render_notices() {
		$notices = $this->notices();
		$keys    = array();

		if ( '' !== $this->load_notice ) {
			$keys[] = $this->load_notice;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: picks one fixed message from a list.
		$requested = isset( $_GET['gosmooth_notice'] ) ? sanitize_key( wp_unslash( $_GET['gosmooth_notice'] ) ) : '';
		if ( '' !== $requested && 'gone' !== $requested ) {
			$keys[] = $requested;
		}

		foreach ( $keys as $key ) {
			if ( ! isset( $notices[ $key ] ) ) {
				continue;
			}
			?>
			<div class="notice notice-<?php echo esc_attr( $notices[ $key ][0] ); ?> is-dismissible">
				<p><?php echo esc_html( $notices[ $key ][1] ); ?></p>
			</div>
			<?php
		}
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="wrap gosmooth-admin">
			<h1><?php esc_html_e( 'GoSmooth for WooCommerce', 'gosmooth-for-woocommerce' ); ?></h1>
			<?php
			$this->render_notices();

			if ( Gosmooth_Settings::is_connected() ) {
				$this->render_connected_card();
			} else {
				$this->render_connect_card();
			}

			$this->render_settings_form();
			?>
		</div>
		<?php
	}

	/**
	 * The card shown while the store is not connected.
	 *
	 * @return void
	 */
	private function render_connect_card() {
		?>
		<div class="card gosmooth-card">
			<h2 class="title"><?php esc_html_e( 'Connect to GoSmooth', 'gosmooth-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'GoSmooth answers your buyers on WhatsApp, Instagram and Facebook Messenger and takes their orders. It reads your products from this store so its answers match your catalog.', 'gosmooth-for-woocommerce' ); ?></p>

			<?php if ( $this->is_https_ready() ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gosmooth_connect" />
					<?php wp_nonce_field( 'gosmooth_connect' ); ?>
					<p>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Connect to GoSmooth', 'gosmooth-for-woocommerce' ); ?></button>
					</p>
				</form>
				<p class="description"><?php esc_html_e( 'You will sign in or create a GoSmooth account, then come back here.', 'gosmooth-for-woocommerce' ); ?></p>
			<?php else : ?>
				<p class="gosmooth-card__note"><?php esc_html_e( 'GoSmooth can only connect to a store that uses HTTPS. This site is not on HTTPS yet. The WhatsApp button below works without a connection.', 'gosmooth-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The card shown while the store is connected.
	 *
	 * @return void
	 */
	private function render_connected_card() {
		$connection = Gosmooth_Settings::get_connection();
		$has_number = Gosmooth_Settings::is_usable_number( $connection['whatsapp_number'] );
		$is_stale   = 'stale' === get_transient( Gosmooth_Settings::TRANSIENT_STATUS );
		?>
		<div class="card gosmooth-card">
			<h2 class="title"><?php esc_html_e( 'Connected to GoSmooth', 'gosmooth-for-woocommerce' ); ?></h2>

			<table class="gosmooth-status" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Workspace', 'gosmooth-for-woocommerce' ); ?></th>
					<td><?php echo esc_html( $connection['workspace_name'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Store', 'gosmooth-for-woocommerce' ); ?></th>
					<td><?php echo esc_html( $connection['store_name'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'WhatsApp number', 'gosmooth-for-woocommerce' ); ?></th>
					<td>
						<?php if ( $has_number ) : ?>
							<span dir="ltr"><?php echo esc_html( '+' . $connection['whatsapp_number'] ); ?></span>
						<?php else : ?>
							<?php esc_html_e( 'No WhatsApp number connected in GoSmooth yet', 'gosmooth-for-woocommerce' ); ?>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<?php if ( $is_stale ) : ?>
				<p class="description"><?php esc_html_e( 'GoSmooth could not be reached just now. This is the last status it gave.', 'gosmooth-for-woocommerce' ); ?></p>
			<?php endif; ?>

			<p>
				<a class="button" href="<?php echo esc_url( Gosmooth_Settings::open_app_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open GoSmooth', 'gosmooth-for-woocommerce' ); ?></a>
			</p>

			<details class="gosmooth-disconnect">
				<summary><?php esc_html_e( 'Disconnect', 'gosmooth-for-woocommerce' ); ?></summary>
				<p><?php esc_html_e( 'This also removes the products GoSmooth imported from this store. Your WooCommerce store is not changed.', 'gosmooth-for-woocommerce' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gosmooth_disconnect" />
					<?php wp_nonce_field( 'gosmooth_disconnect' ); ?>
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Disconnect this store', 'gosmooth-for-woocommerce' ); ?></button>
				</form>
			</details>
		</div>
		<?php
	}

	/**
	 * The button settings form.
	 *
	 * @return void
	 */
	private function render_settings_form() {
		$settings      = Gosmooth_Settings::get_settings();
		$connected     = Gosmooth_Settings::is_connected();
		$button_number = Gosmooth_Settings::get_button_number();
		?>
		<h2><?php esc_html_e( 'WhatsApp button', 'gosmooth-for-woocommerce' ); ?></h2>
		<p>
			<?php
			if ( '' !== $button_number ) {
				echo wp_kses(
					sprintf(
						/* translators: %s: a phone number with its country code, for example +212600000000 */
						esc_html__( 'Buyers who tap the button open a WhatsApp chat with %s.', 'gosmooth-for-woocommerce' ),
						'<span dir="ltr">' . esc_html( '+' . $button_number ) . '</span>'
					),
					array( 'span' => array( 'dir' => array() ) )
				);
			} else {
				esc_html_e( 'The button is hidden until there is a WhatsApp number to open.', 'gosmooth-for-woocommerce' );
			}
			?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="gosmooth_save_settings" />
			<?php wp_nonce_field( 'gosmooth_save_settings' ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Product pages', 'gosmooth-for-woocommerce' ); ?></th>
					<td>
						<label for="gosmooth_enable_product">
							<input type="checkbox" id="gosmooth_enable_product" name="gosmooth_enable_product" value="1" <?php checked( $settings['enable_product'] ); ?> />
							<?php esc_html_e( 'Show the button on product pages', 'gosmooth-for-woocommerce' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Cart page', 'gosmooth-for-woocommerce' ); ?></th>
					<td>
						<label for="gosmooth_enable_cart">
							<input type="checkbox" id="gosmooth_enable_cart" name="gosmooth_enable_cart" value="1" <?php checked( $settings['enable_cart'] ); ?> />
							<?php esc_html_e( 'Show the button on the cart page', 'gosmooth-for-woocommerce' ); ?>
						</label>
					</td>
				</tr>
				<?php if ( $connected ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'GoSmooth number', 'gosmooth-for-woocommerce' ); ?></th>
						<td>
							<label for="gosmooth_use_gosmooth_number">
								<input type="checkbox" id="gosmooth_use_gosmooth_number" name="gosmooth_use_gosmooth_number" value="1" <?php checked( $settings['use_gosmooth_number'] ); ?> />
								<?php esc_html_e( 'Use my GoSmooth number', 'gosmooth-for-woocommerce' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'The button opens the WhatsApp number connected in GoSmooth. If there is none, it uses the number below.', 'gosmooth-for-woocommerce' ); ?></p>
						</td>
					</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><label for="gosmooth_whatsapp_number"><?php esc_html_e( 'WhatsApp number', 'gosmooth-for-woocommerce' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="gosmooth_whatsapp_number" name="gosmooth_whatsapp_number" value="<?php echo esc_attr( $settings['whatsapp_number'] ); ?>" placeholder="212600000000" inputmode="numeric" autocomplete="off" dir="ltr" aria-describedby="gosmooth_whatsapp_number_help" />
						<p class="description" id="gosmooth_whatsapp_number_help"><?php esc_html_e( 'Digits only, starting with the country code. No plus sign, spaces or leading zero.', 'gosmooth-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gosmooth_label"><?php esc_html_e( 'Button label', 'gosmooth-for-woocommerce' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="gosmooth_label" name="gosmooth_label" value="<?php echo esc_attr( $settings['label'] ); ?>" placeholder="<?php esc_attr_e( 'Order on WhatsApp', 'gosmooth-for-woocommerce' ); ?>" maxlength="<?php echo esc_attr( (string) Gosmooth_Settings::LABEL_MAX_LENGTH ); ?>" />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gosmooth_position"><?php esc_html_e( 'Position', 'gosmooth-for-woocommerce' ); ?></label></th>
					<td>
						<select id="gosmooth_position" name="gosmooth_position">
							<option value="after" <?php selected( $settings['position'], 'after' ); ?>><?php esc_html_e( 'After the add to cart button', 'gosmooth-for-woocommerce' ); ?></option>
							<option value="before" <?php selected( $settings['position'], 'before' ); ?>><?php esc_html_e( 'Before the add to cart button', 'gosmooth-for-woocommerce' ); ?></option>
						</select>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save changes', 'gosmooth-for-woocommerce' ) ); ?>
		</form>
		<?php
	}
}
