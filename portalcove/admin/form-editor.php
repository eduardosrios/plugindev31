<?php
/**
 * Visual form designer inside the established PortalCove admin frame.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Renders a server-authorized editor model and explicit same-site transports.
 *
 * @since 0.1.0
 * @param array $view Authorized definition, nonce and actions supplied by the root route.
 */
function pcov_render_form_editor( array $view ): void {
	$definition = $view['definition'] ?? null;
	if ( ! is_array( $definition ) || 'form' !== ( $definition['kind'] ?? null ) ) {
		echo '<p role="status">' . esc_html__( 'The form could not be opened.', 'portalcove' ) . '</p>';
		return; }
	$actions = array();
	foreach ( array( 'save', 'clone' ) as $action ) {
		$url = $view['actions'][ $action ] ?? '';
		if ( is_string( $url ) && '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) && wp_parse_url( $url, PHP_URL_SCHEME ) === wp_parse_url( home_url(), PHP_URL_SCHEME ) && wp_parse_url( $url, PHP_URL_PORT ) === wp_parse_url( home_url(), PHP_URL_PORT ) ) {
			$actions[ $action ] = $url; }
	}
	$config = array(
		'definition'  => $definition,
		'metadata'    => Pcov_Builder::pcov_metadata(),
		'actions'     => $actions,
		'nonce'       => is_string( $view['nonce'] ?? null ) ? $view['nonce'] : '',
		'connections' => is_array( $view['connections'] ?? null ) ? $view['connections'] : array(),
		'pages'       => is_array( $view['pages'] ?? null ) ? $view['pages'] : array(),
	);
	wp_enqueue_style( 'dashicons' );
	wp_enqueue_style( 'pcov-form-builder', PCOV_URL . 'assets/css/pcov-form-builder.css', array( 'pcov-admin' ), PCOV_VERSION );
	wp_enqueue_script( 'pcov-form-builder', PCOV_URL . 'assets/js/pcov-form-builder.js', array( 'wp-i18n' ), PCOV_VERSION, true );
	?>
<section class="pcov-builder" data-pcov-builder="true" data-pcov-builder-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
<header class="pcov-builder-toolbar"><div><h2><?php esc_html_e( 'Form builder', 'portalcove' ); ?></h2><p><?php esc_html_e( 'Arrange fields, set their behavior and preview before enabling the form.', 'portalcove' ); ?></p></div><div class="pcov-builder-actions"><button type="button" data-pcov-builder-action="clone-form"><?php esc_html_e( 'Duplicate form', 'portalcove' ); ?></button><button type="button" class="button button-primary" data-pcov-builder-action="save"><?php esc_html_e( 'Save form', 'portalcove' ); ?></button></div></header>
<div class="pcov-builder-feedback" data-pcov-builder-feedback="true" role="status" aria-live="polite" tabindex="-1"></div>
	<?php
	if ( ! isset( $actions['save'] ) ) :
		?>
		<p class="notice notice-warning"><?php esc_html_e( 'The save connection is not available. You can design and preview this draft; keep this screen open until saving is connected.', 'portalcove' ); ?></p><?php endif; ?>
<nav class="pcov-builder-tabs" aria-label="<?php esc_attr_e( 'Form builder views', 'portalcove' ); ?>"><button type="button" data-pcov-builder-tab="design" aria-pressed="true"><?php esc_html_e( 'Fields and layout', 'portalcove' ); ?></button><button type="button" data-pcov-builder-tab="settings" aria-pressed="false"><?php esc_html_e( 'Form settings', 'portalcove' ); ?></button><button type="button" data-pcov-builder-tab="preview" aria-pressed="false"><?php esc_html_e( 'Preview', 'portalcove' ); ?></button></nav>
<section data-pcov-builder-panel="design"><div class="pcov-builder-design"><aside class="pcov-builder-palette"><h3><?php esc_html_e( 'Add a field', 'portalcove' ); ?></h3><label><?php esc_html_e( 'Find a control', 'portalcove' ); ?><input type="search" data-pcov-builder-search="true"></label><div data-pcov-builder-starters="true"><label><?php esc_html_e( 'Start from', 'portalcove' ); ?><select data-pcov-builder-starter="true"><option value="content"><?php esc_html_e( 'Content form', 'portalcove' ); ?></option><option value="registration"><?php esc_html_e( 'Registration form', 'portalcove' ); ?></option><option value="profile"><?php esc_html_e( 'Profile form', 'portalcove' ); ?></option><option value="term"><?php esc_html_e( 'Category form', 'portalcove' ); ?></option></select></label><button type="button" data-pcov-builder-action="starter"><?php esc_html_e( 'Use starting example', 'portalcove' ); ?></button></div><div data-pcov-builder-palette="true"></div><p><?php esc_html_e( 'Drag cards to reorder, or use Move up and Move down. Field keys stay stable when labels change.', 'portalcove' ); ?></p></aside><div class="pcov-builder-canvas"><div class="pcov-builder-actions"><button type="button" data-pcov-builder-action="collapse"><?php esc_html_e( 'Collapse all', 'portalcove' ); ?></button><button type="button" data-pcov-builder-action="expand"><?php esc_html_e( 'Expand all', 'portalcove' ); ?></button></div><label><?php esc_html_e( 'Find a configured field', 'portalcove' ); ?><input type="search" data-pcov-builder-field-search="true"></label><div data-pcov-builder-fields="true"></div><h3><?php esc_html_e( 'Steps and layout', 'portalcove' ); ?></h3><p><?php esc_html_e( 'Each root field belongs once in the layout. Sections and columns can contain field references; repeat and table children stay inside their parent field.', 'portalcove' ); ?></p><div data-pcov-builder-layout="true"></div></div></div></section>
<section data-pcov-builder-panel="settings" hidden><div class="pcov-builder-settings" data-pcov-builder-settings="true"></div></section>
<section data-pcov-builder-panel="preview" hidden><div class="pcov-builder-actions"><label><?php esc_html_e( 'Preview width', 'portalcove' ); ?><select data-pcov-builder-device="true"><option value="full"><?php esc_html_e( 'Full width', 'portalcove' ); ?></option><option value="tablet"><?php esc_html_e( 'Tablet', 'portalcove' ); ?></option><option value="phone"><?php esc_html_e( 'Phone', 'portalcove' ); ?></option></select></label><button type="button" data-pcov-builder-action="reset-preview"><?php esc_html_e( 'Reset sample values', 'portalcove' ); ?></button><button type="button" data-pcov-builder-action="copy"><?php esc_html_e( 'Copy preview markup', 'portalcove' ); ?></button></div><p><?php esc_html_e( 'Design preview only. Submissions, uploads, verification, payments, external resources, registered hooks and shortcodes do not run here.', 'portalcove' ); ?></p><div class="pcov-builder-preview pcov-builder-preview-full" data-pcov-builder-preview="true"></div><details><summary><?php esc_html_e( 'Preview markup', 'portalcove' ); ?></summary><textarea readonly rows="8" data-pcov-builder-markup="true" aria-label="<?php esc_attr_e( 'Generated inert preview markup', 'portalcove' ); ?>"></textarea></details></section>
<footer class="pcov-builder-footer"><button type="button" data-pcov-builder-action="reset-draft"><?php esc_html_e( 'Restore last saved form', 'portalcove' ); ?></button><span data-pcov-builder-revision="true"></span></footer>
<noscript><p><?php esc_html_e( 'Enable JavaScript to arrange and configure fields. This screen does not save without an explicit action.', 'portalcove' ); ?></p></noscript>
</section>
	<?php
}
