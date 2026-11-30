<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var WPPN_Admin_Page $this */
global $wpdb;

$per_page = WPPN_Admin_Page::PER_PAGE;
$paged    = $this->paged_for( 'subscribers' );
$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wppn_subscribers" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$pages    = max( 1, (int) ceil( $total / $per_page ) );
$paged    = min( $paged, $pages );
$rows     = $wpdb->get_results( $wpdb->prepare(
	"SELECT id, user_agent, country, created_at FROM {$wpdb->prefix}wppn_subscribers ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$per_page,
	( $paged - 1 ) * $per_page
) );
?>

<div class="wppn-head">
	<h2 class="wppn-h2 wppn-flush">Subscribers</h2>
</div>

<div class="wppn-tablewrap">
	<table class="wppn-table">
		<thead>
			<tr>
				<th>User Agent</th>
				<th>Os</th>
				<th>Device</th>
				<th>Country</th>
				<th>Subscribed at</th>
				<th>Status</th>
				<th class="wppn-col-actions">Actions</th>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="7" class="wppn-nodata">No data found</td></tr>
			<?php else : foreach ( $rows as $row ) :
				$ua     = WPPN_Admin_Page::parse_ua( $row->user_agent );
				$delete = wp_nonce_url( admin_url( 'admin-post.php?action=wppn_delete_subscriber&id=' . (int) $row->id . '&paged=' . $paged ), 'wppn_delete_subscriber_' . (int) $row->id );
				?>
				<tr>
					<td title="<?php echo esc_attr( $row->user_agent ); ?>"><?php echo esc_html( $ua['browser'] ); ?></td>
					<td><?php echo esc_html( $ua['os'] ); ?></td>
					<td><?php echo '' !== $ua['device'] ? esc_html( $ua['device'] ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td title="<?php echo esc_attr( $row->country ); ?>"><?php echo '' !== $row->country ? esc_html( WPPN_Countries::name( $row->country ) ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td class="wppn-nowrap"><?php echo esc_html( $row->created_at ); ?></td>
					<td><span class="wppn-status is-done">Active</span></td>
					<td class="wppn-col-actions">
						<a class="button wppn-btn-outline" href="<?php echo esc_url( $delete ); ?>" data-confirm="Delete this subscriber? They will stop receiving notifications.">Delete</a>
					</td>
				</tr>
			<?php endforeach; endif; ?>
		</tbody>
	</table>
	<?php $this->pagination( $total, $paged, $pages, 'subscribers' ); ?>
</div>

<div class="wppn-card" style="margin-top:20px">
	<h3>Clean-up</h3>
	<p class="description">Subscribers who unsubscribe or whose browser expires are removed automatically when a notification is sent.</p>
	<p>
		<a class="button wppn-btn-outline wppn-btn-danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wppn_cleanup_subscribers' ), 'wppn_cleanup_subscribers' ) ); ?>"
			data-confirm="This permanently deletes ALL subscribers on this site. This cannot be undone. Continue?">Delete ALL subscribers</a>
	</p>
</div>
