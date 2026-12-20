<?php
/**
 * Actual saved registration-form placement.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;}
/**
 * Wraps the real C11 form without creating a second submission transport.
 *
 * @since 0.1.0
 * @param array $view Actual authorized form_id, form_html and plain context notice.
 * @return string Scoped registration component.
 */
function pcov_render_registration( array $view ): string {
	$tags  = wp_kses_allowed_html( 'post' );
	$attrs = array_fill_keys( array( 'id', 'class', 'name', 'type', 'value', 'method', 'action', 'enctype', 'for', 'form', 'role', 'tabindex', 'title', 'hidden', 'disabled', 'readonly', 'required', 'multiple', 'selected', 'checked', 'min', 'max', 'minlength', 'maxlength', 'step', 'pattern', 'placeholder', 'accept', 'autocomplete', 'rows', 'cols', 'open', 'data-*', 'aria-*' ), true );
	foreach ( array( 'form', 'input', 'textarea', 'select', 'option', 'optgroup', 'label', 'button', 'fieldset', 'legend', 'progress', 'output', 'dialog', 'details', 'summary', 'div', 'span', 'section', 'header', 'footer', 'h2', 'h3' ) as $tag ) {
		$tags[ $tag ] = array_merge( $tags[ $tag ] ?? array(), $attrs );}
	ob_start(); ?>
<section class="pcov-portal pcov-registration" data-pcov-registration data-pcov-form-id="<?php echo esc_attr( (string) $view['form_id'] ); ?>"><h2><?php esc_html_e( 'Create an account', 'portalcove' ); ?></h2>
	<?php
	if ( ! empty( $view['notice'] ) ) {
		?>
	<p><?php echo esc_html( $view['notice'] ); ?></p><?php } ?>
	<?php
	if ( 0 !== get_current_user_id() ) {
		?>
	<p><?php esc_html_e( 'You are already signed in. Your current account will be kept.', 'portalcove' ); ?></p>
		<?php
	} else {
		echo wp_kses( $view['form_html'], $tags );}
	?>
<p data-pcov-registration-message role="status" aria-live="polite"></p></section>
	<?php
	return (string) ob_get_clean();}
