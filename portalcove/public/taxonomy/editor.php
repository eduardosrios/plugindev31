<?php
/**
 * Ordinary native taxonomy editor markup.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Renders actual native fields with explicit read-only and clear semantics.
 *
 * @since 0.1.0
 * @param array $view Actual term, saved restrictions and authorized parent choices.
 * @return string Escaped editor markup.
 */
function pcov_render_taxonomy_editor( array $view ): string {
	$row    = $view['row'];
	$config = $view['config'];
	ob_start(); ?>
	<form class="pcov-content__editor pcov-taxonomy__editor" data-pcov-term-form data-pcov-term-id="<?php echo esc_attr( (string) ( $row['resource']['id'] ?? 0 ) ); ?>" data-pcov-term-revision="<?php echo esc_attr( (string) ( $row['resource']['revision'] ?? 0 ) ); ?>" data-pcov-taxonomy="<?php echo esc_attr( $row['taxonomy'] ); ?>" data-pcov-transport="<?php echo esc_attr( wp_json_encode( $view['transport'] ) ); ?>">
	<h3 tabindex="-1"><?php echo esc_html( null === $row['resource']['id'] ? __( 'Add Term', 'portalcove' ) : __( 'Edit Term', 'portalcove' ) ); ?></h3>
	<div data-pcov-term-form-feedback role="status" aria-live="polite" tabindex="-1" hidden></div>
	<label><?php esc_html_e( 'Name', 'portalcove' ); ?><input name="name" required maxlength="200" value="<?php echo esc_attr( $row['name'] ); ?>" /></label>
	<label><?php esc_html_e( 'Slug', 'portalcove' ); ?><input name="slug" maxlength="200" value="<?php echo esc_attr( $row['slug'] ); ?>" <?php disabled( ! $config['slug_edit'] ); ?> /></label>
	<?php
	if ( ! $config['slug_edit'] ) :
		?>
		<p><?php esc_html_e( 'The site owner controls slug changes. New terms receive a native WordPress slug.', 'portalcove' ); ?></p><?php endif; ?>
	<label><?php esc_html_e( 'Description', 'portalcove' ); ?><textarea name="description" maxlength="10000" rows="4"><?php echo esc_textarea( $row['description'] ); ?></textarea></label>
	<?php
	if ( $view['hierarchical'] ) :
		?>
		<label><?php esc_html_e( 'Search Parent Terms', 'portalcove' ); ?><input type="search" data-pcov-parent-search maxlength="200" /></label><button type="button" data-pcov-parent-find <?php disabled( ! $view['transport']['choices_url'] ); ?>><?php esc_html_e( 'Find Parents', 'portalcove' ); ?></button><label><?php esc_html_e( 'Parent Term', 'portalcove' ); ?><select name="parent"><option value="0"><?php esc_html_e( 'No Parent', 'portalcove' ); ?></option>
		<?php
		foreach ( $view['parents'] as $id => $name ) :
			?>
		<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $row['parent'], $id ); ?>><?php echo esc_html( $name ); ?></option><?php endforeach; ?></select></label><?php endif; ?>
	<?php
	if ( null !== $config['image_meta_key'] ) :
		?>
		<fieldset><legend><?php esc_html_e( 'Term Image', 'portalcove' ); ?></legend><input type="hidden" data-pcov-term-image value="
		<?php
		echo esc_attr(
			$row['image'] ? wp_json_encode(
				array(
					'kind'     => 'attachment',
					'id'       => $row['image']['attachment_id'],
					'revision' => null,
				)
			) : ''
		);
		?>
		" />
		<?php
		if ( $row['image'] ) :
			?>
		<img data-pcov-term-image-preview class="pcov-content__thumbnail" src="<?php echo esc_url( $row['image']['url'] ); ?>" alt="<?php echo esc_attr( $row['image']['alt'] ); ?>" width="64" height="64" />
			<?php
else :
	?>
<img data-pcov-term-image-preview class="pcov-content__thumbnail" alt="" width="64" height="64" hidden /><?php endif; ?><button type="button" data-pcov-term-image-choose><?php esc_html_e( 'Choose Image', 'portalcove' ); ?></button><label><input type="checkbox" data-pcov-term-image-clear /><?php esc_html_e( 'Remove Image', 'portalcove' ); ?></label></fieldset><?php endif; ?>
	<button type="submit" <?php disabled( ! $view['transport']['save_url'] ); ?>><?php esc_html_e( 'Save Term', 'portalcove' ); ?></button>
	</form>
	<?php
	return (string) ob_get_clean();
}
