<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var WPPN_Admin_Page $this */

/*
 * Information only: a browsable list of what the separate Premium plugin adds.
 * Nothing here is locked or disabled; the tick boxes only keep a personal
 * checklist in this page (nothing is saved or sent anywhere).
 */
$wppn_cats = array(
	'popups'   => 'Popups & designs',
	'send'     => 'Sending',
	'audience' => 'Audience',
	'shop'     => 'WooCommerce',
	'tools'    => 'Data & tools',
);

// array( category, name, free?, one-line summary, more detail, optional preview key ).
$wppn_features = array(
	array( 'popups', 'Popup designs 1 and 2', true, 'Classic and Bottom bar, with colour, size and text controls.', 'Included in this free plugin, with a live desktop and phone preview.' ),
	array( 'popups', 'All 37 popup designs', false, 'Cards, sheets, bars, edge tabs and more, each with its own sample wording.', 'Preview every design on desktop and phone before you choose, and open any design on your own site as an admin.', 'designs' ),
	array( 'popups', 'Reward, social proof and interest options', false, 'Offer a reward, show how many people subscribed, or let visitors pick topics.', 'Interest choices feed the audience filter, so you can send only to people who asked for a topic.', 'interest' ),
	array( 'popups', 'Your own colours, sizes and favicon', false, 'Match the popup, the bell and every notification to your brand.', 'Set colours, text sizes, box width and spacing, and use your real site icon on each notification.', 'brand' ),
	array( 'popups', 'Visibility and timing rules', false, 'Choose when and where the popup appears.', 'Delay, number of page views, scroll depth, exit intent, device type and page rules.', 'rules' ),
	array( 'send', 'Simple send (title, link, message)', true, 'Send a notification to every subscriber with a live phone preview.', 'Included in this free plugin, with no subscriber limit.' ),
	array( 'send', 'Auto-send on publish', false, 'Notify subscribers automatically when you publish a post or any post type you choose.', 'Set it once; each new post goes out with its title, link and featured image.', 'auto' ),
	array( 'send', '4 notification layouts with banner images', false, 'Add a banner image, an emoji picker and UTM tags to a notification.', 'Pick the layout that fits the message; UTM tags help you see the traffic in your analytics.', 'layouts' ),
	array( 'send', 'Reuse and manage past campaigns', false, 'Send an old campaign again or delete several at once.', 'Open any past send, edit it and send it as a new campaign.', 'reuse' ),
	array( 'send', 'Scheduled and repeating campaigns', false, 'Send later, or repeat daily, weekly or monthly.', 'Pick a date and time in your site timezone up to a year ahead.', 'schedule' ),
	array( 'send', 'Send in each subscriber\'s local time', false, 'Deliver at 10:00 in every subscriber\'s own timezone.', 'The plugin records each subscriber\'s time offset when they subscribe.', 'local' ),
	array( 'send', 'A/B testing', false, 'Try two versions on a small share of your audience and send the winner.', 'Test the title, message or banner on 10-50% of your audience; the version with more clicks goes to the rest.', 'ab' ),
	array( 'send', 'Action buttons and per-button stats', false, 'Add up to three buttons under a notification and see which gets pressed.', 'Each button has its own click count in Campaigns.', 'buttons' ),
	array( 'send', 'Automated welcome series', false, 'Up to three automatic notifications after someone subscribes.', 'For example: after 5 minutes, after a day, after a week.', 'welcome' ),
	array( 'audience', 'Basic subscriber list', true, 'See browser, device, country and sign-up time, and delete subscribers.', 'Included in this free plugin.' ),
	array( 'audience', 'Audience segments and saved segments', false, 'Send to part of your audience: country, device, browser, sign-up age or page.', 'Save a segment once and reuse it for any campaign.', 'segments' ),
	array( 'shop', 'Abandoned cart reminders', false, 'Bring shoppers back to the cart they left.', 'Works with WooCommerce and sends to subscribers who allowed notifications.', 'cart' ),
	array( 'shop', 'Back-in-stock, price-drop and new-order alerts', false, 'Automatic notifications for stock, price and order events.', 'Turn each one on or off separately.', 'alerts' ),
	array( 'shop', 'Revenue tracking', false, 'See which campaigns lead to orders and how much they earned.', 'WooCommerce orders are matched to the campaign that brought the visitor.', 'revenue' ),
	array( 'tools', 'Basic campaign stats', true, 'Sent, failed and click counts for every campaign.', 'Included in this free plugin.' ),
	array( 'tools', 'Backup, restore, import and export', false, 'Move your subscribers and push keys between sites.', 'Excel (.xlsx), CSV and push keys (JSON).', 'backup' ),
	array( 'tools', 'Custom site hub (non-WordPress sites)', false, 'Collect subscribers and send from sites that are not WordPress.', 'One script tag and an API key.', 'hub' ),
);

$wppn_mocks = array(
'designs'  => '<div class="m-cap">Pick a design, see it on desktop and phone</div><div class="m-grid"><span class="m-tile is-on">Card</span><span class="m-tile">Sheet</span><span class="m-tile">Bar</span><span class="m-tile">Edge tab</span><span class="m-tile">Toast</span><span class="m-tile">Banner</span><span class="m-tile">Corner</span><span class="m-tile">+ 29 more</span></div>',
'interest' => '<div class="m-cap">Visitors choose what they want to hear about</div><div class="m-row"><span class="m-chip is-on">News</span><span class="m-chip">Offers</span><span class="m-chip is-on">Tips</span><span class="m-chip">Events</span></div><div class="m-note">Later you can send only to people who ticked &ldquo;Offers&rdquo;.</div>',
'brand'    => '<div class="m-cap">Choose a colour</div><div class="m-row m-swatches" data-m-single><span class="m-dot is-on" style="--c:#2271b1"></span><span class="m-dot" style="--c:#d63638"></span><span class="m-dot" style="--c:#00a32a"></span><span class="m-dot" style="--c:#7c3aed"></span><span class="m-dot" style="--c:#111827"></span></div><div class="m-pop"><b>Your brand</b><span>Subscribe for updates</span><em class="m-btn">Allow</em></div>',
'rules'    => '<div class="m-cap">Show the popup&hellip;</div><div class="m-form"><label>after <span class="m-field">5 s</span></label><label>after <span class="m-field">3</span> page views</label><label>at <span class="m-field">50%</span> scroll</label></div><div class="m-row"><span class="m-chip is-on">Desktop</span><span class="m-chip is-on">Mobile</span><span class="m-chip">Exit intent</span><span class="m-chip">Hide on home page</span></div>',
'auto'     => '<div class="m-cap">When you publish a post</div><div class="m-phone"><i>New post</i><b>10 tips for faster sites</b><span>yoursite.com</span></div><div class="m-note">Sent automatically. Choose post types, categories and the message wording.</div>',
'layouts'  => '<div class="m-cap">Pick a layout</div><div class="m-row" data-m-single><span class="m-tile is-on">Text only</span><span class="m-tile">Large image</span><span class="m-tile">Image + text</span><span class="m-tile">Compact</span></div><div class="m-phone m-img"><div class="m-ban"></div><b>Weekend sale starts now</b><span>Up to 40% off. Tap to see.</span></div>',
'reuse'    => '<div class="m-cap">Campaigns</div><div class="m-table"><div><b>Spring sale</b><span>Sent &middot; 412 clicks</span><em class="m-btn">Reuse</em></div><div><b>New feature</b><span>Sent &middot; 187 clicks</span><em class="m-btn">Reuse</em></div><div><b>Friday offer</b><span>Scheduled</span><em class="m-btn">Edit</em></div></div>',
'schedule' => '<div class="m-cap">When to send</div><div class="m-row" data-m-single><span class="m-chip is-on">Now</span><span class="m-chip">Later</span><span class="m-chip">Repeat</span></div><div class="m-form"><label>Date <span class="m-field">12 Dec 2026, 10:00</span></label><label>Repeat <span class="m-field">Weekly</span></label></div>',
'local'    => '<div class="m-cap">Send at 10:00 in each person&rsquo;s own time</div><div class="m-zones"><span><b>Mumbai</b> 10:00</span><span><b>London</b> 10:00</span><span><b>New York</b> 10:00</span></div><div class="m-note">One campaign, delivered in waves as 10:00 arrives around the world.</div>',
'ab'       => '<div class="m-cap">Test two versions on a small share</div><div class="m-ab"><div class="is-a"><b>A</b>Big sale today</div><div class="is-b"><b>B</b>Last chance: 40% off</div></div><div class="m-bar"><span style="width:34%">A 34 clicks</span><span style="width:52%">B 52 clicks</span></div><div class="m-note">Version B wins and goes to everyone else.</div>',
'buttons'  => '<div class="m-cap">Up to three buttons</div><div class="m-phone"><b>Order shipped</b><span>Your parcel is on its way.</span><div class="m-row"><em class="m-btn">Track</em><em class="m-btn">Support</em></div></div><div class="m-note">Track: 128 clicks &middot; Support: 21 clicks</div>',
'welcome'  => '<div class="m-cap">After someone subscribes</div><ol class="m-steps"><li><b>5 min</b> Thanks for subscribing</li><li><b>1 day</b> Our most popular posts</li><li><b>7 days</b> A special offer for you</li></ol>',
'segments' => '<div class="m-cap">Tap to build an audience</div><div class="m-row m-seg" data-m-seg><span class="m-chip" data-n="620">India</span><span class="m-chip" data-n="310">United States</span><span class="m-chip" data-n="540">Mobile</span><span class="m-chip" data-n="280">Desktop</span><span class="m-chip" data-n="450">Chrome</span></div><div class="m-count" data-m-count>Nothing chosen: all 1,200 subscribers</div>',
'cart'     => '<div class="m-cap">A shopper leaves items in the cart</div><div class="m-phone"><b>You left something behind</b><span>2 items are waiting: Blue sneakers, Socks. Complete your order.</span></div>',
'alerts'   => '<div class="m-cap">Switch each alert on or off</div><div class="m-toggles"><label><span class="m-sw is-on"></span> Back in stock</label><label><span class="m-sw is-on"></span> Price drop</label><label><span class="m-sw"></span> New order (to you)</label></div><div class="m-phone"><b>Back in stock</b><span>Blue sneakers are available again.</span></div>',
'revenue'  => '<div class="m-cap">Revenue from notifications</div><div class="m-rev"><div><b>&#8377;48,200</b><span>last 30 days</span></div><div><b>63</b><span>orders</span></div></div><div class="m-bars"><i style="height:30%"></i><i style="height:55%"></i><i style="height:40%"></i><i style="height:80%"></i><i style="height:65%"></i><i style="height:95%"></i></div>',
'backup'   => '<div class="m-cap">Move to a new site</div><div class="m-row"><em class="m-btn">Export CSV</em><em class="m-btn">Export Excel</em><em class="m-btn">Export push keys</em><em class="m-btn">Import</em></div><div class="m-note">Subscribers and keys move together, so nobody has to subscribe again.</div>',
'hub'      => '<div class="m-cap">Add one line to any website</div><div class="m-code">&lt;script src=&quot;https://your-site.com/&hellip;&quot; data-key=&quot;YOUR-KEY&quot;&gt;&lt;/script&gt;</div><div class="m-note">Subscribers from all your sites appear in one list.</div>',
);
$wppn_features      = array_values( array_filter( $wppn_features, function ( $f ) { return ! $f[2]; } ) );
$wppn_premium_count = count( $wppn_features );
$wppn_url_tab       = WPPN_Admin_Page::premium_url( 'premium-tab' );
$wppn_url_cta       = WPPN_Admin_Page::premium_url( 'premium-tab-wishlist' );
?>

<div class="wppn-hero">
	<div class="wppn-hero-main">
		<span class="wppn-hero-eyebrow">Optional extra</span>
		<h2 class="wppn-hero-title">Bellora Push Notify Premium</h2>
		<p class="wppn-hero-text">Premium is a <strong>separate plugin</strong> that adds <?php echo (int) $wppn_premium_count; ?> extra features on top of this one: all 37 popup designs, auto-send on publish, scheduling, audience segments, A/B tests and WooCommerce automations. This free plugin keeps working as it is, with no limits on subscribers or sends.</p>
		<?php if ( $wppn_url_tab ) : ?>
			<p class="wppn-hero-actions">
				<a class="button button-primary wppn-hero-btn" href="<?php echo esc_url( $wppn_url_tab ); ?>" target="_blank" rel="noopener">See Premium on our website</a>
				<span class="wppn-hero-note">Includes a 7-day free trial</span>
			</p>
		<?php endif; ?>
	</div>
	<ul class="wppn-hero-points">
		<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> 37 popup designs</li>
		<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> Auto-send on publish</li>
		<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> Scheduling and local time</li>
		<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> Segments and A/B tests</li>
		<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> WooCommerce automations</li>
	</ul>
</div>
<p class="description" style="max-width:760px">Browse what Premium adds below and try the previews.</p>

<div class="wppn-card wppn-pv" data-wppn-pv>
	<h3>Preview: what visitors would see</h3>
	<p class="description">Pictures only, not working controls. Pick a style to see an example of the Premium popup designs.</p>
	<div class="wppn-pv-chips" role="group" aria-label="Preview style">
		<button type="button" class="wppn-pf-chip is-on" data-pv="card" aria-pressed="true">Card</button>
		<button type="button" class="wppn-pf-chip" data-pv="sheet" aria-pressed="false">Bottom sheet</button>
		<button type="button" class="wppn-pf-chip" data-pv="bar" aria-pressed="false">Top bar</button>
		<button type="button" class="wppn-pf-chip" data-pv="tab" aria-pressed="false">Edge tab</button>
		<button type="button" class="wppn-pf-chip" data-pv="reward" aria-pressed="false">Reward</button>
		<button type="button" class="wppn-pf-chip" data-pv="topics" aria-pressed="false">Topics</button>
	</div>
	<div class="wppn-pv-stage" aria-hidden="true">
		<div class="wppn-pv-page"><i></i><i></i><i></i></div>
		<div class="wppn-pv-pop is-card" data-pv-pop="card"><b>Get our latest posts</b><span>Allow notifications to hear first.</span><em>Allow</em></div>
		<div class="wppn-pv-pop is-sheet" data-pv-pop="sheet" hidden><b>Stay in the loop</b><span>One tap, no email needed.</span><em>Allow</em></div>
		<div class="wppn-pv-pop is-bar" data-pv-pop="bar" hidden><b>New posts, straight to you</b><em>Allow</em></div>
		<div class="wppn-pv-pop is-tab" data-pv-pop="tab" hidden><b>&#128276; Notify me</b></div>
		<div class="wppn-pv-pop is-card" data-pv-pop="reward" hidden><b>Subscribe, get 10% off</b><span>Your code arrives right after you allow.</span><em>Allow</em></div>
		<div class="wppn-pv-pop is-card" data-pv-pop="topics" hidden><b>Pick your topics</b><span><u>News</u> <u>Offers</u> <u>Tips</u></span><em>Allow</em></div>
	</div>
</div>

<div class="wppn-pf" data-wppn-pf>
	<div class="wppn-pf-bar">
		<div class="wppn-pf-chips" role="group" aria-label="Filter by area">
			<button type="button" class="wppn-pf-chip is-on" data-cat="all" aria-pressed="true">All</button>
			<?php foreach ( $wppn_cats as $key => $label ) : ?>
				<button type="button" class="wppn-pf-chip" data-cat="<?php echo esc_attr( $key ); ?>" aria-pressed="false"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
		</div>
		<div class="wppn-pf-tools">
			<label class="screen-reader-text" for="wppn-pf-search">Search features</label>
			<input type="search" id="wppn-pf-search" class="wppn-pf-search" placeholder="Search features">
		</div>
	</div>

	<ul class="wppn-pf-list">
		<?php foreach ( $wppn_features as $i => $f ) : ?>
			<li class="wppn-pf-item<?php echo $f[2] ? ' is-free' : ''; ?>" data-cat="<?php echo esc_attr( $f[0] ); ?>" data-free="<?php echo $f[2] ? '1' : '0'; ?>" data-text="<?php echo esc_attr( strtolower( $f[1] . ' ' . $f[3] . ' ' . $f[4] ) ); ?>">
				<h3 class="wppn-pf-title"><?php echo esc_html( $f[1] ); ?></h3>
				<p class="wppn-pf-sum"><?php echo esc_html( $f[3] ); ?></p>
				<?php if ( ! empty( $f[5] ) && isset( $wppn_mocks[ $f[5] ] ) ) : ?>
					<div class="wppn-mock" aria-hidden="true"><span class="m-label">Preview</span><?php echo $wppn_mocks[ $f[5] ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup written in this file, no user input. ?></div>
				<?php endif; ?>
				<p class="wppn-pf-more"><?php echo esc_html( $f[4] ); ?></p>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="wppn-pf-empty" hidden>No feature matches. Clear the search or pick another area.</p>

	<div class="wppn-card wppn-pf-sum-card">
				<?php if ( $wppn_url_cta ) : ?>
			<p><a class="button wppn-btn-outline" href="<?php echo esc_url( $wppn_url_cta ); ?>" target="_blank" rel="noopener">See plans and pricing</a></p>
		<?php endif; ?>
		<p class="description">Premium has a 7-day free trial. Nothing on this page is saved or sent to us.</p>
	</div>
</div>
