<?php
/**
 * Authorized portal frame with contained and canvas layouts.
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
 * @var array $pcov_view Trusted shell rendering model.
 */
$pcov_instance   = $pcov_view['instance'];
$pcov_definition = $pcov_view['definition'];
$pcov_payload    = $pcov_definition['payload'];
?>
<section id="<?php echo esc_attr( $pcov_instance ); ?>" class="pcov-portal pcov-portal-<?php echo esc_attr( $pcov_payload['shell'] ); ?> pcov-portal-<?php echo esc_attr( $pcov_payload['layout'] ); ?><?php echo $pcov_view['appearance']['use_gradient'] ? ' pcov-portal-gradient' : ''; ?>" style="<?php echo esc_attr( $pcov_view['style'] ); ?>" data-pcov-portal data-dashboard="<?php echo esc_attr( (string) $pcov_definition['id'] ); ?>" data-current-url="<?php echo esc_url( $pcov_view['current_url'] ); ?>" data-fragment-url="<?php echo esc_url( $pcov_view['fragment_url'] ); ?>" data-nonce="<?php echo esc_attr( $pcov_view['nonce'] ); ?>" data-loading-text="<?php esc_attr_e( 'Loading destination…', 'portalcove' ); ?>" data-error-text="<?php esc_attr_e( 'This destination could not load. Use its link to open it normally.', 'portalcove' ); ?>">
	<a class="pcov-portal-skip" href="#<?php echo esc_attr( $pcov_instance ); ?>-content"><?php esc_html_e( 'Skip to content', 'portalcove' ); ?></a>
	<?php require PCOV_PATH . 'public/partials/header.php'; ?>
	<div class="pcov-portal-workspace">
		<button type="button" class="pcov-portal-backdrop" data-pcov-close hidden tabindex="-1" aria-label="<?php esc_attr_e( 'Close navigation', 'portalcove' ); ?>"></button>
		<nav id="<?php echo esc_attr( $pcov_instance ); ?>-navigation" class="pcov-portal-navigation" aria-label="<?php esc_attr_e( 'Portal navigation', 'portalcove' ); ?>" data-pcov-drawer>
			<button type="button" class="pcov-portal-close" data-pcov-close hidden><?php esc_html_e( 'Close Menu', 'portalcove' ); ?></button>
			<ul>
			<?php foreach ( $pcov_view['items'] as $pcov_item ) : ?>
				<li><a href="<?php echo esc_url( $pcov_item['url'] ); ?>" data-pcov-item="<?php echo esc_attr( $pcov_item['id'] ); ?>"
				<?php
				if ( $pcov_item['local_panel'] ) :
					?>
					data-pcov-panel-link<?php endif; ?>
					<?php
					if ( $pcov_item['id'] === $pcov_view['context']['panel'] ) :
						?>
					aria-current="page"<?php endif; ?>
					<?php
					if ( $pcov_item['new_tab'] ) :
						?>
	target="_blank" rel="noopener noreferrer"<?php endif; ?>><?php echo esc_html( $pcov_item['label'] ); ?></a></li>
			<?php endforeach; ?>
			</ul>
			<div class="pcov-portal-navigation-account">
				<?php
				if ( null !== $pcov_view['profile_url'] ) :
					?>
					<a href="<?php echo esc_url( $pcov_view['profile_url'] ); ?>"><?php esc_html_e( 'My Profile', 'portalcove' ); ?></a><?php endif; ?>
				<a href="<?php echo esc_url( $pcov_view['logout_url'] ); ?>"><?php esc_html_e( 'Sign Out', 'portalcove' ); ?></a>
			</div>
		</nav>
		<div class="pcov-portal-main">
			<p class="pcov-portal-status" role="status" aria-live="polite" data-pcov-navigation-status></p>
			<div id="<?php echo esc_attr( $pcov_instance ); ?>-content" class="pcov-portal-content" tabindex="-1" data-pcov-panel-content>
				<h1 data-pcov-panel-title><?php echo esc_html( $pcov_view['resolved']['panel']['label'] ?? $pcov_payload['title'] ); ?></h1>
				<div data-pcov-panel-body>
				<?php
				echo wp_kses( $pcov_view['content'], Pcov_Shell::pcov_allowed_html() );
				?>
				</div>
			</div>
		</div>
	</div>
</section>
