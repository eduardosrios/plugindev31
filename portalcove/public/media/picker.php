<?php
/**
 * Saved-field media controls; configuration is prepared by Pcov_MediaPicker.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
if ( ! isset( $pcov_picker ) || ! is_array( $pcov_picker ) ) {
	return; }
?>
<div class="pcov-media" id="<?php echo esc_attr( $pcov_picker['id'] ); ?>" data-pcov-media data-pcov-config="<?php echo esc_attr( (string) wp_json_encode( $pcov_picker['config'] ) ); ?>" 
<?php
if ( $pcov_picker['readonly'] ) {
	echo 'data-pcov-readonly'; }
?>
>
	<div class="pcov-media-heading"><span class="pcov-media-label"><?php echo esc_html( $pcov_picker['label'] ); ?></span><span data-pcov-media-count></span></div>
	<div class="pcov-media-selected" data-pcov-media-selected></div>
	<?php if ( ! $pcov_picker['readonly'] ) : ?>
		<?php if ( $pcov_picker['signature'] ) : ?>
			<p class="pcov-media-hint" id="<?php echo esc_attr( $pcov_picker['id'] . '-help' ); ?>"><?php esc_html_e( 'Draw your signature, then choose Use signature. This captures an image only.', 'portalcove' ); ?></p>
			<canvas class="pcov-media-signature" data-pcov-signature width="<?php echo esc_attr( (string) ( $pcov_picker['config']['options']['width'] ?? 600 ) ); ?>" height="<?php echo esc_attr( (string) ( $pcov_picker['config']['options']['height'] ?? 200 ) ); ?>" tabindex="0" aria-label="<?php esc_attr_e( 'Signature drawing area', 'portalcove' ); ?>" aria-describedby="<?php echo esc_attr( $pcov_picker['id'] . '-help' ); ?>"></canvas>
			<div class="pcov-media-actions"><button type="button" data-pcov-signature-clear><?php esc_html_e( 'Clear drawing', 'portalcove' ); ?></button><button type="button" class="pcov-media-primary" data-pcov-signature-use><?php esc_html_e( 'Use signature', 'portalcove' ); ?></button></div>
		<?php else : ?>
			<div class="pcov-media-actions"><button type="button" class="pcov-media-primary" data-pcov-media-open aria-expanded="false" aria-controls="<?php echo esc_attr( $pcov_picker['id'] . '-panel' ); ?>"><?php esc_html_e( 'Choose files', 'portalcove' ); ?></button><label class="pcov-media-upload"><?php esc_html_e( 'Upload files', 'portalcove' ); ?><input type="file" data-pcov-media-upload 
			<?php
			if ( ! in_array( $pcov_picker['config']['type'], array( 'image', 'avatar', 'profile_photo', 'cover_photo' ), true ) && 1 !== ( $pcov_picker['config']['options']['max_items'] ?? null ) ) {
				echo 'multiple'; }
			?>
			<?php
			if ( true === ( $pcov_picker['config']['options']['capture'] ?? false ) ) {
				echo 'capture="environment" accept="image/*"'; }
			?>
></label></div>
			<section class="pcov-media-panel" id="<?php echo esc_attr( $pcov_picker['id'] . '-panel' ); ?>" data-pcov-media-panel hidden aria-label="<?php esc_attr_e( 'Choose files', 'portalcove' ); ?>">
				<div class="pcov-media-filters">
				<?php
				if ( isset( $pcov_picker['config']['endpoints']['library'] ) ) :
					?>
					<label><?php esc_html_e( 'Source', 'portalcove' ); ?><select data-pcov-media-source><option value="private"><?php esc_html_e( 'My uploads', 'portalcove' ); ?></option><option value="library"><?php esc_html_e( 'Media library', 'portalcove' ); ?></option></select></label><?php endif; ?><label><?php esc_html_e( 'Search files', 'portalcove' ); ?><input type="search" data-pcov-media-search maxlength="100"></label><label><?php esc_html_e( 'File type', 'portalcove' ); ?><select data-pcov-media-filter><option value="all"><?php esc_html_e( 'All files', 'portalcove' ); ?></option><option value="image"><?php esc_html_e( 'Images', 'portalcove' ); ?></option><option value="audio"><?php esc_html_e( 'Audio', 'portalcove' ); ?></option><option value="video"><?php esc_html_e( 'Video', 'portalcove' ); ?></option><option value="application/pdf"><?php esc_html_e( 'PDF documents', 'portalcove' ); ?></option></select></label></div>
				<div class="pcov-media-grid" data-pcov-media-grid></div><div class="pcov-media-actions"><button type="button" data-pcov-media-more hidden><?php esc_html_e( 'Load more', 'portalcove' ); ?></button><button type="button" data-pcov-media-close><?php esc_html_e( 'Done', 'portalcove' ); ?></button></div>
			</section>
		<?php endif; ?>
	<?php endif; ?>
	<progress class="pcov-media-progress" data-pcov-media-progress max="100" value="0" hidden aria-label="<?php esc_attr_e( 'File upload progress', 'portalcove' ); ?>"></progress>
	<p class="pcov-media-status" data-pcov-media-status role="status" aria-live="polite" tabindex="-1"></p>
</div>
