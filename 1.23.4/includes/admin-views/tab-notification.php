<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var WPPN_Admin_Page $this */
global $wpdb;

$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
$site_icon = WPPN_Site_Icon::url( false );

$values = array( 'title' => '', 'url' => '', 'body' => '' );
$reuse  = isset( $_GET['reuse'] ) ? absint( $_GET['reuse'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $reuse ) {
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppn_sends WHERE id = %d", $reuse ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $row ) {
		$values = array(
			'title' => $row->title,
			'url'   => $row->url,
			'body'  => $row->body,
		);
	}
}

$render_phone = function ( $live ) use ( $site_host, $site_icon ) {
	$id = $live ? ' id="wppn-preview"' : '';
	?>
	<div class="wppn-phone"<?php echo $id; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-design="2">
		<div class="wppn-phone-top"><i></i><i></i><b></b><i></i></div>
		<div class="wppn-notif">
			<div class="wppn-notif-head">
				<img class="wppn-notif-logo" src="<?php echo esc_url( $site_icon ); ?>" alt="">
				<span class="wppn-notif-host"><?php echo esc_html( $site_host ); ?></span>
				<span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span>
			</div>
			<div class="wppn-notif-main">
				<div class="wppn-notif-text">
					<div class="wppn-notif-title"<?php echo $live ? ' data-preview="title"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>Notification Title</div>
					<div class="wppn-notif-body"<?php echo $live ? ' data-preview="body"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>This is the content of the push notification. You can customize it based on your needs.</div>
				</div>
					<img class="wppn-notif-icon" src="<?php echo esc_url( $site_icon ); ?>" alt=""<?php echo $live ? ' data-preview="icon"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			</div>
		</div>
	</div>
	<?php
};

?>

<h2 class="wppn-center">Send a notification</h2>
<p class="wppn-center description">Type a title and a message, add a link if you like, and send it to all your subscribers.</p>

<?php $this->form_open( 'wppn_send_notification', 'wppn_send_notification', 'id="wppn-send-form"' ); ?>

<div class="wppn-compose">
	<div class="wppn-compose-form">
		<div class="wppn-fieldset">
			<label for="wppn_title">Title</label>
			<div>
				<input type="text" id="wppn_title" name="title" class="wppn-input wppn-full" maxlength="120" required value="<?php echo esc_attr( $values['title'] ); ?>">
			</div>
		</div>

		<div class="wppn-fieldset">
			<label for="wppn_url">Link</label>
			<input type="url" id="wppn_url" name="url" class="wppn-input wppn-full" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>" value="<?php echo esc_attr( $values['url'] ); ?>">
		</div>

		<div class="wppn-fieldset">
			<label for="wppn_body">Message</label>
			<div>
				<textarea id="wppn_body" name="body" class="wppn-input wppn-full" rows="4" maxlength="400" required><?php echo esc_textarea( $values['body'] ); ?></textarea>
			</div>
		</div>

		<p class="wppn-actions"><button type="submit" class="button button-primary wppn-btn-primary" id="wppn-submit">Send Notification</button></p>
	</div>

	<div class="wppn-compose-preview">
		<div class="wppn-preview-label">Live preview</div>
		<?php $render_phone( true ); ?>
	</div>
</div>
</form>
<?php include WPPN_PLUGIN_DIR . 'includes/admin-views/premium-card.php'; ?>
