<?php
/**
 * Escaped typed form controls for the current authorized field.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pcov_type = $pcov_field['type'];
if ( $pcov_field['hidden'] || 'hidden' === $pcov_type ) {
	if ( ! Pcov_FieldTypes::pcov_secret( $pcov_field ) ) {
		echo '<input type="hidden" data-pcov-server-field="' . esc_attr( $pcov_field['id'] ) . '" data-pcov-config="' . esc_attr( (string) wp_json_encode( $pcov_runtime->pcov_client_field( $pcov_field ) ) ) . '" data-pcov-value="' . esc_attr( (string) wp_json_encode( $pcov_value ) ) . '">';
	}
	return;
}
$pcov_id       = $pcov_model['instance'] . $pcov_path . '-' . $pcov_field['id'];
$pcov_options  = $pcov_runtime->pcov_control_options( $pcov_field );
$pcov_disabled = $pcov_field['read_only'] || $pcov_model['preview_only'];
$pcov_multiple = in_array( $pcov_type, array( 'multiselect', 'checkbox_group' ), true );
$pcov_scalar   = is_string( $pcov_value ) || is_int( $pcov_value ) ? (string) $pcov_value : '';
$pcov_config   = $pcov_runtime->pcov_client_field( $pcov_field );
?>
<div class="pcov-form-field pcov-form-field-<?php echo esc_attr( $pcov_type ); ?> pcov-form-field-width-<?php echo esc_attr( (string) $pcov_field['layout']['width'] ); ?> <?php echo esc_attr( implode( ' ', $pcov_field['layout']['class_tokens'] ) ); ?>" data-pcov-field="<?php echo esc_attr( $pcov_field['id'] ); ?>" data-pcov-config="<?php echo esc_attr( (string) wp_json_encode( $pcov_config ) ); ?>" data-pcov-value="<?php echo esc_attr( (string) wp_json_encode( $pcov_value ) ); ?>">
	<?php if ( in_array( $pcov_type, array( 'repeat', 'table', 'address', 'qr', 'map', 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'radio', 'checkbox_group', 'pricing_choice', 'pricing_total', 'captcha', 'math_captcha' ), true ) ) : ?>
		<div class="pcov-form-field-label" id="<?php echo esc_attr( $pcov_id . '-label' ); ?>"><?php $pcov_runtime->pcov_label( $pcov_field ); ?></div>
	<?php else : ?>
		<label class="pcov-form-field-label" for="<?php echo esc_attr( $pcov_id ); ?>"><?php $pcov_runtime->pcov_label( $pcov_field ); ?></label>
	<?php endif; ?>
	<?php if ( in_array( $pcov_type, array( 'repeat', 'table' ), true ) ) : ?>
		<?php
		$pcov_children = 'table' === $pcov_type ? $pcov_options['columns'] : $pcov_options['children'];
		$pcov_rows     = is_array( $pcov_value ) ? $pcov_value : array();
		$pcov_token    = '__ROW_' . $pcov_field['id'] . '__';
		?>
		<div class="pcov-form-rows" id="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-rows="true" role="group" aria-labelledby="<?php echo esc_attr( $pcov_id . '-label' ); ?>" data-pcov-row-token="<?php echo esc_attr( $pcov_token ); ?>">
		<?php foreach ( $pcov_rows as $pcov_row_index => $pcov_row_value ) : ?>
			<fieldset class="pcov-form-row" data-pcov-row="true" data-pcov-row-id="<?php echo esc_attr( $pcov_row_value['row_id'] ?? '' ); ?>">
				<legend>
				<?php
				/* translators: %d: One-based structured row number. */
				echo esc_html( sprintf( __( 'Row %d', 'portalcove' ), $pcov_row_index + 1 ) );
				?>
				</legend>
				<?php foreach ( $pcov_children as $pcov_child ) : ?>
					<?php
					if ( isset( $pcov_model['fields'][ $pcov_child['id'] ] ) ) {
						$pcov_runtime->pcov_field( $pcov_model['fields'][ $pcov_child['id'] ], $pcov_model, $pcov_path . '-r' . $pcov_row_index, $pcov_row_value ); }
					?>
				<?php endforeach; ?>
				<button type="button" data-pcov-remove-row="true" <?php disabled( $pcov_disabled ); ?>><?php echo esc_html( $pcov_options['remove_label'] ?? __( 'Remove row', 'portalcove' ) ); ?></button>
			</fieldset>
		<?php endforeach; ?>
		</div>
		<template data-pcov-row-template="true"><fieldset class="pcov-form-row" data-pcov-row="true" data-pcov-row-id=""><legend><?php esc_html_e( 'New row', 'portalcove' ); ?></legend>
		<?php foreach ( $pcov_children as $pcov_child ) : ?>
			<?php
			if ( isset( $pcov_model['fields'][ $pcov_child['id'] ] ) ) {
				$pcov_runtime->pcov_field( $pcov_model['fields'][ $pcov_child['id'] ], $pcov_model, $pcov_path . '-' . $pcov_token, array( 'values' => array() ) ); }
			?>
		<?php endforeach; ?>
		<button type="button" data-pcov-remove-row="true" <?php disabled( $pcov_disabled ); ?>><?php echo esc_html( $pcov_options['remove_label'] ?? __( 'Remove row', 'portalcove' ) ); ?></button></fieldset></template>
		<button type="button" data-pcov-add-row="true" <?php disabled( $pcov_disabled ); ?>><?php echo esc_html( $pcov_options['add_label'] ?? __( 'Add row', 'portalcove' ) ); ?></button>
	<?php elseif ( in_array( $pcov_type, array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature' ), true ) ) : ?>
		<?php
		$pcov_adapter_model                                = $pcov_model;
		$pcov_adapter_model['values'][ $pcov_field['id'] ] = $pcov_value;
		$pcov_runtime->pcov_adapter( 'media', $pcov_field, $pcov_adapter_model, $pcov_path );
		?>
	<?php elseif ( in_array( $pcov_type, array( 'captcha', 'math_captcha' ), true ) ) : ?>
		<?php $pcov_runtime->pcov_adapter( 'captcha', $pcov_field, $pcov_model, $pcov_path ); ?>
	<?php elseif ( 'pricing_total' === $pcov_type ) : ?>
		<?php $pcov_runtime->pcov_adapter( 'pricing', $pcov_field, $pcov_model, $pcov_path ); ?>
	<?php elseif ( 'terms' === $pcov_type ) : ?>
		<div class="pcov-form-terms"><?php echo wp_kses_post( $pcov_options['text'] ); ?></div>
		<?php
		if ( '' !== ( $pcov_options['link_url'] ?? '' ) ) :
			?>
			<a href="<?php echo esc_url( $pcov_options['link_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the terms', 'portalcove' ); ?></a><?php endif; ?>
		<label class="pcov-form-choice"><input type="checkbox" id="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-input="true" aria-describedby="<?php echo esc_attr( $pcov_id . '-error' ); ?>" <?php disabled( $pcov_disabled ); ?>> <?php esc_html_e( 'I agree to these terms.', 'portalcove' ); ?></label>
	<?php elseif ( 'checkbox' === $pcov_type ) : ?>
		<label class="pcov-form-choice"><input type="checkbox" id="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-input="true" <?php checked( true === $pcov_value ); ?> <?php disabled( $pcov_disabled ); ?>> <?php echo esc_html( $pcov_options['checked_label'] ?? $pcov_field['label'] ); ?></label>
	<?php elseif ( in_array( $pcov_type, array( 'select', 'multiselect', 'radio', 'checkbox_group', 'pricing_choice' ), true ) ) : ?>
		<?php
		$pcov_choices  = 'pricing_choice' === $pcov_type ? array_map(
			static fn( array $item ): array => array(
				'value' => $item['id'],
				'label' => $item['label'],
			),
			$pcov_options['price_options']
		) : $pcov_options['choices'];
		$pcov_multiple = $pcov_multiple || ( 'pricing_choice' === $pcov_type && 'many' === $pcov_options['selection'] );
		$pcov_selected = $pcov_multiple && is_array( $pcov_value ) ? $pcov_value : array( $pcov_value );
		?>
		<?php if ( in_array( $pcov_type, array( 'select', 'multiselect' ), true ) ) : ?>
		<select id="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-input="true" 
			<?php
			if ( $pcov_multiple ) :
				?>
			multiple<?php endif; ?> <?php disabled( $pcov_disabled ); ?>>
			<?php
			if ( ! $pcov_multiple ) :
				?>
				<option value="" data-pcov-empty="true"><?php echo esc_html( $pcov_options['placeholder'] ?? __( 'Choose an option', 'portalcove' ) ); ?></option><?php endif; ?>
			<?php
			foreach ( $pcov_choices as $pcov_choice_index => $pcov_choice ) :
				?>
				<option value="<?php echo esc_attr( (string) $pcov_choice_index ); ?>" data-pcov-choice="<?php echo esc_attr( (string) wp_json_encode( $pcov_choice['value'] ) ); ?>" <?php selected( in_array( $pcov_choice['value'], $pcov_selected, true ) ); ?>><?php echo esc_html( $pcov_choice['label'] ); ?></option><?php endforeach; ?>
		</select>
		<?php else : ?>
		<div class="pcov-form-choices" id="<?php echo esc_attr( $pcov_id ); ?>" role="group" aria-label="<?php echo esc_attr( $pcov_field['label'] ); ?>">
			<?php
			foreach ( $pcov_choices as $pcov_choice_index => $pcov_choice ) :
				?>
				<label class="pcov-form-choice"><input type="<?php echo esc_attr( $pcov_multiple ? 'checkbox' : 'radio' ); ?>" name="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-input="true" data-pcov-choice="<?php echo esc_attr( (string) wp_json_encode( $pcov_choice['value'] ) ); ?>" <?php checked( in_array( $pcov_choice['value'], $pcov_selected, true ) ); ?> <?php disabled( $pcov_disabled ); ?>> <?php echo esc_html( $pcov_choice['label'] ); ?></label><?php endforeach; ?>
		</div>
		<?php endif; ?>
	<?php elseif ( in_array( $pcov_type, array( 'textarea', 'rich_text', 'teeny' ), true ) ) : ?>
		<?php
		if ( in_array( $pcov_type, array( 'rich_text', 'teeny' ), true ) && 'combined' === ( $pcov_options['editor_mode'] ?? '' ) ) :
			?>
			<div class="pcov-form-editor-modes"><button type="button" data-pcov-editor-mode="visual"><?php esc_html_e( 'Visual', 'portalcove' ); ?></button><button type="button" data-pcov-editor-mode="html"><?php esc_html_e( 'HTML', 'portalcove' ); ?></button></div><?php endif; ?>
		<?php
		if ( in_array( $pcov_type, array( 'rich_text', 'teeny' ), true ) && $pcov_options['media_controls'] ) {
			$pcov_runtime->pcov_adapter( 'rich_media', $pcov_field, $pcov_model, $pcov_path ); }
		?>
		<textarea id="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-input="true" rows="<?php echo esc_attr( (string) ( $pcov_options['rows'] ?? 6 ) ); ?>" placeholder="<?php echo esc_attr( $pcov_options['placeholder'] ?? '' ); ?>" <?php disabled( $pcov_disabled ); ?>><?php echo esc_textarea( $pcov_scalar ); ?></textarea>
	<?php elseif ( 'color' === $pcov_type && ! $pcov_options['allow_custom'] ) : ?>
		<select id="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-input="true" <?php disabled( $pcov_disabled ); ?>>
		<?php
		foreach ( $pcov_options['palette'] as $pcov_color ) :
			?>
			<option value="<?php echo esc_attr( $pcov_color ); ?>" <?php selected( $pcov_scalar, $pcov_color ); ?>><?php echo esc_html( $pcov_color ); ?></option><?php endforeach; ?></select>
	<?php elseif ( 'address' === $pcov_type ) : ?>
		<div class="pcov-form-address" id="<?php echo esc_attr( $pcov_id ); ?>">
		<?php foreach ( $pcov_options['parts'] as $pcov_part ) : ?>
			<label for="<?php echo esc_attr( $pcov_id . '-' . $pcov_part ); ?>"><?php echo esc_html( $pcov_runtime->pcov_part_label( $pcov_part ) ); ?></label>
			<?php
			if ( 'country' === $pcov_part ) :
				?>
				<?php $pcov_runtime->pcov_country( $pcov_id . '-' . $pcov_part, $pcov_value[ $pcov_part ] ?? $pcov_options['default_country'] ?? '', $pcov_options, $pcov_disabled, $pcov_part ); ?>
				<?php
else :
	?>
				<input type="text" id="<?php echo esc_attr( $pcov_id . '-' . $pcov_part ); ?>" data-pcov-part="<?php echo esc_attr( $pcov_part ); ?>" value="<?php echo esc_attr( $pcov_value[ $pcov_part ] ?? '' ); ?>" maxlength="200" <?php disabled( $pcov_disabled ); ?>><?php endif; ?>
		<?php endforeach; ?>
		</div>
	<?php elseif ( 'country' === $pcov_type ) : ?>
		<?php $pcov_runtime->pcov_country( $pcov_id, $pcov_scalar, $pcov_options, $pcov_disabled ); ?>
	<?php elseif ( 'map' === $pcov_type ) : ?>
		<?php
		if ( $pcov_options['manual_allowed'] ) :
			?>
			<label class="pcov-form-choice"><input type="checkbox" data-pcov-map-manual="true" checked <?php disabled( $pcov_disabled ); ?>> <?php esc_html_e( 'Enter the address manually', 'portalcove' ); ?></label><input type="text" id="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-part="address" value="<?php echo esc_attr( $pcov_value['address'] ?? '' ); ?>" maxlength="1000" <?php disabled( $pcov_disabled ); ?>>
			<?php
else :
	?>
			<?php $pcov_runtime->pcov_adapter( 'map', $pcov_field, $pcov_model, $pcov_path ); ?><?php endif; ?>
	<?php elseif ( 'qr' === $pcov_type ) : ?>
		<?php $pcov_runtime->pcov_qr_inputs( $pcov_field, is_array( $pcov_value ) ? $pcov_value : array(), $pcov_id, $pcov_disabled ); ?>
		<?php $pcov_runtime->pcov_adapter( 'qr', $pcov_field, $pcov_model, $pcov_path ); ?>
	<?php elseif ( 'embed' === $pcov_type ) : ?>
		<input type="url" id="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-part="url" value="<?php echo esc_attr( $pcov_value['url'] ?? '' ); ?>" maxlength="2048" <?php disabled( $pcov_disabled ); ?>>
	<?php else : ?>
		<?php
		$pcov_input_types = array(
			'email'            => 'email',
			'secondary_email'  => 'email',
			'url'              => 'url',
			'phone'            => 'tel',
			'password'         => 'password',
			'number'           => 'number',
			'range'            => 'range',
			'rating'           => 'range',
			'pricing_quantity' => 'number',
			'date'             => 'date',
			'date_of_birth'    => 'date',
			'time'             => 'time',
			'color'            => 'color',
		);
		$pcov_input_type  = $pcov_input_types[ $pcov_type ] ?? 'text';
		?>
		<input type="<?php echo esc_attr( $pcov_input_type ); ?>" id="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-input="true" value="<?php echo esc_attr( $pcov_scalar ); ?>" placeholder="<?php echo esc_attr( $pcov_options['placeholder'] ?? '' ); ?>" autocomplete="<?php echo esc_attr( 'password' === $pcov_type ? 'new-password' : ( $pcov_options['autocomplete'] ?? 'off' ) ); ?>" <?php $pcov_runtime->pcov_constraints( $pcov_type, $pcov_options ); ?> <?php disabled( $pcov_disabled ); ?>>
		<?php
		if ( in_array( $pcov_type, array( 'range', 'rating' ), true ) ) :
			?>
			<output for="<?php echo esc_attr( $pcov_id ); ?>" data-pcov-range-output="true"><?php echo esc_html( $pcov_scalar ); ?></output><?php endif; ?>
		<?php
		if ( 'password' === $pcov_type && '' !== ( $pcov_options['strength_hint'] ?? '' ) ) :
			?>
			<p class="pcov-form-help"><?php echo esc_html( $pcov_options['strength_hint'] ); ?></p><?php endif; ?>
	<?php endif; ?>
	<?php
	if ( ! $pcov_disabled && null !== $pcov_model['target']['id'] && 'terms' !== $pcov_type && 'user_pass' !== $pcov_field['binding']['key'] && ! in_array( $pcov_type, array( 'captcha', 'math_captcha', 'pricing_total' ), true ) ) :
		?>
		<button type="button" class="pcov-form-clear" data-pcov-clear="true"><?php esc_html_e( 'Clear this value', 'portalcove' ); ?></button><?php endif; ?>
	<?php
	if ( '' !== ( $pcov_field['help'] ?? '' ) ) :
		?>
		<div class="pcov-form-help"><?php echo wp_kses_post( $pcov_field['help'] ); ?></div><?php endif; ?>
	<p class="pcov-form-field-error" id="<?php echo esc_attr( $pcov_id . '-error' ); ?>" data-pcov-field-error="true" aria-live="polite"></p>
</div>
