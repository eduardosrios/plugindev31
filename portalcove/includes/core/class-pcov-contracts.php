<?php
/**
 * Fixed service-interface declarations.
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
 * Loads only the fixed original application contracts.
 *
 * @since 0.1.0
 */
final class Pcov_Contracts {

	/**
	 * Loads the fixed domain interfaces without constructing services.
	 *
	 * @since 0.1.0
	 */
	public static function pcov_load(): void {
		foreach ( array(
			'interface-pcov-actorresolver.php',
			'interface-pcov-policy.php',
			'interface-pcov-formservice.php',
			'interface-pcov-submissionservice.php',
			'interface-pcov-contentservice.php',
			'interface-pcov-workflowrules.php',
			'interface-pcov-termservice.php',
			'interface-pcov-accountservice.php',
			'interface-pcov-authenticationservice.php',
			'interface-pcov-guestservice.php',
			'interface-pcov-assetservice.php',
			'interface-pcov-messageservice.php',
			'interface-pcov-billingservice.php',
			'interface-pcov-entitlementservice.php',
			'interface-pcov-usageservice.php',
			'interface-pcov-notificationservice.php',
			'interface-pcov-adapter.php',
			'interface-pcov-paymentverifier.php',
			'interface-pcov-definitionservice.php',
			'interface-pcov-roleservice.php',
			'interface-pcov-nativebridge.php',
			'interface-pcov-directoryservice.php',
			'interface-pcov-reportservice.php',
			'interface-pcov-portabilityservice.php',
			'interface-pcov-toolservice.php',
			'interface-pcov-documentservice.php',
			'interface-pcov-commentservice.php',
			'interface-pcov-operationrepository.php',
			'interface-pcov-definitionrepository.php',
			'interface-pcov-guestrepository.php',
			'interface-pcov-assetrepository.php',
			'interface-pcov-messagerepository.php',
			'interface-pcov-ledgerrepository.php',
			'interface-pcov-usagerepository.php',
			'interface-pcov-notificationrepository.php',
			'interface-pcov-activityrepository.php',
		) as $pcov_contract_file ) {
			require_once PCOV_PATH . 'includes/core/contracts/' . $pcov_contract_file;
		}
	}
}
