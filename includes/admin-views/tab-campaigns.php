<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var WPPN_Admin_Page $this */
global $wpdb;

$per_page = WPPN_Admin_Page::PER_PAGE;
$paged    = $this->paged_for( 'campaigns' );
$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wppn_sends" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$pages    = max( 1, (int) ceil( $total / $per_page ) );
$paged    = min( $paged, $pages );
$rows     = $wpdb->get_results( $wpdb->prepare(
	"SELECT * FROM {$wpdb->prefix}wppn_sends ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$per_page,
	( $paged - 1 ) * $per_page
) );

$has_queued    = $rows && wp_list_filter( $rows, array( 'status' => 'queued' ) );
?>

<div class="wppn-head">
	<h2 class="wppn-h2 wppn-flush">Campaigns</h2>
	<a class="button button-primary wppn-btn-primary" href="<?php echo esc_url( $this->tab_url( 'notification' ) ); ?>">Add Campaign</a>
</div>

<?php
$wppn_problem = get_option( 'wppn_last_send_problem', array() );
if ( is_array( $wppn_problem ) && ! empty( $wppn_problem['time'] ) ) :
	$wppn_status = (int) ( $wppn_problem['status'] ?? 0 );
	if ( in_array( $wppn_status, array( 401, 403 ), true ) ) {
		$wppn_hint = 'The push service refused the key. This usually means the subscriber signed up under different push keys (for example after reinstalling the plugin). Ask them to subscribe again, or use Delete ALL subscribers on the Subscribers tab and subscribe again.';
	} elseif ( 0 === $wppn_status ) {
		$wppn_hint = 'Your server could not reach the push service. Check that your host allows outgoing HTTPS requests, then see the Compatibility tab.';
	} elseif ( 413 === $wppn_status || 400 === $wppn_status ) {
		$wppn_hint = 'The push service rejected the message. Try a shorter title and message.';
	} else {
		$wppn_hint = 'Open the Compatibility tab and check each line.';
	}
	?>
	<div class="wppn-alert wppn-alert-amber" style="margin-bottom:16px">
		<strong>The last send had a problem.</strong>
		<?php echo esc_html( sprintf( 'Push service %1$s answered with code %2$d %3$s.', $wppn_problem['host'] ?: 'unknown', $wppn_status, $wppn_problem['error'] ? '(' . $wppn_problem['error'] . ')' : '' ) ); ?>
		<?php echo esc_html( $wppn_hint ); ?>
	</div>
<?php endif; ?>

<?php if ( ! $rows ) : ?>
	<div class="wppn-empty">
		<span class="dashicons dashicons-megaphone"></span>
		<p>No campaigns yet. Send your first notification from the Notification tab.</p>
	</div>
<?php else : ?>
	<?php $this->form_open( 'wppn_bulk_delete_campaigns', 'wppn_bulk_delete_campaigns', 'id="wppn-bulk-form" data-confirm="Delete the selected campaigns? Any that are still sending will stop."' ); ?>
	<div class="wppn-tablewrap">
		<table class="wppn-table">
			<thead>
				<tr>
					<th class="wppn-col-check"><input type="checkbox" id="wppn-check-all" aria-label="Select all campaigns"></th>
					<th>Title</th>
					<th>Message</th>
					<th>Sent</th>
					<th>Status</th>
					<th>Clicks</th>
					<th class="wppn-col-actions">Actions</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) :
					$done   = 'complete' === $row->status;
					$failed = (int) $row->failed_count + (int) $row->expired_count;
					$delete = wp_nonce_url( admin_url( 'admin-post.php?action=wppn_delete_campaign&id=' . (int) $row->id . '&paged=' . $paged ), 'wppn_delete_campaign_' . (int) $row->id );
					$reuse  = $this->tab_url( 'notification', array( 'reuse' => (int) $row->id ) );
					?>
					<tr>
						<td class="wppn-col-check"><input type="checkbox" name="campaign_ids[]" value="<?php echo (int) $row->id; ?>" aria-label="Select campaign <?php echo esc_attr( $row->title ); ?>"></td>
						<td class="wppn-cell-title">
							<?php echo esc_html( $row->title ); ?>
						</td>
						<td class="wppn-cell-msg" title="<?php echo esc_attr( $row->body ); ?>"><?php echo esc_html( wp_trim_words( $row->body, 12 ) ); ?></td>
						<td class="wppn-nowrap"><?php echo esc_html( $row->created_at ); ?></td>
						<td>
							<span class="wppn-status <?php echo $done ? 'is-done' : 'is-sending'; ?>"><?php echo $done ? 'Done' : 'Sending&hellip;'; ?></span>
							<div class="wppn-sub">
								Delivered <?php echo esc_html( number_format_i18n( $row->sent_count ) ); ?>
								<?php if ( $failed ) : ?>
									&middot; Failed <?php echo esc_html( number_format_i18n( $failed ) ); ?>
									<?php if ( $row->expired_count ) : ?>
										(<?php echo esc_html( number_format_i18n( $row->expired_count ) ); ?> expired, auto-removed)
									<?php endif; ?>
								<?php endif; ?>
							</div>
						</td>
						<td>
							<?php echo esc_html( number_format_i18n( $row->clicks ) ); ?>
							<?php if ( $row->sent_count > 0 ) : ?>
								<div class="wppn-sub"><?php echo esc_html( number_format_i18n( ( $row->clicks / $row->sent_count ) * 100, 1 ) ); ?>%</div>
							<?php endif; ?>
						</td>
						<td class="wppn-col-actions wppn-nowrap">
							<a class="button wppn-btn-outline" href="<?php echo esc_url( $delete ); ?>" data-confirm="Delete this campaign? If it is still sending, it will stop.">Delete</a>
							<a class="button wppn-btn-outline" href="<?php echo esc_url( $reuse ); ?>">Reuse</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<div class="wppn-tablefoot">
		<button type="submit" class="button wppn-btn-outline wppn-btn-danger" id="wppn-bulk-delete" disabled>Delete selected</button>
		<?php $this->pagination( $total, $paged, $pages, 'campaigns' ); ?>
	</div>
	</form>
	<?php if ( $has_queued ) : ?>
		<p class="description">Sends in progress finish automatically in the background &mdash; refresh this page to see updated counts.</p>
	<?php endif; ?>
<?php endif; ?>
