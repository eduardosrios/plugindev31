<?php
/**
 * DefinitionRepository boundary.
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
 * Defines the DefinitionRepository contract.
 *
 * @since 0.1.0
 */
interface Pcov_DefinitionRepository {

	/**
	 * Get definition.
	 *
	 * @since 0.1.0
	 * @param string $kind Registered resource kind.
	 * @param int    $id Positive resource identifier.
	 * @return array|null|\WP_Error Definition|null.
	 */
	public function pcov_get_definition( string $kind, int $id ): array|null|\WP_Error;

	/**
	 * List definitions.
	 *
	 * @since 0.1.0
	 * @param string $kind Registered resource kind.
	 * @param array  $scope Policy-produced collection scope.
	 * @param array  $query Validated bounded query arguments.
	 * @return array|\WP_Error Page<Definition>.
	 */
	public function pcov_list_definitions( string $kind, array $scope, array $query ): array|\WP_Error;

	/**
	 * Cas definition.
	 *
	 * @since 0.1.0
	 * @param array    $definition Definition for this domain operation.
	 * @param int|null $expected_revision Expected current revision; null only for creation.
	 * @return array|\WP_Error Definition.
	 */
	public function pcov_cas_definition( array $definition, ?int $expected_revision ): array|\WP_Error;

	/**
	 * Get settings.
	 *
	 * @since 0.1.0
	 * @param string $group Registered settings group.
	 * @return array|\WP_Error {revision:int,values:array,secret_configured:map<string,bool>}.
	 */
	public function pcov_get_settings( string $group ): array|\WP_Error;

	/**
	 * Cas settings.
	 *
	 * @since 0.1.0
	 * @param string $group Registered settings group.
	 * @param array  $validated_patch Validated patch for this domain operation.
	 * @param int    $expected_revision Expected current revision; null only for creation.
	 * @return array|\WP_Error revisioned settings snapshot without secret values.
	 */
	public function pcov_cas_settings( string $group, array $validated_patch, int $expected_revision ): array|\WP_Error;

	/**
	 * Object revision.
	 *
	 * @since 0.1.0
	 * @param string $kind Registered resource kind.
	 * @param int    $id Positive resource identifier.
	 * @return int|\WP_Error current logical revision.
	 */
	public function pcov_object_revision( string $kind, int $id ): int|\WP_Error;

	/**
	 * Bump object revision.
	 *
	 * @since 0.1.0
	 * @param string $kind Registered resource kind.
	 * @param int    $id Positive resource identifier.
	 * @return int|\WP_Error new logical revision.
	 */
	public function pcov_bump_object_revision( string $kind, int $id ): int|\WP_Error;
}
