<?php
/**
 * Current authorized native comment quick editor.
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
 * Keeps actual editable author fields distinct from parent-content authority.
 *
 * @since 0.1.0
 * @param array $model Authorized native fields and original version.
 * @return string Escaped editor without hidden authority fields.
 */
function pcov_comment_editor( array $model ): string {
	$prefix = $model['instance_id'] . '-edit-' . $model['ref']['id'];
	ob_start();
	?>
	<form data-pcov-comment-edit data-pcov-comment-ref="<?php echo esc_attr( wp_json_encode( $model['ref'] ) ); ?>" data-pcov-comment-type="<?php echo esc_attr( $model['post_type'] ); ?>">
		<fieldset><legend><?php esc_html_e( 'Quick edit comment', 'portalcove' ); ?></legend>
			<label for="<?php echo esc_attr( $prefix . '-name' ); ?>"><?php esc_html_e( 'Author name', 'portalcove' ); ?></label>
			<input id="<?php echo esc_attr( $prefix . '-name' ); ?>" name="name" type="text" maxlength="255" value="<?php echo esc_attr( $model['name'] ); ?>">
			<label for="<?php echo esc_attr( $prefix . '-email' ); ?>"><?php esc_html_e( 'Author email', 'portalcove' ); ?></label>
			<input id="<?php echo esc_attr( $prefix . '-email' ); ?>" name="email" type="email" maxlength="100" value="<?php echo esc_attr( $model['email'] ); ?>">
			<label for="<?php echo esc_attr( $prefix . '-url' ); ?>"><?php esc_html_e( 'Author website', 'portalcove' ); ?></label>
			<input id="<?php echo esc_attr( $prefix . '-url' ); ?>" name="url" type="url" maxlength="200" value="<?php echo esc_attr( $model['url'] ); ?>">
			<label for="<?php echo esc_attr( $prefix . '-content' ); ?>"><?php esc_html_e( 'Comment', 'portalcove' ); ?></label>
			<textarea id="<?php echo esc_attr( $prefix . '-content' ); ?>" name="content" rows="6" maxlength="65535"><?php echo esc_textarea( $model['content'] ); ?></textarea>
			<button type="submit"><?php esc_html_e( 'Save comment', 'portalcove' ); ?></button>
			<button type="button" data-pcov-comment-cancel><?php esc_html_e( 'Cancel', 'portalcove' ); ?></button>
		</fieldset>
	</form>
	<?php
	return (string) ob_get_clean();
}
