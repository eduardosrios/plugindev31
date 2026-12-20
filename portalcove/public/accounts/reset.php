<?php
/**
 * Ephemeral native reset and current-account password-change forms.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Trusted render facts; root applies no-store/no-referrer headers to credential pages.
 *
 * @since 0.1.0
 * @var array $pcov_auth_view
 */
$pcov_view  = isset( $pcov_auth_view ) && is_array( $pcov_auth_view ) ? $pcov_auth_view : array();
$pcov_mode  = $pcov_view['mode'] ?? '';
$pcov_id    = $pcov_view['instance_id'] ?? '';
$pcov_title = 'change' === $pcov_mode ? __( 'Change your password', 'portalcove' ) : __( 'Reset your password', 'portalcove' );
?>
<section class="pcov-authentication pcov-form" aria-labelledby="<?php echo esc_attr( $pcov_id . '-title' ); ?>">
<h2 id="<?php echo esc_attr( $pcov_id . '-title' ); ?>"><?php echo esc_html( $pcov_title ); ?></h2>
<p><?php esc_html_e( 'Choose a new password and enter it again to confirm. You will sign in again after the password changes.', 'portalcove' ); ?></p>
<form method="post" action="<?php echo esc_url( $pcov_view['endpoint'] ?? '' ); ?>" data-pcov-authentication data-mode="<?php echo esc_attr( $pcov_mode ); ?>" data-nonce="<?php echo esc_attr( $pcov_view['nonce'] ?? '' ); ?>" data-challenge-provider="<?php echo esc_attr( $pcov_view['challenge_provider'] ?? '' ); ?>">
<input type="hidden" name="pcov_ticket" value="<?php echo esc_attr( $pcov_view['ticket'] ?? '' ); ?>">
<?php if ( 'reset' === $pcov_mode ) : ?>
<input type="hidden" name="login" value="<?php echo esc_attr( $pcov_view['login'] ?? '' ); ?>">
<input type="hidden" name="key" value="<?php echo esc_attr( $pcov_view['key'] ?? '' ); ?>">
<?php else : ?>
<p><label for="<?php echo esc_attr( $pcov_id . '-current' ); ?>"><?php esc_html_e( 'Current password', 'portalcove' ); ?></label><input id="<?php echo esc_attr( $pcov_id . '-current' ); ?>" name="current_password" type="password" autocomplete="current-password" maxlength="4096" required></p>
<?php endif; ?>
<p><label for="<?php echo esc_attr( $pcov_id . '-new' ); ?>"><?php esc_html_e( 'New password', 'portalcove' ); ?></label><input id="<?php echo esc_attr( $pcov_id . '-new' ); ?>" name="new_password" type="password" autocomplete="new-password" maxlength="4096" minlength="<?php echo esc_attr( (string) ( $pcov_view['minimum_length'] ?? 12 ) ); ?>" aria-describedby="<?php echo esc_attr( $pcov_id . '-requirements ' . $pcov_id . '-strength' ); ?>" required></p>
<p id="<?php echo esc_attr( $pcov_id . '-requirements' ); ?>">
<?php
/* translators: %d: Configured minimum password length in characters. */
echo esc_html( sprintf( __( 'Use at least %d characters. A longer, unique password is safer.', 'portalcove' ), $pcov_view['minimum_length'] ?? 12 ) );
?>
</p>
<p id="<?php echo esc_attr( $pcov_id . '-strength' ); ?>" role="status" aria-live="polite" data-pcov-password-strength></p>
<p><label for="<?php echo esc_attr( $pcov_id . '-confirm' ); ?>"><?php esc_html_e( 'Confirm new password', 'portalcove' ); ?></label><input id="<?php echo esc_attr( $pcov_id . '-confirm' ); ?>" name="confirm_password" type="password" autocomplete="new-password" maxlength="4096" required></p>
<?php
if ( '' !== ( $pcov_view['challenge_html'] ?? '' ) ) {
	echo wp_kses(
		$pcov_view['challenge_html'],
		array(
			'div'      => array(
				'id'                    => true,
				'class'                 => true,
				'data-sitekey'          => true,
				'data-theme'            => true,
				'data-size'             => true,
				'data-action'           => true,
				'data-callback'         => true,
				'data-expired-callback' => true,
				'data-error-callback'   => true,
				'data-pcov-challenge'   => true,
				'aria-label'            => true,
			),
			'input'    => array(
				'type'  => true,
				'name'  => true,
				'value' => true,
				'id'    => true,
			),
			'textarea' => array(
				'name'        => true,
				'id'          => true,
				'hidden'      => true,
				'aria-hidden' => true,
			),
			'p'        => array(
				'class' => true,
				'role'  => true,
			),
		)
	);
}
?>
<p><button type="submit" class="pcov-button button button-primary"><?php echo esc_html( $pcov_title ); ?></button></p>
<p role="status" aria-live="polite" tabindex="-1" data-pcov-auth-status></p>
</form>
<?php
if ( isset( $pcov_view['recovery_url'] ) ) :
	?>
	<a href="<?php echo esc_url( $pcov_view['recovery_url'] ); ?>"><?php esc_html_e( 'Request a new recovery link', 'portalcove' ); ?></a><?php endif; ?>
<?php
if ( isset( $pcov_view['login_url'] ) ) :
	?>
	<a href="<?php echo esc_url( $pcov_view['login_url'] ); ?>"><?php esc_html_e( 'Return to sign in', 'portalcove' ); ?></a><?php endif; ?>
</section>
