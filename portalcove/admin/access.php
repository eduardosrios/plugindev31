<?php
/**
 * Access screen content inside the shared PortalCove admin frame.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Render access controls using root-supplied current values and real endpoints.
 *
 * @since 0.1.0
 * @param array $pcov_view Current revision, values, role DTOs, capabilities and actions.
 * @return void
 */
function pcov_render_access( array $pcov_view ): void {
	if ( ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
		return; }
	$pcov_values             = $pcov_view['values'] ?? array();
	$pcov_revision           = $pcov_view['revision'] ?? 0;
	$pcov_actions            = $pcov_view['actions'] ?? array();
	$pcov_roles              = $pcov_view['roles'] ?? array();
	$pcov_nonce              = $pcov_view['nonce'] ?? '';
	$pcov_save               = $pcov_actions['save'] ?? '';
	$pcov_owner              = in_array( get_current_user_id(), $pcov_values['owner_user_ids'] ?? array(), true ) && current_user_can( 'promote_users' );
	$pcov_capability_options = Pcov_AccessSettings::pcov_capability_options( get_current_user_id() );
	if ( array() === $pcov_roles ) {
		foreach ( wp_roles()->role_names as $pcov_key => $pcov_name ) {
			$pcov_roles[] = array(
				'id'         => $pcov_key,
				'name'       => $pcov_name,
				'protected'  => 'administrator' === $pcov_key,
				'manageable' => false,
				'assignable' => false,
			); }
	}
	$pcov_grantable = $pcov_values['delegation']['grantable_capabilities'] ?? array();
	?>
	<section class="pcov-access" data-pcov-access>
		<h2><?php esc_html_e( 'Access', 'portalcove' ); ?></h2>
		<p><?php esc_html_e( 'Choose who can use each workflow. WordPress capabilities and object permissions still apply.', 'portalcove' ); ?></p>
		<div class="pcov-access-feedback" role="status" aria-live="polite" tabindex="-1"></div>
		<?php if ( '' === $pcov_save ) : ?>
			<p class="notice notice-warning"><?php esc_html_e( 'Access controls are unavailable until their save route is connected.', 'portalcove' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( $pcov_save ); ?>" data-pcov-access-form data-pcov-action="save" data-pcov-nonce="<?php echo esc_attr( $pcov_nonce ); ?>">
			<input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) $pcov_revision ); ?>" data-pcov-type="number">
			<input type="hidden" name="group" value="access">
			<fieldset <?php disabled( '' === $pcov_save ); ?>>
				<legend><h3><?php esc_html_e( 'Permissions', 'portalcove' ); ?></h3></legend>
				<p><?php esc_html_e( 'Viewing other authors’ content does not grant permission to edit or delete it.', 'portalcove' ); ?></p>
				<div class="pcov-table-scroll" tabindex="0" aria-label="<?php esc_attr_e( 'Workflow permissions', 'portalcove' ); ?>">
				<table class="widefat"><thead><tr><th scope="col"><?php esc_html_e( 'Workflow', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Enabled', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Audience roles', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Exact users', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Content scope', 'portalcove' ); ?></th></tr></thead><tbody>
				<?php
				$pcov_operations = array(
					'pcov_content_list'   => __( 'View content lists', 'portalcove' ),
					'pcov_content_read'   => __( 'View content', 'portalcove' ),
					'pcov_content_create' => __( 'Create content', 'portalcove' ),
					'pcov_content_edit'   => __( 'Edit content', 'portalcove' ),
					'pcov_content_trash'  => __( 'Move to Trash', 'portalcove' ),
					'pcov_content_delete' => __( 'Delete permanently', 'portalcove' ),
					'pcov_asset_begin'    => __( 'Upload private files', 'portalcove' ),
				);
				foreach ( $pcov_operations as $pcov_operation => $pcov_label ) :
					$pcov_rule = $pcov_values['operations'][ $pcov_operation ] ?? array();
					?>
					<tr><th scope="row"><?php echo esc_html( $pcov_label ); ?></th><td><input type="checkbox" name="<?php echo esc_attr( 'operations.' . $pcov_operation . '.enabled' ); ?>" aria-label="<?php echo esc_attr( $pcov_label . ' — ' . __( 'Enabled', 'portalcove' ) ); ?>" <?php checked( true, $pcov_rule['enabled'] ?? ( 'pcov_asset_begin' !== $pcov_operation ) ); ?>></td><td><select multiple id="<?php echo esc_attr( $pcov_operation . '_roles' ); ?>" name="<?php echo esc_attr( 'operations.' . $pcov_operation . '.audience.roles' ); ?>" aria-label="<?php echo esc_attr( $pcov_label . ' — ' . __( 'Audience roles', 'portalcove' ) ); ?>">
					<?php foreach ( $pcov_roles as $pcov_role ) : ?>
						<option value="<?php echo esc_attr( $pcov_role['id'] ); ?>" <?php selected( in_array( $pcov_role['id'], $pcov_rule['audience']['roles'] ?? array(), true ) ); ?>><?php echo esc_html( $pcov_role['name'] ); ?></option>
					<?php endforeach; ?>
					</select></td><td><select multiple name="<?php echo esc_attr( 'operations.' . $pcov_operation . '.audience.user_ids' ); ?>" data-pcov-type="number-list" aria-label="<?php echo esc_attr( $pcov_label . ' — ' . __( 'Exact users', 'portalcove' ) ); ?>" <?php disabled( ! isset( $pcov_view['users'] ) ); ?>>
					<?php
					foreach ( $pcov_view['users'] ?? array() as $pcov_user ) :
						?>
						<option value="<?php echo esc_attr( (string) $pcov_user['id'] ); ?>" <?php selected( in_array( $pcov_user['id'], $pcov_rule['audience']['user_ids'] ?? array(), true ) ); ?>><?php echo esc_html( $pcov_user['label'] ); ?></option><?php endforeach; ?></select></td><td>
						<?php
						if ( 'pcov_asset_begin' === $pcov_operation ) :
							?>
							<?php esc_html_e( 'Own uploads', 'portalcove' ); ?>
							<?php
else :
	?>
							<select name="<?php echo esc_attr( 'operations.' . $pcov_operation . '.ownership' ); ?>" aria-label="<?php echo esc_attr( $pcov_label . ' — ' . __( 'Content scope', 'portalcove' ) ); ?>"><option value="own" <?php selected( 'own', $pcov_rule['ownership'] ?? 'own' ); ?>><?php esc_html_e( 'Own content', 'portalcove' ); ?></option><option value="all" <?php selected( 'all', $pcov_rule['ownership'] ?? 'own' ); ?>><?php esc_html_e( 'Other authors’ content', 'portalcove' ); ?></option></select><?php endif; ?></td></tr>
				<?php endforeach; ?>
				</tbody></table></div>
				<p class="description"><?php esc_html_e( 'An empty audience adds no role or exact-user restriction. Saved status, plan and field restrictions remain in effect. Private uploads also require an authorized saved form or conversation; they do not grant access to the WordPress media library.', 'portalcove' ); ?></p>
			</fieldset>
			<fieldset <?php disabled( '' === $pcov_save || ! $pcov_owner ); ?>>
				<legend><h3><?php esc_html_e( 'Role delegation limits', 'portalcove' ); ?></h3></legend>
				<p><?php esc_html_e( 'A recovery owner chooses the capabilities and source roles that may be delegated. Save and reload these limits before creating roles. Recovery, executable-code and owner-only maintenance capabilities remain reserved.', 'portalcove' ); ?></p>
				<p><label for="pcov-grantable-capabilities"><?php esc_html_e( 'Grantable capabilities', 'portalcove' ); ?></label><select multiple id="pcov-grantable-capabilities" name="delegation.grantable_capabilities">
				<?php
				foreach ( $pcov_capability_options as $pcov_capability ) :
					?>
					<option value="<?php echo esc_attr( $pcov_capability ); ?>" <?php selected( in_array( $pcov_capability, $pcov_grantable, true ) ); ?>><?php echo esc_html( $pcov_capability ); ?></option><?php endforeach; ?></select></p>
				<p class="description"><?php esc_html_e( 'User administration permissions apply only when explicitly selected. A role must fit entirely within this limit before it can be assigned or cloned.', 'portalcove' ); ?></p>
				<p><label for="pcov-assignable-roles"><?php esc_html_e( 'Assignable and clone source roles', 'portalcove' ); ?></label><select multiple id="pcov-assignable-roles" name="delegation.assignable_roles">
				<?php
				foreach ( $pcov_roles as $pcov_role ) :
					?>
					<?php
					if ( ! empty( $pcov_role['protected'] ) ) {
										continue; }
					?>
<option value="<?php echo esc_attr( $pcov_role['id'] ); ?>" <?php selected( in_array( $pcov_role['id'], $pcov_values['delegation']['assignable_roles'] ?? array(), true ) ); ?>><?php echo esc_html( $pcov_role['name'] ); ?></option><?php endforeach; ?></select></p>
			</fieldset>
			<fieldset <?php disabled( '' === $pcov_save ); ?>>
				<legend><h3><?php esc_html_e( 'Backend access', 'portalcove' ); ?></h3></legend>
				<label><input type="checkbox" name="backend.enabled" <?php checked( true, $pcov_values['backend']['enabled'] ?? false ); ?>> <?php esc_html_e( 'Send the selected audience to its portal', 'portalcove' ); ?></label>
				<p><?php esc_html_e( 'This starts only after an authorized portal works. Configuration owners retain backend recovery. Authentication, AJAX, REST, uploads and authorized native workflows keep their own permission checks.', 'portalcove' ); ?></p>
				<label for="pcov-backend-roles"><?php esc_html_e( 'Restricted roles', 'portalcove' ); ?></label>
				<select multiple id="pcov-backend-roles" name="backend.audience.roles">
				<?php foreach ( $pcov_roles as $pcov_role ) : ?>
					<option value="<?php echo esc_attr( $pcov_role['id'] ); ?>" <?php selected( in_array( $pcov_role['id'], $pcov_values['backend']['audience']['roles'] ?? array(), true ) ); ?>><?php echo esc_html( $pcov_role['name'] ); ?></option>
				<?php endforeach; ?>
				</select>
				<p><label for="pcov-backend-users"><?php esc_html_e( 'Restricted exact users', 'portalcove' ); ?></label><select multiple id="pcov-backend-users" name="backend.audience.user_ids" data-pcov-type="number-list" <?php disabled( ! isset( $pcov_view['users'] ) ); ?>>
				<?php
				foreach ( $pcov_view['users'] ?? array() as $pcov_user ) :
					?>
					<option value="<?php echo esc_attr( (string) $pcov_user['id'] ); ?>" <?php selected( in_array( $pcov_user['id'], $pcov_values['backend']['audience']['user_ids'] ?? array(), true ) ); ?>><?php echo esc_html( $pcov_user['label'] ); ?></option><?php endforeach; ?></select></p>
				<p class="description"><?php esc_html_e( 'An empty audience applies to all otherwise eligible signed-in users except recovery owners.', 'portalcove' ); ?></p>
			</fieldset>
			<button type="submit" class="button button-primary" <?php disabled( '' === $pcov_save ); ?>><?php esc_html_e( 'Save access settings', 'portalcove' ); ?></button>
		</form>
		<section aria-labelledby="pcov-role-heading">
			<h3 id="pcov-role-heading"><?php esc_html_e( 'Roles', 'portalcove' ); ?></h3>
			<p><?php esc_html_e( 'Create a limited role from an allowed source. Protected roles, your own role and configuration owners cannot be changed here. Reassign users before deleting a role.', 'portalcove' ); ?></p>
			<form method="post" action="<?php echo esc_url( $pcov_actions['role_save'] ?? '' ); ?>" data-pcov-access-form data-pcov-action="role_save" data-pcov-nonce="<?php echo esc_attr( $pcov_nonce ); ?>">
				<input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) $pcov_revision ); ?>" data-pcov-type="number">
				<fieldset <?php disabled( empty( $pcov_actions['role_save'] ) ); ?>>
					<legend><?php esc_html_e( 'Add or edit role', 'portalcove' ); ?></legend>
					<p><label for="pcov-role-key"><?php esc_html_e( 'Role identifier', 'portalcove' ); ?></label><input id="pcov-role-key" name="role_key" required pattern="pcov_[a-z0-9_]{1,58}" maxlength="63" placeholder="pcov_editor"></p>
					<p><label for="pcov-role-name"><?php esc_html_e( 'Role name', 'portalcove' ); ?></label><input id="pcov-role-name" name="name" required maxlength="100"></p>
					<p><label for="pcov-role-source"><?php esc_html_e( 'Clone from', 'portalcove' ); ?></label><select id="pcov-role-source" name="clone_from"><option value=""><?php esc_html_e( 'Start with selected capabilities', 'portalcove' ); ?></option>
					<?php
					foreach ( $pcov_roles as $pcov_role ) :
						?>
						<?php
						if ( ! empty( $pcov_role['protected'] ) ) {
												continue; }
						?>
<option value="<?php echo esc_attr( $pcov_role['id'] ); ?>"><?php echo esc_html( $pcov_role['name'] ); ?></option><?php endforeach; ?></select></p>
					<fieldset><legend><?php esc_html_e( 'Capabilities within your delegation limit', 'portalcove' ); ?></legend>
					<?php
					foreach ( $pcov_grantable as $pcov_capability ) :
						?>
						<label><input type="checkbox" name="<?php echo esc_attr( 'capabilities.' . $pcov_capability ); ?>"> <?php echo esc_html( $pcov_capability ); ?></label> <?php endforeach; ?></fieldset>
					<button type="submit" class="button"><?php esc_html_e( 'Save role', 'portalcove' ); ?></button>
				</fieldset>
			</form>
			<form method="post" action="<?php echo esc_url( $pcov_actions['role_delete'] ?? '' ); ?>" data-pcov-access-form data-pcov-action="role_delete" data-pcov-confirm="<?php esc_attr_e( 'Delete this unused role? Users must be reassigned first.', 'portalcove' ); ?>" data-pcov-nonce="<?php echo esc_attr( $pcov_nonce ); ?>">
				<input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) $pcov_revision ); ?>" data-pcov-type="number">
				<fieldset <?php disabled( empty( $pcov_actions['role_delete'] ) ); ?>><legend><?php esc_html_e( 'Delete unused role', 'portalcove' ); ?></legend><label for="pcov-role-delete"><?php esc_html_e( 'Role', 'portalcove' ); ?></label><select required id="pcov-role-delete" name="role_key"><option value=""><?php esc_html_e( 'Select a role', 'portalcove' ); ?></option>
				<?php
				foreach ( $pcov_roles as $pcov_role ) :
					?>
					<?php
					if ( ! empty( $pcov_role['protected'] ) || empty( $pcov_role['manageable'] ) ) {
										continue; }
					?>
<option value="<?php echo esc_attr( $pcov_role['id'] ); ?>"><?php echo esc_html( $pcov_role['name'] ); ?></option><?php endforeach; ?></select><button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete role', 'portalcove' ); ?></button></fieldset>
			</form>
		</section>
		<dialog class="pcov-access-confirm" aria-labelledby="pcov-access-confirm-title"><form method="dialog"><h3 id="pcov-access-confirm-title"><?php esc_html_e( 'Confirm deletion', 'portalcove' ); ?></h3><p data-pcov-confirm-message></p><button type="submit" value="cancel" class="button"><?php esc_html_e( 'Cancel', 'portalcove' ); ?></button><button type="submit" value="confirm" class="button button-primary"><?php esc_html_e( 'Delete role', 'portalcove' ); ?></button></form></dialog>
	</section>
	<?php
}
