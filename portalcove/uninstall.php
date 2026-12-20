<?php
/**
 * Explicit owned-data removal entry point.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( true !== get_option( 'pcov_remove_data_on_uninstall', false ) ) {
	return;
}

delete_option( 'pcov_version' );
delete_option( 'pcov_remove_data_on_uninstall' );

$pcov_administrator = get_role( 'administrator' );
if ( null !== $pcov_administrator ) {
	$pcov_administrator->remove_cap( 'pcov_manage' );
}
