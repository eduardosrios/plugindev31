<?php
/**
 * Reusable real editor presentation.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Wraps actual authorized form output without a second form or final action.
 *
 * @since 0.1.0
 * @param array $view Real renderer HTML and contextual title.
 * @return string Sanitized editor markup.
 */
function pcov_render_content_editor( array $view ): string {
	ob_start(); ?>
	<section class="pcov-content__editor" data-pcov-editor-record="<?php echo esc_attr( (string) ( $view['post_id'] ?? 0 ) ); ?>"><h3 tabindex="-1"><?php echo esc_html( $view['title'] ); ?></h3><?php echo wp_kses( $view['html'], pcov_content_html_allowlist() ); ?></section>
	<?php
	return (string) ob_get_clean();
}
/**
 * Allows semantic form controls and data configuration, never executable inline code.
 *
 * @since 0.1.0
 * @return array WordPress KSES element and attribute allowlist.
 */
function pcov_content_html_allowlist(): array {
	$tags       = wp_kses_allowed_html( 'post' );
	$attributes = array_fill_keys( array( 'id', 'class', 'name', 'type', 'value', 'method', 'action', 'enctype', 'for', 'form', 'role', 'tabindex', 'title', 'hidden', 'disabled', 'readonly', 'required', 'multiple', 'selected', 'checked', 'min', 'max', 'minlength', 'maxlength', 'step', 'pattern', 'placeholder', 'accept', 'autocomplete', 'autofocus', 'rows', 'cols', 'colspan', 'rowspan', 'scope', 'open', 'data-*', 'aria-*' ), true );
	foreach ( array( 'form', 'input', 'textarea', 'select', 'option', 'optgroup', 'label', 'button', 'fieldset', 'legend', 'progress', 'meter', 'output', 'dialog', 'details', 'summary', 'div', 'span', 'section', 'header', 'footer', 'nav', 'h2', 'h3' ) as $tag ) {
		$tags[ $tag ] = array_merge( $tags[ $tag ] ?? array(), $attributes ); }
	return $tags;
}
