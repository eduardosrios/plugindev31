<?php
/**
 * Secondary settings with local category switching and one clear save scope.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
if ( is_wp_error( $pcov_view['settings'] ) ) {
	echo '<div class="pcov-admin__notice pcov-admin__notice--error" role="alert"><p>' . esc_html( $pcov_view['settings']->get_error_message() ) . '</p></div>';
	return;
}
$pcov_error       = null !== $pcov_view['submission'] ? $pcov_view['submission']['error'] : null;
$pcov_field_error = null;
if ( null !== $pcov_error ) {
	$pcov_error_data  = $pcov_error->get_error_data();
	$pcov_field_error = is_array( $pcov_error_data ) ? ( $pcov_error_data['field_errors']['/remove_data_on_uninstall'][0]['message'] ?? null ) : null;
	echo '<div class="pcov-admin__notice pcov-admin__notice--error" id="pcov-settings-errors" role="alert" tabindex="-1"><h2>' . esc_html__( 'Advanced settings were not saved', 'portalcove' ) . '</h2><p>' . esc_html( 'pcov_revision_conflict' === $pcov_error->get_error_code() ? __( 'Another window saved newer settings. Your unsaved values remain below. Reload the current settings and review them before saving again.', 'portalcove' ) : $pcov_error->get_error_message() ) . '</p><p><a href="' . esc_url( Pcov_AdminNavigation::pcov_url( 'advanced' ) ) . '">' . esc_html__( 'Reload current settings', 'portalcove' ) . '</a></p></div>';
}
?>
<p class="pcov-admin__intro"><?php esc_html_e( 'Review settings used less often. Saving changes configuration; it does not run cleanup or delete data.', 'portalcove' ); ?></p>
<div class="pcov-admin__advanced" data-pcov-tabs>
<div class="pcov-admin__categories" aria-label="<?php esc_attr_e( 'Advanced categories', 'portalcove' ); ?>">
	<button type="button" id="pcov-tab-privacy-data" class="pcov-admin__category" data-pcov-tab="pcov-panel-privacy-data"><?php esc_html_e( 'Privacy and Data', 'portalcove' ); ?></button>
	<?php if ( is_callable( $pcov_view['advanced_renderer'] ?? null ) ) : ?>
	<button type="button" id="pcov-tab-local-integrations" class="pcov-admin__category" data-pcov-tab="pcov-panel-local-integrations"><?php esc_html_e( 'Integrations', 'portalcove' ); ?></button>
	<?php endif; ?>
</div>
<section id="pcov-panel-privacy-data" class="pcov-admin__panel" aria-labelledby="pcov-tab-privacy-data" data-pcov-panel>
<form method="post" action="<?php echo esc_url( Pcov_AdminNavigation::pcov_url( 'advanced' ) ); ?>" class="pcov-admin__settings-form" data-pcov-settings-form data-unsaved="<?php esc_attr_e( 'Unsaved changes', 'portalcove' ); ?>" data-saving="<?php esc_attr_e( 'Saving settings…', 'portalcove' ); ?>">
	<?php wp_nonce_field( 'pcov_settings_advanced' ); ?>
	<input type="hidden" name="pcov_revision" value="<?php echo esc_attr( (string) $pcov_view['revision'] ); ?>">
	<h2><?php esc_html_e( 'Data retention', 'portalcove' ); ?></h2>
	<p><?php esc_html_e( 'PortalCove retains its configuration and private records when deactivated. Uninstall also retains them unless you explicitly choose removal below.', 'portalcove' ); ?></p>
	<div class="pcov-admin__field pcov-admin__field--checkbox">
	<span class="pcov-admin__field-label"><?php esc_html_e( 'When deleting the plugin', 'portalcove' ); ?></span>
	<div>
	<input type="hidden" name="pcov_values[remove_data_on_uninstall]" value="0">
	<label for="pcov-remove-data"><input type="checkbox" id="pcov-remove-data" name="pcov_values[remove_data_on_uninstall]" value="1"<?php checked( in_array( $pcov_view['values']['remove_data_on_uninstall'], array( true, '1' ), true ) ); ?> aria-describedby="pcov-remove-data-help
	<?php
	if ( null !== $pcov_field_error ) :
		?>
		pcov-remove-data-error<?php endif; ?>"
		<?php
		if ( null !== $pcov_field_error ) :
			?>
		aria-invalid="true"<?php endif; ?>> <?php esc_html_e( 'Remove PortalCove settings and private data on uninstall', 'portalcove' ); ?></label>
	<p class="pcov-admin__help" id="pcov-remove-data-help"><?php esc_html_e( 'Off by default. If enabled, deleting PortalCove removes its owned settings and private records. User-owned WordPress content, media and users remain. Deactivation never performs this removal.', 'portalcove' ); ?></p>
	<?php
	if ( null !== $pcov_field_error ) :
		?>
		<p class="pcov-admin__field-error" id="pcov-remove-data-error"><?php echo esc_html( $pcov_field_error ); ?></p><?php endif; ?>
	</div>
	</div>
	<div class="pcov-admin__save-row"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Advanced Settings', 'portalcove' ); ?></button><p class="pcov-admin__help"><?php esc_html_e( 'Applies to the displayed Advanced options. No data is removed now.', 'portalcove' ); ?></p><p class="pcov-admin__save-status" role="status" aria-live="polite"></p></div>
</form>
</section>
<?php if ( is_callable( $pcov_view['advanced_renderer'] ?? null ) ) : ?>
<section id="pcov-panel-local-integrations" class="pcov-admin__panel" aria-labelledby="pcov-tab-local-integrations" data-pcov-panel>
	<?php ( $pcov_view['advanced_renderer'] )( $pcov_view ); ?>
</section>
<?php endif; ?>
</div>
