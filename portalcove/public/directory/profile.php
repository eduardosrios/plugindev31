<?php
/**
 * Current public profile layout, tabs and reusable native mini components.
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
 * Renders a scoped public profile and its actual selected tab.
 *
 * @since 0.1.0
 * @param array $model Current authorized display model.
 * @param array $view Trusted same-origin back/tab/page URLs and optional actual owner editor.
 * @return string Escaped original responsive public profile markup.
 */
function pcov_directory_profile_view( array $model, array $view ): string {
	$profile  = $model['profile'];
	$instance = wp_unique_id( 'pcov-public-profile-' );
	ob_start();
	?>
	<section class="pcov-public-profile pcov-public-profile--<?php echo esc_attr( $model['layout'] ); ?>" id="<?php echo esc_attr( $instance ); ?>" aria-label="<?php echo esc_attr( $profile['name'] ); ?>">
		<?php
		if ( is_string( $view['back_url'] ?? null ) && Pcov_Context::pcov_local_url( $view['back_url'] ) ) :
			?>
			<a class="pcov-public-profile__back" href="<?php echo esc_url( $view['back_url'] ); ?>"><?php echo esc_html__( 'Back to directory', 'portalcove' ); ?></a><?php endif; ?>
		<?php
		if ( isset( $profile['fields'][ $model['cover_field_id'] ] ) ) :
			?>
			<div class="pcov-public-profile__cover"><?php pcov_directory_field_view( $profile['fields'][ $model['cover_field_id'] ], $model['bio_length'] ); ?></div><?php endif; ?>
		<header class="pcov-public-profile__heading">
			<div class="pcov-public-profile__avatar pcov-public-profile__avatar--<?php echo esc_attr( $model['avatar_shape'] ); ?>" style="--pcov-avatar-size:<?php echo esc_attr( (string) $model['avatar_size'] ); ?>px">
			<?php if ( isset( $profile['fields'][ $model['avatar_field_id'] ] ) && array() !== $profile['fields'][ $model['avatar_field_id'] ]['value'] ) : ?>
				<?php pcov_directory_field_view( $profile['fields'][ $model['avatar_field_id'] ], $model['bio_length'] ); ?>
				<?php
			else :
				?>
				<span aria-hidden="true"><?php echo esc_html( mb_substr( $profile['name'], 0, 1 ) ); ?></span><?php endif; ?>
			</div><div><p class="pcov-public-profile__eyebrow"><?php echo esc_html__( 'Public Profile', 'portalcove' ); ?></p><h2><?php echo esc_html( $profile['name'] ); ?></h2></div>
			<?php
			foreach ( $model['actions'] as $action ) :
				?>
				<a class="pcov-public-profile__action" href="<?php echo esc_url( $action['url'] ); ?>"><?php echo esc_html( $action['label'] ); ?></a><?php endforeach; ?>
		</header>
		<nav class="pcov-public-profile__tabs" aria-label="<?php echo esc_attr__( 'Profile sections', 'portalcove' ); ?>">
		<?php foreach ( $profile['tabs'] as $tab ) : ?>
			<?php $tab_url = isset( $view['tab_url'] ) && is_callable( $view['tab_url'] ) ? $view['tab_url']( $tab['id'] ) : ''; ?>
			<?php
			if ( is_string( $tab_url ) && Pcov_Context::pcov_local_url( $tab_url ) ) :
				?>
				<a href="<?php echo esc_url( $tab_url ); ?>" 
				<?php
				if ( $tab['id'] === $model['tab']['id'] ) {
								echo 'aria-current="page"'; }
				?>
><?php echo esc_html( $tab['label'] ); ?></a><?php endif; ?>
		<?php endforeach; ?>
		</nav>
		<section class="pcov-public-profile__content" aria-labelledby="<?php echo esc_attr( $instance . '-section' ); ?>"><h3 id="<?php echo esc_attr( $instance . '-section' ); ?>"><?php echo esc_html( $model['tab']['label'] ); ?></h3>
		<?php
		if ( array() === $model['rows'] ) :
			?>
			<p><?php echo esc_html__( 'There are no public details in this section.', 'portalcove' ); ?></p><?php endif; ?>
		<?php foreach ( $model['rows'] as $row ) : ?>
			<?php
			if ( isset( $row['type'], $row['value'] ) ) :
				?>
				<dl class="pcov-public-profile__field"><dt><?php echo esc_html( $row['label'] ); ?></dt><dd><?php pcov_directory_field_view( $row, $model['bio_length'] ); ?></dd></dl>
				<?php
			else :
				?>
				<article class="pcov-public-profile__entry"><h4><a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['title'] ); ?></a></h4>
				<?php
				if ( isset( $row['action'] ) ) :
					?>
					<p><?php echo esc_html( 'created' === $row['action'] ? __( 'Created this content', 'portalcove' ) : __( 'Edited this content', 'portalcove' ) ); ?></p><?php endif; ?>
				<?php
				if ( isset( $row['text'] ) ) :
					?>
					<p><?php echo esc_html( $row['text'] ); ?></p><?php endif; ?>
				<time datetime="<?php echo esc_attr( str_replace( ' ', 'T', $row['time'] ) . 'Z' ); ?>"><?php echo esc_html( get_date_from_gmt( $row['time'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></time>
			</article><?php endif; ?>
		<?php endforeach; ?>
		<?php pcov_directory_pagination_view( $model['page'], $model['total_pages'], $view['page_url'] ?? null ); ?>
		</section>
		<?php if ( $model['owner_images'] && is_string( $view['owner_editor'] ?? null ) && '' !== $view['owner_editor'] ) : ?>
			<section class="pcov-public-profile__owner" data-pcov-directory-owner data-pcov-directory-config="<?php echo esc_attr( (string) wp_json_encode( $view['owner_config'] ?? array() ) ); ?>"><h3><?php echo esc_html__( 'Edit your profile images', 'portalcove' ); ?></h3><p><?php echo esc_html__( 'Choose, crop or rotate your avatar and cover, then save your profile to apply the changes.', 'portalcove' ); ?></p>
			<?php echo wp_kses( $view['owner_editor'], Pcov_Shell::pcov_allowed_html() ); ?>
			</section>
		<?php endif; ?>
	</section>
	<?php
	return (string) ob_get_clean();
}
