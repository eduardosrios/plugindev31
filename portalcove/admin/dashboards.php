<?php
/**
 * Current owner dashboard list, inside the shared settings frame.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Renders actual scoped definitions and stable editor links.
 *
 * @since 0.1.0
 * @param array $items_page Actual policy-scoped repository page.
 */
function pcov_render_dashboard_list( array $items_page ): void {
	$states = array(
		'draft'    => __( 'Draft', 'portalcove' ),
		'enabled'  => __( 'Enabled', 'portalcove' ),
		'disabled' => __( 'Disabled', 'portalcove' ),
	);
	?>
	<section class="pcov-admin__panel">
		<h2><?php esc_html_e( 'Dashboards', 'portalcove' ); ?></h2>
		<p><?php esc_html_e( 'Arrange the panels your members can use. Each destination keeps its own current permissions.', 'portalcove' ); ?></p>
		<p><a class="button button-primary" href="<?php echo esc_url( Pcov_DashboardAdmin::pcov_edit_url() ); ?>"><?php esc_html_e( 'Add dashboard', 'portalcove' ); ?></a></p>
		<?php if ( array() === $items_page['items'] ) : ?>
		<p><?php esc_html_e( 'No dashboards are available on this page. Add one or choose an original example in Instructions.', 'portalcove' ); ?></p>
		<?php else : ?>
		<table class="widefat striped"><caption class="screen-reader-text"><?php esc_html_e( 'Saved dashboards', 'portalcove' ); ?></caption>
			<thead><tr><th scope="col"><?php esc_html_e( 'Dashboard', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Action', 'portalcove' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $items_page['items'] as $item ) : ?>
				<tr><th scope="row"><?php echo esc_html( $item['payload']['title'] ); ?></th><td><?php echo esc_html( $states[ $item['state'] ] ?? $item['state'] ); ?></td><td><a class="button" href="<?php echo esc_url( Pcov_DashboardAdmin::pcov_edit_url( $item['id'] ) ); ?>"><?php esc_html_e( 'Edit dashboard', 'portalcove' ); ?><span class="screen-reader-text">: <?php echo esc_html( $item['payload']['title'] ); ?></span></a></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
		<nav aria-label="<?php esc_attr_e( 'Dashboards pages', 'portalcove' ); ?>">
		<?php if ( $items_page['page'] > 1 ) : ?>
		<a class="button" href="<?php echo esc_url( add_query_arg( 'pcov_page', $items_page['page'] - 1, Pcov_AdminNavigation::pcov_url( 'dashboards' ) ) ); ?>"><?php esc_html_e( 'Previous page', 'portalcove' ); ?></a>
		<?php endif; ?>
		<?php if ( $items_page['page'] * $items_page['per_page'] < $items_page['total'] ) : ?>
		<a class="button" href="<?php echo esc_url( add_query_arg( 'pcov_page', $items_page['page'] + 1, Pcov_AdminNavigation::pcov_url( 'dashboards' ) ) ); ?>"><?php esc_html_e( 'Next page', 'portalcove' ); ?></a>
		<?php endif; ?>
		</nav>
	</section>
	<?php
}
