<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var WPPN_Admin_Page $this */

$site = WPPN_PRODUCT_URL ? trailingslashit( WPPN_PRODUCT_URL ) : '';
$user = wp_get_current_user();
?>

<h2 class="wppn-h2 wppn-flush">Documentation</h2>
<?php if ( $site ) :
	$tiles   = array(
		array( 'dashicons-book-alt', 'Setup documentation', 'Step-by-step install and settings guide.', $site . 'docs.html' ),
		array( 'dashicons-sos', 'Troubleshooting', 'Start here if the popup or subscribers do not show up.', $site . 'troubleshooting.html' ),
		array( 'dashicons-update', 'Plugin updates', 'Latest version and what changed.', $site . 'updates.html' ),
		array( 'dashicons-email-alt', 'Contact support', 'Write to us from the website.', $site . 'contact.html' ),
		array( 'dashicons-admin-site-alt3', 'Plugin website', 'Features and news.', $site ),
		array( 'dashicons-awards', 'Bellora Push Notify Premium', 'A separate plugin with 37 popup designs, segments, scheduling, auto-send, WooCommerce automations and more.', WPPN_Admin_Page::premium_url( 'help' ) ),
	);
	?>
	<p>
		<a class="button button-primary wppn-btn-primary" href="<?php echo esc_url( $site . 'docs.html' ); ?>" target="_blank" rel="noopener">View Setup Documentation</a>
	</p>
	<div class="wppn-links">
		<?php foreach ( $tiles as $tile ) : ?>
			<a class="wppn-link-tile" href="<?php echo esc_url( $tile[3] ); ?>" target="_blank" rel="noopener">
				<span class="dashicons <?php echo esc_attr( $tile[0] ); ?>" aria-hidden="true"></span>
				<span><strong><?php echo esc_html( $tile[1] ); ?></strong><br><span class="wppn-muted"><?php echo esc_html( $tile[2] ); ?></span></span>
			</a>
		<?php endforeach; ?>
	</div>
<?php endif; ?>

<h2 class="wppn-h2">Ask for Technical Support</h2>
<p class="description">We are always available to help you with anything. Answers can take a little while because the plugin is supported by one developer; the Troubleshooting page is the fastest route.</p>

<?php $this->form_open( 'wppn_support_message', 'wppn_support_message' ); ?>
<div class="wppn-support">
	<div class="wppn-fieldset">
		<label for="wppn_support_email">Email</label>
		<input type="email" id="wppn_support_email" name="support_email" class="wppn-input wppn-full" placeholder="youremail@example.com" value="<?php echo esc_attr( $user->user_email ); ?>" required>
	</div>
	<div class="wppn-fieldset">
		<label for="wppn_support_message">Message</label>
		<textarea id="wppn_support_message" name="support_message" class="wppn-input wppn-full" rows="7" required></textarea>
	</div>
	<p class="description">Sending this emails your address, your message, and basic technical details (site address, plugin, WordPress and PHP versions, subscriber count) to <?php echo esc_html( WPPN_Admin_Page::SUPPORT_EMAIL ); ?>. Nothing else is shared.</p>
	<p class="wppn-actions"><button type="submit" class="button button-primary wppn-btn-primary">Send Message</button></p>
</div>
</form>

<h2 class="wppn-h2">About Bellora Push Notify</h2>
<ul class="wppn-list">
	<li>Self-hosted: subscriber data and every notification send happen on this server. Nothing routes through a third party.</li>
	<li>No external libraries, no Composer, no setup step &mdash; install and activate is the entire process, on any WordPress host.</li>
	<li>Sends process in background batches, sent in parallel to each push service, so large lists neither time out a request nor get rate-limited.</li>
	<li><strong>Free:</strong> unlimited subscribers and sends, two popup designs, the bell and shortcode, basic campaign stats and a simple notification send. No account or licence key.</li>
</ul>
<p class="description">Version <?php echo esc_html( WPPN_VERSION ); ?></p>
