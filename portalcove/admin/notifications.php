<?php
/**
 * Owner notification template and routing controls.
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
 * $pcov_notifications_view Authorized root-provided current template/catalog/routing view.
 *
 * @since 0.1.0
 * @var array
 */
$pcov_view     = isset( $pcov_notifications_view ) && is_array( $pcov_notifications_view ) ? $pcov_notifications_view : array();
$pcov_template = $pcov_view['template'] ?? array(
	'id'       => null,
	'revision' => null,
	'payload'  => array(),
);
$pcov_payload  = $pcov_template['payload'];
$pcov_payload  = array_merge(
	array(
		'label'       => '',
		'event'       => 'content.created',
		'enabled'     => false,
		'form_ids'    => array(),
		'roles'       => array(),
		'subject'     => '',
		'body'        => '',
		'format'      => 'plain',
		'recipients'  => array(
			'to'       => array( array( 'kind' => 'subject' ) ),
			'cc'       => array(),
			'bcc'      => array(),
			'from'     => 'site',
			'reply_to' => 'subject',
		),
		'field_ids'   => array(),
		'attachments' => array(),
		'route'       => null,
	),
	$pcov_payload
);
$pcov_routing  = $pcov_view['routing'] ?? array(
	'revision' => 1,
	'values'   => array(),
);
$pcov_values   = $pcov_routing['values'];
$pcov_branding = array_merge( Pcov_NotificationTemplates::pcov_branding_defaults(), $pcov_values['branding'] ?? array() );
?>
<section class="pcov-notifications" aria-labelledby="pcov-notifications-title">
<h2 id="pcov-notifications-title"><?php esc_html_e( 'Event notifications', 'portalcove' ); ?></h2>
<p><?php esc_html_e( 'Choose transactional events, their intended recipients and the information each notice includes. Mail acceptance does not confirm inbox delivery.', 'portalcove' ); ?></p>
<?php
if ( ! empty( $pcov_view['warning'] ) ) :
	?>
	<div class="notice notice-warning"><p><?php echo esc_html( $pcov_view['warning'] ); ?></p></div><?php endif; ?>
<form data-pcov-notification-editor data-endpoint="<?php echo esc_url( $pcov_view['template_endpoint'] ?? '' ); ?>" data-nonce="<?php echo esc_attr( $pcov_view['nonce'] ?? '' ); ?>" data-template-id="<?php echo esc_attr( (string) ( $pcov_template['id'] ?? 0 ) ); ?>" data-revision="<?php echo esc_attr( (string) ( $pcov_template['revision'] ?? 0 ) ); ?>">
	<h3><?php esc_html_e( 'Notification content', 'portalcove' ); ?></h3>
	<p><label><?php esc_html_e( 'Template name', 'portalcove' ); ?><input type="text" name="label" class="regular-text" maxlength="200" required value="<?php echo esc_attr( $pcov_payload['label'] ); ?>"></label></p>
	<p><label><input type="checkbox" name="enabled" <?php checked( $pcov_payload['enabled'] ); ?>><?php esc_html_e( 'Enable this template', 'portalcove' ); ?></label></p>
	<p><label><?php esc_html_e( 'Event', 'portalcove' ); ?><select name="event">
	<?php
	foreach ( Pcov_NotificationTemplates::pcov_events() as $pcov_event => $pcov_label ) :
		?>
		<option value="<?php echo esc_attr( $pcov_event ); ?>" <?php selected( $pcov_payload['event'], $pcov_event ); ?>><?php echo esc_html( $pcov_label ); ?></option><?php endforeach; ?></select></label></p>
	<p><label><?php esc_html_e( 'Forms — leave empty for all permitted forms', 'portalcove' ); ?><select name="form_ids" multiple>
	<?php
	foreach ( $pcov_view['forms'] ?? array() as $pcov_option ) :
		?>
		<option value="<?php echo esc_attr( (string) $pcov_option['id'] ); ?>" <?php selected( in_array( $pcov_option['id'], $pcov_payload['form_ids'], true ) ); ?>><?php echo esc_html( $pcov_option['label'] ); ?></option><?php endforeach; ?></select></label></p>
	<p><label><?php esc_html_e( 'Subject roles — leave empty for any permitted subject', 'portalcove' ); ?><select name="roles" multiple>
	<?php
	foreach ( $pcov_view['roles'] ?? array() as $pcov_key => $pcov_label ) :
		?>
		<option value="<?php echo esc_attr( $pcov_key ); ?>" <?php selected( in_array( $pcov_key, $pcov_payload['roles'], true ) ); ?>><?php echo esc_html( $pcov_label ); ?></option><?php endforeach; ?></select></label></p>
	<?php
	foreach ( array(
		'to'  => __( 'To', 'portalcove' ),
		'cc'  => __( 'CC', 'portalcove' ),
		'bcc' => __( 'BCC', 'portalcove' ),
	) as $pcov_channel => $pcov_label ) :
		?>
	<p><label><?php echo esc_html( $pcov_label ); ?><select name="<?php echo esc_attr( $pcov_channel ); ?>" multiple <?php echo 'to' === $pcov_channel ? 'required' : ''; ?>>
	<option value="subject" 
		<?php
		selected(
			in_array( array( 'kind' => 'subject' ), $pcov_payload['recipients'][ $pcov_channel ], true ) || in_array(
				array(
					'kind' => 'subject',
					'id'   => null,
				),
				$pcov_payload['recipients'][ $pcov_channel ],
				true
			)
		);
		?>
							><?php esc_html_e( 'Author or account subject', 'portalcove' ); ?></option>
					<?php
					foreach ( $pcov_view['users'] ?? array() as $pcov_option ) :
						?>
						<option value="user:<?php echo esc_attr( (string) $pcov_option['id'] ); ?>" 
						<?php
						selected(
							in_array(
								array(
									'kind' => 'user',
									'id'   => $pcov_option['id'],
								),
								$pcov_payload['recipients'][ $pcov_channel ],
								true
							)
						);
						?>
						><?php echo esc_html( $pcov_option['label'] ); ?></option><?php endforeach; ?>
					<?php
					foreach ( $pcov_view['roles'] ?? array() as $pcov_key => $pcov_role_label ) :
						?>
						<option value="role:<?php echo esc_attr( $pcov_key ); ?>" 
						<?php
						selected(
							in_array(
								array(
									'kind' => 'role',
									'id'   => $pcov_key,
								),
								$pcov_payload['recipients'][ $pcov_channel ],
								true
							)
						);
						?>
						>
						<?php
						/* translators: %s: Current saved WordPress role label. */
							echo esc_html( sprintf( __( 'Role: %s', 'portalcove' ), $pcov_role_label ) );
						?>
							</option><?php endforeach; ?>
					<?php
					foreach ( $pcov_values['approved_addresses'] ?? array() as $pcov_key => $pcov_address ) :
						?>
						<option value="configured:<?php echo esc_attr( $pcov_key ); ?>" 
						<?php
						selected(
							in_array(
								array(
									'kind' => 'configured',
									'id'   => $pcov_key,
								),
								$pcov_payload['recipients'][ $pcov_channel ],
								true
							)
						);
						?>
						><?php echo esc_html( $pcov_key . ' — ' . $pcov_address ); ?></option><?php endforeach; ?>
	</select></label></p><?php endforeach; ?>
<fieldset><legend><?php esc_html_e( 'Optional topic routing', 'portalcove' ); ?></legend>
<p><?php esc_html_e( 'Use one saved choice field to send this template only for matching topics. Recipients remain the approved choices above; submitted addresses never become recipients.', 'portalcove' ); ?></p>
<p><label><?php esc_html_e( 'Choice field', 'portalcove' ); ?><select name="route_field"><option value=""><?php esc_html_e( 'Every permitted submission', 'portalcove' ); ?></option>
<?php
foreach ( $pcov_view['route_fields'] ?? array() as $pcov_option ) :
	?>
	<option value="<?php echo esc_attr( $pcov_option['id'] ); ?>" <?php selected( $pcov_payload['route']['field_id'] ?? '', $pcov_option['id'] ); ?>><?php echo esc_html( $pcov_option['label'] ); ?></option><?php endforeach; ?></select></label></p>
<p><label><?php esc_html_e( 'Matching choices', 'portalcove' ); ?><select name="route_values" multiple>
<?php
foreach ( $pcov_view['route_fields'] ?? array() as $pcov_option ) :
	?>
	<?php
	foreach ( $pcov_option['choices'] as $pcov_choice ) :
		?>
	<option data-pcov-route-field="<?php echo esc_attr( $pcov_option['id'] ); ?>" value="<?php echo esc_attr( $pcov_choice['value'] ); ?>" <?php selected( ( $pcov_payload['route']['field_id'] ?? '' ) === $pcov_option['id'] && in_array( $pcov_choice['value'], $pcov_payload['route']['choice_values'] ?? array(), true ) ); ?>><?php echo esc_html( $pcov_choice['label'] ); ?></option><?php endforeach; ?><?php endforeach; ?></select></label></p>
</fieldset>
	<p><?php esc_html_e( 'From uses the site sender below. Recipient roles expand to current users; private values must be permitted for every To, CC and BCC recipient.', 'portalcove' ); ?></p>
	<p><label><?php esc_html_e( 'Reply-To', 'portalcove' ); ?><select name="reply_to"><option value="subject" <?php selected( $pcov_payload['recipients']['reply_to'], 'subject' ); ?>><?php esc_html_e( 'Submitter', 'portalcove' ); ?></option><option value="site" <?php selected( $pcov_payload['recipients']['reply_to'], 'site' ); ?>><?php esc_html_e( 'Site sender', 'portalcove' ); ?></option><option value="none" <?php selected( $pcov_payload['recipients']['reply_to'], 'none' ); ?>><?php esc_html_e( 'No Reply-To header', 'portalcove' ); ?></option></select></label></p>
	<p><label><?php esc_html_e( 'Format', 'portalcove' ); ?><select name="format"><option value="plain" <?php selected( $pcov_payload['format'], 'plain' ); ?>><?php esc_html_e( 'Plain text', 'portalcove' ); ?></option><option value="html" <?php selected( $pcov_payload['format'], 'html' ); ?>><?php esc_html_e( 'Simple HTML', 'portalcove' ); ?></option></select></label></p>
	<p><label><?php esc_html_e( 'Subject', 'portalcove' ); ?><input type="text" name="subject" class="large-text" maxlength="250" required value="<?php echo esc_attr( $pcov_payload['subject'] ); ?>"></label></p>
	<p><label><?php esc_html_e( 'Message', 'portalcove' ); ?><textarea name="body" class="large-text" rows="12" maxlength="65536" required><?php echo esc_textarea( $pcov_payload['body'] ); ?></textarea></label></p>
	<p><label><?php esc_html_e( 'Include custom fields', 'portalcove' ); ?><select name="field_ids" multiple>
	<?php
	foreach ( $pcov_view['fields'] ?? array() as $pcov_option ) :
		?>
		<option value="<?php echo esc_attr( $pcov_option['id'] ); ?>" <?php selected( in_array( $pcov_option['id'], $pcov_payload['field_ids'], true ) ); ?>><?php echo esc_html( $pcov_option['label'] ); ?></option><?php endforeach; ?></select></label></p>
	<p><label><?php esc_html_e( 'Insert a placeholder into the message', 'portalcove' ); ?><select name="placeholder"><option value=""><?php esc_html_e( 'Choose a placeholder', 'portalcove' ); ?></option>
	<?php
	foreach ( Pcov_NotificationTemplates::pcov_tokens( $pcov_payload['event'], $pcov_payload['field_ids'] ) as $pcov_token ) :
		?>
		<option value="<?php echo esc_attr( $pcov_token ); ?>"><?php echo esc_html( '{{' . $pcov_token . '}}' ); ?></option><?php endforeach; ?></select></label><button type="button" data-pcov-insert-token class="button"><?php esc_html_e( 'Insert', 'portalcove' ); ?></button></p>
	<p><?php esc_html_e( 'Action links are available only for password reset or email verification. Passwords, private uploads and unrelated profile fields are excluded.', 'portalcove' ); ?></p>
	<fieldset><legend><?php esc_html_e( 'Optional authorized PDF attachments', 'portalcove' ); ?></legend>
	<?php
	foreach ( array(
		'submission_receipt'  => __( 'Submission receipt', 'portalcove' ),
		'transaction_invoice' => __( 'Transaction invoice', 'portalcove' ),
	) as $pcov_key => $pcov_label ) :
		?>
		<label><input type="checkbox" name="attachments" value="<?php echo esc_attr( $pcov_key ); ?>" <?php checked( in_array( $pcov_key, $pcov_payload['attachments'], true ) ); ?>><?php echo esc_html( $pcov_label ); ?></label> <?php endforeach; ?></fieldset>
	<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save template', 'portalcove' ); ?></button></p><p role="status" aria-live="polite" data-pcov-notification-status></p>
</form>
<form data-pcov-notification-routing data-endpoint="<?php echo esc_url( $pcov_view['routing_endpoint'] ?? '' ); ?>" data-nonce="<?php echo esc_attr( $pcov_view['nonce'] ?? '' ); ?>" data-revision="<?php echo esc_attr( (string) $pcov_routing['revision'] ); ?>">
	<h3><?php esc_html_e( 'Event routing and sender', 'portalcove' ); ?></h3><p><?php esc_html_e( 'Save content templates first, then choose the templates each enabled event should use. Disabled events send nothing.', 'portalcove' ); ?></p>
	<p><label><?php esc_html_e( 'Site From address', 'portalcove' ); ?><input type="email" name="site_from" class="regular-text" required value="<?php echo esc_attr( $pcov_values['site_from'] ?? get_option( 'admin_email' ) ); ?>"></label></p>
	<p><label><?php esc_html_e( 'Sender name', 'portalcove' ); ?><input type="text" name="site_from_name" class="regular-text" maxlength="200" value="<?php echo esc_attr( $pcov_values['site_from_name'] ?? get_bloginfo( 'name' ) ); ?>"></label></p>
<fieldset><legend><?php esc_html_e( 'HTML email appearance', 'portalcove' ); ?></legend>
<p><label><input type="checkbox" name="branding_enabled" <?php checked( $pcov_branding['enabled'] ); ?>><?php esc_html_e( 'Apply the shared appearance to HTML notifications', 'portalcove' ); ?></label></p>
<p><?php esc_html_e( 'Plain text emails keep their text format. Choose a public header image from the permitted media list; private uploads cannot be included.', 'portalcove' ); ?></p>
<p><label><?php esc_html_e( 'Header image', 'portalcove' ); ?><select name="header_image_id"><option value="0"><?php esc_html_e( 'No image', 'portalcove' ); ?></option>
<?php
foreach ( $pcov_view['public_images'] ?? array() as $pcov_option ) :
	?>
	<option value="<?php echo esc_attr( (string) $pcov_option['id'] ); ?>" <?php selected( $pcov_branding['header_image_id'], $pcov_option['id'] ); ?>><?php echo esc_html( $pcov_option['label'] ); ?></option><?php endforeach; ?></select></label></p>
<p><label><?php esc_html_e( 'Header text', 'portalcove' ); ?><input type="text" name="header_text" class="regular-text" maxlength="1000" value="<?php echo esc_attr( $pcov_branding['header_text'] ); ?>"></label></p>
<p><label><?php esc_html_e( 'Footer text', 'portalcove' ); ?><textarea name="footer_text" class="large-text" rows="3" maxlength="1000"><?php echo esc_textarea( $pcov_branding['footer_text'] ); ?></textarea></label></p>
<?php
foreach ( array(
	'base_color'            => __( 'Base color', 'portalcove' ),
	'background_color'      => __( 'Background color', 'portalcove' ),
	'body_background_color' => __( 'Body background color', 'portalcove' ),
	'body_text_color'       => __( 'Body text color', 'portalcove' ),
) as $pcov_key => $pcov_label ) :
	?>
<p><label><?php echo esc_html( $pcov_label ); ?><input type="color" name="<?php echo esc_attr( $pcov_key ); ?>" value="<?php echo esc_attr( $pcov_branding[ $pcov_key ] ); ?>"></label></p>
<?php endforeach; ?>
</fieldset>
	<p><label><?php esc_html_e( 'Approved addresses — one label: address per line', 'portalcove' ); ?><textarea name="approved_addresses" class="large-text" rows="4">
	<?php
	foreach ( $pcov_values['approved_addresses'] ?? array() as $pcov_key => $pcov_email ) {
		echo esc_textarea( $pcov_key . ': ' . $pcov_email . "\n" );
	}
	?>
	</textarea></label></p>
	<?php
	foreach ( Pcov_NotificationTemplates::pcov_events() as $pcov_event => $pcov_label ) :
		$pcov_event_config = $pcov_values['events'][ $pcov_event ] ?? array(
			'enabled'      => false,
			'template_ids' => array(),
		);
		?>
	<fieldset data-pcov-event="<?php echo esc_attr( $pcov_event ); ?>"><legend><?php echo esc_html( $pcov_label ); ?></legend><label><input type="checkbox" name="event_enabled" <?php checked( $pcov_event_config['enabled'] ); ?>><?php esc_html_e( 'Enable this event', 'portalcove' ); ?></label><label><?php esc_html_e( 'Templates', 'portalcove' ); ?><select name="template_ids" multiple>
		<?php
		foreach ( $pcov_view['templates'] ?? array() as $pcov_option ) :
			if ( $pcov_event !== $pcov_option['event'] ) {
				continue;
			}
			?>
		<option value="<?php echo esc_attr( (string) $pcov_option['id'] ); ?>" <?php selected( in_array( $pcov_option['id'], $pcov_event_config['template_ids'], true ) ); ?>><?php echo esc_html( $pcov_option['label'] ); ?></option><?php endforeach; ?></select></label></fieldset><?php endforeach; ?>
	<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save routing', 'portalcove' ); ?></button></p><p role="status" aria-live="polite" data-pcov-notification-status></p>
</form>
</section>
