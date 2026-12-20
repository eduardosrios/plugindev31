<?php
/**
 * One isolated authorized form with real controls and safe transport hints.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pcov_form_ui      = $pcov_form_model['form']['schema']['ui'];
$pcov_submit_label = null === $pcov_form_model['target']['id'] ? ( $pcov_form_ui['create_submit_label'] ?? $pcov_form_ui['submit_label'] ) : ( $pcov_form_ui['update_submit_label'] ?? $pcov_form_ui['submit_label'] );
$pcov_form_steps   = $pcov_form_model['form']['schema']['steps'];
$pcov_form_config  = array(
	'guest'                => isset( $pcov_form_model['guest_identity'] ),
	'inline_field_id'      => $pcov_form_model['inline_field_id'] ?? null,
	'form_id'              => $pcov_form_model['form']['form_id'],
	'form_revision'        => $pcov_form_model['form']['revision'],
	'target'               => $pcov_form_model['target'],
	'transport'            => $pcov_form_model['transport'],
	'progress_transport'   => $pcov_form_model['progress_transport'],
	'preview_transport'    => $pcov_form_model['preview_transport'],
	'refresh_transport'    => $pcov_form_model['refresh_transport'],
	'success_action'       => $pcov_form_ui['success_action'] ?? 'retain',
	'success_redirect_url' => $pcov_form_model['success_redirect_url'],
	'placement_key'        => $pcov_form_model['placement_key'],
	'preview_only'         => $pcov_form_model['preview_only'],
	'multi_step'           => $pcov_form_ui['multi_step'],
	'progress_style'       => $pcov_form_ui['progress'],
	'order'                => $pcov_form_model['compiled']['order'],
	'parents'              => $pcov_form_model['compiled']['parents'],
	'ancestors'            => $pcov_form_model['compiled']['ancestors'],
	'messages'             => array(
		'reload'          => __( 'Your submission was saved. Reload this form to continue editing.', 'portalcove' ),
		'private_image'   => __( 'Private image', 'portalcove' ),
		'private_file'    => __( 'Private file', 'portalcove' ),
		'required'        => __( 'Complete this field to continue.', 'portalcove' ),
		'invalid'         => __( 'Check this value and try again.', 'portalcove' ),
		'review'          => __( 'Check the highlighted fields.', 'portalcove' ),
		'working'         => __( 'Saving your submission…', 'portalcove' ),
		'saved'           => ( '' !== ( $pcov_form_ui['success_message'] ?? '' ) ? $pcov_form_ui['success_message'] : __( 'Your submission was saved.', 'portalcove' ) ),
		'draft'           => isset( $pcov_form_model['guest_identity'] ) ? __( 'Your draft was saved. You can continue editing in this private session.', 'portalcove' ) : __( 'Your draft was saved. Open it from your dashboard to continue editing.', 'portalcove' ),
		'network'         => __( 'The result could not be confirmed. Keep this page open and choose Retry to check the same submission.', 'portalcove' ),
		'retry'           => __( 'Retry', 'portalcove' ),
		'changed'         => __( 'This form or item changed. Keep your input, then reload before submitting.', 'portalcove' ),
		'unavailable'     => __( 'A required control is not available yet. Please try again after setup.', 'portalcove' ),
		'progress_saved'  => __( 'Unfinished progress saved.', 'portalcove' ),
		'progress_failed' => __( 'Unfinished progress was not saved. Keep this page open.', 'portalcove' ),
		'preview'         => __( 'Text preview', 'portalcove' ),
		'rows'            => __( 'Use the allowed number of rows.', 'portalcove' ),
	),
);
?>
<form class="pcov-form pcov-form-style-<?php echo esc_attr( $pcov_form_ui['theme_style'] ); ?>" id="<?php echo esc_attr( $pcov_form_model['instance'] ); ?>" data-pcov-form="true" novalidate>
	<div hidden data-pcov-form-config="<?php echo esc_attr( (string) wp_json_encode( $pcov_form_config ) ); ?>"></div>
	<header class="pcov-form-header"><h2><?php echo esc_html( $pcov_form_model['title'] ); ?></h2>
	<?php
	if ( '' !== $pcov_form_model['description'] ) :
		?>
		<p><?php echo esc_html( $pcov_form_model['description'] ); ?></p><?php endif; ?></header>
	<?php
	if ( isset( $pcov_form_model['guest_identity'] ) ) {
		pcov_render_guest_identity( $pcov_form_model['guest_identity']['view'] );
		echo wp_kses( $pcov_form_model['guest_identity']['challenge']['html'], Pcov_FormRuntime::pcov_allowed_html() );
	}
	?>
	<div class="pcov-form-feedback" role="status" aria-live="polite" tabindex="-1" data-pcov-feedback="true"></div>
	<?php if ( 'none' !== $pcov_form_ui['progress']['kind'] && $pcov_form_ui['multi_step'] ) : ?>
	<nav class="pcov-form-progress pcov-form-progress-<?php echo esc_attr( $pcov_form_ui['progress']['kind'] ); ?>" aria-label="<?php esc_attr_e( 'Form progress', 'portalcove' ); ?>">
		<?php
		if ( 'bar' === $pcov_form_ui['progress']['kind'] ) :
			?>
			<progress value="0" max="<?php echo esc_attr( (string) count( $pcov_form_steps ) ); ?>" data-pcov-progress="true"><?php esc_html_e( 'Form progress', 'portalcove' ); ?></progress><?php endif; ?>
		<ol>
		<?php
		foreach ( $pcov_form_steps as $pcov_form_step_index => $pcov_form_step ) :
			?>
			<li><button type="button" data-pcov-step-link="<?php echo esc_attr( (string) $pcov_form_step_index ); ?>" disabled><?php echo esc_html( $pcov_form_ui['progress']['show_titles'] ? $pcov_form_step['label'] : (string) ( $pcov_form_step_index + 1 ) ); ?></button></li><?php endforeach; ?></ol>
	</nav>
	<?php endif; ?>
	<div class="pcov-form-body" data-pcov-fields="true">
	<?php foreach ( $pcov_form_steps as $pcov_form_step_index => $pcov_form_step ) : ?>
		<section class="pcov-form-step" data-pcov-step="<?php echo esc_attr( (string) $pcov_form_step_index ); ?>" data-pcov-condition="<?php echo esc_attr( (string) wp_json_encode( $pcov_form_step['condition'] ) ); ?>" aria-labelledby="<?php echo esc_attr( $pcov_form_model['instance'] . '-step-' . $pcov_form_step_index ); ?>">
			<h3 id="<?php echo esc_attr( $pcov_form_model['instance'] . '-step-' . $pcov_form_step_index ); ?>" tabindex="-1"><?php echo esc_html( $pcov_form_step['label'] ); ?></h3>
			<?php $pcov_form_runtime->pcov_nodes( $pcov_form_step['children'], $pcov_form_model ); ?>
		</section>
	<?php endforeach; ?>
	</div>
	<?php if ( ! $pcov_form_model['preview_only'] ) : ?>
		<div class="pcov-form-actions">
			<button type="button" data-pcov-previous="true" hidden><?php echo esc_html( $pcov_form_ui['previous_label'] ); ?></button>
			<button type="button" data-pcov-next="true" hidden><?php echo esc_html( $pcov_form_ui['next_label'] ); ?></button>
			<?php if ( ! isset( $pcov_form_model['inline_field_id'] ) ) : ?>
			<button type="button" data-pcov-preview-toggle="true" disabled><?php esc_html_e( 'Preview', 'portalcove' ); ?></button>
				<?php if ( 'user' !== $pcov_form_model['target']['kind'] ) : ?>
				<button type="button" data-pcov-draft="true" disabled><?php esc_html_e( 'Save Draft', 'portalcove' ); ?></button>
			<?php endif; ?>
			<?php endif; ?>
			<button type="submit" class="pcov-form-primary" data-pcov-submit="true" disabled><?php echo esc_html( $pcov_submit_label ); ?></button>
		</div>
		<?php
		if ( array() !== $pcov_form_model['progress_transport'] ) :
			?>
			<div class="pcov-form-retention">
			<?php if ( ! isset( $pcov_form_model['guest_identity'] ) ) : ?>
				<label><input type="checkbox" data-pcov-remember="true"> <?php esc_html_e( 'Keep unfinished progress for up to 7 days on this account.', 'portalcove' ); ?></label>
			<?php endif; ?>
			<p data-pcov-progress-feedback="true" role="status" aria-live="polite"><?php echo esc_html( isset( $pcov_form_model['guest_identity'] ) ? __( 'Unfinished progress lasts only while this private guest session remains open. Passwords and verification answers are never saved.', 'portalcove' ) : __( 'Unfinished progress normally expires after 20 minutes. Passwords and verification answers are never saved.', 'portalcove' ) ); ?></p></div><?php endif; ?>
	<?php endif; ?>
	<aside class="pcov-form-preview" data-pcov-preview="true" hidden aria-label="<?php esc_attr_e( 'Submission preview', 'portalcove' ); ?>"><h3><?php esc_html_e( 'Text preview', 'portalcove' ); ?></h3><p><?php esc_html_e( 'Preview of supported content. Your site theme may display it differently.', 'portalcove' ); ?></p><div data-pcov-preview-content="true"></div></aside>
	<p data-pcov-js-required><?php esc_html_e( 'Enable JavaScript to use the form steps, file controls and safe submission.', 'portalcove' ); ?></p>
</form>
