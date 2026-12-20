<?php
/**
 * Independent frontend login, recovery and authenticated logout forms.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Trusted root-issued form facts; credentials are never prefilled.
 *
 * @since 0.1.0
 * @var array $pcov_auth_view
 */
$pcov_view  = isset( $pcov_auth_view ) && is_array( $pcov_auth_view ) ? $pcov_auth_view : array();
$pcov_mode  = $pcov_view['mode'] ?? '';
$pcov_id    = $pcov_view['instance_id'] ?? '';
$pcov_title = match ( $pcov_mode ) {
	'login' => __( 'Sign in', 'portalcove' ), 'recovery' => __( 'Recover your account', 'portalcove' ), 'logout' => __( 'Sign out', 'portalcove' ), default => '' };
?>
<section class="pcov-authentication pcov-form" aria-labelledby="<?php echo esc_attr( $pcov_id . '-title' ); ?>">
<h2 id="<?php echo esc_attr( $pcov_id . '-title' ); ?>"><?php echo esc_html( $pcov_title ); ?></h2>
<?php
if ( is_string( $pcov_view['description'] ?? null ) && '' !== $pcov_view['description'] ) :
	?>
	<p><?php echo esc_html( $pcov_view['description'] ); ?></p><?php endif; ?>
<?php
if ( 'recovery' === $pcov_mode ) :
	?>
	<p><?php esc_html_e( 'Enter your username or email address. If an eligible account matches, recovery instructions will be sent.', 'portalcove' ); ?></p><?php endif; ?>
<?php
if ( 'logout' === $pcov_mode ) :
	?>
	<p><?php esc_html_e( 'Sign out of the account currently active in this browser.', 'portalcove' ); ?></p><?php endif; ?>
<form method="post" action="<?php echo esc_url( $pcov_view['endpoint'] ?? '' ); ?>" data-pcov-authentication data-mode="<?php echo esc_attr( $pcov_mode ); ?>" data-nonce="<?php echo esc_attr( $pcov_view['nonce'] ?? '' ); ?>" data-challenge-provider="<?php echo esc_attr( $pcov_view['challenge_provider'] ?? '' ); ?>">
<input type="hidden" name="pcov_ticket" value="<?php echo esc_attr( $pcov_view['ticket'] ?? '' ); ?>">
<?php if ( in_array( $pcov_mode, array( 'login', 'recovery' ), true ) ) : ?>
<p><label for="<?php echo esc_attr( $pcov_id . '-login' ); ?>"><?php esc_html_e( 'Username or email address', 'portalcove' ); ?></label><input id="<?php echo esc_attr( $pcov_id . '-login' ); ?>" name="login" type="text" autocomplete="username" maxlength="320" required></p>
<?php endif; ?>
<?php if ( 'login' === $pcov_mode ) : ?>
<p><label for="<?php echo esc_attr( $pcov_id . '-password' ); ?>"><?php esc_html_e( 'Password', 'portalcove' ); ?></label><input id="<?php echo esc_attr( $pcov_id . '-password' ); ?>" name="password" type="password" autocomplete="current-password" maxlength="4096" required></p>
<p><label><input type="checkbox" name="remember"><?php esc_html_e( 'Remember me', 'portalcove' ); ?></label></p>
	<?php
	if ( is_string( $pcov_view['redirect_to'] ?? null ) && Pcov_Passwords::pcov_local_url( $pcov_view['redirect_to'] ) ) :
		?>
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $pcov_view['redirect_to'] ); ?>"><?php endif; ?>
<?php endif; ?>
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
<p><button type="submit" class="pcov-button button button-primary"><?php echo esc_html( 'recovery' === $pcov_mode ? __( 'Request recovery instructions', 'portalcove' ) : $pcov_title ); ?></button></p>
<p id="<?php echo esc_attr( $pcov_id . '-status' ); ?>" role="status" aria-live="polite" tabindex="-1" data-pcov-auth-status></p>
</form>
<nav aria-label="<?php esc_attr_e( 'Account options', 'portalcove' ); ?>">
<?php
if ( 'login' === $pcov_mode && isset( $pcov_view['recovery_url'] ) ) :
	?>
	<a href="<?php echo esc_url( $pcov_view['recovery_url'] ); ?>"><?php esc_html_e( 'Forgot your password?', 'portalcove' ); ?></a><?php endif; ?>
<?php
if ( 'recovery' === $pcov_mode && isset( $pcov_view['login_url'] ) ) :
	?>
	<a href="<?php echo esc_url( $pcov_view['login_url'] ); ?>"><?php esc_html_e( 'Return to sign in', 'portalcove' ); ?></a><?php endif; ?>
<?php
if ( 'login' === $pcov_mode && isset( $pcov_view['registration_url'] ) ) :
	?>
	<a href="<?php echo esc_url( $pcov_view['registration_url'] ); ?>"><?php esc_html_e( 'Create an account', 'portalcove' ); ?></a><?php endif; ?>
</nav>
</section>
