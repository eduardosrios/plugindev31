<?php
/**
 * Authorized delivery queue settings and exact record management.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Actual current owner-only records/settings plus finite root transport destinations.
 *
 * @since 0.1.0
 * @var array $pcov_delivery_view
 */
$pcov_view      = isset( $pcov_delivery_view ) && is_array( $pcov_delivery_view ) ? $pcov_delivery_view : array();
$pcov_records   = $pcov_view['records'] ?? array(
	'items'    => array(),
	'total'    => 0,
	'page'     => 1,
	'per_page' => 20,
);
$pcov_settings  = $pcov_view['settings'] ?? array(
	'revision' => 0,
	'enabled'  => false,
);
$pcov_query     = $pcov_view['query'] ?? array(
	'state'     => '',
	'recipient' => '',
);
$pcov_connected = ! empty( $pcov_view['nonce'] ) && ! empty( $pcov_view['list_endpoint'] ) && ! empty( $pcov_view['settings_endpoint'] ) && ! empty( $pcov_view['ticket_endpoint'] ) && ! empty( $pcov_view['action_endpoint'] );
?>
<section class="pcov-delivery" data-pcov-delivery data-nonce="<?php echo esc_attr( $pcov_view['nonce'] ?? '' ); ?>" data-list-endpoint="<?php echo esc_url( $pcov_view['list_endpoint'] ?? '' ); ?>" data-settings-endpoint="<?php echo esc_url( $pcov_view['settings_endpoint'] ?? '' ); ?>" data-ticket-endpoint="<?php echo esc_url( $pcov_view['ticket_endpoint'] ?? '' ); ?>" data-action-endpoint="<?php echo esc_url( $pcov_view['action_endpoint'] ?? '' ); ?>" data-total="<?php echo esc_attr( (string) $pcov_records['total'] ); ?>" data-page="<?php echo esc_attr( (string) $pcov_records['page'] ); ?>" data-per-page="<?php echo esc_attr( (string) $pcov_records['per_page'] ); ?>" aria-label="<?php esc_attr_e( 'Email delivery', 'portalcove' ); ?>">
<h2><?php esc_html_e( 'Delivery queue', 'portalcove' ); ?></h2>
<p><?php esc_html_e( 'Queued delivery is optional and starts off. Known failures may retry after 2, 10 and 30 minutes, with at most four total attempts. Scheduled processing depends on site activity and the configured scheduler.', 'portalcove' ); ?></p>
<p><?php esc_html_e( 'Accepted means the mail transport accepted the notice. It does not confirm inbox delivery. Uncertain or abandoned sending attempts require review and never retry automatically.', 'portalcove' ); ?></p>
<?php
if ( ! $pcov_connected ) :
	?>
	<p><?php esc_html_e( 'Delivery controls are unavailable until the protected delivery connection is ready.', 'portalcove' ); ?></p><?php endif; ?>
<noscript><p><?php esc_html_e( 'Enable JavaScript to save queue settings and manage delivery records.', 'portalcove' ); ?></p></noscript>
<form data-pcov-delivery-settings method="post" data-revision="<?php echo esc_attr( (string) $pcov_settings['revision'] ); ?>">
<fieldset <?php disabled( ! $pcov_connected ); ?>><legend><?php esc_html_e( 'Queue settings', 'portalcove' ); ?></legend>
<p><label><input type="checkbox" name="queue_enabled" <?php checked( $pcov_settings['enabled'] ); ?>><?php esc_html_e( 'Use queued delivery for new notices', 'portalcove' ); ?></label></p>
<p><?php esc_html_e( 'When off, new notices send immediately. Existing queued notices wait until queued delivery is enabled or you cancel them. Terminal accepted, failed and cancelled records are removed in bounded batches after 30 days; uncertain and in-progress records are retained for review.', 'portalcove' ); ?></p>
<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save queue settings', 'portalcove' ); ?></button></p>
</fieldset></form>
<h3><?php esc_html_e( 'Delivery history', 'portalcove' ); ?></h3>
<form data-pcov-delivery-search method="get"><fieldset <?php disabled( ! $pcov_connected ); ?>><legend><?php esc_html_e( 'Find notices', 'portalcove' ); ?></legend>
<label><?php esc_html_e( 'Recipient', 'portalcove' ); ?><input type="search" name="recipient" maxlength="200" value="<?php echo esc_attr( $pcov_query['recipient'] ); ?>"></label>
<label><?php esc_html_e( 'Status', 'portalcove' ); ?><select name="state"><option value=""><?php esc_html_e( 'All statuses', 'portalcove' ); ?></option>
<?php
foreach ( Pcov_Queue::pcov_states() as $pcov_state => $pcov_label ) :
	?>
	<option value="<?php echo esc_attr( $pcov_state ); ?>" <?php selected( $pcov_query['state'], $pcov_state ); ?>><?php echo esc_html( $pcov_label ); ?></option><?php endforeach; ?>
</select></label><button type="submit" class="button"><?php esc_html_e( 'Search', 'portalcove' ); ?></button></fieldset></form>
<p data-pcov-delivery-summary><?php /* translators: %d: Exact number of currently matching delivery records. */ echo esc_html( sprintf( __( '%d matching delivery records', 'portalcove' ), $pcov_records['total'] ) ); ?></p>
<div class="pcov-delivery-table"><table class="widefat striped"><caption class="screen-reader-text"><?php esc_html_e( 'Authorized delivery records and available actions', 'portalcove' ); ?></caption><thead><tr><th scope="col"><?php esc_html_e( 'Select', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Notice', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Recipients', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Recorded attempts', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Next attempt (UTC)', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Actions', 'portalcove' ); ?></th></tr></thead>
<tbody data-pcov-delivery-rows>
<?php foreach ( $pcov_records['items'] as $pcov_item ) : ?>
<tr data-delivery-id="<?php echo esc_attr( (string) $pcov_item['id'] ); ?>" data-revision="<?php echo esc_attr( (string) $pcov_item['revision'] ); ?>">
<td>
	<?php
	if ( $pcov_item['can_delete'] && $pcov_connected ) :
		?>
	<label><input type="checkbox" name="delivery_selection" value="<?php echo esc_attr( (string) $pcov_item['id'] ); ?>"><span class="screen-reader-text"><?php /* translators: %d: Exact delivery record number. */ echo esc_html( sprintf( __( 'Select delivery %d', 'portalcove' ), $pcov_item['id'] ) ); ?></span></label><?php endif; ?></td>
<th scope="row"><?php echo esc_html( (string) $pcov_item['id'] ); ?></th><td><?php echo esc_html( implode( ', ', $pcov_item['recipients'] ) ); ?></td><td><?php echo esc_html( Pcov_Queue::pcov_states()[ $pcov_item['state'] ] ); ?></td>
<td><details><summary><?php /* translators: %d: Number of actual recorded finished attempts, maximum four. */ echo esc_html( sprintf( __( '%d of 4', 'portalcove' ), $pcov_item['attempt_count'] ) ); ?></summary><ol>
	<?php
	foreach ( $pcov_item['attempts'] as $pcov_attempt ) :
		?>
		<li><time><?php echo esc_html( $pcov_attempt['finished_at'] ); ?></time> — <?php echo esc_html( $pcov_attempt['message'] ); ?></li><?php endforeach; ?>
</ol></details></td><td><?php echo esc_html( $pcov_item['next_attempt_at'] ?? '—' ); ?></td>
<td>
	<?php
	foreach ( array(
		'retry'  => __( 'Retry delivery', 'portalcove' ),
		'cancel' => __( 'Cancel notice', 'portalcove' ),
		'delete' => __( 'Delete record', 'portalcove' ),
	) as $pcov_action => $pcov_label ) :
		?>
							<?php
							if ( $pcov_item[ 'can_' . $pcov_action ] ) :
								?>
							<button type="button" class="button" data-pcov-delivery-action="<?php echo esc_attr( $pcov_action ); ?>" <?php disabled( ! $pcov_connected ); ?>><?php echo esc_html( $pcov_label ); ?></button><?php endif; ?><?php endforeach; ?></td>
</tr><?php endforeach; ?>
<?php
if ( array() === $pcov_records['items'] ) :
	?>
	<tr><td colspan="7"><?php esc_html_e( 'No matching delivery records.', 'portalcove' ); ?></td></tr><?php endif; ?>
</tbody></table></div>
<p><button type="button" class="button" data-pcov-delivery-clear <?php disabled( ! $pcov_connected ); ?>><?php esc_html_e( 'Clear selected records', 'portalcove' ); ?></button></p>
<nav aria-label="<?php esc_attr_e( 'Delivery history pages', 'portalcove' ); ?>"><button type="button" class="button" data-pcov-delivery-page="previous" <?php disabled( ! $pcov_connected || 1 >= $pcov_records['page'] ); ?>><?php esc_html_e( 'Previous', 'portalcove' ); ?></button><button type="button" class="button" data-pcov-delivery-page="next" <?php disabled( ! $pcov_connected || $pcov_records['page'] * $pcov_records['per_page'] >= $pcov_records['total'] ); ?>><?php esc_html_e( 'Next', 'portalcove' ); ?></button></nav>
<p role="status" aria-live="polite" tabindex="-1" data-pcov-delivery-status><?php echo esc_html( $pcov_view['feedback'] ?? '' ); ?></p>
</section>
