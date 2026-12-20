<?php
/**
 * Existing portal appearance controls within the owner Settings frame.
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
 * Renders only the owner-authorized appearance model supplied by its controller.
 *
 * @since 0.1.0
 * @param array $view Current validated appearance values, roles and transport.
 */
function pcov_render_appearance( array $view ): void {
	$values     = $view['values'];
	$config     = array_intersect_key( $view, array_flip( array( 'revision', 'endpoint', 'nonce', 'action_nonce', 'logo_url' ) ) );
	$dimensions = array(
		'logo_width'    => array( __( 'Logo width', 'portalcove' ), 24, 320 ),
		'logo_height'   => array( __( 'Logo height', 'portalcove' ), 24, 160 ),
		'sidebar_width' => array( __( 'Sidebar width', 'portalcove' ), 200, 360 ),
		'max_width'     => array( __( 'Maximum portal width', 'portalcove' ), 720, 2400 ),
		'min_height'    => array( __( 'Minimum portal height', 'portalcove' ), 320, 1600 ),
	);
	?>
<section class="pcov-appearance pcov-admin__panel" aria-labelledby="pcov-appearance-title" data-pcov-appearance="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
<h2 id="pcov-appearance-title"><?php esc_html_e( 'Portal appearance', 'portalcove' ); ?></h2>
<p><?php esc_html_e( 'Set the public portal logo, colors and dimensions. These settings leave the WordPress settings header and permissions unchanged.', 'portalcove' ); ?></p>
<form data-pcov-appearance-form>
<fieldset><legend><?php esc_html_e( 'Logo and colors', 'portalcove' ); ?></legend>
<div class="pcov-admin__field"><label for="pcov-appearance-logo"><?php esc_html_e( 'Logo image ID', 'portalcove' ); ?></label><div><input type="number" id="pcov-appearance-logo" name="logo_id" min="0" max="9007199254740991" step="1" value="<?php echo esc_attr( (string) $values['logo_id'] ); ?>" required aria-describedby="pcov-appearance-logo-help"><div class="pcov-appearance__actions"><button type="button" class="button" data-pcov-appearance-choose <?php disabled( ! $view['can_choose_logo'] ); ?>><?php esc_html_e( 'Choose image', 'portalcove' ); ?></button><button type="button" class="button" data-pcov-appearance-remove><?php esc_html_e( 'Remove logo', 'portalcove' ); ?></button></div><p class="pcov-admin__help" id="pcov-appearance-logo-help"><?php esc_html_e( 'Choose an existing WordPress image you can edit. Zero shows the portal title. Changing this ID requires saving before a new image can be previewed.', 'portalcove' ); ?></p></div></div>
	<?php
	foreach ( array(
		'primary_color'   => __( 'Primary color', 'portalcove' ),
		'secondary_color' => __( 'Secondary color', 'portalcove' ),
	) as $key => $label ) :
		?>
<div class="pcov-admin__field"><label for="pcov-appearance-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label><div><input type="color" id="pcov-appearance-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $values[ $key ] ); ?>"><output data-pcov-appearance-color="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $values[ $key ] ); ?></output></div></div>
	<?php endforeach; ?>
<p><label><input type="checkbox" name="use_gradient" <?php checked( $values['use_gradient'] ); ?>> <?php esc_html_e( 'Use a gradient between the two colors', 'portalcove' ); ?></label></p>
</fieldset>
<fieldset><legend><?php esc_html_e( 'Dimensions', 'portalcove' ); ?></legend><p class="pcov-admin__help"><?php esc_html_e( 'Values are in pixels. The portal still fits smaller screens; the sidebar width applies to sidebar navigation.', 'portalcove' ); ?></p>
	<?php foreach ( $dimensions as $key => $details ) : ?>
<div class="pcov-admin__field"><label for="pcov-appearance-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $details[0] ); ?></label><div><input type="number" id="pcov-appearance-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" min="<?php echo esc_attr( (string) $details[1] ); ?>" max="<?php echo esc_attr( (string) $details[2] ); ?>" step="1" required value="<?php echo esc_attr( (string) $values[ $key ] ); ?>" aria-describedby="pcov-appearance-<?php echo esc_attr( $key ); ?>-help"><p class="pcov-admin__help" id="pcov-appearance-<?php echo esc_attr( $key ); ?>-help"><?php echo esc_html( sprintf( /* translators: 1: minimum pixels, 2: maximum pixels. */ __( '%1$d–%2$d px', 'portalcove' ), $details[1], $details[2] ) ); ?></p></div></div>
	<?php endforeach; ?>
</fieldset>
<fieldset><legend><?php esc_html_e( 'Role visibility', 'portalcove' ); ?></legend><p class="pcov-admin__help"><?php esc_html_e( 'These choices change presentation only. They do not grant or remove account, content or administration permissions. Normal identity and admin-bar visibility remain when no roles are selected.', 'portalcove' ); ?></p>
	<?php
	foreach ( array(
		'identity_hidden_roles'  => __( 'Hide the portal identity header for these roles', 'portalcove' ),
		'admin_bar_hidden_roles' => __( 'Hide the WordPress admin bar for these roles', 'portalcove' ),
	) as $key => $label ) :
		?>
<fieldset class="pcov-appearance__roles"><legend><?php echo esc_html( $label ); ?></legend>
						<?php foreach ( $view['roles'] as $role ) : ?>
<label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $role['id'] ); ?>" <?php checked( in_array( $role['id'], $values[ $key ], true ) ); ?>> <?php echo esc_html( $role['name'] ); ?></label>
	<?php endforeach; ?>
						<?php
						if ( 'admin_bar_hidden_roles' === $key ) :
							?>
							<p class="pcov-admin__help"><?php esc_html_e( 'Users who can manage WordPress options keep the admin bar so administration recovery stays reachable.', 'portalcove' ); ?></p><?php endif; ?>
</fieldset>
	<?php endforeach; ?>
</fieldset>
<aside class="pcov-appearance__sample" aria-labelledby="pcov-appearance-sample-title"><h3 id="pcov-appearance-sample-title"><?php esc_html_e( 'Appearance sample', 'portalcove' ); ?></h3><div data-pcov-appearance-sample><img data-pcov-appearance-logo src="<?php echo esc_url( $view['logo_url'] ); ?>" alt="" <?php echo '' === $view['logo_url'] ? 'hidden' : ''; ?>><strong><?php esc_html_e( 'Your portal', 'portalcove' ); ?></strong><span><?php esc_html_e( 'Local color and logo sample. Dimensions apply to the saved portal.', 'portalcove' ); ?></span></div></aside>
<p><a href="<?php echo esc_url( $view['dashboards_url'] ); ?>"><?php esc_html_e( 'Choose sidebar or horizontal navigation and contained or full canvas layout in Dashboards.', 'portalcove' ); ?></a></p>
<div class="pcov-appearance__actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save appearance', 'portalcove' ); ?></button><button type="button" class="button" data-pcov-appearance-reload><?php esc_html_e( 'Reload saved appearance', 'portalcove' ); ?></button></div><p class="pcov-admin__help"><?php esc_html_e( 'Reload replaces the unsaved appearance values shown here. General page routes and other settings remain unchanged.', 'portalcove' ); ?></p><p data-pcov-appearance-status role="status" aria-live="polite" tabindex="-1"></p>
</form></section>
	<?php
}
