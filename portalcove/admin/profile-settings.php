<?php
/**
 * Profile form selection inside the existing owner settings frame.
 *
 * @package PortalCove
 * @since 0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
$pcov_profile_instance = wp_unique_id( 'pcov-profile-settings-' );
?>
<section class="pcov-profile-settings" aria-labelledby="<?php echo esc_attr( $pcov_profile_instance ); ?>">
<h2 id="<?php echo esc_attr( $pcov_profile_instance ); ?>"><?php esc_html_e( 'Profile forms', 'portalcove' ); ?></h2>
<p><?php esc_html_e( 'Choose which saved user form members use to edit their profile. Role selections take priority over the fallback. Current form, field and account permissions still apply.', 'portalcove' ); ?></p>
<form data-pcov-profile-settings data-endpoint="<?php echo esc_url( $pcov_profile_endpoint ); ?>" data-rest-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-action-nonce="<?php echo esc_attr( wp_create_nonce( 'pcov_profile_settings' ) ); ?>" data-revision="<?php echo esc_attr( (string) $pcov_profile_settings['revision'] ); ?>">
	<p><label for="<?php echo esc_attr( $pcov_profile_instance . '-fallback' ); ?>"><?php esc_html_e( 'Fallback profile form', 'portalcove' ); ?></label>
	<select id="<?php echo esc_attr( $pcov_profile_instance . '-fallback' ); ?>" data-pcov-profile-fallback>
	<option value=""><?php esc_html_e( 'Not assigned', 'portalcove' ); ?></option>
	<?php foreach ( $pcov_profile_settings['forms'] as $pcov_profile_form ) : ?>
	<option value="<?php echo esc_attr( (string) $pcov_profile_form['id'] ); ?>" <?php selected( $pcov_profile_settings['profile_form_id'], $pcov_profile_form['id'] ); ?>><?php echo esc_html( $pcov_profile_form['label'] ); ?></option>
	<?php endforeach; ?>
	</select></p>
	<table class="widefat"><thead><tr><th scope="col"><?php esc_html_e( 'Role', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Profile form', 'portalcove' ); ?></th></tr></thead><tbody>
	<?php foreach ( $pcov_profile_settings['roles'] as $pcov_profile_role => $pcov_profile_label ) : ?>
	<tr><th scope="row"><label for="<?php echo esc_attr( $pcov_profile_instance . '-' . $pcov_profile_role ); ?>"><?php echo esc_html( $pcov_profile_label ); ?></label></th><td>
	<select id="<?php echo esc_attr( $pcov_profile_instance . '-' . $pcov_profile_role ); ?>" data-pcov-profile-role="<?php echo esc_attr( $pcov_profile_role ); ?>">
		<option value=""><?php esc_html_e( 'Use fallback', 'portalcove' ); ?></option>
		<?php foreach ( $pcov_profile_settings['forms'] as $pcov_profile_form ) : ?>
		<option value="<?php echo esc_attr( (string) $pcov_profile_form['id'] ); ?>" <?php selected( $pcov_profile_settings['profile_role_forms'][ $pcov_profile_role ] ?? null, $pcov_profile_form['id'] ); ?>><?php echo esc_html( $pcov_profile_form['label'] ); ?></option>
		<?php endforeach; ?>
	</select>
	</td></tr>
	<?php endforeach; ?>
	</tbody></table>
	<p><?php esc_html_e( 'For accounts with several roles, the first mapped role in the account’s native role order wins. Removing a mapping does not change the account’s roles or permissions.', 'portalcove' ); ?></p>
	<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save profile forms', 'portalcove' ); ?></button></p>
	<p data-pcov-profile-settings-status role="status" tabindex="-1" data-saved="<?php esc_attr_e( 'Profile forms saved.', 'portalcove' ); ?>" data-failed="<?php esc_attr_e( 'Profile forms were not saved. Reload to check current settings.', 'portalcove' ); ?>"></p>
</form>
</section>
