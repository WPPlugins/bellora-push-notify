<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var WPPN_Admin_Page $this */

$rest_base = esc_url_raw( rest_url( 'wppn/v1' ) );
$vapid_key = WPPN_Vapid_Keys::get_public_key();
$is_https  = is_ssl() || 0 === strpos( home_url(), 'https://' );
$sw_path   = get_option( 'wppn_sw_path', 'wppn-sw.js' );
$detected  = $is_https ? 'https' : 'http';
$connected = $vapid_key && $is_https;
?>

<h2 class="wppn-h2 wppn-flush">Connect</h2>

<div class="wppn-connect <?php echo $connected ? 'is-ok' : 'is-bad'; ?>">
	<span class="dashicons <?php echo $connected ? 'dashicons-yes-alt' : 'dashicons-dismiss'; ?>"></span>
	<div>
		<strong><?php echo $connected ? 'Connected and ready.' : 'Not ready yet.'; ?></strong>
		<?php if ( $connected ) : ?>
			This site sends push notifications straight from your own server to each visitor's browser. Nothing goes through a third party.
		<?php else : ?>
			Fix the red notice above (HTTPS and push keys are both required), then come back here.
		<?php endif; ?>
	</div>
</div>

<?php $this->form_open( 'wppn_save_advanced', 'wppn_save_advanced', 'id="wppn-connect-form"' ); ?>
<input type="hidden" name="section" value="connect">
<div class="wppn-section">
	<div class="wppn-row">
		<div class="wppn-label">Site address</div>
		<div class="wppn-field"><code><?php echo esc_html( home_url() ); ?></code></div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_sw_path">Service worker path</label></div>
		<div class="wppn-field">
			<code><?php echo esc_html( home_url( '/' ) ); ?></code>
			<input type="text" id="wppn_sw_path" name="sw_path" class="wppn-input" value="<?php echo esc_attr( $sw_path ); ?>">
			<p class="description">Must be served from the site root for push to work. Only change this if it conflicts with another plugin or script. Changing it re-flushes permalink rules.</p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_site_type">Site connection type</label></div>
		<div class="wppn-field">
			<select id="wppn_site_type" name="site_type" class="wppn-input wppn-input-lg">
				<option value="https" <?php selected( get_option( 'wppn_site_type', $detected ), 'https' ); ?>>HTTPS Site</option>
				<option value="http" <?php selected( get_option( 'wppn_site_type', $detected ), 'http' ); ?>>HTTP Site</option>
			</select>
			<p class="description">Informational only. Auto-detected as "<?php echo esc_html( ucfirst( $detected ) ); ?>" from this site's real URL. Web Push cannot work over HTTP on any browser.</p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_site_display_name">Notification website name</label></div>
		<div class="wppn-field">
			<input type="text" id="wppn_site_display_name" name="site_display_name" class="wppn-input wppn-input-lg" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" value="<?php echo esc_attr( get_option( 'wppn_site_display_name', get_bloginfo( 'name' ) ) ); ?>">
			<label class="wppn-radio wppn-mt"><input type="radio" name="site_name_mode" value="name" <?php checked( get_option( 'wppn_site_name_mode', 'domain' ), 'name' ); ?>> Use Website Name</label>
			<label class="wppn-radio"><input type="radio" name="site_name_mode" value="domain" <?php checked( get_option( 'wppn_site_name_mode', 'domain' ), 'domain' ); ?>> Use Domain Name (default)</label>
			<p class="description">With "Use Website Name", notification titles start with this name (for example "My Site: New article"). The small web address some browsers show near a notification is drawn by the browser itself and cannot be changed by any plugin.</p>
		</div>
	</div>
</div>
<p class="wppn-actions"><button type="submit" class="button button-primary wppn-btn-primary">Save Settings</button></p>
</form>
