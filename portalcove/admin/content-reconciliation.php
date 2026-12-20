<?php
/**
 * Owner review of one interrupted content writer.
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
 * Renders inside the existing owner Tools surface.
 *
 * @since 0.1.0
 * @param array $view Trusted is_owner flag, fixed REST endpoint and native REST nonce.
 */
function pcov_render_content_reconciliation( array $view ): void {
	if ( true !== ( $view['is_owner'] ?? false ) || ! is_string( $view['endpoint'] ?? null ) || ! is_string( $view['nonce'] ?? null ) ) {
		return;
	}
	?>
	<section class="pcov-admin__panel pcov-content-reconciliation" data-pcov-reconciliation
		data-pcov-endpoint="<?php echo esc_url( $view['endpoint'] ); ?>" data-pcov-nonce="<?php echo esc_attr( $view['nonce'] ); ?>"
		data-pcov-loading="<?php esc_attr_e( 'Loading current interrupted-save facts…', 'portalcove' ); ?>"
		data-pcov-ready="<?php esc_attr_e( 'Review the current records, then explicitly confirm your decision.', 'portalcove' ); ?>"
		data-pcov-releasing="<?php esc_attr_e( 'Confirming unchanged facts and recording your decision…', 'portalcove' ); ?>"
		data-pcov-complete="<?php esc_attr_e( 'Current records were kept and the interrupted writer lock was released. The original receipt remains marked for reconciliation.', 'portalcove' ); ?>"
		data-pcov-failed="<?php esc_attr_e( 'The review or release failed. Inspect again before deciding. The interrupted command is never replayed automatically.', 'portalcove' ); ?>"
		data-pcov-content="<?php esc_attr_e( 'Current content', 'portalcove' ); ?>"
		data-pcov-excerpt="<?php esc_attr_e( 'Current excerpt', 'portalcove' ); ?>"
		data-pcov-files="<?php esc_attr_e( 'Bound files', 'portalcove' ); ?>"
		data-pcov-empty="<?php esc_attr_e( 'No bound private files.', 'portalcove' ); ?>">
		<h2><?php esc_html_e( 'Review an interrupted save', 'portalcove' ); ?></h2>
		<p><?php esc_html_e( 'Inspect the actual stored content and files before keeping them and releasing their exact interrupted writer lock.', 'portalcove' ); ?></p>
		<p><?php esc_html_e( 'This action preserves current content, selected custom fields, taxonomy assignments and files. It does not finish, repeat or undo the original save, send notifications, restore quotas or change its reconciliation receipt.', 'portalcove' ); ?></p>
		<form data-pcov-inspect-form>
			<p><label for="pcov-reconcile-post"><?php esc_html_e( 'Content ID', 'portalcove' ); ?></label><br>
				<input id="pcov-reconcile-post" type="text" inputmode="numeric" pattern="[1-9][0-9]*" required data-pcov-post></p>
			<p><label for="pcov-reconcile-operation"><?php esc_html_e( 'Interrupted operation ID', 'portalcove' ); ?></label><br>
				<input id="pcov-reconcile-operation" class="regular-text" type="text" pattern="[A-Za-z0-9_\-]{16,64}" maxlength="64" required data-pcov-original></p>
			<button type="submit" class="button" data-pcov-inspect><?php esc_html_e( 'Inspect current records', 'portalcove' ); ?></button>
		</form>
		<div data-pcov-facts hidden></div>
		<p><label><input type="checkbox" data-pcov-confirm disabled>
			<?php esc_html_e( 'I reviewed these current records and choose to keep them while releasing only this interrupted writer lock.', 'portalcove' ); ?></label></p>
		<button type="button" class="button button-primary" data-pcov-keep disabled><?php esc_html_e( 'Keep current records and release lock', 'portalcove' ); ?></button>
		<p role="status" aria-live="polite" aria-atomic="true" data-pcov-status></p>
	</section>
	<?php
}
