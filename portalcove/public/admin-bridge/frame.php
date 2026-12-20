<?php
/**
 * Authorized native frame view; the caller supplies the resolved descriptor.
 *
 * @package PortalCove
 * @since 0.1.0
 */

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
if ( ! isset( $pcov_frame ) || ! is_array( $pcov_frame ) ) {
	return; }
foreach ( array( 'url', 'origin', 'channel', 'title', 'return_url', 'recovery_url', 'admin_path', 'timeout_ms' ) as $pcov_frame_key ) {
	if ( ! array_key_exists( $pcov_frame_key, $pcov_frame ) ) {
		return; }
}
?>
<section class="pcov-native-frame" data-pcov-native-frame data-pcov-origin="<?php echo esc_attr( $pcov_frame['origin'] ); ?>" data-pcov-channel="<?php echo esc_attr( $pcov_frame['channel'] ); ?>" data-pcov-admin-path="<?php echo esc_attr( $pcov_frame['admin_path'] ); ?>" data-pcov-timeout="<?php echo esc_attr( (string) $pcov_frame['timeout_ms'] ); ?>">
	<p role="status" aria-live="polite" data-pcov-native-status><?php esc_html_e( 'Loading WordPress administration…', 'portalcove' ); ?></p>
	<p><a data-pcov-native-open href="<?php echo esc_url( $pcov_frame['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open administration separately', 'portalcove' ); ?></a> · <a href="<?php echo esc_url( $pcov_frame['return_url'] ); ?>"><?php esc_html_e( 'Return to the portal', 'portalcove' ); ?></a> · <a href="<?php echo esc_url( $pcov_frame['recovery_url'] ); ?>"><?php esc_html_e( 'Administration recovery', 'portalcove' ); ?></a></p>
	<iframe class="pcov-native-frame__child" data-pcov-native-child src="<?php echo esc_url( $pcov_frame['url'] ); ?>" title="<?php echo esc_attr( $pcov_frame['title'] ); ?>" aria-busy="true" referrerpolicy="strict-origin-when-cross-origin" width="100%" height="720"></iframe>
</section>
