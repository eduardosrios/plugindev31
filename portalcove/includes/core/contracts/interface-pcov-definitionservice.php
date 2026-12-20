<?php
/**
 * DefinitionService boundary.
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
 * Defines the DefinitionService contract.
 *
 * @since 0.1.0
 */
interface Pcov_DefinitionService {

	/**
	 * Read.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $kind Registered resource kind.
	 * @param int    $id Positive resource identifier.
	 * @return array|\WP_Error Definition.
	 */
	public function pcov_read( array $actor, string $kind, int $id ): array|\WP_Error;

	/**
	 * Save.
	 *
	 * @since 0.1.0
	 * @param array    $actor Server-resolved actor and authority.
	 * @param array    $definition Definition for this domain operation.
	 * @param int|null $expected_revision Expected current revision; null only for creation.
	 * @param array    $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_save( array $actor, array $definition, ?int $expected_revision, array $context ): array|\WP_Error;

	/**
	 * Settings.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $group Registered settings group.
	 * @return array|\WP_Error allowlisted settings DTO.
	 */
	public function pcov_settings( array $actor, string $group ): array|\WP_Error;

	/**
	 * Save settings.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $group Registered settings group.
	 * @param array  $patch Internal validated field patch.
	 * @param int    $expected_revision Expected current revision; null only for creation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_save_settings( array $actor, string $group, array $patch, int $expected_revision, array $context ): array|\WP_Error;

	/**
	 * Preferences.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $screen_key Screen key for this domain operation.
	 * @return array|\WP_Error current-user preferences DTO.
	 */
	public function pcov_preferences( array $actor, string $screen_key ): array|\WP_Error;

	/**
	 * Save preferences.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $screen_key Screen key for this domain operation.
	 * @param array  $values Values for this domain operation.
	 * @param int    $expected_revision Expected current revision; null only for creation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_save_preferences( array $actor, string $screen_key, array $values, int $expected_revision, array $context ): array|\WP_Error;
}
