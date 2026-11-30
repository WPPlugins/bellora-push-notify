<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var WPPN_Admin_Page $this */
global $wpdb;

$count  = $this->subscriber_count();

// Week-over-week new subscribers, last 4 weeks.
$table  = $wpdb->prefix . 'wppn_subscribers';
$weekly = $wpdb->get_row(
	"SELECT
		SUM(CASE WHEN created_at >= NOW() - INTERVAL 7 DAY THEN 1 ELSE 0 END) AS w0,
		SUM(CASE WHEN created_at >= NOW() - INTERVAL 14 DAY AND created_at < NOW() - INTERVAL 7 DAY THEN 1 ELSE 0 END) AS w1,
		SUM(CASE WHEN created_at >= NOW() - INTERVAL 21 DAY AND created_at < NOW() - INTERVAL 14 DAY THEN 1 ELSE 0 END) AS w2,
		SUM(CASE WHEN created_at >= NOW() - INTERVAL 28 DAY AND created_at < NOW() - INTERVAL 21 DAY THEN 1 ELSE 0 END) AS w3
	 FROM {$table}
	 WHERE created_at >= NOW() - INTERVAL 28 DAY"
); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

$positions = array(
	'top-left' => 'Top Left', 'top-center' => 'Top Center', 'top-right' => 'Top Right',
	'middle-left' => 'Middle Left', 'middle-right' => 'Middle Right',
	'bottom-left' => 'Bottom Left', 'bottom-center' => 'Bottom Center', 'bottom-right' => 'Bottom Right',
);
$style        = get_option( 'wppn_prompt_style', 'auto' );
$bell_px      = wppn_size_px( get_option( 'wppn_bell_size', 52 ), array( 'small' => 40, 'medium' => 52, 'large' => 64 ), 52, 24, 128 );
$popup_px     = wppn_size_px( get_option( 'wppn_popup_size', 360 ), array( 'small' => 280, 'medium' => 360, 'large' => 440 ), 360, 200, 900 );
$raw_design   = max( 1, min( 2, absint( get_option( 'wppn_popup_design', 1 ) ) ) );
$design       = $raw_design;
$accent       = sanitize_hex_color( get_option( 'wppn_popup_accent', '#2563eb' ) ) ?: '#2563eb';
$logo_url     = WPPN_Site_Icon::url( false );
$sel_copy     = wppn_design_copy( $design );
$modal_title  = $sel_copy['t'];
$modal_body   = $sel_copy['b'];
$allow_label  = $sel_copy['a'];
$later_label  = $sel_copy['l'];
$trust_line   = (string) get_option( 'wppn_trust_line', '' );
$designs      = array(
	1  => array( 'Classic', 'Centered white card' ),
	2  => array( 'Bottom bar', 'Slim strip, page stays usable' ),
);
$edge_designs = array( 2 => 'bottom', 8 => 'bottom', 10 => 'top', 17 => 'bottom', 19 => 'bottom', 22 => 'top', 23 => 'bottom', 24 => 'bottom', 25 => 'bottom', 26 => 'bottom', 32 => 'bottom', 34 => 'bottom', 35 => 'bottom', 36 => 'bottom', 37 => 'top' );
$bell_svg     = '<svg class="wppn-bell-svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2.5a6.2 6.2 0 0 0-6.2 6.2v3.5l-1.7 2.9a1 1 0 0 0 .86 1.5h14.08a1 1 0 0 0 .86-1.5l-1.7-2.9V8.7A6.2 6.2 0 0 0 12 2.5zM9.6 19a2.4 2.4 0 0 0 4.8 0z"/></svg>';
$logo_mode    = in_array( get_option( 'wppn_logo_mode', 'show' ), array( 'show', 'transparent', 'hide' ), true ) ? get_option( 'wppn_logo_mode', 'show' ) : 'show';
$cu_on        = '1' === get_option( 'wppn_style_custom', '0' );
$cu_val       = function ( $opt, $default ) {
	$v = get_option( $opt, '' );
	return $v ? $v : $default;
};
$cu_style     = wppn_get_popup_style();
$cu_map       = array( 'boxBg' => array( 'bg', '--wppn-cu-bg', '' ), 'titleColor' => array( 'title', '--wppn-cu-title', '' ), 'bodyColor' => array( 'body', '--wppn-cu-body', '' ), 'titleSize' => array( 'tsize', '--wppn-cu-tsize', 'px' ), 'bodySize' => array( 'bsize', '--wppn-cu-bsize', 'px' ), 'bellColor' => array( 'bell', '--wppn-cu-bell', '' ), 'bellBg' => array( 'bellbg', '--wppn-cu-bellbg', '' ), 'bellSize' => array( 'bellsize', '--wppn-cu-bellsize', 'px' ) );
$pv_classes   = ( 'transparent' === $logo_mode ? ' wppn-logo-transparent' : '' ) . ( 'hide' === $logo_mode ? ' wppn-logo-none' : '' );
$pv_vars      = '';
foreach ( $cu_map as $key => $m ) {
	if ( ! empty( $cu_style[ $key ] ) ) {
		$pv_classes .= ' wppn-cu-' . $m[0];
		$pv_vars    .= $m[1] . ':' . $cu_style[ $key ] . $m[2] . ';';
	}
}
$detect_url = wp_nonce_url( admin_url( 'admin-post.php?action=wppn_detect_icon' ), 'wppn_detect_icon' );

?>

<div class="wppn-statbar">
	<div class="wppn-stat wppn-stat-main">
		<div class="wppn-stat-label">Total Subscribers:</div>
		<div class="wppn-stat-value"><?php echo esc_html( number_format_i18n( $count ) ); ?></div>
	</div>
	<div class="wppn-stat">
		<div class="wppn-stat-label">This week</div>
		<div class="wppn-stat-value wppn-small"><?php echo (int) $weekly->w0; ?> <span>new</span></div>
	</div>
	<div class="wppn-stat">
		<div class="wppn-stat-label">Last week</div>
		<div class="wppn-stat-value wppn-small"><?php echo (int) $weekly->w1; ?> <span>new</span></div>
	</div>
	<div class="wppn-stat">
		<div class="wppn-stat-label">2 weeks ago</div>
		<div class="wppn-stat-value wppn-small"><?php echo (int) $weekly->w2; ?> <span>new</span></div>
	</div>
	<div class="wppn-stat">
		<div class="wppn-stat-label">3 weeks ago</div>
		<div class="wppn-stat-value wppn-small"><?php echo (int) $weekly->w3; ?> <span>new</span></div>
	</div>
	<div class="wppn-refresh">
		<span class="wppn-muted"><?php echo esc_html( $this->stats_age() ); ?></span>
		<a class="button wppn-btn-outline" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wppn_refresh_stats' ), 'wppn_refresh_stats' ) ); ?>">Refresh data</a>
	</div>
</div>

<nav class="wppn-jump" aria-label="Jump to a section">
	<span class="wppn-muted">Jump to:</span>
	<a href="#wppn-sec-sending">Sending</a>
	<a href="#wppn-sec-tracking">Tracking &amp; data</a>
	<a href="#wppn-sec-how">Popup: how it appears</a>
	<a href="#wppn-sec-design">Popup: design</a>
	<a href="#wppn-sec-custom">Popup: customize</a>
	<a href="#wppn-sec-position">Popup: position &amp; size</a>
	<a href="#wppn-sec-timing">Popup: timing</a>
	<a href="#wppn-sec-text">Popup: text</a>
</nav>

<?php $this->form_open( 'wppn_save_settings', 'wppn_save_settings', 'id="wppn-dashboard-form"' ); ?>

<!-- ============ 1. SENDING ============ -->
<section class="wppn-group" id="wppn-sec-sending">
	<header class="wppn-group-head">
		<span class="dashicons dashicons-megaphone" aria-hidden="true"></span>
		<div><h2>Sending</h2><p>What your notifications look like by default, and when the plugin sends them for you.</p></div>
	</header>

	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_default_icon">Notification Icon URL</label></div>
		<div class="wppn-field">
			<div class="wppn-inline">
				<input type="url" id="wppn_default_icon" name="default_icon" class="wppn-input wppn-input-lg"
					value="<?php echo esc_attr( get_option( 'wppn_default_icon', '' ) ); ?>"
					placeholder="<?php echo esc_attr( $logo_url ); ?>">
				<button type="button" class="button wppn-btn-outline wppn-upload" data-target="wppn_default_icon"><span class="dashicons dashicons-format-image"></span>Upload an image</button>
			</div>
			<div class="wppn-iconnote">
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="" width="36" height="36">
				<span>Using <strong><?php echo esc_html( WPPN_Site_Icon::source() ); ?></strong> as your logo on notifications and in the popup.
					<a href="<?php echo esc_url( $detect_url ); ?>">Detect my favicon</a></span>
			</div>
			<p class="description">Leave empty to use your favicon automatically. Square image, at least 192 &times; 192 px, PNG or JPG.</p>
		</div>
	</div>

		</section>

<!-- ============ 2. TRACKING ============ -->
<section class="wppn-group" id="wppn-sec-tracking">
	<header class="wppn-group-head">
		<span class="dashicons dashicons-chart-line" aria-hidden="true"></span>
		<div><h2>Link tracking &amp; subscriber data</h2><p>Measure visits from notifications and choose what is saved about each subscriber.</p></div>
	</header>

		<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_capture_url_method">Save page url on subscribe</label></div>
		<div class="wppn-field">
			<select id="wppn_capture_url_method" name="capture_url_method" class="wppn-input wppn-input-lg">
				<option value="off" <?php selected( get_option( 'wppn_capture_url_method', 'off' ), 'off' ); ?>>Off (default)</option>
				<option value="js" <?php selected( get_option( 'wppn_capture_url_method', 'off' ), 'js' ); ?>>Browser script (exact page address)</option>
				<option value="referer" <?php selected( get_option( 'wppn_capture_url_method', 'off' ), 'referer' ); ?>>Referrer header (server side)</option>
			</select>
			<p class="description">Remembers which page each visitor subscribed from. Shown in the subscriber details.</p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_detect_country">Visitor country</label></div>
		<div class="wppn-field">
			<label class="wppn-check"><input type="checkbox" id="wppn_detect_country" name="detect_country" value="1" <?php checked( get_option( 'wppn_detect_country', '1' ), '1' ); ?>> Save each new subscriber's country (shown on the Subscribers tab)</label>
			<p class="description">IP addresses are never saved. The country is read from the header your host or CDN sends (for example Cloudflare's), so nothing leaves your site.</p>
			<label class="wppn-check"><input type="checkbox" id="wppn_country_lookup" name="country_lookup" value="1" <?php checked( get_option( 'wppn_country_lookup', '0' ), '1' ); ?>> Also look the country up with the free ipwho.is service when no header is sent</label>
			<p class="description">Off by default. When on, each new visitor's IP address is sent once to ipwho.is (a third party, and a data transfer under privacy laws such as GDPR) and then discarded. Only turn this on if your privacy policy covers it.</p>
		</div>
	</div>
</section>

<!-- ============ 3. POPUP: HOW IT APPEARS ============ -->
<section class="wppn-group" id="wppn-sec-how">
	<header class="wppn-group-head">
		<span class="dashicons dashicons-bell" aria-hidden="true"></span>
		<div><h2>Subscription popup: How it appears</h2><p>Pick how visitors are asked to turn on notifications.</p></div>
	</header>
	<div class="wppn-row">
		<div class="wppn-label">Display style</div>
		<div class="wppn-field">
			<label class="wppn-radio"><input type="radio" name="prompt_style" value="auto" <?php checked( $style, 'auto' ); ?>> <span><strong>Automatic</strong> &mdash; the popup shows itself to first-time visitors, no button needed</span></label>
			<label class="wppn-radio"><input type="radio" name="prompt_style" value="button" <?php checked( $style, 'button' ); ?>> <span><strong>Button</strong> &mdash; only shows when a visitor clicks the <code>[wppn_subscribe_button]</code> shortcode</span></label>
			<label class="wppn-radio"><input type="radio" name="prompt_style" value="bell" <?php checked( $style, 'bell' ); ?>> <span><strong>Floating bell</strong> &mdash; a small bell sits in the corner of every page; clicking it opens the popup</span></label>
			<label class="wppn-radio"><input type="radio" name="prompt_style" value="both" <?php checked( $style, 'both' ); ?>> <span><strong>Automatic popup + Floating bell</strong> &mdash; the popup shows itself once, and the bell stays for anyone who missed it</span></label>
		</div>
	</div>
</section>

<!-- ============ 4. POPUP: DESIGN ============ -->
<section class="wppn-group" id="wppn-sec-design">
	<header class="wppn-group-head">
		<span class="dashicons dashicons-art" aria-hidden="true"></span>
		<div><h2>Subscription popup: Design</h2><p>Click any design to select and customize it, or press Preview to see how it looks on a desktop or a phone.</p></div>
	</header>

	<div class="wppn-designbar">
		<label class="wppn-inline">Accent colour
			<input type="color" id="wppn_popup_accent" name="popup_accent" value="<?php echo esc_attr( $accent ); ?>">
			<code id="wppn-accent-hex"><?php echo esc_html( $accent ); ?></code>
		</label>
		<div class="wppn-seg" role="group" aria-label="Preview size">
			<button type="button" class="is-on" data-pv-mode="desktop">Desktop</button>
			<button type="button" data-pv-mode="mobile">Mobile</button>
		</div>
	</div>

	<div class="wppn-preview-grid" id="wppn-preview-grid" style="--wppn-accent:<?php echo esc_attr( $accent ); ?>">
		<?php foreach ( $designs as $num => $info ) :
						$cp       = wppn_design_copy( $num );
			?>
			<label class="wppn-dcard<?php echo $design === $num ? ' is-selected' : ''; ?>">
				<input type="radio" name="popup_design" value="<?php echo (int) $num; ?>" <?php checked( $design, $num ); ?>>
				<span class="wppn-dstage<?php echo isset( $edge_designs[ $num ] ) ? ' wppn-dstage-' . esc_attr( $edge_designs[ $num ] ) : ''; ?>">
					<span class="wppn-pv wppn-design-<?php echo (int) $num; ?><?php echo esc_attr( $pv_classes ); ?>" style="<?php echo esc_attr( $pv_vars ); ?>">
						<span class="wppn-modal<?php echo ( $logo_url && 'hide' !== $logo_mode ) ? '' : ' wppn-no-logo'; ?>"<?php echo $logo_url ? '' : ' data-nologo="1"'; ?> aria-hidden="true">
							<?php if ( $logo_url && 'hide' !== $logo_mode ) : ?><img class="wppn-modal-logo" src="<?php echo esc_url( $logo_url ); ?>" alt=""><?php endif; ?>
							<span class="wppn-modal-text">
								<span class="wppn-modal-title" style="display:block"><?php echo esc_html( $cp['t'] ); ?></span>
								<?php if ( '' !== $cp['b'] ) : ?><span class="wppn-modal-body" style="display:block"><?php echo esc_html( $cp['b'] ); ?></span><?php endif; ?>
							</span>
							<span class="wppn-modal-actions">
								<button type="button" class="wppn-modal-later" tabindex="-1"><?php echo esc_html( $cp['l'] ); ?></button>
								<button type="button" class="wppn-modal-allow" tabindex="-1"><?php echo esc_html( $cp['a'] ); ?></button>
							</span>
							<?php if ( '' !== $trust_line ) : ?><span class="wppn-modal-trust"><?php echo esc_html( $trust_line ); ?></span><?php endif; ?>
						</span>
					</span>
				</span>
				<span class="wppn-dname">
					<?php echo (int) $num; ?>. <?php echo esc_html( $info[0] ); ?>
					
				</span>
				<span class="wppn-dnote"><?php echo esc_html( $info[1] ); ?></span>
				<span class="wppn-dtools">
				<button type="button" class="button wppn-pv-open" data-design="<?php echo (int) $num; ?>" data-name="<?php echo esc_attr( $num . '. ' . $info[0] ); ?>"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17a5 5 0 1 1 0-10 5 5 0 0 1 0 10zm0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/></svg><span class="wppn-pv-open-txt">Preview</span></button>
					<a class="button wppn-dsite" href="<?php echo esc_url( add_query_arg( 'wppn_design', (int) $num, home_url( '/' ) ) ); ?>" target="_blank" rel="noopener" title="View on my site" aria-label="View design <?php echo (int) $num; ?> on my site (opens a new tab)"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false"><path fill="currentColor" d="M14 3h7v7h-2V6.4l-8.3 8.3-1.4-1.4L17.6 5H14V3zM5 5h6v2H5v12h12v-6h2v8H3V5h2z"/></svg></a>
				</span>
			</label>
		<?php endforeach; ?>
	</div>

	<div class="wppn-pvm" id="wppn-pvm" hidden role="dialog" aria-modal="true" aria-labelledby="wppn-pvm-title">
		<div class="wppn-pvm-box">
			<div class="wppn-pvm-head">
				<strong id="wppn-pvm-title">Preview</strong>
				<div class="wppn-seg" role="group" aria-label="Preview device">
					<button type="button" class="is-on" data-pvm-mode="desktop">Desktop</button>
					<button type="button" data-pvm-mode="mobile">Mobile</button>
				</div>
				<div style="display:flex;gap:8px;align-items:center;">
					<button type="button" class="button wppn-pvm-close">Close</button>
				</div>
			</div>
			<div class="wppn-pvm-stage" id="wppn-pvm-stage"></div>
			<p class="description wppn-pvm-note">This is a preview of the design and your current text, logo and colours. The real popup appears over your own page.</p>
		</div>
	</div>
</section>

<!-- ============ 4b. POPUP: CUSTOMIZE ============ -->
<section class="wppn-group" id="wppn-sec-custom">
	<header class="wppn-group-head">
		<span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span>
		<div><h2>Subscription popup: Customize</h2><p>Logo choice, colours and sizes. The design previews above update as you change them.</p></div>
	</header>

	<div class="wppn-row">
		<div class="wppn-label"><label>Logo in the popup</label></div>
		<div class="wppn-field">
			<label class="wppn-radio"><input type="radio" name="logo_mode" value="show" <?php checked( $logo_mode, 'show' ); ?>> <span><strong>Show logo</strong> (default)</span></label>
			<label class="wppn-radio"><input type="radio" name="logo_mode" value="transparent" <?php checked( $logo_mode, 'transparent' ); ?>> <span><strong>Transparent logo</strong> &ndash; no tile, frame or shadow behind it. Best with a PNG that has a transparent background.</span></label>
			<label class="wppn-radio"><input type="radio" name="logo_mode" value="hide" <?php checked( $logo_mode, 'hide' ); ?>> <span><strong>No logo</strong> &ndash; hide the logo in every design. Designs 11, 12 and 14 keep their bell icon.</span></label>
		</div>
	</div>

	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_style_custom">Use my own colours and sizes</label></div>
		<div class="wppn-field">
			<label class="wppn-check"><input type="checkbox" id="wppn_style_custom" name="style_custom" value="1" <?php checked( $cu_on ); ?>> <span>Turn on the options below. When off, each design keeps its own look.</span></label>
		</div>
	</div>

	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_box_bg">Popup box</label></div>
		<div class="wppn-field wppn-inline">
			<label>Box colour <input type="color" id="wppn_box_bg" name="box_bg" data-cu="bg" value="<?php echo esc_attr( $cu_val( 'wppn_box_bg', '#ffffff' ) ); ?>"></label>
			<label>Heading colour <input type="color" name="title_color" data-cu="title" value="<?php echo esc_attr( $cu_val( 'wppn_title_color', '#111827' ) ); ?>"></label>
			<label>Description colour <input type="color" name="body_color" data-cu="body" value="<?php echo esc_attr( $cu_val( 'wppn_body_color', '#4b5563' ) ); ?>"></label>
		</div>
	</div>

	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_title_size">Text sizes</label></div>
		<div class="wppn-field wppn-inline">
			<label>Heading <input type="number" id="wppn_title_size" name="title_size" data-cu="tsize" class="wppn-input" style="width:80px" min="12" max="40" value="<?php echo (int) $cu_val( 'wppn_title_size', 18 ); ?>"> px</label>
			<label>Description <input type="number" name="body_size" data-cu="bsize" class="wppn-input" style="width:80px" min="10" max="28" value="<?php echo (int) $cu_val( 'wppn_body_size', 14 ); ?>"> px</label>
		</div>
	</div>

	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_pbell_color">Bell icon in the popup</label></div>
		<div class="wppn-field wppn-inline">
			<label>Icon colour <input type="color" id="wppn_pbell_color" name="pbell_color" data-cu="bell" value="<?php echo esc_attr( $cu_val( 'wppn_pbell_color', '#ffffff' ) ); ?>"></label>
			<label>Circle colour <input type="color" name="pbell_bg" data-cu="bellbg" value="<?php echo esc_attr( $cu_val( 'wppn_pbell_bg', $accent ) ); ?>"></label>
			<label>Size <input type="number" name="pbell_size" data-cu="bellsize" class="wppn-input" style="width:80px" min="16" max="96" value="<?php echo (int) $cu_val( 'wppn_pbell_size', 56 ); ?>"> px</label>
		</div>
		<p class="description">Shown in designs 11, 12, 14, 15, 16, 17 and 20, and in place of the logo when there is none.</p>
	</div>

	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_float_bg">Floating bell button</label></div>
		<div class="wppn-field wppn-inline">
			<label>Button colour <input type="color" id="wppn_float_bg" name="float_bg" value="<?php echo esc_attr( $cu_val( 'wppn_float_bg', $accent ) ); ?>"></label>
			<label>Bell icon colour <input type="color" name="float_icon" value="<?php echo esc_attr( $cu_val( 'wppn_float_icon', '#ffffff' ) ); ?>"></label>
		</div>
		<p class="description">The bell button that sits on your pages. Its size is set under Position &amp; size.</p>
	</div>
</section>

<!-- ============ 5. POPUP: POSITION & SIZE ============ -->
<section class="wppn-group" id="wppn-sec-position">
	<header class="wppn-group-head">
		<span class="dashicons dashicons-move" aria-hidden="true"></span>
		<div><h2>Subscription popup: Position &amp; size</h2><p>Where the popup and the bell sit, and how big they are, in pixels.</p></div>
	</header>

	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_popup_position">Popup position</label></div>
		<div class="wppn-field">
			<select id="wppn_popup_position" name="popup_position" class="wppn-input wppn-input-lg">
				<option value="center" <?php selected( get_option( 'wppn_popup_position', 'center' ), 'center' ); ?>>Center (default)</option>
				<?php foreach ( $positions as $val => $label ) : ?>
					<option value="<?php echo esc_attr( $val ); ?>" <?php selected( get_option( 'wppn_popup_position', 'center' ), $val ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description">Center keeps each design's own place (the bar designs stay at the top or bottom). Pick a corner or side and any design moves there. The bar designs (2, 10) only use the top or bottom part of your choice.</p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label">Box size and spacing</div>
		<div class="wppn-field">
			<div class="wppn-sizegrid">
				<label>Width, desktop and tablet <span class="wppn-sg-in"><input type="number" id="wppn_box_w" name="box_w" class="wppn-input wppn-num" min="200" max="1400" step="1" placeholder="Auto" value="<?php echo esc_attr( get_option( 'wppn_box_w', '' ) ); ?>"> px</span></label>
				<label>Width, phones <span class="wppn-sg-in"><input type="number" id="wppn_box_wm" name="box_wm" class="wppn-input wppn-num" min="220" max="600" step="1" placeholder="Auto" value="<?php echo esc_attr( get_option( 'wppn_box_wm', '' ) ); ?>"> px</span></label>
				<label>Minimum height <span class="wppn-sg-in"><input type="number" id="wppn_box_minh" name="box_minh" class="wppn-input wppn-num" min="1" max="900" step="1" placeholder="Auto" value="<?php echo esc_attr( get_option( 'wppn_box_minh', '' ) ); ?>"> px</span></label>
				<label>Inner spacing <span class="wppn-sg-in"><input type="number" id="wppn_box_pad" name="box_pad" class="wppn-input wppn-num" min="0" max="80" step="1" placeholder="Auto" value="<?php echo esc_attr( get_option( 'wppn_box_pad', '' ) ); ?>"> px</span></label>
				<label>Corner roundness <span class="wppn-sg-in"><input type="number" id="wppn_box_radius" name="box_radius" class="wppn-input wppn-num" min="0" max="60" step="1" placeholder="Auto" value="<?php echo esc_attr( get_option( 'wppn_box_radius', '' ) ); ?>"> px</span></label>
				<label>Button height <span class="wppn-sg-in"><input type="number" id="wppn_box_btn_h" name="box_btn_h" class="wppn-input wppn-num" min="24" max="80" step="1" placeholder="Auto" value="<?php echo esc_attr( get_option( 'wppn_box_btn_h', '' ) ); ?>"> px</span></label>
				<label>Button text size <span class="wppn-sg-in"><input type="number" id="wppn_box_btn_fs" name="box_btn_fs" class="wppn-input wppn-num" min="10" max="28" step="1" placeholder="Auto" value="<?php echo esc_attr( get_option( 'wppn_box_btn_fs', '' ) ); ?>"> px</span></label>
				<label>Logo / icon size <span class="wppn-sg-in"><input type="number" id="wppn_box_icon" name="box_icon" class="wppn-input wppn-num" min="16" max="160" step="1" placeholder="Auto" value="<?php echo esc_attr( get_option( 'wppn_box_icon', '' ) ); ?>"> px</span></label>
				<label>Distance from screen edge <span class="wppn-sg-in"><input type="number" id="wppn_box_edge" name="box_edge" class="wppn-input wppn-num" min="0" max="80" step="1" placeholder="Auto" value="<?php echo esc_attr( get_option( 'wppn_box_edge', '' ) ); ?>"> px</span></label>
			</div>
			<p class="description wppn-block">Leave a box empty to keep the design's own size. These apply to every design: the box always shrinks to fit a small screen, and the Full-screen welcome stays full screen on phones. Title and text sizes are under Customize. <button type="button" class="button-link wppn-reset-sizes">Clear all sizes</button></p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_bell_position">Bell position</label></div>
		<div class="wppn-field">
			<div class="wppn-inline">
				<select id="wppn_bell_position" name="bell_position" class="wppn-input">
					<?php foreach ( $positions as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>" <?php selected( get_option( 'wppn_bell_position', 'bottom-right' ), $val ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="number" id="wppn_bell_size" name="bell_size" class="wppn-input wppn-num" min="24" max="128" step="1" value="<?php echo (int) $bell_px; ?>" data-default="52" data-px-out="wppn-bell-px" aria-label="Bell size in pixels">
				<span class="wppn-unit">px</span>
				<span class="wppn-default-chip">Default: 52 px</span>
				<button type="button" class="button-link wppn-reset" data-reset="wppn_bell_size">Use default</button>
				<span class="wppn-bellpv" aria-hidden="true"><i id="wppn-bell-dot" style="width:<?php echo (int) $bell_px; ?>px;height:<?php echo (int) $bell_px; ?>px;background:<?php echo esc_attr( $accent ); ?>"><span class="dashicons dashicons-bell" style="font-size:<?php echo (int) round( $bell_px * 0.5 ); ?>px;width:auto;height:auto"></span></i></span>
				<output id="wppn-bell-px" class="wppn-px"><?php echo (int) $bell_px; ?> px bell</output>
			</div>
			<p class="description">Only used by the "Floating bell" styles. Type any size from 24 to 128 pixels; the circle shows the real size.</p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_script_location">Popup Banner Load Location</label></div>
		<div class="wppn-field">
			<select id="wppn_script_location" name="script_location" class="wppn-input wppn-input-lg">
				<option value="footer" <?php selected( get_option( 'wppn_script_location', 'footer' ), 'footer' ); ?>>Footer (recommended, faster)</option>
				<option value="header" <?php selected( get_option( 'wppn_script_location', 'footer' ), 'header' ); ?>>Header</option>
			</select>
		</div>
	</div>
</section>

<!-- ============ 6. POPUP: TIMING ============ -->
<section class="wppn-group" id="wppn-sec-timing">
	<header class="wppn-group-head">
		<span class="dashicons dashicons-clock" aria-hidden="true"></span>
		<div><h2>Subscription popup: Timing</h2><p>When the popup shows, and whether to ask again after someone says "Later".</p></div>
	</header>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_auto_popup_delay">Show after</label></div>
		<div class="wppn-field wppn-inline">
			<label><input type="number" id="wppn_auto_popup_delay" name="auto_popup_delay" class="wppn-input wppn-narrow" min="0" max="120" value="<?php echo esc_attr( get_option( 'wppn_auto_popup_delay', '5' ) ); ?>"> seconds</label>
			<label>and at least <input type="number" id="wppn_show_after_pageviews" name="show_after_pageviews" class="wppn-input wppn-narrow" min="1" max="50" value="<?php echo esc_attr( get_option( 'wppn_show_after_pageviews', 1 ) ); ?>"> page view(s)</label>
			<p class="description wppn-block">The visitor must have waited this long and opened this many pages (counted across visits). Default: 5 seconds, 1 page.</p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_trigger_mode">Show the popup</label></div>
		<div class="wppn-field wppn-inline">
			<select id="wppn_trigger_mode" name="trigger_mode" class="wppn-input">
				<option value="delay" <?php selected( get_option( 'wppn_trigger_mode', 'delay' ), 'delay' ); ?>>After the delay above</option>
				<option value="scroll" <?php selected( get_option( 'wppn_trigger_mode', 'delay' ), 'scroll' ); ?>>After the visitor scrolls</option>
				<option value="exit" <?php selected( get_option( 'wppn_trigger_mode', 'delay' ), 'exit' ); ?>>When the visitor is about to leave (exit intent)</option>
			</select>
			<label>Scroll depth <input type="number" name="trigger_scroll" class="wppn-input wppn-narrow" min="10" max="90" value="<?php echo esc_attr( get_option( 'wppn_trigger_scroll', 50 ) ); ?>"> %</label>
			<p class="description wppn-block">Scroll uses the depth on the right. Exit intent works with a mouse on desktop; phones and tablets use the delay instead. Page-view requirements above still apply.</p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_show_again_days">Show again after "Later"</label></div>
		<div class="wppn-field">
			<label><input type="number" id="wppn_show_again_days" name="show_again_days" class="wppn-input wppn-narrow" min="0" max="365" value="<?php echo esc_attr( get_option( 'wppn_show_again_days', 0 ) ); ?>"> days</label>
			<p class="description">Ask once more after this many days. 0 = never, unless the quick re-ask below is on.</p>
			<label class="wppn-check wppn-mt"><input type="checkbox" id="wppn_reprompt_enabled" name="reprompt_enabled" value="1" <?php checked( get_option( 'wppn_reprompt_enabled', '0' ), '1' ); ?>> Quick re-ask: show the popup again after a short delay</label>
			<div class="wppn-inline">
				<label>Wait <input type="number" name="reprompt_delay_seconds" class="wppn-input wppn-narrow" min="5" max="86400" value="<?php echo esc_attr( get_option( 'wppn_reprompt_delay_seconds', '60' ) ); ?>"> seconds</label>
				<label>Ask at most <input type="number" name="reprompt_max" class="wppn-input wppn-narrow" min="0" max="50" value="<?php echo esc_attr( get_option( 'wppn_reprompt_max', '10' ) ); ?>"> more times</label>
			</div>
			<p class="description">Never applies to people who blocked notifications in their browser; that is always respected.</p>
		</div>
	</div>
</section>

<!-- ============ 7. POPUP: TEXT ============ -->
<section class="wppn-group" id="wppn-sec-text">
	<header class="wppn-group-head">
		<span class="dashicons dashicons-editor-textcolor" aria-hidden="true"></span>
		<div><h2>Subscription popup: Text &amp; messages</h2><p>The words on the popup, the thank-you card, and the status messages.</p></div>
	</header>
<?php
$copy_names  = array();
foreach ( $designs as $cn_num => $cn_info ) {
	$copy_names[ $cn_num ] = $cn_num . '. ' . $cn_info[0];
}
$copy_defs   = array();
$copy_saved  = array();
$saved_store = get_option( 'wppn_design_copy', array() );
foreach ( $designs as $cn_num => $cn_info ) {
	$copy_defs[ $cn_num ] = wppn_design_default_copy( $cn_num );
	if ( is_array( $saved_store ) && isset( $saved_store[ $cn_num ] ) ) {
		$copy_saved[ $cn_num ] = wppn_design_copy( $cn_num );
	}
}
?>
	<script type="application/json" id="wppn-copy-data"><?php echo wp_json_encode( array( 'current' => (int) $design, 'names' => $copy_names, 'defaults' => $copy_defs, 'saved' => $copy_saved ) ); ?></script>
	<input type="hidden" name="design_copy" id="wppn_design_copy" value="">
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_modal_title">Popup Banner Message</label></div>
		<div class="wppn-field">
			<input type="text" id="wppn_modal_title" name="modal_title" class="wppn-input wppn-input-lg" value="<?php echo esc_attr( $modal_title ); ?>" aria-label="Popup title">
			<textarea id="wppn_modal_body" name="modal_body" class="wppn-input wppn-input-lg wppn-mt" rows="2" aria-label="Popup description"><?php echo esc_textarea( $modal_body ); ?></textarea>
			<p class="description">These words belong to <strong id="wppn-copy-for"><?php echo esc_html( $design . '. ' . $designs[ $design ][0] ); ?></strong>. Every design keeps its own words, so choosing another design shows that design's words. <button type="button" class="button-link wppn-reset-copy">Use this design's default words</button></p>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label">Buttons</div>
		<div class="wppn-field wppn-inline">
			<label>Accept <input type="text" id="wppn_modal_allow_label" name="modal_allow_label" class="wppn-input" value="<?php echo esc_attr( $allow_label ); ?>"></label>
			<label>Decline <input type="text" id="wppn_modal_later_label" name="modal_later_label" class="wppn-input" value="<?php echo esc_attr( $later_label ); ?>"></label>
		</div>
	</div>
	<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_trust_line">Trust line</label></div>
		<div class="wppn-field">
			<input type="text" id="wppn_trust_line" name="trust_line" class="wppn-input wppn-input-lg" maxlength="90" placeholder="No spam. Unsubscribe any time." value="<?php echo esc_attr( get_option( 'wppn_trust_line', '' ) ); ?>">
			<p class="description">Optional small line under the buttons. Leave empty to hide it. Hidden automatically in the slim bar, browser-style and pill designs.</p>
		</div>
	</div>
												<div class="wppn-row">
		<div class="wppn-label"><label for="wppn_decline_url">Decline button link</label></div>
		<div class="wppn-field">
			<input type="text" id="wppn_decline_url" name="decline_url" class="wppn-input wppn-input-lg" placeholder="https://example.com/offers/ or /offers/" value="<?php echo esc_attr( get_option( 'wppn_decline_url', '' ) ); ?>">
			<label class="wppn-check wppn-mt"><input type="checkbox" name="decline_newtab" value="1" <?php checked( get_option( 'wppn_decline_newtab', '0' ), '1' ); ?>> Open the link in a new tab</label>
			<p class="description">Optional. When a visitor clicks the Decline button, they are taken to this page (for example an offers page or a blog post). Leave empty to simply close the popup. Clicking outside the popup still just closes it.</p>
		</div>
	</div>

	<details class="wppn-details">
		<summary>Thank-you card &amp; status messages</summary>
		<div class="wppn-row">
			<div class="wppn-label"><label for="wppn_thankyou_enabled">Show thank-you card</label></div>
			<div class="wppn-field"><label class="wppn-check"><input type="checkbox" id="wppn_thankyou_enabled" name="thankyou_enabled" value="1" <?php checked( get_option( 'wppn_thankyou_enabled', '1' ), '1' ); ?>> Enabled (shown once, right after a visitor clicks Allow)</label></div>
		</div>
		<div class="wppn-row">
			<div class="wppn-label"><label for="wppn_thankyou_title">Thank-you headline</label></div>
			<div class="wppn-field"><input type="text" id="wppn_thankyou_title" name="thankyou_title" class="wppn-input wppn-input-lg" value="<?php echo esc_attr( get_option( 'wppn_thankyou_title', "You're subscribed!" ) ); ?>"></div>
		</div>
		<div class="wppn-row">
			<div class="wppn-label"><label for="wppn_thankyou_body">Thank-you message</label></div>
			<div class="wppn-field"><textarea id="wppn_thankyou_body" name="thankyou_body" class="wppn-input wppn-input-lg" rows="2"><?php echo esc_textarea( get_option( 'wppn_thankyou_body', "Thanks for subscribing — we'll let you know when there's something new." ) ); ?></textarea></div>
		</div>
		<div class="wppn-row">
			<div class="wppn-label"><label for="wppn_connecting_message">While connecting</label></div>
			<div class="wppn-field">
				<input type="text" id="wppn_connecting_message" name="connecting_message" class="wppn-input wppn-input-lg" value="<?php echo esc_attr( get_option( 'wppn_connecting_message', 'Turning on notifications…' ) ); ?>">
				<p class="description">Brief message shown the moment a visitor clicks Allow, while the subscription is being set up.</p>
			</div>
		</div>
		<div class="wppn-row">
			<div class="wppn-label"><label for="wppn_permission_denied_message">If permission wasn't granted</label></div>
			<div class="wppn-field">
				<textarea id="wppn_permission_denied_message" name="permission_denied_message" class="wppn-input wppn-input-lg" rows="3"><?php echo esc_textarea( get_option( 'wppn_permission_denied_message', 'Notifications weren’t enabled. If your browser didn’t show a permission prompt, private/incognito browsing may be blocking it — try a regular window, or check your browser’s site settings.' ) ); ?></textarea>
				<p class="description">Shown when the browser doesn't end up granting permission, including the common case where an Incognito/private window silently blocks the prompt.</p>
			</div>
		</div>
		<div class="wppn-row">
			<div class="wppn-label"><label for="wppn_subscribe_error_message">On an unexpected error</label></div>
			<div class="wppn-field"><input type="text" id="wppn_subscribe_error_message" name="subscribe_error_message" class="wppn-input wppn-input-lg" value="<?php echo esc_attr( get_option( 'wppn_subscribe_error_message', 'Something went wrong turning on notifications. Please try again in a moment.' ) ); ?>"></div>
		</div>
	</details>
</section>

<p class="wppn-actions"><button type="submit" class="button button-primary wppn-btn-primary">Save Settings</button></p>
</form>
<?php include WPPN_PLUGIN_DIR . 'includes/admin-views/premium-card.php'; ?>
