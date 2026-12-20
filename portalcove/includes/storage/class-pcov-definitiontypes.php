<?php
/**
 * Fixed protected definition types and states.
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
 * Registers private configuration documents, never public content.
 *
 * @since 0.1.0
 */
final class Pcov_DefinitionTypes {

	/**
	 * Fixed document kind to protected post-type map.
	 *
	 * @since 0.1.0
	 * @var array<string,string>
	 */
	private const PCOV_TYPES = array(
		'form'                  => 'pcov_form',
		'dashboard'             => 'pcov_dashboard',
		'plan'                  => 'pcov_plan',
		'announcement'          => 'pcov_announcement',
		'field_set'             => 'pcov_field_set',
		'content_type'          => 'pcov_content_type',
		'taxonomy'              => 'pcov_taxonomy',
		'account_request'       => 'pcov_account_request',
		'notification_template' => 'pcov_notice_template',
	);

	/**
	 * Fixed lifecycle states; domain services validate allowed transitions.
	 *
	 * @since 0.1.0
	 * @var string[]
	 */
	private const PCOV_STATES = array( 'draft', 'enabled', 'disabled', 'active', 'inactive', 'published', 'archived', 'pending', 'approved', 'rejected', 'expired', 'cancelled' );

	/**
	 * Registers the finite protected types and nonpublic states on init.
	 *
	 * @since 0.1.0
	 */
	public static function pcov_register(): void {
		foreach ( self::PCOV_STATES as $state ) {
			register_post_status(
				'pcov_' . $state,
				array(
					'public'                    => false,
					'private'                   => true,
					'internal'                  => true,
					'exclude_from_search'       => true,
					'show_in_admin_all_list'    => false,
					'show_in_admin_status_list' => false,
				)
			);
		}
		foreach ( self::PCOV_TYPES as $post_type ) {
			register_post_type(
				$post_type,
				array(
					'public'              => false,
					'publicly_queryable'  => false,
					'exclude_from_search' => true,
					'show_ui'             => false,
					'show_in_menu'        => false,
					'show_in_nav_menus'   => false,
					'show_in_rest'        => false,
					'has_archive'         => false,
					'rewrite'             => false,
					'query_var'           => false,
					'can_export'          => false,
					'delete_with_user'    => false,
					'supports'            => array( 'title', 'editor', 'revisions' ),
					'capability_type'     => 'pcov_definition',
					'map_meta_cap'        => true,
				)
			);
		}
	}

	/**
	 * Resolves a fixed kind without accepting arbitrary post types.
	 *
	 * @since 0.1.0
	 * @param string $kind Exact registered definition kind.
	 * @return string|null Protected post type, or null for an unknown kind.
	 */
	public static function pcov_post_type( string $kind ): ?string {
		return self::PCOV_TYPES[ $kind ] ?? null;
	}

	/**
	 * Returns the immutable kind/type map for lifecycle integration.
	 *
	 * @since 0.1.0
	 * @return array<string,string> Exact protected types.
	 */
	public static function pcov_types(): array {
		return self::PCOV_TYPES;
	}

	/**
	 * Resolves a document state to its nonpublic native status.
	 *
	 * @since 0.1.0
	 * @param string $state Validated domain lifecycle state.
	 * @return string|null Protected post status, or null for an unknown state.
	 */
	public static function pcov_status( string $state ): ?string {
		return in_array( $state, self::PCOV_STATES, true ) ? 'pcov_' . $state : null;
	}

	/**
	 * Returns all protected native statuses for a bounded collection query.
	 *
	 * @since 0.1.0
	 * @return string[] Exact nonpublic native statuses.
	 */
	public static function pcov_statuses(): array {
		return array_map( array( self::class, 'pcov_status' ), self::PCOV_STATES );
	}
}
