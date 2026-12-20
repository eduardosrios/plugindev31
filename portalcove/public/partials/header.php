<?php
/**
 * Portal identity and account actions independent of identity-card visibility.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trusted template rendering input.
 *
 * @var array $pcov_view Trusted portal rendering model.
 */
?>
<header class="pcov-portal-header">
	<div class="pcov-portal-brand">
		<?php
		if ( is_string( $pcov_view['logo_url'] ) && '' !== $pcov_view['logo_url'] ) :
			?>
			<img src="<?php echo esc_url( $pcov_view['logo_url'] ); ?>" alt="" class="pcov-portal-logo"><?php endif; ?>
		<p class="pcov-portal-title"><?php echo esc_html( $pcov_view['definition']['payload']['title'] ); ?></p>
	</div>
	<div class="pcov-portal-account">
		<?php
		if ( $pcov_view['identity_visible'] ) :
			?>
			<span class="pcov-portal-identity"><?php echo esc_html( $pcov_view['user_name'] ); ?></span><?php endif; ?>
		<?php
		if ( null !== $pcov_view['profile_url'] ) :
			?>
			<a href="<?php echo esc_url( $pcov_view['profile_url'] ); ?>"><?php esc_html_e( 'My Profile', 'portalcove' ); ?></a><?php endif; ?>
		<a href="<?php echo esc_url( $pcov_view['logout_url'] ); ?>"><?php esc_html_e( 'Sign Out', 'portalcove' ); ?></a>
		<button type="button" class="pcov-portal-menu" data-pcov-menu aria-expanded="false" aria-controls="<?php echo esc_attr( $pcov_view['instance'] ); ?>-navigation" hidden><?php esc_html_e( 'Menu', 'portalcove' ); ?></button>
	</div>
</header>
