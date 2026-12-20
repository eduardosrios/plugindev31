<?php
/**
 * DocumentService boundary.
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
 * Defines the DocumentService contract.
 *
 * @since 0.1.0
 */
interface Pcov_DocumentService {

	/**
	 * Create.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $document_kind Document kind for this domain operation.
	 * @param array  $target Server-resolved target and current revision.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult data.asset=AssetRef.
	 */
	public function pcov_create( array $actor, string $document_kind, array $target, array $context ): array|\WP_Error;

	/**
	 * Open.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $asset Asset for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error StreamDescriptor.
	 */
	public function pcov_open( array $actor, array $asset, array $context ): array|\WP_Error;
}
