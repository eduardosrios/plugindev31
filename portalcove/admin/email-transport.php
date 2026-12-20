<?php
/**
 * Owner email delivery settings within the shared PortalCove settings frame.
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
 * Root-provided authorized view and finite save/test actions, never credentials.
 *
 * @since 0.1.0
 * @var array $pcov_email_transport_view
 */
$pcov_view          = isset( $pcov_email_transport_view ) && is_array( $pcov_email_transport_view ) ? $pcov_email_transport_view : array();
$pcov_configuration = $pcov_view['configuration'] ?? Pcov_NativeMail::pcov_defaults();
$pcov_presence      = $pcov_view['secret_configured'] ?? array();
$pcov_save_ready    = ! empty( $pcov_view['save_url'] ) && ! empty( $pcov_view['save_nonce'] );
$pcov_test_ready    = ! empty( $pcov_view['test_url'] ) && ! empty( $pcov_view['test_nonce'] ) && ! empty( $pcov_view['test_operation_id'] );
?>
<section class="pcov-email-transport" aria-labelledby="pcov-email-transport-title">
<h2 id="pcov-email-transport-title"><?php esc_html_e( 'Email delivery', 'portalcove' ); ?></h2>
<p><?php esc_html_e( 'Choose how PortalCove sends its transactional notices. WordPress mail is the default. SMTP presets apply only to PortalCove messages.', 'portalcove' ); ?></p>
<?php if ( ! empty( $pcov_view['status']['message'] ) ) : ?>
	<div class="notice notice-warning"><p><?php echo esc_html( $pcov_view['status']['message'] ); ?></p></div>
<?php endif; ?>
<?php if ( ! empty( $pcov_view['feedback'] ) ) : ?>
	<p role="status" aria-live="polite"><?php echo esc_html( $pcov_view['feedback'] ); ?></p>
<?php endif; ?>
<?php if ( ! $pcov_save_ready ) : ?>
	<p><?php esc_html_e( 'Email delivery settings are unavailable until the protected settings connection is ready.', 'portalcove' ); ?></p>
<?php endif; ?>
<form method="post" action="<?php echo esc_url( $pcov_view['save_url'] ?? '' ); ?>" autocomplete="off">
	<input type="hidden" name="action" value="pcov_email_transport_save">
	<input type="hidden" name="_pcov_email_transport_nonce" value="<?php echo esc_attr( $pcov_view['save_nonce'] ?? '' ); ?>">
	<input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) ( $pcov_view['revision'] ?? 0 ) ); ?>">
	<fieldset <?php disabled( ! $pcov_save_ready ); ?>>
	<legend><?php esc_html_e( 'Delivery method', 'portalcove' ); ?></legend>
	<p><label><input type="checkbox" name="configuration[enabled]" value="1" <?php checked( $pcov_configuration['enabled'] ); ?>><?php esc_html_e( 'Enable PortalCove email delivery', 'portalcove' ); ?></label></p>
	<p><label><?php esc_html_e( 'Send with', 'portalcove' ); ?><select name="configuration[mode]">
	<?php
	foreach ( array(
		'native'   => __( 'WordPress mail', 'portalcove' ),
		'local'    => __( 'Local SMTP relay', 'portalcove' ),
		'sendgrid' => 'SendGrid SMTP',
		'ses'      => 'Amazon SES SMTP',
	) as $pcov_mode => $pcov_label ) :
		?>
		<option value="<?php echo esc_attr( $pcov_mode ); ?>" <?php selected( $pcov_configuration['mode'], $pcov_mode ); ?>><?php echo esc_html( $pcov_label ); ?></option>
	<?php endforeach; ?>
	</select></label></p>
	<p><?php esc_html_e( 'Turning delivery off sends no PortalCove notices. Choose WordPress mail to keep your existing site mail configuration and extensions.', 'portalcove' ); ?></p>
	<p><?php esc_html_e( 'From address, sender name and reply rules use the saved notification settings. Verify the sender with your SMTP provider before testing.', 'portalcove' ); ?>
	<?php
	if ( ! empty( $pcov_view['notifications_url'] ) ) :
		?>
		<a href="<?php echo esc_url( $pcov_view['notifications_url'] ); ?>"><?php esc_html_e( 'Notification sender settings', 'portalcove' ); ?></a><?php endif; ?></p>
	<fieldset><legend><?php esc_html_e( 'Local SMTP relay', 'portalcove' ); ?></legend>
	<p><label><?php esc_html_e( 'Local server address', 'portalcove' ); ?><input class="regular-text" type="text" name="configuration[local][host]" value="<?php echo esc_attr( $pcov_configuration['local']['host'] ); ?>" maxlength="45" required></label></p>
	<p><?php esc_html_e( 'Use 127.0.0.1, [::1], or an exact private IPv4 address. Plain connections are allowed only on loopback. Private-network connections require a valid TLS certificate.', 'portalcove' ); ?></p>
	<p><label><?php esc_html_e( 'Port', 'portalcove' ); ?><input type="number" name="configuration[local][port]" min="1" max="65535" required value="<?php echo esc_attr( (string) $pcov_configuration['local']['port'] ); ?>"></label></p>
	<p><label><?php esc_html_e( 'Connection security', 'portalcove' ); ?><select name="configuration[local][encryption]">
	<?php
	foreach ( array(
		'none'     => __( 'None — loopback only', 'portalcove' ),
		'starttls' => 'STARTTLS',
		'smtps'    => __( 'TLS from connection start', 'portalcove' ),
	) as $pcov_key => $pcov_label ) :
		?>
		<option value="<?php echo esc_attr( $pcov_key ); ?>" <?php selected( $pcov_configuration['local']['encryption'], $pcov_key ); ?>><?php echo esc_html( $pcov_label ); ?></option>
	<?php endforeach; ?>
	</select></label></p>
	<p><label><input type="checkbox" name="configuration[local][auth]" value="1" <?php checked( $pcov_configuration['local']['auth'] ); ?>><?php esc_html_e( 'This relay requires SMTP authentication', 'portalcove' ); ?></label></p>
	</fieldset>
	<fieldset><legend><?php esc_html_e( 'SendGrid SMTP', 'portalcove' ); ?></legend>
	<p><?php esc_html_e( 'Server: smtp.sendgrid.net. Username: apikey. Use an issued API key with Mail Send access as the password and a verified sender.', 'portalcove' ); ?></p>
	<p><label><?php esc_html_e( 'Port', 'portalcove' ); ?><select name="configuration[sendgrid][port]">
	<?php foreach ( array( 587, 2525, 25, 465 ) as $pcov_port ) : ?>
		<option value="<?php echo esc_attr( (string) $pcov_port ); ?>" <?php selected( $pcov_configuration['sendgrid']['port'], $pcov_port ); ?>><?php echo esc_html( (string) $pcov_port ); ?></option>
	<?php endforeach; ?></select></label></p>
	<p><label><?php esc_html_e( 'Connection security', 'portalcove' ); ?><select name="configuration[sendgrid][encryption]"><option value="starttls" <?php selected( $pcov_configuration['sendgrid']['encryption'], 'starttls' ); ?>>STARTTLS</option><option value="smtps" <?php selected( $pcov_configuration['sendgrid']['encryption'], 'smtps' ); ?>><?php esc_html_e( 'TLS from connection start', 'portalcove' ); ?></option></select></label></p>
	<p><?php esc_html_e( 'Use STARTTLS with ports 25, 587 or 2525. Port 465 requires TLS from connection start.', 'portalcove' ); ?></p>
	</fieldset>
	<fieldset><legend><?php esc_html_e( 'Amazon SES SMTP', 'portalcove' ); ?></legend>
	<p><?php esc_html_e( 'Use issued SMTP credentials for the selected region. AWS access keys are not SMTP credentials. Verify the sender in that region; sandbox accounts also require verified recipients.', 'portalcove' ); ?></p>
	<p><label><?php esc_html_e( 'Region', 'portalcove' ); ?><select name="configuration[ses][region]">
	<?php foreach ( Pcov_SesSmtp::pcov_regions() as $pcov_region ) : ?>
		<option value="<?php echo esc_attr( $pcov_region ); ?>" <?php selected( $pcov_configuration['ses']['region'], $pcov_region ); ?>><?php echo esc_html( $pcov_region ); ?></option>
	<?php endforeach; ?></select></label></p>
	<p><?php esc_html_e( 'Server: email-smtp.REGION.amazonaws.com, using the selected region above.', 'portalcove' ); ?></p>
	<p><label><?php esc_html_e( 'Port', 'portalcove' ); ?><select name="configuration[ses][port]">
	<?php foreach ( array( 587, 2587, 25, 465, 2465 ) as $pcov_port ) : ?>
		<option value="<?php echo esc_attr( (string) $pcov_port ); ?>" <?php selected( $pcov_configuration['ses']['port'], $pcov_port ); ?>><?php echo esc_html( (string) $pcov_port ); ?></option>
	<?php endforeach; ?></select></label></p>
	<p><label><?php esc_html_e( 'Connection security', 'portalcove' ); ?><select name="configuration[ses][encryption]"><option value="starttls" <?php selected( $pcov_configuration['ses']['encryption'], 'starttls' ); ?>>STARTTLS</option><option value="smtps" <?php selected( $pcov_configuration['ses']['encryption'], 'smtps' ); ?>><?php esc_html_e( 'TLS from connection start', 'portalcove' ); ?></option></select></label></p>
	<p><?php esc_html_e( 'Use STARTTLS with ports 25, 587 or 2587. Ports 465 and 2465 require TLS from connection start.', 'portalcove' ); ?></p>
	</fieldset>
	<fieldset><legend><?php esc_html_e( 'Protected SMTP access', 'portalcove' ); ?></legend>
	<p><?php esc_html_e( 'Leave a credential blank to keep its saved value. Enter a replacement or explicitly remove it. Saved credentials are never displayed.', 'portalcove' ); ?></p>
	<?php
	foreach ( array(
		'smtp_local_username'    => __( 'Local relay username', 'portalcove' ),
		'smtp_local_password'    => __( 'Local relay password', 'portalcove' ),
		'smtp_sendgrid_password' => __( 'SendGrid API key', 'portalcove' ),
		'smtp_ses_username'      => __( 'Amazon SES SMTP username', 'portalcove' ),
		'smtp_ses_password'      => __( 'Amazon SES SMTP password', 'portalcove' ),
	) as $pcov_key => $pcov_label ) :
		?>
		<p><label><?php echo esc_html( $pcov_label ); ?><input type="password" name="secret_updates[<?php echo esc_attr( $pcov_key ); ?>]" value="" maxlength="4096" class="regular-text" autocomplete="new-password"></label>
		<span><?php echo esc_html( ! empty( $pcov_presence[ $pcov_key ] ) ? __( 'Saved', 'portalcove' ) : __( 'Not configured', 'portalcove' ) ); ?></span>
		<label><input type="checkbox" name="clear_secrets[]" value="<?php echo esc_attr( $pcov_key ); ?>"><?php esc_html_e( 'Remove saved value', 'portalcove' ); ?></label></p>
	<?php endforeach; ?>
	</fieldset>
	<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save email delivery', 'portalcove' ); ?></button></p>
	</fieldset>
</form>
<h3><?php esc_html_e( 'Test saved delivery settings', 'portalcove' ); ?></h3>
<p><?php esc_html_e( 'Save changes first. A successful handoff confirms only acceptance by the selected mail transport. Check the recipient inbox separately. An uncertain result must be reviewed before sending another test.', 'portalcove' ); ?></p>
<?php
if ( ! $pcov_test_ready ) :
	?>
	<p><?php esc_html_e( 'Test delivery is unavailable until the protected test connection is ready.', 'portalcove' ); ?></p><?php endif; ?>
<form method="post" action="<?php echo esc_url( $pcov_view['test_url'] ?? '' ); ?>">
	<input type="hidden" name="action" value="pcov_email_transport_test">
	<input type="hidden" name="_pcov_email_transport_nonce" value="<?php echo esc_attr( $pcov_view['test_nonce'] ?? '' ); ?>">
	<input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) ( $pcov_view['revision'] ?? 0 ) ); ?>">
	<input type="hidden" name="operation_id" value="<?php echo esc_attr( $pcov_view['test_operation_id'] ?? '' ); ?>">
	<fieldset <?php disabled( ! $pcov_test_ready ); ?>><legend><?php esc_html_e( 'Send one test message', 'portalcove' ); ?></legend>
	<p><label><?php esc_html_e( 'Test recipient', 'portalcove' ); ?><input type="email" name="recipient" class="regular-text" maxlength="254" required autocomplete="email"></label></p>
	<p><button type="submit" class="button"><?php esc_html_e( 'Send test email', 'portalcove' ); ?></button></p>
	</fieldset>
</form>
</section>
