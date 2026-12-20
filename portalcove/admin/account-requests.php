<?php
/**
 * Authorized account-request review controls.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;}
/**
 * Renders actual scoped request rows under the existing admin frame.
 *
 * @since 0.1.0
 * @param array $view Authorized Page, state, current nonce and actual same-origin route URLs.
 * @return string Review controls only; root supplies the admin frame.
 */
function pcov_render_account_requests( array $view ): string {
	$page     = $view['page'];
	$instance = wp_unique_id( 'pcov-requests-' );
	ob_start(); ?>
<section class="pcov-admin pcov-account-requests" data-pcov-account-requests data-pcov-instance="<?php echo esc_attr( $instance ); ?>" data-pcov-list-url="<?php echo esc_url( $view['list_url'] ?? '' ); ?>" data-pcov-review-url="<?php echo esc_url( $view['review_url'] ?? '' ); ?>" data-pcov-nonce="<?php echo esc_attr( $view['nonce'] ?? '' ); ?>">
<h2><?php esc_html_e( 'Account requests', 'portalcove' ); ?></h2><p><?php esc_html_e( 'Review requests before creating accounts, or approve existing pending accounts. Email verification remains a separate requirement.', 'portalcove' ); ?></p>
<form data-pcov-request-filter><label for="<?php echo esc_attr( $instance . 'state' ); ?>"><?php esc_html_e( 'Status', 'portalcove' ); ?></label><select name="state" id="<?php echo esc_attr( $instance . 'state' ); ?>">
	<?php
	foreach ( array(
		'pending'   => __( 'Pending', 'portalcove' ),
		'approved'  => __( 'Approved', 'portalcove' ),
		'rejected'  => __( 'Denied', 'portalcove' ),
		'cancelled' => __( 'Cancelled', 'portalcove' ),
		'all'       => __( 'All statuses', 'portalcove' ),
	) as $state => $label ) {
		?>
	<option value="<?php echo esc_attr( $state ); ?>" <?php selected( $view['state'] ?? 'pending', $state ); ?>><?php echo esc_html( $label ); ?></option><?php } ?></select><button type="submit" class="button"><?php esc_html_e( 'Filter', 'portalcove' ); ?></button></form>
<p>
	<?php
	echo esc_html(
		sprintf(
		/* translators: %d: Matching request count. */
			__( 'Matching requests: %d', 'portalcove' ),
			$page['total']
		)
	);
	?>
	</p>
<div class="pcov-table-scroll"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Select', 'portalcove' ); ?></th><th><?php esc_html_e( 'Name', 'portalcove' ); ?></th><th><?php esc_html_e( 'Email', 'portalcove' ); ?></th><th><?php esc_html_e( 'Role', 'portalcove' ); ?></th><th><?php esc_html_e( 'Status', 'portalcove' ); ?></th><th><?php esc_html_e( 'Account', 'portalcove' ); ?></th><th><?php esc_html_e( 'Email verification', 'portalcove' ); ?></th></tr></thead><tbody>
	<?php
	foreach ( $page['items'] as $item ) {
		?>
		<tr><td>
		<?php
		if ( 'pending' === $item['state'] ) {
			?>
		<label><input type="checkbox" data-pcov-request-select value="<?php echo esc_attr( (string) $item['id'] ); ?>" data-pcov-revision="<?php echo esc_attr( (string) $item['revision'] ); ?>"><span class="screen-reader-text">
			<?php
			echo esc_html(
				sprintf(
				/* translators: %s: Requester display name. */
					__( 'Select request from %s', 'portalcove' ),
					$item['name']
				)
			);
			?>
																		</span></label><?php } ?></td><td><?php echo esc_html( $item['name'] ); ?></td><td><?php echo esc_html( $item['email'] ); ?></td><td><?php echo esc_html( $item['role'] ); ?></td><td><?php echo esc_html( 'rejected' === $item['state'] ? __( 'Denied', 'portalcove' ) : ucfirst( $item['state'] ) ); ?></td><td>
		<?php
		echo esc_html(
			null === $item['user_id'] ? __( 'Not created', 'portalcove' ) : sprintf(
			/* translators: %d: Native user ID. */
				__( 'User %d', 'portalcove' ),
				$item['user_id']
			)
		);
		?>
</td><td><?php echo esc_html( ! $item['verification_required'] ? __( 'Not required', 'portalcove' ) : ( $item['email_verified'] ? __( 'Verified', 'portalcove' ) : __( 'Awaiting verification', 'portalcove' ) ) ); ?></td></tr><?php } ?>
	<?php
	if ( ! $page['items'] ) {
		?>
		<tr><td colspan="7"><?php esc_html_e( 'No matching account requests.', 'portalcove' ); ?></td></tr><?php } ?></tbody></table></div>
<p><button type="button" class="button button-primary" data-pcov-request-decision="approve"><?php esc_html_e( 'Approve selected', 'portalcove' ); ?></button> <button type="button" class="button" data-pcov-request-decision="deny"><?php esc_html_e( 'Deny selected', 'portalcove' ); ?></button></p>
<nav aria-label="<?php esc_attr_e( 'Request pages', 'portalcove' ); ?>"><button type="button" class="button" data-pcov-request-page="<?php echo esc_attr( (string) max( 1, $page['page'] - 1 ) ); ?>" <?php disabled( $page['page'] <= 1 ); ?>><?php esc_html_e( 'Previous', 'portalcove' ); ?></button> <span>
	<?php
	echo esc_html(
		sprintf(
		/* translators: %1$d: Current page. %2$d: Last page. */
			__( 'Page %1$d of %2$d', 'portalcove' ),
			$page['page'],
			max( 1, (int) ceil( $page['total'] / $page['per_page'] ) )
		)
	);
	?>
					</span> <button type="button" class="button" data-pcov-request-page="<?php echo esc_attr( (string) ( $page['page'] + 1 ) ); ?>" <?php disabled( $page['page'] * $page['per_page'] >= $page['total'] ); ?>><?php esc_html_e( 'Next', 'portalcove' ); ?></button></nav>
<p data-pcov-request-message role="status" aria-live="polite"></p>
<dialog data-pcov-request-dialog aria-labelledby="<?php echo esc_attr( $instance . 'confirm' ); ?>"><h3 id="<?php echo esc_attr( $instance . 'confirm' ); ?>"><?php esc_html_e( 'Review selected requests', 'portalcove' ); ?></h3><p data-pcov-request-confirm-text></p><p><?php esc_html_e( 'Every selected request is checked separately against current permissions and revision. A denial prevents account sign-in.', 'portalcove' ); ?></p><button type="button" class="button button-primary" data-pcov-request-confirm><?php esc_html_e( 'Apply decision', 'portalcove' ); ?></button> <button type="button" class="button" data-pcov-request-cancel><?php esc_html_e( 'Cancel', 'portalcove' ); ?></button></dialog>
</section>
	<?php
	return (string) ob_get_clean();}
