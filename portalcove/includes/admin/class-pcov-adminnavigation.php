<?php
/**
 * Canonical plugin-owned admin destinations.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Keeps sidebar and header navigation in one finite order.
 *
 * @since 0.1.0
 */
final class Pcov_AdminNavigation {
	/**
	 * Lists the real, fixed destinations with translated customer labels.
	 *
	 * @since 0.1.0
	 * @return array<string,array> Ordered labels, URLs and external flags.
	 */
	public static function pcov_items(): array {
		$labels = array(
			'overview'        => __( 'Overview', 'portalcove' ),
			'dashboards'      => __( 'Dashboards', 'portalcove' ),
			'forms'           => __( 'Forms', 'portalcove' ),
			'directories'     => __( 'Directories', 'portalcove' ),
			'access'          => __( 'Access', 'portalcove' ),
			'billing'         => __( 'Billing', 'portalcove' ),
			'notifications'   => __( 'Notifications', 'portalcove' ),
			'email-transport' => __( 'Email transport', 'portalcove' ),
			'delivery'        => __( 'Delivery', 'portalcove' ),
			'settings'        => __( 'Settings', 'portalcove' ),
			'advanced'        => __( 'Advanced', 'portalcove' ),
			'tools'           => __( 'Tools', 'portalcove' ),
			'export-import'   => __( 'Export/Import', 'portalcove' ),
			'instructions'    => __( 'Instructions', 'portalcove' ),
			'support'         => __( 'Support', 'portalcove' ),
		);
		$items  = array();
		foreach ( $labels as $key => $label ) {
			$items[ $key ] = array(
				'label'    => $label,
				'url'      => self::pcov_url( $key ),
				'external' => 'support' === $key,
			);
		}
		return $items;
	}
	/**
	 * Resolves an allowlisted destination instead of accepting an arbitrary URL.
	 *
	 * @since 0.1.0
	 * @param string $key Fixed destination key.
	 * @return string Actual local admin URL or configured external support URL.
	 */
	public static function pcov_url( string $key ): string {
		if ( 'support' === $key ) {
			return 'https://codecanyon.net/user/webdesigntrade'; }
		if ( ! in_array( $key, array( 'overview', 'dashboards', 'forms', 'directories', 'access', 'billing', 'notifications', 'email-transport', 'delivery', 'settings', 'advanced', 'tools', 'export-import', 'instructions' ), true ) ) {
			return ''; }
		return admin_url( 'admin.php?page=pcov-' . $key );
	}
}
