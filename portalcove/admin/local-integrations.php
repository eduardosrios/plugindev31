<?php
/**
 * Selected local field connections inside the existing owner settings frame.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
if ( ! isset( $pcov_model, $pcov_endpoint ) || ! is_array( $pcov_model ) || ! is_string( $pcov_endpoint ) || ! Pcov_Passwords::pcov_local_url( $pcov_endpoint ) ) {
	return; }
$pcov_id   = wp_unique_id( 'pcov-local-integration-' );
$pcov_text = array(
	'empty'        => __( 'No fields are connected.', 'portalcove' ),
	'saved'        => __( 'Connections saved.', 'portalcove' ),
	'failed'       => __( 'Connections were not saved. Review the selections and try again.', 'portalcove' ),
	'conflict'     => __( 'Settings, forms or native fields changed. Reload current connections before saving again.', 'portalcove' ),
	'unavailable'  => __( 'This saved connection is unavailable. Remove it or reconnect its current form field.', 'portalcove' ),
	'remove'       => __( 'Remove connection', 'portalcove' ),
	'choose_form'  => __( 'Choose a saved form', 'portalcove' ),
	'choose_field' => __( 'Choose a saved field', 'portalcove' ),
	'duplicate'    => __( 'This form field or native field is already connected in that form.', 'portalcove' ),
	'limit'        => __( 'Connect at most 200 fields in this integration.', 'portalcove' ),
	'discard'      => __( 'Reload current connections and discard unsaved changes?', 'portalcove' ),
	'changed'      => __( 'Another local connection was saved. Reload this section before saving.', 'portalcove' ),
);
?>
<section class="pcov-local-integrations" aria-labelledby="<?php echo esc_attr( $pcov_id ); ?>-title">
	<h2 id="<?php echo esc_attr( $pcov_id ); ?>-title"><?php echo esc_html( $pcov_model['label'] ); ?></h2>
	<p><?php esc_html_e( 'Connect existing fields saved in Form Builder. Native field types, visibility and form permissions continue to apply. Removing a connection keeps existing native values.', 'portalcove' ); ?></p>
	<details>
		<summary><?php esc_html_e( 'Connect your first field', 'portalcove' ); ?></summary>
		<ol>
			<li><?php esc_html_e( 'In Forms, open your form and select Adapter binding for a supported field.', 'portalcove' ); ?></li>
			<li><?php esc_html_e( 'Choose this integration and use the exact native field key shown below. Save the form and enable it.', 'portalcove' ); ?> <code><?php echo esc_html( 'pcov_' . $pcov_model['key'] ); ?></code></li>
			<li><?php esc_html_e( 'Reload current connections here, choose the saved form and field, then add and save the connection.', 'portalcove' ); ?></li>
		</ol>
		<h3><?php esc_html_e( 'Field keys for Form Builder', 'portalcove' ); ?></h3>
		<?php if ( array() === $pcov_model['catalog'] ) : ?>
		<p><?php esc_html_e( 'No eligible native fields are available. Activate the supported dependency and configure its fields first.', 'portalcove' ); ?></p>
		<?php else : ?>
		<dl>
			<?php foreach ( $pcov_model['catalog'] as $pcov_native ) : ?>
			<dt><strong><?php echo esc_html( $pcov_native['label'] ); ?></strong></dt>
			<dd><p><?php esc_html_e( 'Native field key:', 'portalcove' ); ?> <code><?php echo esc_html( $pcov_native['native_key'] ); ?></code><br><?php echo esc_html( $pcov_native['type'] . ' — ' . implode( ', ', $pcov_native['compatible_types'] ) ); ?></p>
				<?php if ( null !== $pcov_native['visibility'] ) : ?>
			<p><?php esc_html_e( 'Native visibility:', 'portalcove' ); ?> <?php echo esc_html( $pcov_native['visibility'] ); ?>. <?php echo esc_html( $pcov_native['custom_visibility'] ? __( 'Members can choose their native visibility.', 'portalcove' ) : __( 'Native visibility is fixed.', 'portalcove' ) ); ?></p>
			<?php endif; ?>
				<?php if ( array() !== $pcov_native['choices'] ) : ?>
			<ul>
					<?php
					foreach ( $pcov_native['choices'] as $pcov_choice ) :
						?>
				<li><?php echo esc_html( (string) $pcov_choice ); ?></li><?php endforeach; ?></ul>
			<?php endif; ?>
			</dd>
			<?php endforeach; ?>
		</dl>
		<?php endif; ?>
	</details>
	<?php foreach ( $pcov_model['warnings'] as $pcov_warning ) : ?>
	<p role="alert"><?php echo esc_html( $pcov_warning ); ?></p>
	<?php endforeach; ?>
	<form class="pcov-local-integrations-form" method="post" action="<?php echo esc_url( $pcov_endpoint ); ?>" data-pcov-model="<?php echo esc_attr( wp_json_encode( $pcov_model ) ); ?>" data-pcov-text="<?php echo esc_attr( wp_json_encode( $pcov_text ) ); ?>" data-pcov-rest-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
		<p><label><input type="checkbox" data-pcov-enabled <?php checked( $pcov_model['config']['enabled'] ); ?>> <?php esc_html_e( 'Enable these field connections', 'portalcove' ); ?></label></p>
		<div data-pcov-feedback role="status" aria-live="polite" tabindex="-1"></div>
		<table class="widefat striped">
			<thead><tr><th scope="col"><?php esc_html_e( 'Form field', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Native field', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Action', 'portalcove' ); ?></th></tr></thead>
			<tbody data-pcov-connections></tbody>
		</table>
		<fieldset>
			<legend><?php esc_html_e( 'Add a connection', 'portalcove' ); ?></legend>
			<p><label for="<?php echo esc_attr( $pcov_id ); ?>-form"><?php esc_html_e( 'Saved form', 'portalcove' ); ?></label><br><select id="<?php echo esc_attr( $pcov_id ); ?>-form" data-pcov-form disabled><option value=""><?php esc_html_e( 'Choose a saved form', 'portalcove' ); ?></option></select></p>
			<p><label for="<?php echo esc_attr( $pcov_id ); ?>-field"><?php esc_html_e( 'Saved field', 'portalcove' ); ?></label><br><select id="<?php echo esc_attr( $pcov_id ); ?>-field" data-pcov-field disabled><option value=""><?php esc_html_e( 'Choose a saved field', 'portalcove' ); ?></option></select></p>
			<p><label for="<?php echo esc_attr( $pcov_id ); ?>-native"><?php esc_html_e( 'Native field', 'portalcove' ); ?></label><br><select id="<?php echo esc_attr( $pcov_id ); ?>-native" data-pcov-native disabled></select></p>
			<p data-pcov-native-summary></p>
			<p><button type="button" class="button" data-pcov-add disabled><?php esc_html_e( 'Add connection', 'portalcove' ); ?></button></p>
		</fieldset>
		<p><button type="submit" class="button button-primary" data-pcov-save disabled><?php esc_html_e( 'Save connections', 'portalcove' ); ?></button> <button type="button" class="button" data-pcov-reload disabled><?php esc_html_e( 'Reload current connections', 'portalcove' ); ?></button></p>
		<p data-pcov-js-required role="alert"><?php esc_html_e( 'JavaScript is required to load and save these connections.', 'portalcove' ); ?></p>
	</form>
</section>
