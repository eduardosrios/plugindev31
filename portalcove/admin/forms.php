<?php
/**
 * Actual saved form listing within the owned admin frame.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Prints a scoped current form page with server-supplied real edit destinations.
 *
 * @since 0.1.0
 * @param array $view Authorized page, new_url, edit_urls and pagination links.
 */
function pcov_render_forms( array $view ): void {
	$page = $view['page'] ?? array(
		'items'    => array(),
		'total'    => 0,
		'page'     => 1,
		'per_page' => 20,
	);
	?>
<section class="pcov-forms-list"><header><h2><?php esc_html_e( 'Forms', 'portalcove' ); ?></h2><p><?php esc_html_e( 'Build and reuse forms for content, registration, profiles and categories.', 'portalcove' ); ?></p>
	<?php
	if ( ! empty( $view['new_url'] ) ) :
		?>
	<a class="button button-primary" href="<?php echo esc_url( $view['new_url'] ); ?>"><?php esc_html_e( 'Create form', 'portalcove' ); ?></a><?php endif; ?></header>
<table class="widefat striped"><caption class="screen-reader-text"><?php esc_html_e( 'Saved forms', 'portalcove' ); ?></caption><thead><tr><th scope="col"><?php esc_html_e( 'Form', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Target', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Revision', 'portalcove' ); ?></th></tr></thead><tbody>
	<?php
	foreach ( $page['items'] as $definition ) :
		?>
		<tr><th scope="row">
		<?php
		if ( isset( $view['edit_urls'][ $definition['id'] ] ) ) :
			?>
		<a href="<?php echo esc_url( $view['edit_urls'][ $definition['id'] ] ); ?>"><?php echo esc_html( $definition['payload']['name'] ?? __( 'Form', 'portalcove' ) ); ?></a>
			<?php
else :
	?>
<?php echo esc_html( $definition['payload']['name'] ?? __( 'Form', 'portalcove' ) ); ?><?php endif; ?><p><code><?php echo esc_html( $definition['payload']['alias'] ?? '' ); ?></code></p></th><td><?php echo esc_html( $definition['payload']['target']['type'] ?? $definition['payload']['target']['kind'] ?? '' ); ?></td><td>
		<?php
		echo esc_html(
			match ( $definition['state'] ) {
				'enabled' => __( 'Enabled', 'portalcove' ),
				'disabled' => __( 'Disabled', 'portalcove' ),
				default => __( 'Draft', 'portalcove' ) }
		);
		?>
</td><td><?php echo esc_html( (string) $definition['revision'] ); ?></td></tr><?php endforeach; ?>
	<?php
	if ( array() === $page['items'] ) :
		?>
		<tr><td colspan="4"><?php esc_html_e( 'No saved forms in this view. Create a form to start designing.', 'portalcove' ); ?></td></tr><?php endif; ?></tbody></table>
<nav aria-label="<?php esc_attr_e( 'Form list pages', 'portalcove' ); ?>">
	<?php
	if ( ! empty( $view['previous_url'] ) ) :
		?>
	<a class="button" href="<?php echo esc_url( $view['previous_url'] ); ?>"><?php esc_html_e( 'Previous', 'portalcove' ); ?></a><?php endif; ?>
	<?php
	if ( ! empty( $view['next_url'] ) ) :
		?>
	<a class="button" href="<?php echo esc_url( $view['next_url'] ); ?>"><?php esc_html_e( 'Next', 'portalcove' ); ?></a><?php endif; ?></nav>
</section>
	<?php
}
