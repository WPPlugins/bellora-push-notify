<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's admin screen: one page with eight tabs.
 *
 *   Dashboard | Notification | Campaigns | Subscribers | Visibility |
 *   Compatibility | Connect | Help
 *
 * This file holds the page frame and every form handler. The markup of each
 * tab lives in includes/admin-views/tab-*.php.
 */
class WPPN_Admin_Page {

	const PAGE_SLUG = 'wppn-notifications';
	const PER_PAGE  = 20;
	const SUPPORT_EMAIL = 'wppushnotifypro@gmail.com';

	public $active_tab = 'dashboard';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'admin_post_wppn_send_notification', array( $this, 'handle_send' ) );
		add_action( 'admin_post_wppn_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_wppn_save_advanced', array( $this, 'handle_save_advanced' ) );
		add_action( 'admin_post_wppn_refresh_stats', array( $this, 'handle_refresh_stats' ) );
		add_action( 'admin_post_wppn_detect_icon', array( $this, 'handle_detect_icon' ) );
		add_action( 'admin_post_wppn_delete_campaign', array( $this, 'handle_delete_campaign' ) );
		add_action( 'admin_post_wppn_bulk_delete_campaigns', array( $this, 'handle_bulk_delete_campaigns' ) );
		add_action( 'admin_post_wppn_delete_subscriber', array( $this, 'handle_delete_subscriber' ) );
		add_action( 'admin_post_wppn_cleanup_sends', array( $this, 'handle_cleanup_sends' ) );
		add_action( 'admin_post_wppn_cleanup_subscribers', array( $this, 'handle_cleanup_subscribers' ) );
		add_action( 'admin_post_wppn_support_message', array( $this, 'handle_support_message' ) );

	}

	/* ------------------------------------------------------------------
	 * Access
	 * ---------------------------------------------------------------- */

	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	private function guard( $nonce_action ) {
		if ( ! self::can_manage() ) {
			wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	public function menu() {
		if ( ! self::can_manage() ) {
			return;
		}
		add_menu_page(
			'Push Notifications',
			'Push Notifications',
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' ),
			'dashicons-megaphone',
			26
		);
	}

	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wppn-front-preview', WPPN_PLUGIN_URL . 'assets/css/subscribe.css', array(), WPPN_VERSION );
		wp_enqueue_style( 'wppn-admin', WPPN_PLUGIN_URL . 'assets/css/admin.css', array( 'dashicons', 'wppn-front-preview' ), WPPN_VERSION );
		wp_enqueue_script( 'wppn-admin', WPPN_PLUGIN_URL . 'assets/js/admin.js', array(), WPPN_VERSION, true );

		wp_enqueue_script( 'wppn-admin-preview', WPPN_PLUGIN_URL . 'assets/js/admin-preview.js', array(), WPPN_VERSION, true );
	}

	/* ------------------------------------------------------------------
	 * Tabs, links, notices
	 * ---------------------------------------------------------------- */

	public static function tabs() {
		return array(
			'dashboard'     => array( 'Dashboard', 'dashicons-dashboard' ),
			'notification'  => array( 'Notification', 'dashicons-bell' ),
			'campaigns'     => array( 'Campaigns', 'dashicons-megaphone' ),
			'subscribers'   => array( 'Subscribers', 'dashicons-groups' ),
			'compatibility' => array( 'Compatibility', 'dashicons-yes-alt' ),
			'connect'       => array( 'Connect', 'dashicons-admin-links' ),
			'help'          => array( 'Help', 'dashicons-editor-help' ),
			'premium'       => array( 'Premium features', 'dashicons-awards' ),
		);
	}

	public function tab_url( $tab = 'dashboard', $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE_SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	private function redirect( $tab, $args = array() ) {
		wp_safe_redirect( $this->tab_url( $tab, $args ) );
		exit;
	}

	private function flash( $type, $message ) {
		set_transient( 'wppn_flash_' . get_current_user_id(), array( 'type' => $type, 'message' => $message ), 120 );
	}

	public function take_flash() {
		$key   = 'wppn_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( $flash ) {
			delete_transient( $key );
		}
		return is_array( $flash ) ? $flash : null;
	}

	public function form_open( $action, $nonce_action, $extra_attrs = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $extra_attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		wp_nonce_field( $nonce_action );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	}

	/* ------------------------------------------------------------------
	 * The page
	 * ---------------------------------------------------------------- */

	public function render() {
		if ( ! self::can_manage() ) {
			wp_die( 'Not allowed.' );
		}

		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'dashboard';
		}
		$this->active_tab = $tab;
		$flash            = $this->take_flash();
		?>
		<div class="wrap wppn-wrap">
			<h1 class="wppn-title">Push Notifications Options</h1>

			<nav class="wppn-tabs" role="tablist" aria-label="Push Notifications sections">
				<?php foreach ( $tabs as $slug => $info ) : ?>
					<a class="wppn-tab<?php echo $slug === $tab ? ' is-active' : ''; ?>"
						role="tab" id="wppn-tab-<?php echo esc_attr( $slug ); ?>" data-wppn-tab="<?php echo esc_attr( $slug ); ?>"
						aria-controls="wppn-panel-<?php echo esc_attr( $slug ); ?>" aria-selected="<?php echo $slug === $tab ? 'true' : 'false'; ?>"
						href="<?php echo esc_url( $this->tab_url( $slug ) ); ?>">
						<span class="dashicons <?php echo esc_attr( $info[1] ); ?>" aria-hidden="true"></span>
						<?php echo esc_html( $info[0] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( $flash ) : ?>
				<div class="notice notice-<?php echo esc_attr( $flash['type'] ); ?> is-dismissible wppn-flash"><p><?php echo esc_html( $flash['message'] ); ?></p></div>
			<?php endif; ?>

			<?php $this->render_alerts(); ?>

			<?php foreach ( $tabs as $slug => $info ) : ?>
				<div class="wppn-panel" role="tabpanel" id="wppn-panel-<?php echo esc_attr( $slug ); ?>" data-wppn-panel="<?php echo esc_attr( $slug ); ?>" aria-labelledby="wppn-tab-<?php echo esc_attr( $slug ); ?>"<?php echo $slug === $tab ? '' : ' hidden'; ?>>
					<?php $this->include_view( $slug ); ?>
				</div>
			<?php endforeach; ?>

			<?php $links = self::site_links(); ?>
			<p class="wppn-footer">
				Bellora Push Notify v<?php echo esc_html( WPPN_VERSION ); ?>
				<?php foreach ( $links as $label => $url ) : ?>
					&middot; <a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</p>
		</div>
		<?php
	}

	private function include_view( $slug ) {
		$view = WPPN_PLUGIN_DIR . 'includes/admin-views/tab-' . $slug . '.php';
		if ( file_exists( $view ) ) {
			include $view;
		}
	}

	/**
	 * Link to the Premium section of the plugin website, tagged by placement.
	 */
	public static function premium_url( $placement = 'plugin' ) {
		if ( ! WPPN_PRODUCT_URL ) {
			return '';
		}
		return add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => 'free',
				'utm_campaign' => sanitize_key( $placement ),
			),
			trailingslashit( WPPN_PRODUCT_URL )
		) . '#pricing';
	}

	public static function site_links() {
		if ( ! WPPN_PRODUCT_URL ) {
			return array();
		}
		$base = trailingslashit( WPPN_PRODUCT_URL );
		return array(
			'Website'         => $base,
			'Documentation'   => $base . 'docs.html',
			'Troubleshooting' => $base . 'troubleshooting.html',
			'Plugin updates'  => $base . 'updates.html',
			'Contact support' => $base . 'contact.html',
		);
	}

	public function paged_for( $tab ) {
		if ( $this->active_tab !== $tab || ! isset( $_GET['paged'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return 1;
		}
		return max( 1, absint( $_GET['paged'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	private function render_alerts() {
		$vapid_key = WPPN_Vapid_Keys::get_public_key();
		$is_http   = ! is_ssl() && 0 !== strpos( home_url(), 'https://' );
		?>
		<?php if ( ! $vapid_key ) : ?>
			<div class="wppn-alert wppn-alert-red">
				<strong>No VAPID key could be generated on this server.</strong> That means this host's PHP
				build doesn't support the EC (P-256) key generation Web Push requires &mdash; usually an OpenSSL
				configuration issue rather than something in this plugin. Push notifications cannot work at all
				until that's resolved; contact your host and ask them to confirm OpenSSL's <code>prime256v1</code>
				elliptic curve is available to PHP, then deactivate and reactivate this plugin.
			</div>
		<?php endif; ?>
		<?php if ( $is_http ) : ?>
			<div class="wppn-alert wppn-alert-red">
				<strong>This site is running on HTTP, not HTTPS.</strong> Web Push is a browser security feature that
				<em>requires</em> HTTPS &mdash; this is a rule enforced by Chrome, Firefox, Safari, and Edge themselves,
				not a setting this plugin controls. Subscribe buttons, the popup, and the floating bell will not work
				until this site has a valid SSL certificate installed.
			</div>
		<?php endif; ?>
		<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
			<div class="wppn-alert wppn-alert-amber">
				<strong>This site is using "Plain" permalinks.</strong> Push notifications themselves still work
				fine. However, the <code>wppn-manifest.json</code> file (used only for the optional "Add to Home Screen"
				prompt on mobile) relies on rewrite rules and will 404 under "Plain" permalinks. Go to
				<strong>Settings &rsaquo; Permalinks</strong> and choose any other structure if you want that feature.
			</div>
		<?php endif; ?>
		<?php if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) :
			$batch = WPPN_Notification_Sender::get_active_preset()['batch_size'];
			?>
			<div class="wppn-alert wppn-alert-amber">
				<strong>WordPress's built-in cron is disabled on this site</strong> (<code>DISABLE_WP_CRON</code> is set).
				Sends to more than <?php echo esc_html( $batch ); ?> subscribers are delivered in background batches that
				depend on cron running. This plugin retries a stalled send whenever anyone visits wp-admin, but delivery is
				faster and more reliable with a real system cron job calling <code>wp-cron.php</code>.
			</div>
		<?php endif;
	}

	/* ------------------------------------------------------------------
	 * Helpers used by the tab templates
	 * ---------------------------------------------------------------- */

	public static function parse_ua( $ua ) {
		$ua      = (string) $ua;
		$browser = 'Unknown';
		$os      = 'Unknown';

		if ( preg_match( '/Windows NT ([0-9.]+)/i', $ua, $m ) ) {
			$map = array( '10.0' => 'Windows 10/11', '6.3' => 'Windows 8.1', '6.2' => 'Windows 8', '6.1' => 'Windows 7' );
			$os  = isset( $map[ $m[1] ] ) ? $map[ $m[1] ] : 'Windows';
		} elseif ( preg_match( '/Android ([0-9]+)/i', $ua, $m ) ) {
			$os = 'Android ' . $m[1];
		} elseif ( preg_match( '/(iPhone|iPad|iPod).*? OS ([0-9]+)_/i', $ua, $m ) ) {
			$os = 'iOS ' . $m[2];
		} elseif ( preg_match( '/Android/i', $ua ) ) {
			$os = 'Android';
		} elseif ( preg_match( '/iPhone|iPad|iPod/i', $ua ) ) {
			$os = 'iOS';
		} elseif ( preg_match( '/Macintosh|Mac OS X/i', $ua ) ) {
			$os = 'macOS';
		} elseif ( preg_match( '/CrOS/i', $ua ) ) {
			$os = 'ChromeOS';
		} elseif ( preg_match( '/Linux|X11/i', $ua ) ) {
			$os = 'Linux';
		}

		$browsers = array(
			'Edge'             => '/(?:Edg|EdgA|EdgiOS)\/([0-9]+)/',
			'Opera'            => '/(?:OPR|Opera)\/([0-9]+)/',
			'Samsung Internet' => '/SamsungBrowser\/([0-9]+)/',
			'Firefox'          => '/(?:Firefox|FxiOS)\/([0-9]+)/',
			'Chrome'           => '/(?:Chrome|CriOS)\/([0-9]+)/',
			'Safari'           => '/Version\/([0-9]+)[^ ]* (?:Mobile\/[A-Za-z0-9]+ )?Safari/',
		);
		foreach ( $browsers as $name => $regex ) {
			if ( preg_match( $regex, $ua, $m ) ) {
				$browser = $name . ' ' . $m[1];
				break;
			}
		}
		if ( 'Unknown' === $browser && preg_match( '/Safari/i', $ua ) ) {
			$browser = 'Safari';
		}

		if ( preg_match( '/iPad|Tablet|PlayBook|Kindle|Silk\/|Nexus (7|9|10)|SM-T[0-9]|(Android(?!.*Mobile))/i', $ua ) ) {
			$device = 'Tablet';
		} elseif ( preg_match( '/Mobi|iPhone|iPod|Android|Windows Phone|BlackBerry|Opera Mini/i', $ua ) ) {
			$device = 'Mobile';
		} elseif ( '' === trim( $ua ) ) {
			$device = '';
		} else {
			$device = 'Desktop';
		}

		return array( 'browser' => $browser, 'os' => $os, 'device' => $device );
	}

	private function secure_url( $url ) {
		if ( $url && 0 === stripos( $url, 'http://' ) && ( is_ssl() || 0 === strpos( home_url(), 'https://' ) ) ) {
			return 'https://' . substr( $url, 7 );
		}
		return $url;
	}


	public function subscriber_count() {
		global $wpdb;
		$count = get_transient( 'wppn_subscriber_count' );
		if ( false === $count ) {
			$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wppn_subscribers" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			set_transient( 'wppn_subscriber_count', $count, 60 );
			set_transient( 'wppn_subscriber_count_at', time(), 60 );
		}
		return (int) $count;
	}

	public function stats_age() {
		$at = (int) get_transient( 'wppn_subscriber_count_at' );
		if ( ! $at ) {
			return 'just now';
		}
		$diff = max( 0, time() - $at );
		return $diff < 2 ? 'just now' : $diff . ' seconds ago';
	}

	public function pagination( $total, $paged, $pages, $tab ) {
		if ( $pages <= 1 ) {
			return;
		}
		$links = paginate_links( array(
			'base'      => add_query_arg( 'paged', '%#%', $this->tab_url( $tab ) ),
			'format'    => '',
			'current'   => $paged,
			'total'     => $pages,
			'prev_text' => '&laquo; Prev',
			'next_text' => 'Next &raquo;',
			'mid_size'  => 1,
			'type'      => 'array',
		) );
		if ( ! $links ) {
			return;
		}
		echo '<nav class="wppn-pager" aria-label="Pages">';
		foreach ( $links as $link ) {
			echo wp_kses_post( $link );
		}
		echo '</nav>';
	}

	private function post_choice( $key, array $allowed, $default ) {
		$value = isset( $_POST[ $key ] ) ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	private function post_list( $key, array $allowed ) {
		$raw = isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$out = array();
		foreach ( $raw as $value ) {
			$value = sanitize_key( $value );
			if ( in_array( $value, $allowed, true ) ) {
				$out[] = $value;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private function clip( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/* ------------------------------------------------------------------
	 * Notification tab: send
	 * ---------------------------------------------------------------- */

	public function handle_send() {
		$this->guard( 'wppn_send_notification' );

		$title  = $this->clip( sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ), 255 );
		$body   = $this->clip( sanitize_textarea_field( wp_unslash( $_POST['body'] ?? '' ) ), 1000 );
		$url    = esc_url_raw( wp_unslash( $_POST['url'] ?? '' ), array( 'http', 'https' ) );

		if ( '' === $title || '' === $body ) {
			$this->flash( 'error', 'Please fill in both the Title and the Message.' );
			$this->redirect( 'notification' );
		}

		$sender  = new WPPN_Notification_Sender();
		$send_id = $sender->queue_send( $title, $body, $url );

		if ( is_wp_error( $send_id ) ) {
			$this->flash( 'error', $send_id->get_error_message() );
			$this->redirect( 'notification' );
		}

		global $wpdb;
		$total = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT total_count FROM {$wpdb->prefix}wppn_sends WHERE id = %d", $send_id
		) );
		$batch = WPPN_Notification_Sender::get_active_preset()['batch_size'];

		if ( 0 === $total ) {
			$this->flash( 'warning', 'Campaign added, but there are no subscribers yet, so nobody received it.' );
		} elseif ( $total > $batch ) {
			$this->flash( 'success', sprintf( 'Campaign added. It is being sent to %s subscribers in the background; watch the Campaigns tab for progress.', number_format_i18n( $total ) ) );
		} else {
			$this->flash( 'success', 'Campaign added and sent successfully' );
		}
		$this->redirect( 'notification' );
	}

	/* ------------------------------------------------------------------
	 * Dashboard tab: save
	 * ---------------------------------------------------------------- */

	public function handle_save_settings() {
		$this->guard( 'wppn_save_settings' );

		$positions = array( 'top-left', 'top-center', 'top-right', 'middle-left', 'middle-right', 'bottom-left', 'bottom-center', 'bottom-right' );

		// Notification icon.
		update_option( 'wppn_default_icon', esc_url_raw( wp_unslash( $_POST['default_icon'] ?? '' ), array( 'http', 'https' ) ) );

		// Subscriber data.
		update_option( 'wppn_detect_country', isset( $_POST['detect_country'] ) ? '1' : '0' );
		update_option( 'wppn_country_lookup', isset( $_POST['country_lookup'] ) ? '1' : '0' );
		update_option( 'wppn_capture_url_method', $this->post_choice( 'capture_url_method', array( 'off', 'js', 'referer' ), 'off' ) );

		// Subscription popup.
		update_option( 'wppn_prompt_style', $this->post_choice( 'prompt_style', array( 'auto', 'button', 'bell', 'both' ), 'auto' ) );
		$bell_px  = absint( $_POST['bell_size'] ?? 0 );
		$popup_px = absint( $_POST['popup_size'] ?? 0 );
		update_option( 'wppn_bell_size', ( $bell_px >= 24 && $bell_px <= 128 ) ? $bell_px : 52 );
		update_option( 'wppn_bell_position', $this->post_choice( 'bell_position', $positions, 'bottom-right' ) );
		if ( isset( $_POST['popup_size'] ) ) { // Older forms; the box width below replaces this setting.
			update_option( 'wppn_popup_size', ( $popup_px >= 200 && $popup_px <= 900 ) ? $popup_px : 360 );
		}
		update_option( 'wppn_popup_position', $this->post_choice( 'popup_position', $positions, 'center' ) );

		$max_design    = 2;
		$posted_design = absint( $_POST['popup_design'] ?? 1 );
		update_option( 'wppn_popup_design', ( $posted_design >= 1 && $posted_design <= $max_design ) ? $posted_design : 1 );

		$accent = sanitize_hex_color( wp_unslash( $_POST['popup_accent'] ?? '' ) );
		update_option( 'wppn_popup_accent', $accent ? $accent : '#2563eb' );
		update_option( 'wppn_logo_mode', $this->post_choice( 'logo_mode', array( 'show', 'transparent', 'hide' ), 'show' ) );
		update_option( 'wppn_style_custom', isset( $_POST['style_custom'] ) ? '1' : '0' );
		foreach ( array(
			'box_bg'      => 'wppn_box_bg',
			'title_color' => 'wppn_title_color',
			'body_color'  => 'wppn_body_color',
			'pbell_color' => 'wppn_pbell_color',
			'pbell_bg'    => 'wppn_pbell_bg',
			'float_bg'    => 'wppn_float_bg',
			'float_icon'  => 'wppn_float_icon',
		) as $field => $opt ) {
			$c = sanitize_hex_color( wp_unslash( $_POST[ $field ] ?? '' ) );
			update_option( $opt, $c ? $c : '' );
		}
		foreach ( array(
			'title_size'  => array( 'wppn_title_size', 12, 40 ),
			'body_size'   => array( 'wppn_body_size', 10, 28 ),
			'pbell_size'  => array( 'wppn_pbell_size', 16, 96 ),
		) as $field => $rule ) {
			$n = absint( $_POST[ $field ] ?? 0 );
			update_option( $rule[0], ( $n >= $rule[1] && $n <= $rule[2] ) ? $n : 0 );
		}
		update_option( 'wppn_script_location', $this->post_choice( 'script_location', array( 'footer', 'header' ), 'footer' ) );

		update_option( 'wppn_auto_popup_delay', min( 120, absint( $_POST['auto_popup_delay'] ?? 5 ) ) );
		update_option( 'wppn_trigger_mode', $this->post_choice( 'trigger_mode', array( 'delay', 'scroll', 'exit' ), 'delay' ) );
		update_option( 'wppn_trigger_scroll', max( 10, min( 90, absint( $_POST['trigger_scroll'] ?? 50 ) ) ) );
		update_option( 'wppn_show_after_pageviews', max( 1, min( 50, absint( $_POST['show_after_pageviews'] ?? 1 ) ) ) );
		update_option( 'wppn_show_again_days', min( 365, absint( $_POST['show_again_days'] ?? 0 ) ) );
		update_option( 'wppn_reprompt_enabled', isset( $_POST['reprompt_enabled'] ) ? '1' : '0' );
		update_option( 'wppn_reprompt_delay_seconds', max( 5, min( 86400, absint( $_POST['reprompt_delay_seconds'] ?? 60 ) ) ) );
		update_option( 'wppn_reprompt_max', min( 50, absint( $_POST['reprompt_max'] ?? 10 ) ) );

		// Words are saved per design: a JSON list from the Dashboard, with the visible boxes winning for the chosen design.
		$copy_in  = json_decode( (string) wp_unslash( $_POST['design_copy'] ?? '' ), true );
		$copy_out = array();
		if ( is_array( $copy_in ) ) {
			foreach ( $copy_in as $d_key => $d_val ) {
				$d_key = absint( $d_key );
				if ( $d_key < 1 || $d_key > 2 || ! is_array( $d_val ) ) {
					continue;
				}
				$copy_out[ $d_key ] = array(
					't' => sanitize_text_field( (string) ( $d_val['t'] ?? '' ) ),
					'b' => sanitize_textarea_field( (string) ( $d_val['b'] ?? '' ) ),
					'a' => sanitize_text_field( (string) ( $d_val['a'] ?? '' ) ),
					'l' => sanitize_text_field( (string) ( $d_val['l'] ?? '' ) ),
				);
			}
		}
		$sel_design = ( $posted_design >= 1 && $posted_design <= $max_design ) ? $posted_design : 1;
		$copy_out[ $sel_design ] = array(
			't' => sanitize_text_field( wp_unslash( $_POST['modal_title'] ?? '' ) ),
			'b' => sanitize_textarea_field( wp_unslash( $_POST['modal_body'] ?? '' ) ),
			'a' => sanitize_text_field( wp_unslash( $_POST['modal_allow_label'] ?? '' ) ),
			'l' => sanitize_text_field( wp_unslash( $_POST['modal_later_label'] ?? '' ) ),
		);
		foreach ( $copy_out as $d_key => $d_val ) {
			if ( wppn_design_default_copy( $d_key ) === $d_val ) {
				unset( $copy_out[ $d_key ] ); // Same as the built-in words: nothing to store.
			}
		}
		update_option( 'wppn_design_copy', $copy_out );

		// Box size and spacing (all optional: empty means the design's own size).
		$box_fields = array(
			'box_w'     => array( 200, 1400 ),
			'box_wm'    => array( 220, 600 ),
			'box_minh'  => array( 1, 900 ),
			'box_pad'   => array( 0, 80 ),
			'box_radius'=> array( 0, 60 ),
			'box_btn_h' => array( 24, 80 ),
			'box_btn_fs'=> array( 10, 28 ),
			'box_icon'  => array( 16, 160 ),
			'box_edge'  => array( 0, 80 ),
		);
		foreach ( $box_fields as $b_key => $b_range ) {
			$b_raw = isset( $_POST[ $b_key ] ) ? trim( (string) wp_unslash( $_POST[ $b_key ] ) ) : '';
			if ( '' === $b_raw || ! is_numeric( $b_raw ) ) {
				update_option( 'wppn_' . $b_key, '' );
			} else {
				update_option( 'wppn_' . $b_key, max( $b_range[0], min( $b_range[1], (int) $b_raw ) ) );
			}
		}

		update_option( 'wppn_modal_title', sanitize_text_field( wp_unslash( $_POST['modal_title'] ?? '' ) ) );
		update_option( 'wppn_modal_body', sanitize_textarea_field( wp_unslash( $_POST['modal_body'] ?? '' ) ) );
		update_option( 'wppn_modal_allow_label', sanitize_text_field( wp_unslash( $_POST['modal_allow_label'] ?? '' ) ) );
		update_option( 'wppn_modal_later_label', sanitize_text_field( wp_unslash( $_POST['modal_later_label'] ?? '' ) ) );
		update_option( 'wppn_trust_line', sanitize_text_field( wp_unslash( $_POST['trust_line'] ?? '' ) ) );
		delete_transient( 'wppn_subscriber_count' );

		$decline = trim( (string) wp_unslash( $_POST['decline_url'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $decline && 0 === strpos( $decline, '/' ) && 0 !== strpos( $decline, '//' ) ) {
			$decline = home_url( $decline );
		}
		update_option( 'wppn_decline_url', esc_url_raw( $decline, array( 'http', 'https' ) ) );
		update_option( 'wppn_decline_newtab', isset( $_POST['decline_newtab'] ) ? '1' : '0' );

		update_option( 'wppn_thankyou_enabled', isset( $_POST['thankyou_enabled'] ) ? '1' : '0' );
		update_option( 'wppn_thankyou_title', sanitize_text_field( wp_unslash( $_POST['thankyou_title'] ?? '' ) ) );
		update_option( 'wppn_thankyou_body', sanitize_textarea_field( wp_unslash( $_POST['thankyou_body'] ?? '' ) ) );
		update_option( 'wppn_connecting_message', sanitize_text_field( wp_unslash( $_POST['connecting_message'] ?? '' ) ) );
		update_option( 'wppn_permission_denied_message', sanitize_textarea_field( wp_unslash( $_POST['permission_denied_message'] ?? '' ) ) );
		update_option( 'wppn_subscribe_error_message', sanitize_text_field( wp_unslash( $_POST['subscribe_error_message'] ?? '' ) ) );

		wppn_purge_common_caches();

		$this->flash( 'success', 'Settings saved.' );
		$this->redirect( 'dashboard' );
	}

	public function handle_detect_icon() {
		$this->guard( 'wppn_detect_icon' );
		WPPN_Site_Icon::forget();
		$found = WPPN_Site_Icon::detect();
		if ( $found ) {
			$this->flash( 'success', 'Favicon found: ' . $found );
		} else {
			$this->flash( 'warning', 'No favicon could be found on your home page. Paste an icon address into "Notification Icon URL" instead, or upload one.' );
		}
		$this->redirect( 'dashboard' );
	}

	public function handle_refresh_stats() {
		$this->guard( 'wppn_refresh_stats' );
		delete_transient( 'wppn_subscriber_count' );
		delete_transient( 'wppn_subscriber_count_at' );
		$this->redirect( 'dashboard' );
	}

	/* ------------------------------------------------------------------
	 * Visibility tab: save
	 * ---------------------------------------------------------------- */

	/* ------------------------------------------------------------------
	 * Connect + Compatibility tabs: save
	 * ---------------------------------------------------------------- */

	public function handle_save_advanced() {
		$this->guard( 'wppn_save_advanced' );

		$section = $this->post_choice( 'section', array( 'connect', 'compatibility' ), 'connect' );

		if ( 'connect' === $section ) {
			$old_path = get_option( 'wppn_sw_path', 'wppn-sw.js' );
			$raw_path = trim( wp_unslash( $_POST['sw_path'] ?? 'wppn-sw.js' ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$new_path = sanitize_file_name( $raw_path );
			if ( ! $new_path || ! preg_match( '/^[a-zA-Z0-9_-]+\.js$/', $new_path ) ) {
				$new_path = 'wppn-sw.js';
			}
			update_option( 'wppn_sw_path', $new_path );
			if ( $new_path !== $old_path ) {
				flush_rewrite_rules();
			}

			update_option( 'wppn_site_type', $this->post_choice( 'site_type', array( 'http', 'https' ), 'https' ) );
			update_option( 'wppn_site_display_name', sanitize_text_field( wp_unslash( $_POST['site_display_name'] ?? get_bloginfo( 'name' ) ) ) );
			update_option( 'wppn_site_name_mode', $this->post_choice( 'site_name_mode', array( 'name', 'domain' ), 'domain' ) );

		} else {
					$posted_preset = sanitize_key( wp_unslash( $_POST['hosting_preset'] ?? 'auto' ) );
					$valid_presets = array_merge( array( 'auto' ), array_keys( WPPN_Notification_Sender::get_hosting_presets() ) );
					update_option( 'wppn_hosting_preset', in_array( $posted_preset, $valid_presets, true ) ? $posted_preset : 'auto' );
			update_option( 'wppn_debug_mode', isset( $_POST['debug_mode'] ) ? '1' : '0' );
			update_option( 'wppn_delete_on_uninstall', isset( $_POST['delete_on_uninstall'] ) ? '1' : '0' );
		}

		wppn_purge_common_caches();
		$this->flash( 'success', 'Settings saved.' );
		$this->redirect( 'connect' === $section ? 'connect' : 'compatibility' );
	}

	/* ------------------------------------------------------------------
	 * Campaigns tab: delete
	 * ---------------------------------------------------------------- */

	public function handle_delete_campaign() {
		$id = absint( $_GET['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->guard( 'wppn_delete_campaign_' . $id );

		global $wpdb;
		$deleted = $id ? $wpdb->delete( $wpdb->prefix . 'wppn_sends', array( 'id' => $id ), array( '%d' ) ) : 0;
		$this->flash( $deleted ? 'success' : 'error', $deleted ? 'Campaign deleted.' : 'That campaign was not found.' );
		$this->redirect( 'campaigns', array( 'paged' => absint( $_GET['paged'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public function handle_bulk_delete_campaigns() {
		$this->guard( 'wppn_bulk_delete_campaigns' );

		$ids = isset( $_POST['campaign_ids'] ) && is_array( $_POST['campaign_ids'] ) ? array_filter( array_map( 'absint', wp_unslash( $_POST['campaign_ids'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $ids ) {
			$this->flash( 'warning', 'Tick at least one campaign first.' );
			$this->redirect( 'campaigns' );
		}

		global $wpdb;
		$ids          = array_slice( array_values( $ids ), 0, 500 );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$deleted      = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}wppn_sends WHERE id IN ({$placeholders})", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		$this->flash( 'success', sprintf( '%d campaign(s) deleted.', $deleted ) );
		$this->redirect( 'campaigns' );
	}

	/* ------------------------------------------------------------------
	 * Subscribers tab: delete and clean-up
	 * ---------------------------------------------------------------- */

	public function handle_delete_subscriber() {
		$id = absint( $_GET['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->guard( 'wppn_delete_subscriber_' . $id );

		global $wpdb;
		$deleted = $id ? $wpdb->delete( $wpdb->prefix . 'wppn_subscribers', array( 'id' => $id ), array( '%d' ) ) : 0;
		delete_transient( 'wppn_subscriber_count' );
		$this->flash( $deleted ? 'success' : 'error', $deleted ? 'Subscriber deleted.' : 'That subscriber was not found.' );
		$this->redirect( 'subscribers', array( 'paged' => absint( $_GET['paged'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public function handle_cleanup_sends() {
		$this->guard( 'wppn_cleanup_sends' );
		global $wpdb;
		$deleted = $wpdb->query( "DELETE FROM {$wpdb->prefix}wppn_sends WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->flash( 'success', (int) $deleted . ' old records removed.' );
		$this->redirect( 'compatibility' );
	}

	public function handle_cleanup_subscribers() {
		$this->guard( 'wppn_cleanup_subscribers' );
		global $wpdb;
		$deleted = $wpdb->query( "DELETE FROM {$wpdb->prefix}wppn_subscribers" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		delete_transient( 'wppn_subscriber_count' );
		$this->flash( 'success', (int) $deleted . ' subscribers removed.' );
		$this->redirect( 'subscribers' );
	}

	/* ------------------------------------------------------------------
	 * Help tab: message to the plugin's support
	 * ---------------------------------------------------------------- */

	public function handle_support_message() {
		$this->guard( 'wppn_support_message' );

		$email   = sanitize_email( wp_unslash( $_POST['support_email'] ?? '' ) );
		$message = sanitize_textarea_field( wp_unslash( $_POST['support_message'] ?? '' ) );

		if ( ! is_email( $email ) || '' === trim( $message ) ) {
			$this->flash( 'error', 'Please enter a valid email address and a message.' );
			$this->redirect( 'help' );
		}
		if ( get_transient( 'wppn_support_cooldown' ) ) {
			$this->flash( 'warning', 'A message was just sent. Please wait a minute before sending another.' );
			$this->redirect( 'help' );
		}

		global $wp_version;
		$body = $message . "\n\n---\n"
			. 'Site: ' . home_url() . "\n"
			. 'Plugin version: ' . WPPN_VERSION . "\n"
			. 'WordPress: ' . $wp_version . ' | PHP: ' . PHP_VERSION . "\n"
			. 'Subscribers: ' . $this->subscriber_count() . "\n";

		$sent = wp_mail(
			self::SUPPORT_EMAIL,
			'[Bellora Push Notify support] ' . wp_parse_url( home_url(), PHP_URL_HOST ),
			$body,
			array( 'Reply-To: ' . $email )
		);

		if ( $sent ) {
			set_transient( 'wppn_support_cooldown', 1, MINUTE_IN_SECONDS );
			$this->flash( 'success', 'Message sent. You will get a reply by email.' );
		} else {
			$this->flash( 'error', 'This site could not send the email. Please write to ' . self::SUPPORT_EMAIL . ' directly.' );
		}
		$this->redirect( 'help' );
	}

	/* ------------------------------------------------------------------
	 * Custom-site integration snippet (shown on the Connect tab)
	 * ---------------------------------------------------------------- */

}
