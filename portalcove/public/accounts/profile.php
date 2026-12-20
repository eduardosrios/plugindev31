<?php
/**
 * Current profile heading and separately authorized native role control.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;}
/**
 * Current finite dependency or authorized view value.
 *
 * @var array $pcov_profile_model Current authorized private profile DTO.
 */
$pcov_model = isset( $pcov_profile_model ) && is_array( $pcov_profile_model ) ? $pcov_profile_model : array();
/**
 * Current finite dependency or authorized view value.
 *
 * @var array $pcov_profile_view Trusted current local view facts.
 */
$pcov_view = isset( $pcov_profile_view ) && is_array( $pcov_profile_view ) ? $pcov_profile_view : array();
$pcov_id   = wp_unique_id( 'pcov-profile-' );
?>
<section class="pcov-profile" aria-labelledby="<?php echo esc_attr( $pcov_id . '-title' ); ?>">
<h2 id="<?php echo esc_attr( $pcov_id . '-title' ); ?>"><?php echo esc_html( $pcov_model['display_name'] ?? '' ); ?></h2>
<?php if ( empty( $pcov_view['delegated'] ) && isset( $pcov_view['password_url'] ) ) : ?>
<p><a href="<?php echo esc_url( $pcov_view['password_url'] ); ?>"><?php esc_html_e( 'Change password', 'portalcove' ); ?></a></p>
<?php endif; ?>
<?php if ( ! empty( $pcov_view['role_options'] ) ) : ?>
<form method="post" action="<?php echo esc_url( $pcov_view['role_endpoint'] ); ?>" data-pcov-role-change data-user-id="<?php echo esc_attr( (string) $pcov_model['id'] ); ?>" data-nonce="<?php echo esc_attr( $pcov_view['nonce'] ?? '' ); ?>">
<input type="hidden" name="ticket" value="<?php echo esc_attr( $pcov_view['role_ticket'] ); ?>">
<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $pcov_model['form_id'] ); ?>">
<input type="hidden" name="form_revision" value="<?php echo esc_attr( (string) $pcov_model['form_revision'] ); ?>">
<input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) $pcov_model['revision'] ); ?>">
<label for="<?php echo esc_attr( $pcov_id . '-role' ); ?>"><?php esc_html_e( 'Account role', 'portalcove' ); ?></label>
<select id="<?php echo esc_attr( $pcov_id . '-role' ); ?>" name="role" required>
	<?php foreach ( $pcov_view['role_options'] as $pcov_role ) : ?>
<option value="<?php echo esc_attr( $pcov_role ); ?>" <?php selected( in_array( $pcov_role, $pcov_model['roles'], true ) ); ?>><?php echo esc_html( wp_roles()->roles[ $pcov_role ]['name'] ?? $pcov_role ); ?></option>
<?php endforeach; ?>
</select>
<button type="submit"><?php esc_html_e( 'Change role', 'portalcove' ); ?></button>
<p role="status" aria-live="polite" tabindex="-1" data-pcov-profile-status></p>
</form>
<?php endif; ?>
</section>
