<?php
/**
 * Guided setup overview inside the existing admin frame.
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
 * Renders only actual setup state and explicit root-connected actions.
 *
 * @since 0.1.0
 * @param array $view Frame data plus setup report, setup_action URL, pages and optional counts.
 */
function pcov_render_overview( array $view ): void {
	$report    = $view['setup'] ?? null;
	$action    = $view['setup_action'] ?? '';
	$connected = is_string( $action ) && Pcov_Context::pcov_local_url( $action );
	$notice    = $view['notice'] ?? null;
	if ( is_array( $notice ) && in_array( $notice['status'] ?? null, array( 'success', 'error' ), true ) && is_string( $notice['message'] ?? null ) ) {
		?>
		<div class="pcov-admin__notice <?php echo 'error' === $notice['status'] ? 'pcov-admin__notice--error' : ''; ?>" role="<?php echo 'error' === $notice['status'] ? 'alert' : 'status'; ?>"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
		<?php
	}
	?>
	<section class="pcov-admin__panel" aria-labelledby="pcov-overview-title">
		<h2 id="pcov-overview-title"><?php esc_html_e( 'Set up your portal', 'portalcove' ); ?></h2>
		<p><?php esc_html_e( 'Choose your portal layout and system pages. Setup creates only missing pages and preserves existing content, menus, settings and users.', 'portalcove' ); ?></p>
		<?php if ( is_wp_error( $report ) || ! is_array( $report ) ) : ?>
			<p role="status"><?php echo esc_html( is_wp_error( $report ) ? $report->get_error_message() : __( 'The setup report is currently unavailable.', 'portalcove' ) ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<caption class="screen-reader-text"><?php esc_html_e( 'Current system pages and handler readiness', 'portalcove' ); ?></caption>
				<thead><tr><th scope="col"><?php esc_html_e( 'System page', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Page status', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Handler', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Actions', 'portalcove' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $report['items'] as $item ) : ?>
					<tr><th scope="row"><?php echo esc_html( pcov_setup_role_label( $item['role'] ) ); ?></th><td><?php echo esc_html( 'ok' === $item['status'] ? __( 'Published page configured', 'portalcove' ) : __( 'Page needs attention', 'portalcove' ) ); ?></td><td><?php echo esc_html( $item['message'] ); ?></td><td>
					<?php
					if ( ! empty( $item['url'] ) ) :
						?>
						<a href="<?php echo esc_url( $item['url'] ); ?>"><?php esc_html_e( 'View page', 'portalcove' ); ?></a><?php endif; ?>
					<?php
					if ( ! empty( $item['edit_url'] ) ) :
						?>
						<a href="<?php echo esc_url( $item['edit_url'] ); ?>"><?php esc_html_e( 'Edit page', 'portalcove' ); ?></a><?php endif; ?>
					</td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			if ( ! $connected ) :
				?>
				<p role="status"><?php esc_html_e( 'Setup actions are waiting for their current server connection.', 'portalcove' ); ?></p><?php endif; ?>
			<form method="post" action="<?php echo esc_url( $connected ? $action : '' ); ?>" data-pcov-tools-form>
				<input type="hidden" name="pcov_tool" value="setup_report">
				<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'pcov_setup_report' ) ); ?>">
				<fieldset <?php disabled( ! $connected ); ?>>
					<legend><h3><?php esc_html_e( 'Review your choices', 'portalcove' ); ?></h3></legend>
					<?php foreach ( $report['items'] as $item ) : ?>
						<div class="pcov-admin__field"><label for="pcov-setup-<?php echo esc_attr( $item['role'] ); ?>"><?php echo esc_html( pcov_setup_role_label( $item['role'] ) ); ?></label><div><select id="pcov-setup-<?php echo esc_attr( $item['role'] ); ?>" name="pages[<?php echo esc_attr( $item['role'] ); ?>]">
							<option value="keep" <?php selected( 'keep', $item['selection'] ); ?>><?php esc_html_e( 'Keep current assignment', 'portalcove' ); ?></option>
							<?php
							if ( 'ok' !== $item['status'] && $item['ready'] ) :
								?>
								<option value="create" <?php selected( 'create', $item['selection'] ); ?>><?php esc_html_e( 'Create or reuse missing owned page', 'portalcove' ); ?></option><?php endif; ?>
							<?php
							foreach ( $view['pages'] ?? array() as $page ) :
								?>
								<option value="<?php echo esc_attr( (string) $page['id'] ); ?>" <?php selected( $page['id'], $item['selection'] ); ?>><?php echo esc_html( $page['title'] ); ?></option><?php endforeach; ?>
						</select><p class="pcov-admin__help"><?php esc_html_e( 'Selecting an existing page changes its assignment only. Its content remains yours.', 'portalcove' ); ?></p></div></div>
					<?php endforeach; ?>
					<div class="pcov-admin__field"><label for="pcov-setup-dashboard"><?php esc_html_e( 'Portal dashboard', 'portalcove' ); ?></label><div><select id="pcov-setup-dashboard" name="dashboard_id"><option value="0"><?php esc_html_e( 'Use or create the owner-only starter when the portal is missing', 'portalcove' ); ?></option>
					<?php
					foreach ( $view['dashboards'] ?? array() as $dashboard ) :
						?>
						<option value="<?php echo esc_attr( (string) $dashboard['id'] ); ?>" <?php selected( $dashboard['id'], $report['selection']['dashboard_id'] ); ?>><?php echo esc_html( $dashboard['title'] ); ?></option><?php endforeach; ?></select></div></div>
					<div class="pcov-admin__field"><label for="pcov-setup-layout"><?php esc_html_e( 'Starter navigation', 'portalcove' ); ?></label><select id="pcov-setup-layout" name="layout"><option value="sidebar" <?php selected( 'sidebar', $report['selection']['layout'] ); ?>><?php esc_html_e( 'Sidebar', 'portalcove' ); ?></option><option value="horizontal" <?php selected( 'horizontal', $report['selection']['layout'] ); ?>><?php esc_html_e( 'Horizontal', 'portalcove' ); ?></option></select></div>
					<div class="pcov-admin__field"><label for="pcov-setup-shell"><?php esc_html_e( 'Starter layout', 'portalcove' ); ?></label><div><select id="pcov-setup-shell" name="shell"><option value="contained" <?php selected( 'contained', $report['selection']['shell'] ); ?>><?php esc_html_e( 'Contained', 'portalcove' ); ?></option><option value="canvas" <?php selected( 'canvas', $report['selection']['shell'] ); ?>><?php esc_html_e( 'Full canvas', 'portalcove' ); ?></option></select><p class="pcov-admin__help"><?php esc_html_e( 'Layout choices apply only to a newly created starter. Existing dashboards remain unchanged.', 'portalcove' ); ?></p></div></div>
					<p><button class="button" type="submit"><?php esc_html_e( 'Review setup plan', 'portalcove' ); ?></button></p>
				</fieldset>
			</form>
			<?php if ( true === ( $view['setup_reviewed'] ?? false ) ) : ?>
				<form method="post" action="<?php echo esc_url( $connected ? $action : '' ); ?>" data-pcov-tools-form>
					<input type="hidden" name="pcov_tool" value="setup_apply"><input type="hidden" name="selection" value="<?php echo esc_attr( (string) wp_json_encode( $report['selection'] ) ); ?>"><input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) $report['revision'] ); ?>"><input type="hidden" name="report_key" value="<?php echo esc_attr( $report['report_key'] ); ?>"><input type="hidden" name="nonce" value="<?php echo esc_attr( $report['nonce'] ); ?>"><input type="hidden" name="operation_id" value="<?php echo esc_attr( $report['operation_id'] ); ?>">
					<h3><?php esc_html_e( 'Apply the reviewed plan', 'portalcove' ); ?></h3><ul>
					<?php
					foreach ( $report['items'] as $item ) :
						?>
						<li><?php echo esc_html( pcov_setup_role_label( $item['role'] ) . ': ' . ( is_int( $item['selection'] ) ? sprintf( /* translators: %d: existing page ID. */ __( 'assign existing page %d', 'portalcove' ), $item['selection'] ) : ( 'create' === $item['selection'] ? __( 'create or reuse the missing owned page', 'portalcove' ) : __( 'keep current assignment', 'portalcove' ) ) ) ); ?></li><?php endforeach; ?></ul>
					<button type="submit" class="button button-primary" <?php disabled( ! $connected ); ?>><?php esc_html_e( 'Apply setup plan', 'portalcove' ); ?></button>
				</form>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( $report['site_url'] ); ?>"><?php esc_html_e( 'View site', 'portalcove' ); ?></a> · <a href="<?php echo esc_url( $report['logout_url'] ); ?>"><?php esc_html_e( 'Sign out', 'portalcove' ); ?></a></p>
		<?php endif; ?>
	</section>
	<?php
	$counts = $view['counts'] ?? array();
	if ( array() !== $counts ) {
		?>
		<section class="pcov-admin__panel"><h2><?php esc_html_e( 'Your site at a glance', 'portalcove' ); ?></h2><dl>
		<?php
		foreach ( array(
			'users'   => __( 'Users', 'portalcove' ),
			'roles'   => __( 'Roles', 'portalcove' ),
			'content' => __( 'Content', 'portalcove' ),
		) as $key => $label ) :
			?>
			<?php
			if ( is_int( $counts[ $key ] ?? null ) && $counts[ $key ] >= 0 ) :
				?>
	<dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></dd><?php endif; ?><?php endforeach; ?></dl></section>
		<?php
	}
}

/**
 * Resolves familiar finite system-page labels.
 *
 * @since 0.1.0
 * @param string $role Fixed system role.
 * @return string Translatable customer label.
 */
function pcov_setup_role_label( string $role ): string {
	$labels = array(
		'portal'         => __( 'Portal', 'portalcove' ),
		'login'          => __( 'Sign in', 'portalcove' ),
		'registration'   => __( 'Registration', 'portalcove' ),
		'password_reset' => __( 'Password reset', 'portalcove' ),
	);
	return $labels[ $role ] ?? __( 'System page', 'portalcove' );
}
