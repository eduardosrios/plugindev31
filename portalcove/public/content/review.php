<?php
/**
 * Workflow-authorized review controls.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Presents only transitions independently admitted by current workflow authority.
 *
 * @since 0.1.0
 * @param array $row Current authorized record and action names.
 * @param bool  $available Real command transport is available.
 * @return string Escaped review controls, or empty when unavailable.
 */
function pcov_render_content_review( array $row, bool $available ): string {
	if ( ! $available ) {
		return ''; }
	ob_start();
	foreach ( $row['actions'] as $action ) {
		if ( ! str_starts_with( $action, 'state:' ) ) {
			continue; }
		$state  = substr( $action, 6 );
		$status = get_post_status_object( $state );
		if ( ! $status ) {
			continue; }
		$label = 'publish' === $state && 'pending' === $row['state'] ? __( 'Approve and Publish', 'portalcove' ) : sprintf( /* translators: %s: human label of the permitted target content status. */
			__( 'Change to %s', 'portalcove' ),
			$status->label
		);
		?><button type="button" data-pcov-action="transition" data-pcov-state="<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $label ); ?></button>
		<?php
	}
	return (string) ob_get_clean();
}
