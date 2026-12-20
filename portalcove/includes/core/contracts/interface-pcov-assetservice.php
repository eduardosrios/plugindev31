<?php
/**
 * AssetService boundary.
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
 * Defines the AssetService contract.
 *
 * @since 0.1.0
 */
interface Pcov_AssetService {

	/**
	 * Begin.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $form Trusted saved form and schema.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $metadata Metadata for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult data.asset=AssetDescriptor.
	 */
	public function pcov_begin( array $actor, array $form, array $target, array $metadata, array $context ): array|\WP_Error;

	/**
	 * Put chunk.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $chunk Chunk for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult data.asset=AssetDescriptor.
	 */
	public function pcov_put_chunk( array $actor, array $chunk, array $context ): array|\WP_Error;

	/**
	 * Complete.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $asset Asset for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult data.asset=AssetDescriptor.
	 */
	public function pcov_complete( array $actor, array $asset, array $context ): array|\WP_Error;

	/**
	 * Resolve.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $form Trusted saved form and schema.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $asset Asset for this domain operation.
	 * @return array|\WP_Error AssetDescriptor.
	 */
	public function pcov_resolve( array $actor, array $form, array $target, array $asset ): array|\WP_Error;

	/**
	 * Bind.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param array  $assets Assets for this domain operation.
	 * @param array  $target Server-resolved target and current revision.
	 * @param string $visibility Visibility for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_bind( array $actor, array $assets, array $target, string $visibility, array $context ): array|\WP_Error;

	/**
	 * Open stream.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $asset Asset for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error StreamDescriptor.
	 */
	public function pcov_open_stream( array $actor, array $asset, array $context ): array|\WP_Error;

	/**
	 * Remove.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $asset Asset for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_remove( array $actor, array $asset, array $context ): array|\WP_Error;
}
