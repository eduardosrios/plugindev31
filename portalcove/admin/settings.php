<?php
/**
 * Common published-page route settings.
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
$pcov_fields = array(
	'portal_page_id'         => array(
		'label' => __( 'Portal page', 'portalcove' ),
		'help'  => __( 'Choose the published page containing your portal. Leaving it unassigned keeps backend restriction inactive until a usable portal is configured.', 'portalcove' ),
	),
	'login_page_id'          => array(
		'label' => __( 'Sign-in page', 'portalcove' ),
		'help'  => __( 'Choose the published page containing your sign-in form. Not assigned keeps the native WordPress sign-in route available.', 'portalcove' ),
	),
	'registration_page_id'   => array(
		'label' => __( 'Registration page', 'portalcove' ),
		'help'  => __( 'Choose the published page containing your configured registration form. Selecting a page does not enable public registration.', 'portalcove' ),
	),
	'password_reset_page_id' => array(
		'label' => __( 'Password reset page', 'portalcove' ),
		'help'  => __( 'Choose the published page containing password recovery. Native WordPress recovery remains available when no page is assigned.', 'portalcove' ),
	),
);
$pcov_errors = array();
if ( null !== $pcov_view['submission'] ) {
	$pcov_error      = $pcov_view['submission']['error'];
	$pcov_error_data = $pcov_error->get_error_data();
	$pcov_errors     = is_array( $pcov_error_data ) ? ( $pcov_error_data['field_errors'] ?? array() ) : array();
	echo '<div class="pcov-admin__notice pcov-admin__notice--error" id="pcov-settings-errors" role="alert" tabindex="-1"><h2>' . esc_html__( 'Settings were not saved', 'portalcove' ) . '</h2><p>' . esc_html( 'pcov_revision_conflict' === $pcov_error->get_error_code() ? __( 'Another window saved newer settings. Your unsaved values remain below. Reload the current settings and review them before saving again.', 'portalcove' ) : $pcov_error->get_error_message() ) . '</p><p><a href="' . esc_url( Pcov_AdminNavigation::pcov_url( 'settings' ) ) . '">' . esc_html__( 'Reload current settings', 'portalcove' ) . '</a></p></div>';
}
?>
<p class="pcov-admin__intro"><?php esc_html_e( 'Choose the published pages members use to enter the workspace and manage their accounts. Saving these routes does not create a page or change its content.', 'portalcove' ); ?></p>
<form method="post" action="<?php echo esc_url( Pcov_AdminNavigation::pcov_url( 'settings' ) ); ?>" class="pcov-admin__settings-form" data-pcov-settings-form data-unsaved="<?php esc_attr_e( 'Unsaved changes', 'portalcove' ); ?>" data-saving="<?php esc_attr_e( 'Saving settings…', 'portalcove' ); ?>">
<?php wp_nonce_field( 'pcov_settings_general' ); ?>
<input type="hidden" name="pcov_revision" value="<?php echo esc_attr( (string) $pcov_view['revision'] ); ?>">
<section class="pcov-admin__panel" aria-labelledby="pcov-page-routes-title">
	<h2 id="pcov-page-routes-title"><?php esc_html_e( 'Portal and account pages', 'portalcove' ); ?></h2>
	<?php
	$pcov_pages = get_pages(
		array(
			'post_status' => 'publish',
			'sort_column' => 'post_title',
			'sort_order'  => 'asc',
		)
	);
	?>
	<?php
	foreach ( $pcov_fields as $pcov_key => $pcov_field ) :
		$pcov_value       = $pcov_view['values'][ $pcov_key ];
		$pcov_scalar      = is_string( $pcov_value ) || is_int( $pcov_value ) ? (string) $pcov_value : '';
		$pcov_field_error = $pcov_errors[ '/' . $pcov_key ][0]['message'] ?? null;
		$pcov_found       = '0' === $pcov_scalar;
		?>
	<div class="pcov-admin__field">
	<label for="pcov-<?php echo esc_attr( $pcov_key ); ?>"><?php echo esc_html( $pcov_field['label'] ); ?></label>
	<div>
	<select id="pcov-<?php echo esc_attr( $pcov_key ); ?>" name="pcov_values[<?php echo esc_attr( $pcov_key ); ?>]" aria-describedby="pcov-<?php echo esc_attr( $pcov_key ); ?>-help<?php echo null !== $pcov_field_error ? ' pcov-' . esc_attr( $pcov_key ) . '-error' : ''; ?>"
		<?php
		if ( null !== $pcov_field_error ) :
			?>
		aria-invalid="true"<?php endif; ?>>
		<option value="0"<?php selected( '0', $pcov_scalar ); ?>><?php esc_html_e( 'Not assigned', 'portalcove' ); ?></option>
		<?php
		foreach ( $pcov_pages as $pcov_page ) :
			if ( ! current_user_can( 'edit_post', $pcov_page->ID ) ) {
				continue;
			} if ( (string) $pcov_page->ID === $pcov_scalar ) {
				$pcov_found = true; }
			?>
		<option value="<?php echo esc_attr( (string) $pcov_page->ID ); ?>"<?php selected( (string) $pcov_page->ID, $pcov_scalar ); ?>><?php echo esc_html( '' !== $pcov_page->post_title ? $pcov_page->post_title : __( 'Untitled page', 'portalcove' ) ); ?></option>
		<?php endforeach; ?>
			<?php
			if ( ! $pcov_found ) :
				?>
				<option value="<?php echo esc_attr( $pcov_scalar ); ?>" selected><?php esc_html_e( 'Previous selection is unavailable — choose a published page', 'portalcove' ); ?></option><?php endif; ?>
	</select>
	<p class="pcov-admin__help" id="pcov-<?php echo esc_attr( $pcov_key ); ?>-help"><?php echo esc_html( $pcov_field['help'] ); ?></p>
			<?php
			if ( null !== $pcov_field_error ) :
				?>
				<p class="pcov-admin__field-error" id="pcov-<?php echo esc_attr( $pcov_key ); ?>-error"><?php echo esc_html( $pcov_field_error ); ?></p><?php endif; ?>
	</div>
	</div>
		<?php endforeach; ?>
</section>
<div class="pcov-admin__save-row"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'portalcove' ); ?></button><p class="pcov-admin__help"><?php esc_html_e( 'Applies to the four page routes above.', 'portalcove' ); ?></p><p class="pcov-admin__save-status" role="status" aria-live="polite"></p></div>
</form>
