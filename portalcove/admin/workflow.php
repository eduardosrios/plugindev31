<?php
/**
 * Configured content workflow settings rendered by the authorized admin controller.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pcov_workflow_model    = isset( $pcov_workflow_model ) && is_array( $pcov_workflow_model ) ? $pcov_workflow_model : array();
$pcov_workflow_values   = $pcov_workflow_model['values'] ?? array();
$pcov_workflow_action   = $pcov_workflow_model['action_url'] ?? '';
$pcov_workflow_statuses = $pcov_workflow_model['statuses'] ?? array(
	'draft'   => __( 'Draft', 'portalcove' ),
	'pending' => __( 'Pending review', 'portalcove' ),
);
?>
<section class="pcov-workflow" aria-labelledby="pcov-workflow-heading">
	<h2 id="pcov-workflow-heading"><?php esc_html_e( 'Content workflow', 'portalcove' ); ?></h2>
	<p><?php esc_html_e( 'Choose how this form handles review, publication dates, discussion and posting limits. Native permissions still apply.', 'portalcove' ); ?></p>
	<?php if ( '' === $pcov_workflow_action ) : ?>
		<p role="status"><?php esc_html_e( 'Select a saved content form to configure its workflow.', 'portalcove' ); ?></p>
	<?php else : ?>
	<form action="<?php echo esc_url( $pcov_workflow_action ); ?>" method="post">
		<?php wp_nonce_field( 'pcov_workflow_save_' . (int) $pcov_workflow_model['form_id'] ); ?>
		<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $pcov_workflow_model['form_id'] ); ?>">
		<input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) $pcov_workflow_model['revision'] ); ?>">
		<fieldset>
			<legend><?php esc_html_e( 'Review and publication', 'portalcove' ); ?></legend>
			<?php
			foreach ( array(
				'create_status' => __( 'New submissions', 'portalcove' ),
				'update_status' => __( 'Updated submissions', 'portalcove' ),
			) as $pcov_workflow_key => $pcov_workflow_label ) :
				?>
				<p><label for="pcov-<?php echo esc_attr( $pcov_workflow_key ); ?>"><?php echo esc_html( $pcov_workflow_label ); ?></label>
				<select id="pcov-<?php echo esc_attr( $pcov_workflow_key ); ?>" name="workflow[<?php echo esc_attr( $pcov_workflow_key ); ?>]">
						<?php
						if ( 'update_status' === $pcov_workflow_key ) :
							?>
							<option value="preserve" <?php selected( $pcov_workflow_values[ $pcov_workflow_key ] ?? 'preserve', 'preserve' ); ?>><?php esc_html_e( 'Keep current status', 'portalcove' ); ?></option><?php endif; ?>
						<?php foreach ( $pcov_workflow_statuses as $pcov_workflow_status => $pcov_workflow_status_label ) : ?>
					<option value="<?php echo esc_attr( $pcov_workflow_status ); ?>" <?php selected( $pcov_workflow_values[ $pcov_workflow_key ] ?? 'pending', $pcov_workflow_status ); ?>><?php echo esc_html( $pcov_workflow_status_label ); ?></option>
					<?php endforeach; ?>
				</select></p>
			<?php endforeach; ?>
			<fieldset><legend><?php esc_html_e( 'Available content actions', 'portalcove' ); ?></legend>
			<?php foreach ( $pcov_workflow_statuses as $pcov_workflow_status => $pcov_workflow_status_label ) : ?>
				<label><input type="checkbox" name="workflow[allowed_statuses][]" value="<?php echo esc_attr( $pcov_workflow_status ); ?>" <?php checked( in_array( $pcov_workflow_status, $pcov_workflow_values['allowed_statuses'] ?? array( 'draft', 'pending' ), true ) ); ?>> <?php echo esc_html( $pcov_workflow_status_label ); ?></label>
			<?php endforeach; ?>
			</fieldset>
			<fieldset><legend><?php esc_html_e( 'Required publication conditions', 'portalcove' ); ?></legend>
			<?php
			foreach ( array(
				'payment'            => __( 'Eligible paid access', 'portalcove' ),
				'account_approval'   => __( 'Account approval', 'portalcove' ),
				'email_verification' => __( 'Email verification', 'portalcove' ),
			) as $pcov_workflow_key => $pcov_workflow_label ) :
				?>
				<p><label><input type="checkbox" name="workflow[gates][<?php echo esc_attr( $pcov_workflow_key ); ?>]" value="1" <?php checked( $pcov_workflow_values['gates'][ $pcov_workflow_key ] ?? false ); ?>> <?php echo esc_html( $pcov_workflow_label ); ?></label></p>
			<?php endforeach; ?>
			</fieldset>
			<p><label><input type="checkbox" name="workflow[review_required]" value="1" <?php checked( $pcov_workflow_values['review_required'] ?? false ); ?>> <?php esc_html_e( 'Require reviewer approval before publication', 'portalcove' ); ?></label></p>
			<p><label for="pcov-approved-threshold"><?php esc_html_e( 'Approved contributions before trusted publication', 'portalcove' ); ?></label>
			<input id="pcov-approved-threshold" type="number" min="0" name="workflow[trusted_after_approved]" value="<?php echo esc_attr( null === ( $pcov_workflow_values['trusted_after_approved'] ?? null ) ? '' : (string) $pcov_workflow_values['trusted_after_approved'] ); ?>">
			<span><?php esc_html_e( 'Leave empty to keep the review requirement. This does not grant a publishing capability.', 'portalcove' ); ?></span></p>
			<p><label for="pcov-comments"><?php esc_html_e( 'Discussion', 'portalcove' ); ?></label><select id="pcov-comments" name="workflow[comments]">
			<?php
			foreach ( array(
				'inherit' => __( 'Inherit site settings', 'portalcove' ),
				'open'    => __( 'Allow comments', 'portalcove' ),
				'closed'  => __( 'Disable comments', 'portalcove' ),
				'user'    => __( 'Let an authorized author choose', 'portalcove' ),
			) as $pcov_workflow_key => $pcov_workflow_label ) :
				?>
				<option value="<?php echo esc_attr( $pcov_workflow_key ); ?>" <?php selected( $pcov_workflow_values['comments'] ?? 'inherit', $pcov_workflow_key ); ?>><?php echo esc_html( $pcov_workflow_label ); ?></option>
			<?php endforeach; ?></select></p>
		</fieldset>
		<fieldset><legend><?php esc_html_e( 'Availability', 'portalcove' ); ?></legend>
			<p><?php esc_html_e( 'Leave both dates empty for an open form. Dates use the site timezone. The closing time is exclusive.', 'portalcove' ); ?></p>
			<?php
			foreach ( array(
				'starts_at' => __( 'Accept submissions from', 'portalcove' ),
				'ends_at'   => __( 'Stop accepting submissions at', 'portalcove' ),
			) as $pcov_workflow_key => $pcov_workflow_label ) :
				?>
			<p><label for="pcov-<?php echo esc_attr( $pcov_workflow_key ); ?>"><?php echo esc_html( $pcov_workflow_label ); ?></label><input id="pcov-<?php echo esc_attr( $pcov_workflow_key ); ?>" type="text" placeholder="YYYY-MM-DD HH:MM:SS" name="workflow[availability][<?php echo esc_attr( $pcov_workflow_key ); ?>]" value="<?php echo esc_attr( $pcov_workflow_values['availability'][ $pcov_workflow_key ] ?? '' ); ?>"></p>
			<?php endforeach; ?>
		</fieldset>
		<fieldset><legend><?php esc_html_e( 'Publication dates', 'portalcove' ); ?></legend>
			<p><label for="pcov-schedule-mode"><?php esc_html_e( 'Date source', 'portalcove' ); ?></label><select id="pcov-schedule-mode" name="workflow[schedule][mode]">
			<?php
			foreach ( array(
				'ordinary' => __( 'Ordinary submission date', 'portalcove' ),
				'fixed'    => __( 'Fixed date', 'portalcove' ),
				'user'     => __( 'Authorized author choice', 'portalcove' ),
			) as $pcov_workflow_key => $pcov_workflow_label ) :
				?>
			<option value="<?php echo esc_attr( $pcov_workflow_key ); ?>" <?php selected( $pcov_workflow_values['schedule']['mode'] ?? 'ordinary', $pcov_workflow_key ); ?>><?php echo esc_html( $pcov_workflow_label ); ?></option>
			<?php endforeach; ?></select></p>
			<p><label for="pcov-fixed-date"><?php esc_html_e( 'Fixed publication date', 'portalcove' ); ?></label><input id="pcov-fixed-date" type="text" placeholder="YYYY-MM-DD HH:MM:SS" name="workflow[schedule][at]" value="<?php echo esc_attr( $pcov_workflow_values['schedule']['at'] ?? '' ); ?>"></p>
			<p><label><input type="checkbox" name="workflow[schedule][allow_backdate]" value="1" <?php checked( $pcov_workflow_values['schedule']['allow_backdate'] ?? false ); ?>> <?php esc_html_e( 'Permit authorized backdating', 'portalcove' ); ?></label></p>
		</fieldset>
		<fieldset><legend><?php esc_html_e( 'Content expiry', 'portalcove' ); ?></legend>
			<p><label><input type="checkbox" name="workflow[expiry][enabled]" value="1" <?php checked( $pcov_workflow_values['expiry']['enabled'] ?? false ); ?>> <?php esc_html_e( 'Enable content expiry', 'portalcove' ); ?></label></p>
			<p><label for="pcov-expiry-mode"><?php esc_html_e( 'Expiry source', 'portalcove' ); ?></label><select id="pcov-expiry-mode" name="workflow[expiry][mode]">
			<?php
			foreach ( array(
				'duration' => __( 'Form duration', 'portalcove' ),
				'fixed'    => __( 'Fixed date', 'portalcove' ),
				'user'     => __( 'Authorized author choice', 'portalcove' ),
				'plan'     => __( 'Current plan expiry', 'portalcove' ),
			) as $pcov_workflow_key => $pcov_workflow_label ) :
				?>
			<option value="<?php echo esc_attr( $pcov_workflow_key ); ?>" <?php selected( $pcov_workflow_values['expiry']['mode'] ?? 'duration', $pcov_workflow_key ); ?>><?php echo esc_html( $pcov_workflow_label ); ?></option>
			<?php endforeach; ?></select></p>
			<p><label for="pcov-expiry-seconds"><?php esc_html_e( 'Duration in seconds', 'portalcove' ); ?></label><input id="pcov-expiry-seconds" type="number" min="0" name="workflow[expiry][seconds]" value="<?php echo esc_attr( (string) ( $pcov_workflow_values['expiry']['seconds'] ?? 0 ) ); ?>"> <?php esc_html_e( 'Zero disables duration-based expiry.', 'portalcove' ); ?></p>
			<p><label for="pcov-expiry-date"><?php esc_html_e( 'Fixed expiry date', 'portalcove' ); ?></label><input id="pcov-expiry-date" type="text" placeholder="YYYY-MM-DD HH:MM:SS" name="workflow[expiry][at]" value="<?php echo esc_attr( $pcov_workflow_values['expiry']['at'] ?? '' ); ?>"></p>
			<p><label for="pcov-expiry-field"><?php esc_html_e( 'Author expiry date field', 'portalcove' ); ?></label><select id="pcov-expiry-field" name="workflow[expiry][field_id]">
				<option value=""><?php esc_html_e( 'Choose a date field', 'portalcove' ); ?></option>
				<?php foreach ( $pcov_workflow_model['expiry_fields'] ?? array() as $pcov_workflow_key => $pcov_workflow_label ) : ?>
				<option value="<?php echo esc_attr( $pcov_workflow_key ); ?>" <?php selected( $pcov_workflow_values['expiry']['field_id'] ?? '', $pcov_workflow_key ); ?>><?php echo esc_html( $pcov_workflow_label ); ?></option>
				<?php endforeach; ?>
			</select></p>
			<p><label for="pcov-expiry-status"><?php esc_html_e( 'Status after expiry', 'portalcove' ); ?></label><select id="pcov-expiry-status" name="workflow[expiry][status]">
			<?php
			foreach ( array(
				'draft'   => __( 'Draft', 'portalcove' ),
				'pending' => __( 'Pending review', 'portalcove' ),
				'private' => __( 'Private', 'portalcove' ),
				'trash'   => __( 'Trash', 'portalcove' ),
			) as $pcov_workflow_key => $pcov_workflow_label ) :
				?>
			<option value="<?php echo esc_attr( $pcov_workflow_key ); ?>" <?php selected( $pcov_workflow_values['expiry']['status'] ?? 'draft', $pcov_workflow_key ); ?>><?php echo esc_html( $pcov_workflow_label ); ?></option>
			<?php endforeach; ?></select></p>
			<p><label><input type="checkbox" name="workflow[expiry][keep_published]" value="1" <?php checked( $pcov_workflow_values['expiry']['keep_published'] ?? false ); ?>> <?php esc_html_e( 'Keep content published at expiry', 'portalcove' ); ?></label></p>
			<p><label><input type="checkbox" name="workflow[expiry][notify_author]" value="1" <?php checked( $pcov_workflow_values['expiry']['notify_author'] ?? false ); ?>> <?php esc_html_e( 'Notify the author after expiry', 'portalcove' ); ?></label></p>
		</fieldset>
		<fieldset><legend><?php esc_html_e( 'Edit locks', 'portalcove' ); ?></legend>
			<p><label><input type="checkbox" name="workflow[locks][enabled]" value="1" <?php checked( $pcov_workflow_values['locks']['enabled'] ?? false ); ?>> <?php esc_html_e( 'Enable configured edit locks', 'portalcove' ); ?></label></p>
			<?php
			foreach ( array(
				'users' => __( 'Locked author IDs', 'portalcove' ),
				'posts' => __( 'Locked content IDs', 'portalcove' ),
			) as $pcov_workflow_key => $pcov_workflow_label ) :
				?>
			<p><label for="pcov-lock-<?php echo esc_attr( $pcov_workflow_key ); ?>"><?php echo esc_html( $pcov_workflow_label ); ?></label><input id="pcov-lock-<?php echo esc_attr( $pcov_workflow_key ); ?>" type="text" name="workflow[locks][<?php echo esc_attr( $pcov_workflow_key ); ?>]" value="<?php echo esc_attr( implode( ', ', $pcov_workflow_values['locks'][ $pcov_workflow_key ] ?? array() ) ); ?>"> <?php esc_html_e( 'Separate positive IDs with commas. An empty list adds no manual locks.', 'portalcove' ); ?></p>
			<?php endforeach; ?>
			<p><label for="pcov-lock-hours"><?php esc_html_e( 'Stop editing after this many hours', 'portalcove' ); ?></label><input id="pcov-lock-hours" type="number" min="0" name="workflow[locks][after_hours]" value="<?php echo esc_attr( (string) ( $pcov_workflow_values['locks']['after_hours'] ?? 0 ) ); ?>"> <?php esc_html_e( 'Zero leaves the elapsed-time lock off. A configured administrator can release a content lock.', 'portalcove' ); ?></p>
		</fieldset>
		<fieldset><legend><?php esc_html_e( 'Posting allowances', 'portalcove' ); ?></legend>
			<p><?php esc_html_e( 'An empty allowance is unlimited. Zero blocks a new accepted submission in its eligible bucket. Each rule is checked independently.', 'portalcove' ); ?></p>
			<?php
			$pcov_workflow_limits = $pcov_workflow_values['limits'] ?? array(
				array(
					'id'     => 'user_hour',
					'scope'  => 'user',
					'window' => 'hour',
					'limit'  => null,
				),
				array(
					'id'     => 'user_day',
					'scope'  => 'user',
					'window' => 'day',
					'limit'  => null,
				),
				array(
					'id'     => 'user_lifetime',
					'scope'  => 'user',
					'window' => 'lifetime',
					'limit'  => null,
				),
				array(
					'id'     => 'role_day',
					'scope'  => 'role',
					'window' => 'day',
					'limit'  => null,
				),
				array(
					'id'     => 'form_day',
					'scope'  => 'form',
					'window' => 'day',
					'limit'  => null,
				),
				array(
					'id'     => 'plan_period',
					'scope'  => 'plan',
					'window' => 'period',
					'limit'  => null,
				),
			);
			?>
			<table class="widefat"><thead><tr><th scope="col"><?php esc_html_e( 'Rule', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Scope', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Window', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Allowance', 'portalcove' ); ?></th></tr></thead><tbody>
			<?php foreach ( $pcov_workflow_limits as $pcov_workflow_index => $pcov_workflow_rule ) : ?>
			<tr>
				<td><input aria-label="<?php esc_attr_e( 'Rule ID', 'portalcove' ); ?>" name="workflow[limits][<?php echo esc_attr( (string) $pcov_workflow_index ); ?>][id]" value="<?php echo esc_attr( $pcov_workflow_rule['id'] ); ?>"></td>
				<?php
				foreach ( array(
					'scope'  => array(
						'user' => __( 'Author', 'portalcove' ),
						'role' => __( 'Role', 'portalcove' ),
						'form' => __( 'Whole form', 'portalcove' ),
						'plan' => __( 'Plan', 'portalcove' ),
					),
					'window' => array(
						'hour'     => __( 'Hourly', 'portalcove' ),
						'day'      => __( 'Daily', 'portalcove' ),
						'lifetime' => __( 'Lifetime', 'portalcove' ),
						'period'   => __( 'Eligible plan period', 'portalcove' ),
					),
				) as $pcov_workflow_key => $pcov_workflow_options ) :
					?>
				<td><select aria-label="<?php echo esc_attr( 'scope' === $pcov_workflow_key ? __( 'Allowance scope', 'portalcove' ) : __( 'Allowance window', 'portalcove' ) ); ?>" name="workflow[limits][<?php echo esc_attr( (string) $pcov_workflow_index ); ?>][<?php echo esc_attr( $pcov_workflow_key ); ?>]">
											<?php foreach ( $pcov_workflow_options as $pcov_workflow_option => $pcov_workflow_label ) : ?>
				<option value="<?php echo esc_attr( $pcov_workflow_option ); ?>" <?php selected( $pcov_workflow_rule[ $pcov_workflow_key ], $pcov_workflow_option ); ?>><?php echo esc_html( $pcov_workflow_label ); ?></option>
				<?php endforeach; ?></select></td>
				<?php endforeach; ?>
				<td><input aria-label="<?php esc_attr_e( 'Maximum accepted submissions', 'portalcove' ); ?>" type="number" min="0" name="workflow[limits][<?php echo esc_attr( (string) $pcov_workflow_index ); ?>][limit]" value="<?php echo esc_attr( null === $pcov_workflow_rule['limit'] ? '' : (string) $pcov_workflow_rule['limit'] ); ?>"></td>
			</tr>
			<?php endforeach; ?></tbody></table>
			<p><label><input type="checkbox" name="workflow[restore_quota_on_permanent_delete]" value="1" <?php checked( $pcov_workflow_values['restore_quota_on_permanent_delete'] ?? false ); ?>> <?php esc_html_e( 'Restore an eligible current-period allowance once after permanent deletion', 'portalcove' ); ?></label></p>
		</fieldset>
		<fieldset><legend><?php esc_html_e( 'Editorial checks', 'portalcove' ); ?></legend>
			<?php
			foreach ( array(
				'unique_title'   => __( 'Require a unique title within this content type', 'portalcove' ),
				'unique_content' => __( 'Require unique content within this content type', 'portalcove' ),
			) as $pcov_workflow_key => $pcov_workflow_label ) :
				?>
			<p><label><input type="checkbox" name="workflow[editorial][<?php echo esc_attr( $pcov_workflow_key ); ?>]" value="1" <?php checked( $pcov_workflow_values['editorial'][ $pcov_workflow_key ] ?? false ); ?>> <?php echo esc_html( $pcov_workflow_label ); ?></label></p>
			<?php endforeach; ?>
			<p><label for="pcov-forbidden-phrases"><?php esc_html_e( 'Forbidden phrases', 'portalcove' ); ?></label><textarea id="pcov-forbidden-phrases" name="workflow[editorial][forbidden_phrases]" rows="5"><?php echo esc_textarea( implode( "\n", $pcov_workflow_values['editorial']['forbidden_phrases'] ?? array() ) ); ?></textarea> <?php esc_html_e( 'One phrase per line. Leave empty to disable phrase checks.', 'portalcove' ); ?></p>
		</fieldset>
		<p><?php esc_html_e( 'Hourly, daily, lifetime, role, form-wide and plan allowances are checked independently. Draft saves, edits and trash do not reset spent allowance.', 'portalcove' ); ?></p>
		<?php submit_button( __( 'Save workflow', 'portalcove' ) ); ?>
	</form>
	<?php endif; ?>
</section>
