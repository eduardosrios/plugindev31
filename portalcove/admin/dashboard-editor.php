<?php
/**
 * Accessible original owner dashboard editor, inside the shared admin frame.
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
 * Renders a typed editor with finite choices and a current revision snapshot.
 *
 * @since 0.1.0
 * @param array $view Current authorized definition, choices and local transport.
 */
function pcov_render_dashboard_editor( array $view ): void {
	$definition = $view['definition'];
	?>
	<p><a href="<?php echo esc_url( Pcov_AdminNavigation::pcov_url( 'dashboards' ) ); ?>"><?php esc_html_e( 'Back to dashboards', 'portalcove' ); ?></a></p>
	<section class="pcov-dashboard-editor" data-pcov-dashboard-editor>
		<script type="application/json" data-pcov-dashboard-model><?php echo wp_json_encode( $view, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
		<noscript><p class="pcov-admin__notice" role="status"><?php esc_html_e( 'Enable JavaScript to edit dashboard panels. Your saved dashboard has not changed.', 'portalcove' ); ?></p></noscript>
		<form data-pcov-dashboard-form hidden>
			<section class="pcov-admin__panel">
				<h2 data-pcov-heading><?php echo null === $definition['id'] ? esc_html__( 'Add dashboard', 'portalcove' ) : esc_html__( 'Edit dashboard', 'portalcove' ); ?></h2>
				<p><?php esc_html_e( 'Choose its audience, presentation and panels. Saving a dashboard does not grant native permissions or publish a page.', 'portalcove' ); ?></p>
				<div class="pcov-dashboard-editor__row"><label for="pcov-dashboard-title"><?php esc_html_e( 'Dashboard title', 'portalcove' ); ?></label><input id="pcov-dashboard-title" data-pcov-title type="text" maxlength="200" required></div>
				<div class="pcov-dashboard-editor__row"><label for="pcov-dashboard-state"><?php esc_html_e( 'Status', 'portalcove' ); ?></label><select id="pcov-dashboard-state" data-pcov-state><option value="disabled"><?php esc_html_e( 'Disabled', 'portalcove' ); ?></option><option value="draft"><?php esc_html_e( 'Draft', 'portalcove' ); ?></option><option value="enabled"><?php esc_html_e( 'Enabled', 'portalcove' ); ?></option></select><p class="description"><?php esc_html_e( 'Only enabled dashboards can render on a portal page. New dashboards start disabled.', 'portalcove' ); ?></p></div>
				<div class="pcov-dashboard-editor__pair">
					<div class="pcov-dashboard-editor__row"><label for="pcov-dashboard-layout"><?php esc_html_e( 'Navigation layout', 'portalcove' ); ?></label><select id="pcov-dashboard-layout" data-pcov-layout><option value="sidebar"><?php esc_html_e( 'Sidebar', 'portalcove' ); ?></option><option value="horizontal"><?php esc_html_e( 'Horizontal', 'portalcove' ); ?></option></select></div>
					<div class="pcov-dashboard-editor__row"><label for="pcov-dashboard-shell"><?php esc_html_e( 'Page layout', 'portalcove' ); ?></label><select id="pcov-dashboard-shell" data-pcov-shell><option value="contained"><?php esc_html_e( 'Contained', 'portalcove' ); ?></option><option value="canvas"><?php esc_html_e( 'Full canvas', 'portalcove' ); ?></option></select></div>
				</div>
				<fieldset data-pcov-dashboard-audience><legend><?php esc_html_e( 'Dashboard audience', 'portalcove' ); ?></legend><?php pcov_dashboard_audience_controls( 'dashboard' ); ?></fieldset>
			</section>
			<section class="pcov-admin__panel">
				<h2><?php esc_html_e( 'Panels', 'portalcove' ); ?></h2><p><?php esc_html_e( 'Arrange panels with Move up and Move down. A member must pass both the dashboard audience and the selected panel audience.', 'portalcove' ); ?></p>
				<div class="pcov-dashboard-editor__row"><label for="pcov-dashboard-home"><?php esc_html_e( 'Home panel', 'portalcove' ); ?></label><select id="pcov-dashboard-home" data-pcov-home><option value=""><?php esc_html_e( 'First permitted panel', 'portalcove' ); ?></option></select></div>
				<div data-pcov-panels></div>
				<p data-pcov-empty><?php esc_html_e( 'Add a panel to choose a destination for this dashboard.', 'portalcove' ); ?></p>
				<button class="button" type="button" data-pcov-add><?php esc_html_e( 'Add panel', 'portalcove' ); ?></button>
			</section>
			<section class="pcov-admin__panel pcov-dashboard-editor__save">
				<button class="button button-primary" type="submit" data-pcov-save><?php esc_html_e( 'Save dashboard', 'portalcove' ); ?></button>
				<a class="button" data-pcov-reopen href="<?php echo esc_url( null === $definition['id'] ? Pcov_AdminNavigation::pcov_url( 'dashboards' ) : Pcov_DashboardAdmin::pcov_edit_url( $definition['id'] ) ); ?>"><?php esc_html_e( 'Open saved dashboard', 'portalcove' ); ?></a>
				<p data-pcov-feedback role="status" aria-live="polite" tabindex="-1"></p>
			</section>
		</form>
		<section class="pcov-admin__panel" data-pcov-placement <?php echo null === $definition['id'] ? 'hidden' : ''; ?>>
			<h2><?php esc_html_e( 'Place this portal', 'portalcove' ); ?></h2><p><?php esc_html_e( 'On a page you can edit, add the Portal block and select this saved dashboard. The Portal block includes the navigation shell; Content dashboard is a separate content list.', 'portalcove' ); ?></p>
			<label for="pcov-dashboard-shortcode"><?php esc_html_e( 'Shortcode', 'portalcove' ); ?></label><input id="pcov-dashboard-shortcode" data-pcov-shortcode readonly type="text" value="<?php echo null === $definition['id'] ? '' : esc_attr( '[pcov_portal id="' . $definition['id'] . '"]' ); ?>">
			<p class="description"><?php esc_html_e( 'Publish or change the containing page separately. The dashboard must be enabled, and every member still needs the saved audience and destination permissions.', 'portalcove' ); ?></p>
		</section>
		<template data-pcov-panel-template>
			<details class="pcov-dashboard-editor__panel" open>
				<summary><span data-pcov-panel-heading></span></summary>
				<div class="pcov-dashboard-editor__panel-body">
					<div class="pcov-dashboard-editor__actions"><button class="button" type="button" data-pcov-up><?php esc_html_e( 'Move up', 'portalcove' ); ?></button><button class="button" type="button" data-pcov-down><?php esc_html_e( 'Move down', 'portalcove' ); ?></button><button class="button-link-delete" type="button" data-pcov-remove><?php esc_html_e( 'Remove panel', 'portalcove' ); ?></button></div>
					<div class="pcov-dashboard-editor__row"><label data-pcov-label-for="label"><?php esc_html_e( 'Panel label', 'portalcove' ); ?></label><input data-pcov-control="label" type="text" maxlength="120" required></div>
					<div class="pcov-dashboard-editor__row"><label data-pcov-label-for="destination"><?php esc_html_e( 'Destination', 'portalcove' ); ?></label><select data-pcov-control="destination"><option value="native"><?php esc_html_e( 'Native administration', 'portalcove' ); ?></option><option value="panel"><?php esc_html_e( 'Portal component', 'portalcove' ); ?></option><option value="local_page"><?php esc_html_e( 'Embedded page', 'portalcove' ); ?></option><option value="internal"><?php esc_html_e( 'Local page link', 'portalcove' ); ?></option><option value="external"><?php esc_html_e( 'External link', 'portalcove' ); ?></option></select></div>
					<div data-pcov-destination="panel"><div class="pcov-dashboard-editor__row"><label data-pcov-label-for="component"><?php esc_html_e( 'Portal component', 'portalcove' ); ?></label><select data-pcov-control="component"></select></div><div class="pcov-dashboard-editor__row" data-pcov-content-form><label data-pcov-label-for="form"><?php esc_html_e( 'Content form', 'portalcove' ); ?></label><select data-pcov-control="form"></select></div></div>
					<div data-pcov-destination="native"><div class="pcov-dashboard-editor__row"><label data-pcov-label-for="surface"><?php esc_html_e( 'Native screen', 'portalcove' ); ?></label><select data-pcov-control="surface"></select></div><div data-pcov-native-params></div><p class="description"><?php esc_html_e( 'These are fixed native screens, not custom administration URLs. Native capabilities and current bridge policy apply when opened. Existing additional saved options are retained.', 'portalcove' ); ?></p></div>
					<div data-pcov-destination="page"><div class="pcov-dashboard-editor__row"><label data-pcov-label-for="page"><?php esc_html_e( 'Published page', 'portalcove' ); ?></label><select data-pcov-control="page"></select></div><p class="description"><?php esc_html_e( 'Only published, password-free pages you can edit are offered. Member read permissions still apply.', 'portalcove' ); ?></p></div>
					<div data-pcov-destination="external"><div class="pcov-dashboard-editor__row"><label data-pcov-label-for="url"><?php esc_html_e( 'External URL', 'portalcove' ); ?></label><input data-pcov-control="url" type="url" maxlength="2048"></div><label><input data-pcov-control="new_tab" type="checkbox"> <?php esc_html_e( 'Open in a new tab', 'portalcove' ); ?></label></div>
					<details><summary><?php esc_html_e( 'Panel audience', 'portalcove' ); ?></summary><fieldset data-pcov-panel-audience><legend class="screen-reader-text"><?php esc_html_e( 'Panel audience', 'portalcove' ); ?></legend><?php pcov_dashboard_audience_controls( 'panel' ); ?></fieldset></details>
					<p class="description" data-pcov-protected hidden><?php esc_html_e( 'This component has a protected identity. Its label, audience and position can change; its identity and destination must stay intact.', 'portalcove' ); ?></p>
				</div>
			</details>
		</template>
	</section>
	<?php
}
/**
 * Renders finite audience controls; each mounted instance receives unique labels.
 *
 * @since 0.1.0
 * @param string $scope Existing dashboard or panel context label.
 */
function pcov_dashboard_audience_controls( string $scope ): void {
	?>
	<p class="description"><?php esc_html_e( 'Signed-in members only. When roles and user IDs are both selected, a member must match both. Selected plans add an active-plan requirement. No selected roles, user IDs or plans denies member access; recovery owners retain their current authority.', 'portalcove' ); ?></p>
	<div class="pcov-dashboard-editor__row"><label data-pcov-audience-label="roles"><?php echo 'dashboard' === $scope ? esc_html__( 'Dashboard roles', 'portalcove' ) : esc_html__( 'Panel roles', 'portalcove' ); ?></label><select data-pcov-audience="roles" multiple size="4"></select></div>
	<div class="pcov-dashboard-editor__row"><label data-pcov-audience-label="users"><?php esc_html_e( 'Individual user IDs', 'portalcove' ); ?></label><input data-pcov-audience="users" type="text" inputmode="numeric" placeholder="12, 34"><p class="description"><?php esc_html_e( 'Comma-separated existing user IDs. Removing the creating owner may remove their portal access; owner editing permissions remain separate.', 'portalcove' ); ?></p></div>
	<div class="pcov-dashboard-editor__row"><label data-pcov-audience-label="plans"><?php esc_html_e( 'Required plans', 'portalcove' ); ?></label><select data-pcov-audience="plans" multiple size="3"></select></div>
	<?php
}
