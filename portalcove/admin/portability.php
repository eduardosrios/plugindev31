<?php
/**
 * Protected versioned configuration portability controls.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;}
/**
 * Renders actual saved configuration selection and explicit inspection confirmation.
 *
 * @since 0.1.0
 * @param array $view Fresh authorized configuration choices, nonces and finite route URLs.
 * @return string Escaped scoped controls inside the existing admin frame.
 */
function pcov_render_portability( array $view ): string {
	$instance = wp_unique_id( 'pcov-portability-' );
	ob_start(); ?>
<section class="pcov-admin pcov-portability" data-pcov-portability data-pcov-nonce="<?php echo esc_attr( $view['nonce'] ); ?>" data-pcov-confirmation-nonce="<?php echo esc_attr( $view['confirmation_nonce'] ); ?>" data-pcov-base-url="<?php echo esc_url( $view['base_url'] ); ?>" data-pcov-locations="<?php echo esc_attr( (string) wp_json_encode( $view['locations'] ) ); ?>">
<h2><?php esc_html_e( 'Export/Import', 'portalcove' ); ?></h2>
<p><?php esc_html_e( 'Reuse supported settings, dashboards, forms and field sets. Account records, access rules and credentials are excluded. Existing secrets and unrelated settings remain unchanged.', 'portalcove' ); ?></p>
<form data-pcov-export><fieldset><legend><?php esc_html_e( 'Settings', 'portalcove' ); ?></legend>
<label><input type="checkbox" name="settings" value="general"> <?php esc_html_e( 'General', 'portalcove' ); ?></label> <label><input type="checkbox" name="settings" value="appearance"> <?php esc_html_e( 'Appearance', 'portalcove' ); ?></label></fieldset>
	<?php
	foreach ( array(
		'form'      => __( 'Forms', 'portalcove' ),
		'dashboard' => __( 'Dashboards', 'portalcove' ),
		'field_set' => __( 'Field sets', 'portalcove' ),
	) as $kind => $label ) {
		?>
<fieldset><legend><?php echo esc_html( $label ); ?></legend><label><input type="checkbox" data-pcov-export-all="<?php echo esc_attr( $kind ); ?>"> <?php esc_html_e( 'Export all', 'portalcove' ); ?></label>
		<?php
		foreach ( $view['definitions'][ $kind ] as $item ) {
			?>
			<p><label><input type="checkbox" data-pcov-export-id="<?php echo esc_attr( $kind ); ?>" value="<?php echo esc_attr( (string) $item['id'] ); ?>"> <?php echo esc_html( $item['name'] ); ?></label></p><?php } ?></fieldset><?php } ?>
<button type="submit" class="button button-primary"><?php esc_html_e( 'Download JSON', 'portalcove' ); ?></button></form>
<hr><form data-pcov-inspect><h3><?php esc_html_e( 'Inspect an import', 'portalcove' ); ?></h3><label for="<?php echo esc_attr( $instance . 'file' ); ?>"><?php esc_html_e( 'PortalCove JSON file, up to 120 KB', 'portalcove' ); ?></label> <input id="<?php echo esc_attr( $instance . 'file' ); ?>" type="file" accept="application/json,.json" required><p><?php esc_html_e( 'Inspection changes nothing. Existing items are skipped unless you explicitly choose Overwrite or Rename. Rename is available for forms, dashboards and field sets.', 'portalcove' ); ?></p><button type="submit" class="button"><?php esc_html_e( 'Inspect file', 'portalcove' ); ?></button></form>
<form data-pcov-import hidden><h3><?php esc_html_e( 'Confirm selected changes', 'portalcove' ); ?></h3><div data-pcov-import-items></div><p><label><input type="checkbox" data-pcov-import-confirm> <?php esc_html_e( 'I reviewed these changes and selected conflict and field-set location choices.', 'portalcove' ); ?></label></p><button type="submit" class="button button-primary"><?php esc_html_e( 'Import selected configuration', 'portalcove' ); ?></button> <button type="button" class="button" data-pcov-import-cancel><?php esc_html_e( 'Cancel', 'portalcove' ); ?></button></form>
<hr><form data-pcov-clone><h3><?php esc_html_e( 'Clone a field', 'portalcove' ); ?></h3><p><?php esc_html_e( 'Copy a complete custom field with a unique key. Native core, taxonomy and adapter bindings must use their original field.', 'portalcove' ); ?></p><label for="<?php echo esc_attr( $instance . 'clone' ); ?>"><?php esc_html_e( 'Saved custom field', 'portalcove' ); ?></label> <select id="<?php echo esc_attr( $instance . 'clone' ); ?>" required><option value=""><?php esc_html_e( 'Choose a field', 'portalcove' ); ?></option>
	<?php
	foreach ( $view['clone_fields'] as $item ) {
		?>
		<option value="
		<?php
		echo esc_attr(
			(string) wp_json_encode(
				array(
					'kind'     => $item['kind'],
					'id'       => $item['id'],
					'revision' => $item['revision'],
					'field_id' => $item['field_id'],
				)
			)
		);
		?>
"><?php echo esc_html( $item['label'] ); ?></option><?php } ?></select> <button type="submit" class="button"><?php esc_html_e( 'Clone field', 'portalcove' ); ?></button></form>
<p role="status" aria-live="polite" data-pcov-portability-message></p><div data-pcov-portability-result></div>
</section>
	<?php
	return (string) ob_get_clean(); }
