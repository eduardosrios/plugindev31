<?php
/**
 * Renders already authorized collected details with contextual escaping.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


?>
<div class="pcov-field-output" data-pcov-form="<?php echo esc_attr( (string) $form_id ); ?>">
<dl class="pcov-field-output__details">
<?php foreach ( $rows as $pcov_row ) : ?>
<div class="pcov-field-output__entry" data-pcov-field="<?php echo esc_attr( $pcov_row['id'] ); ?>">
<dt
	<?php
	if ( ! $pcov_row['show_label'] ) :
		?>
	class="pcov-field-output__hidden-label"<?php endif; ?>><?php echo esc_html( $pcov_row['label'] ); ?></dt>
<dd><?php echo wp_kses_post( $pcov_row['before'] ); ?><?php echo wp_kses( $pcov_row['html'], Pcov_Collected_Fields::pcov_allowed_html() ); ?><?php echo wp_kses_post( $pcov_row['after'] ); ?></dd>
</div>
<?php endforeach; ?>
</dl>
</div>
