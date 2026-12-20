<?php
/**
 * Plugin Name: PortalCove
 * Plugin URI: https://codecanyon.net/user/webdesigntrade
 * Description: Controlled frontend administration and user dashboards.
 * Version: 0.1.0
 * Requires at least: 7.2
 * Requires PHP: 8.3
 * Author: WebDesignTrade
 * Author URI: https://codecanyon.net/user/webdesigntrade
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: portalcove
 * Domain Path: /languages
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PCOV_VERSION', '0.1.0' );
define( 'PCOV_FILE', __FILE__ );
define( 'PCOV_PATH', plugin_dir_path( __FILE__ ) );
define( 'PCOV_URL', plugin_dir_url( __FILE__ ) );

require_once PCOV_PATH . 'includes/core/class-pcov-contracts.php';
Pcov_Contracts::pcov_load();

require_once PCOV_PATH . 'includes/storage/class-pcov-assetschema.php';
require_once PCOV_PATH . 'includes/storage/class-pcov-wordpressassetrepository.php';
require_once PCOV_PATH . 'includes/storage/class-pcov-schema.php';
require_once PCOV_PATH . 'includes/storage/class-pcov-wordpressoperationrepository.php';
require_once PCOV_PATH . 'includes/storage/class-pcov-definitiontypes.php';
require_once PCOV_PATH . 'includes/storage/class-pcov-wordpressdefinitionrepository.php';

require_once PCOV_PATH . 'includes/core/class-pcov-lifecycle.php';
require_once PCOV_PATH . 'includes/core/class-pcov-operations.php';
require_once PCOV_PATH . 'includes/access/class-pcov-accesssettings.php';
require_once PCOV_PATH . 'includes/access/class-pcov-wordpressactorresolver.php';
require_once PCOV_PATH . 'includes/access/class-pcov-wordpresspolicy.php';
require_once PCOV_PATH . 'includes/access/class-pcov-wordpressroleservice.php';
require_once PCOV_PATH . 'includes/access/class-pcov-backendrestriction.php';
require_once PCOV_PATH . 'includes/access/class-pcov-contentvisibility.php';
require_once PCOV_PATH . 'includes/admin-bridge/surfaces/class-pcov-nativesurfaces.php';
require_once PCOV_PATH . 'includes/admin-bridge/class-pcov-screenregistry.php';
require_once PCOV_PATH . 'includes/admin-bridge/class-pcov-bridgepolicy.php';
require_once PCOV_PATH . 'includes/admin-bridge/surfaces/class-pcov-nativescope.php';
require_once PCOV_PATH . 'includes/admin-bridge/surfaces/class-pcov-importflow.php';
require_once PCOV_PATH . 'includes/admin-bridge/class-pcov-wordpressnativebridge.php';
require_once PCOV_PATH . 'includes/portal/class-pcov-context.php';
require_once PCOV_PATH . 'includes/portal/class-pcov-appearance.php';
require_once PCOV_PATH . 'includes/portal/class-pcov-navigation.php';
require_once PCOV_PATH . 'includes/portal/class-pcov-screenpreferences.php';
require_once PCOV_PATH . 'includes/portal/class-pcov-shell.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-formerrors.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-fieldtypes.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-decimal.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-fieldshapes.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-formconstraints.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-formschema.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-applicability.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-defaults.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-taxonomyfields.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-validation.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-wordpressformservice.php';
require_once PCOV_PATH . 'includes/workflow/class-pcov-wordpressworkflowrules.php';
require_once PCOV_PATH . 'includes/content/class-pcov-wordpresscontentservice.php';
require_once PCOV_PATH . 'includes/http/class-pcov-requestjson.php';
require_once PCOV_PATH . 'includes/media/class-pcov-wordpressassetservice.php';
require_once PCOV_PATH . 'includes/media/class-pcov-richmedia.php';
require_once PCOV_PATH . 'includes/media/class-pcov-mediapicker.php';
require_once PCOV_PATH . 'includes/http/class-pcov-mediaroutes.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-formprogress.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-formpreview.php';
require_once PCOV_PATH . 'includes/forms/class-pcov-formruntime.php';
require_once PCOV_PATH . 'includes/http/class-pcov-formroutes.php';
require_once PCOV_PATH . 'includes/http/class-pcov-contentroutes.php';
require_once PCOV_PATH . 'includes/admin/class-pcov-adminnavigation.php';
require_once PCOV_PATH . 'includes/admin/class-pcov-adminsettings.php';
require_once PCOV_PATH . 'includes/admin/class-pcov-admin.php';
require_once PCOV_PATH . 'includes/placement/class-pcov-placementservice.php';
require_once PCOV_PATH . 'includes/placement/class-pcov-shortcodes.php';
require_once PCOV_PATH . 'includes/placement/class-pcov-blocks.php';
require_once PCOV_PATH . 'includes/placement/class-pcov-placementproviders.php';
require_once PCOV_PATH . 'includes/core/class-pcov-nativecontext.php';
require_once PCOV_PATH . 'includes/storage/class-pcov-notificationschema.php';
require_once PCOV_PATH . 'includes/storage/class-pcov-wordpressnotificationrepository.php';
require_once PCOV_PATH . 'includes/notifications/class-pcov-notificationrecipients.php';
require_once PCOV_PATH . 'includes/notifications/class-pcov-notificationtemplates.php';
require_once PCOV_PATH . 'includes/notifications/transports/class-pcov-localsmtp.php';
require_once PCOV_PATH . 'includes/notifications/transports/class-pcov-sendgridsmtp.php';
require_once PCOV_PATH . 'includes/notifications/transports/class-pcov-sessmtp.php';
require_once PCOV_PATH . 'includes/notifications/transports/class-pcov-nativemail.php';
require_once PCOV_PATH . 'includes/notifications/class-pcov-eventnotifications.php';
require_once PCOV_PATH . 'includes/notifications/class-pcov-queue.php';
require_once PCOV_PATH . 'includes/notifications/class-pcov-queue-worker.php';
require_once PCOV_PATH . 'includes/notifications/class-pcov-notificationauthority.php';
require_once PCOV_PATH . 'includes/notifications/class-pcov-notificationmodule.php';
require_once PCOV_PATH . 'includes/http/class-pcov-notificationroutes.php';
require_once PCOV_PATH . 'includes/core/class-pcov-application.php';
require_once PCOV_PATH . 'includes/core/class-pcov-plugin.php';

register_activation_hook( __FILE__, array( Pcov_Lifecycle::class, 'pcov_activate' ) );
register_deactivation_hook( __FILE__, array( Pcov_Lifecycle::class, 'pcov_deactivate' ) );

add_action( 'plugins_loaded', array( Pcov_Plugin::pcov_instance(), 'pcov_boot' ), 20 );
