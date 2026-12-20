<?php
/**
 * Shared plugin-owned admin header and actual link navigation.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
?>
<div class="wrap pcov-admin">
<header class="pcov-admin__header">
	<div class="pcov-admin__brand">
	<img class="pcov-admin__logo" src="<?php echo esc_url( $pcov_view['logo_url'] ); ?>" width="48" height="48" alt="" aria-hidden="true">
	<div><p class="pcov-admin__brand-title"><?php esc_html_e( 'PortalCove', 'portalcove' ); ?></p><p class="pcov-admin__subtitle"><?php esc_html_e( 'Frontend administration and user dashboards', 'portalcove' ); ?></p></div>
	</div>
	<div class="pcov-admin__header-actions">
	<a class="pcov-admin__header-link" href="<?php echo esc_url( $pcov_view['docs_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Docs', 'portalcove' ); ?><span class="screen-reader-text"><?php esc_html_e( ' (opens in a new tab)', 'portalcove' ); ?></span></a>
	<a class="pcov-admin__header-link" href="<?php echo esc_url( $pcov_view['support_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'portalcove' ); ?><span class="screen-reader-text"><?php esc_html_e( ' (opens in a new tab)', 'portalcove' ); ?></span></a>
	</div>
</header>
<nav class="pcov-admin__navigation" aria-label="<?php esc_attr_e( 'PortalCove pages', 'portalcove' ); ?>">
	<?php foreach ( $pcov_view['navigation'] as $pcov_key => $pcov_item ) : ?>
	<a href="<?php echo esc_url( $pcov_item['url'] ); ?>"
		<?php
		if ( $pcov_view['key'] === $pcov_key ) :
			?>
		aria-current="page"<?php endif; ?>
		<?php
		if ( $pcov_item['external'] ) :
			?>
		target="_blank" rel="noopener noreferrer"<?php endif; ?>><?php echo esc_html( $pcov_item['label'] ); ?>
		<?php
		if ( $pcov_item['external'] ) :
			?>
	<span class="screen-reader-text"><?php esc_html_e( ' (opens in a new tab)', 'portalcove' ); ?></span><?php endif; ?></a>
	<?php endforeach; ?>
</nav>
<main class="pcov-admin__content" id="pcov-admin-content">
	<h1><?php echo esc_html( $pcov_view['title'] ); ?></h1>
	<?php
	if ( $pcov_view['saved'] && in_array( $pcov_view['key'], array( 'settings', 'advanced' ), true ) ) :
		?>
		<div class="pcov-admin__notice" role="status"><p><?php esc_html_e( 'Settings saved.', 'portalcove' ); ?></p></div><?php endif; ?>
	<?php $pcov_render(); ?>
</main>
<footer class="pcov-admin__footer"><small><?php esc_html_e( 'Dashboard icon by HAJICON on', 'portalcove' ); ?> <a href="https://www.flaticon.com/free-icon/dashboard_12727830" target="_blank" rel="noopener noreferrer">Flaticon</a>.</small></footer>
</div>
