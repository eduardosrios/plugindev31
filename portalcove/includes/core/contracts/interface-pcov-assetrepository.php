<?php
/**
 * AssetRepository boundary.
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
 * Defines the AssetRepository contract.
 *
 * @since 0.1.0
 */
interface Pcov_AssetRepository {

	/**
	 * Insert asset.
	 *
	 * @since 0.1.0
	 * @param array $metadata Metadata for this domain operation.
	 * @return array|\WP_Error AssetDescriptor.
	 */
	public function pcov_insert_asset( array $metadata ): array|\WP_Error;

	/**
	 * Write chunk.
	 *
	 * @since 0.1.0
	 * @param int    $asset_id Asset id for this domain operation.
	 * @param int    $index Index for this domain operation.
	 * @param string $bytes Bytes for this domain operation.
	 * @param int    $expected_revision Expected current revision; null only for creation.
	 * @return array|\WP_Error AssetDescriptor.
	 */
	public function pcov_write_chunk( int $asset_id, int $index, string $bytes, int $expected_revision ): array|\WP_Error;

	/**
	 * Finalize asset.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Asset id for this domain operation.
	 * @param int $expected_revision Expected current revision; null only for creation.
	 * @return array|\WP_Error AssetDescriptor.
	 */
	public function pcov_finalize_asset( int $asset_id, int $expected_revision ): array|\WP_Error;

	/**
	 * Read asset.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Asset id for this domain operation.
	 * @return array|null|\WP_Error AssetDescriptor|null.
	 */
	public function pcov_read_asset( int $asset_id ): array|null|\WP_Error;

	/**
	 * Bind assets.
	 *
	 * @since 0.1.0
	 * @param array  $asset_ids Asset ids for this domain operation.
	 * @param array  $target Server-resolved target and current revision.
	 * @param string $visibility Visibility for this domain operation.
	 * @param array  $expected_revisions Expected revisions for this domain operation.
	 * @return array|\WP_Error bound AssetDescriptor list.
	 */
	public function pcov_bind_assets( array $asset_ids, array $target, string $visibility, array $expected_revisions ): array|\WP_Error;

	/**
	 * Chunks.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Asset id for this domain operation.
	 * @return iterable|\WP_Error iterable<int,string|\WP_Error>|\WP_Error.
	 */
	public function pcov_chunks( int $asset_id ): iterable|\WP_Error;

	/**
	 * Delete asset.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Asset id for this domain operation.
	 * @param int $expected_revision Expected current revision; null only for creation.
	 * @return bool|\WP_Error true after authorized staged/private metadata+chunk removal.
	 */
	public function pcov_delete_asset( int $asset_id, int $expected_revision ): bool|\WP_Error;

	/**
	 * Records a completed native attachment promotion using revision comparison.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Persisted private asset identifier.
	 * @param int $attachment_id Actual native attachment created by authorized promotion.
	 * @param int $expected_revision Exact current asset revision.
	 * @return array|\WP_Error Updated AssetDescriptor or a conflict/error.
	 */
	public function pcov_record_promotion( int $asset_id, int $attachment_id, int $expected_revision ): array|\WP_Error;

	/**
	 * Lists bounded asset metadata within an already authorized resource scope.
	 *
	 * @since 0.1.0
	 * @param array $scope Server-resolved owner, participant or bound-resource scope.
	 * @param array $query Validated finite filters and bounded pagination.
	 * @return array|\WP_Error Scoped Page of AssetDescriptor records without file bytes.
	 */
	public function pcov_list_assets( array $scope, array $query ): array|\WP_Error;
}
