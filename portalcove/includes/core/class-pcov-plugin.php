<?php
/**
 * PortalCove's explicit application entry point.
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
 * Registers the application's implemented modules once.
 *
 * @since 0.1.0
 */
final class Pcov_Plugin {

	/**
	 * Current request's application instance.
	 *
	 * @since 0.1.0
	 * @var Pcov_Plugin|null
	 */
	private static ?Pcov_Plugin $pcov_instance = null;

	/**
	 * Whether this request has registered application hooks.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private bool $pcov_booted = false;

	/**
	 * Returns the request's single application entry point.
	 *
	 * @since 0.1.0
	 * @return Pcov_Plugin Application instance.
	 */
	public static function pcov_instance(): Pcov_Plugin {
		if ( null === self::$pcov_instance ) {
			self::$pcov_instance = new self();
		}
		return self::$pcov_instance;
	}

	/**
	 * Registers the implemented application without changing customer data.
	 *
	 * @since 0.1.0
	 */
	public function pcov_boot(): void {
		if ( $this->pcov_booted ) {
			return;
		}
		$this->pcov_booted = true;
		add_action( 'init', array( Pcov_DefinitionTypes::class, 'pcov_register' ), 5 );
		add_action( 'init', array( Pcov_Lifecycle::class, 'pcov_reconcile_storage' ), 6 );
		add_action( 'pcov_continue_content_index', array( Pcov_Lifecycle::class, 'pcov_reconcile_storage' ) );
		add_action( 'init', array( Pcov_Lifecycle::class, 'pcov_initialize_owner' ), 6 );

		add_action( 'init', array( $this, 'pcov_start_application' ), 7 );
	}

	/**
	 * Constructs translated application services after WordPress initialization.
	 *
	 * @since 0.1.0
	 */
	public function pcov_start_application(): void {
		global $wpdb;
		$pcov_application = new Pcov_Application( $wpdb );
		$pcov_application->pcov_register();

		/**
		 * Fires after PortalCove's request bootstrap is available.
		 *
		 * @since 0.1.0
		 * @param Pcov_Plugin $pcov_plugin Application entry point.
		 */
		do_action( 'pcov_loaded', $this );
	}
}
