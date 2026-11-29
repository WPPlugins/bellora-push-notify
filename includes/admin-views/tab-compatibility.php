<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var WPPN_Admin_Page $this */

$is_https = is_ssl() || 0 === strpos( home_url(), 'https://' );
$ec_ok    = function_exists( 'openssl_pkey_new' ) && in_array( 'prime256v1', function_exists( 'openssl_get_curve_names' ) ? (array) openssl_get_curve_names() : array(), true );
$cron_off = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;

$caches = array();
if ( defined( 'LSCWP_V' ) || class_exists( '\LiteSpeed\Core' ) ) { $caches[] = 'LiteSpeed Cache'; }
if ( defined( 'WP_ROCKET_VERSION' ) ) { $caches[] = 'WP Rocket'; }
if ( defined( 'W3TC' ) ) { $caches[] = 'W3 Total Cache'; }
if ( function_exists( 'wp_cache_clear_cache' ) ) { $caches[] = 'WP Super Cache'; }
if ( class_exists( 'WpFastestCache' ) ) { $caches[] = 'WP Fastest Cache'; }
if ( function_exists( 'sg_cachepress_purge_cache' ) ) { $caches[] = 'SiteGround Optimizer'; }

$checks = array(
	array( 'HTTPS', $is_https ? 'ok' : 'bad', $is_https ? 'This site is served over HTTPS.' : 'Web Push only works on HTTPS. Install an SSL certificate.' ),
	array( 'Push keys (VAPID)', WPPN_Vapid_Keys::get_public_key() ? 'ok' : 'bad', WPPN_Vapid_Keys::get_public_key() ? 'Keys are ready.' : 'No keys could be created on this server (OpenSSL problem).' ),
	array( 'OpenSSL P-256 curve', $ec_ok ? 'ok' : 'warn', $ec_ok ? 'Available.' : 'Could not confirm that the prime256v1 curve is available. Ask your host if sending fails.' ),
	array( 'PHP version', version_compare( PHP_VERSION, '7.4', '>=' ) ? 'ok' : 'bad', 'PHP ' . PHP_VERSION . ' (7.4 or newer needed).' ),
	array( 'cURL (fast parallel sending)', function_exists( 'curl_multi_init' ) ? 'ok' : 'warn', function_exists( 'curl_multi_init' ) ? 'Available.' : 'Not available. Sending still works, only slower.' ),
	array( 'WP-Cron (large background sends)', $cron_off ? 'warn' : 'ok', $cron_off ? 'Disabled with DISABLE_WP_CRON. Set up a real cron job calling wp-cron.php.' : 'Running.' ),
	array( 'Permalinks (Add to Home Screen file)', get_option( 'permalink_structure' ) ? 'ok' : 'warn', get_option( 'permalink_structure' ) ? 'Pretty permalinks are on.' : '"Plain" permalinks. Only the optional wppn-manifest.json is affected.' ),
	array(
		'Caching plugin',
		$caches ? 'warn' : 'ok',
		$caches
			? 'Detected: ' . implode( ', ', $caches ) . '. The plugin already tells it not to cache the service worker. If subscribers do not appear or the popup never shows, exclude subscribe.js from JS combine/delay and clear the cache (see Help).'
			: 'None detected.',
	),
);

$presets            = WPPN_Notification_Sender::get_hosting_presets();
$current_choice     = get_option( 'wppn_hosting_preset', 'auto' );
$detected_key       = WPPN_Notification_Sender::detect_hosting_preset();
$detected_label     = $presets[ $detected_key ]['label'] ?? $presets['shared']['label'];
$detected_cpu_count = WPPN_Notification_Sender::detect_cpu_count();
$icons              = array( 'ok' => 'dashicons-yes-alt', 'warn' => 'dashicons-warning', 'bad' => 'dashicons-dismiss' );
?>

<h2 class="wppn-h2 wppn-flush">Compatibility</h2>
<p class="description wppn-lead">A quick health check of this server, the browsers your visitors use, and the sending speed for your hosting.</p>

<div class="wppn-tablewrap">
	<table class="wppn-table wppn-checks">
		<tbody>
			<?php foreach ( $checks as $check ) : ?>
				<tr>
					<td class="wppn-check-icon is-<?php echo esc_attr( $check[1] ); ?>"><span class="dashicons <?php echo esc_attr( $icons[ $check[1] ] ); ?>"></span></td>
					<th><?php echo esc_html( $check[0] ); ?></th>
					<td><?php echo esc_html( $check[2] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>

<h2 class="wppn-h2">Browsers and devices</h2>
<ul class="wppn-list">
	<li><strong>Chrome, Firefox, Edge and other Chromium browsers</strong> &mdash; desktop and Android work directly, no install step.</li>
	<li><strong>Safari on Mac</strong> &mdash; works directly (Apple supports the same open Web Push standard since Safari 16.1).</li>
	<li><strong>iPhone and iPad</strong> (iOS/iPadOS 16.4+) &mdash; an Apple rule, not a plugin limit: push only works after a visitor taps Share &rarr; Add to Home Screen and opens the site from there. It is also unavailable to people physically in the EU as of iOS 17.4, by Apple's own choice.</li>
	<li>Every browser requires HTTPS for Web Push.</li>
</ul>

<h2 class="wppn-h2">Server Performance &amp; Delivery Speed</h2>
<?php $this->form_open( 'wppn_save_advanced', 'wppn_save_advanced', 'id="wppn-compat-form"' ); ?>
<input type="hidden" name="section" value="compatibility">
<div class="wppn-section">
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_hosting_preset">Hosting environment </label></div>
		<div class="wppn-field">
			<select id="wppn_hosting_preset" name="hosting_preset" class="wppn-input wppn-input-lg">
				<option value="auto" <?php selected( $current_choice, 'auto' ); ?>>Auto-detect (recommended) &mdash; currently: <?php echo esc_html( $detected_label ); ?></option>
				<?php foreach ( $presets as $key => $preset ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current_choice, $key ); ?>><?php echo esc_html( $preset['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description">
				Because this plugin runs on <strong>your own</strong> hosting, this decides how large sends (past <?php echo esc_html( $presets['shared']['batch_size'] ); ?> subscribers) are paced in the background.
				"Auto-detect" reads your server's PHP memory and time limits on every send. Pick a faster tier if your server has the memory and time limits for it.
			</p>
			<ul class="wppn-list">
				<?php foreach ( $presets as $key => $preset ) : ?>
					<li><strong><?php echo esc_html( $preset['label'] ); ?>:</strong> <?php echo esc_html( $preset['description'] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p class="description">
				Right now auto-detect resolves to <strong><?php echo esc_html( $detected_label ); ?></strong>
				(PHP memory_limit: <?php echo esc_html( ini_get( 'memory_limit' ) ?: 'unknown' ); ?>,
				max_execution_time: <?php echo esc_html( ( '0' === (string) ini_get( 'max_execution_time' ) ) ? 'unlimited' : ini_get( 'max_execution_time' ) . 's' ); ?>,
				CPU cores: <?php echo esc_html( $detected_cpu_count ? (string) $detected_cpu_count : 'not detectable on this host' ); ?>).
			</p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_debug_mode">Debug mode</label></div>
		<div class="wppn-field">
			<label class="wppn-check"><input type="checkbox" id="wppn_debug_mode" name="debug_mode" value="1" <?php checked( get_option( 'wppn_debug_mode', '0' ), '1' ); ?>> Log failed send attempts to PHP's error log</label>
			<p class="description">Writes to your server's standard PHP error log. Nothing is sent externally.</p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_delete_on_uninstall">On uninstall</label></div>
		<div class="wppn-field">
			<label class="wppn-check"><input type="checkbox" id="wppn_delete_on_uninstall" name="delete_on_uninstall" value="1" <?php checked( get_option( 'wppn_delete_on_uninstall', '0' ), '1' ); ?>> Permanently delete all subscribers, campaign history, keys and settings if this plugin is deleted</label>
			<p class="description">Off by default, so a routine deactivate/reactivate never loses data.</p>
		</div>
	</div>
</div>
<p class="wppn-actions">
	<button type="submit" class="button button-primary wppn-btn-primary">Save Settings</button>
	<a class="button wppn-btn-outline" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wppn_cleanup_sends' ), 'wppn_cleanup_sends' ) ); ?>"
		data-confirm="Delete campaign history older than 90 days? This cannot be undone.">Delete campaign history older than 90 days</a>
</p>
</form>
