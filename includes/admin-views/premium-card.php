<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var WPPN_Admin_Page $this */
$wppn_premium_url = WPPN_Admin_Page::premium_url( 'tab' );
if ( ! $wppn_premium_url ) {
	return;
}
?>
<div class="wppn-card wppn-premium-card" style="margin-top:20px">
	<h3>Need more? Bellora Push Notify Premium</h3>
	<p class="description">Premium is a separate plugin. It adds all 37 popup designs, auto-send when you publish, audience segments, scheduled and repeating campaigns, action buttons, A/B tests and WooCommerce automations. This free plugin keeps working as it is.</p>
	<p><a class="button wppn-btn-outline" href="<?php echo esc_url( $wppn_premium_url ); ?>" target="_blank" rel="noopener">See Premium features</a></p>
</div>
