<?php
/**
 * Finite native administration entrypoints and supporting AJAX actions.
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
 * Describes the ten supported native workflow families.
 *
 * @since 0.1.0
 */
final class Pcov_NativeSurfaces {
	/**
	 * Exact core importer registration identity, not customer-facing prose.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const PCOV_IMPORTER_ID = 'wordpress';

	/**
	 * Returns exact native page actions; omitted actions use the first value.
	 *
	 * @since 0.1.0
	 * @return array<string,array<string,array>> Family, entrypoint and action definitions.
	 */
	public static function pcov_pages(): array {
		return array(
			'N01' => array(
				'edit.php'     => array( 'list', 'edit', 'trash', 'untrash', 'delete' ),
				'post-new.php' => array( 'create-screen' ),
				'post.php'     => array( 'edit', 'post', 'editpost', 'preview', 'trash', 'untrash', 'delete', 'editattachment', 'toggle-custom-fields' ),
				'revision.php' => array( 'view', 'restore' ),
			),
			'N02' => array(
				'upload.php'       => array( 'list', 'attach', 'detach', 'trash', 'untrash', 'delete' ),
				'media-new.php'    => array( 'upload-screen', 'html-upload' ),
				'media.php'        => array( 'edit', 'editattachment' ),
				'async-upload.php' => array( 'upload-attachment', 'native-legacy-upload' ),
			),
			'N03' => array(
				'edit-tags.php' => array( 'list', 'add-tag', 'edit', 'editedtag', 'delete', 'bulk-delete' ),
				'term.php'      => array( 'edit-screen' ),
			),
			'N04' => array(
				'edit-comments.php' => array( 'list', 'approve', 'unapprove', 'spam', 'unspam', 'trash', 'untrash', 'delete' ),
				'comment.php'       => array( 'editcomment', 'editedcomment', 'delete', 'approve', 'trash', 'spam', 'deletecomment', 'trashcomment', 'untrashcomment', 'spamcomment', 'unspamcomment', 'approvecomment', 'unapprovecomment' ),
			),
			'N05' => array(
				'users.php'     => array( 'list', 'promote', 'delete', 'dodelete', 'resetpassword' ),
				'user-new.php'  => array( 'createuser' ),
				'user-edit.php' => array( 'edit', 'update' ),
				'profile.php'   => array( 'edit', 'update' ),
			),
			'N06' => array( 'nav-menus.php' => array( 'edit', 'add-menu-item', 'move-down-menu-item', 'move-up-menu-item', 'delete-menu-item', 'delete', 'delete_menus', 'update', 'locations' ) ),
			'N07' => array( 'widgets.php' => array( 'view', 'save', 'edit', 'delete', 'add', 'update', 'save-widget', 'delete-widget' ) ),
			'N08' => array(
				'options-general.php' => array( 'view' ),
				'options.php'         => array( 'update' ),
			),
			'N09' => array(
				'plugins.php'        => array( 'list', 'activate', 'activate-selected', 'deactivate', 'deactivate-selected', 'update-selected', 'error_scrape' ),
				'plugin-install.php' => array( 'browse', 'plugin-information', 'upload-tab' ),
				'themes.php'         => array( 'list', 'activate' ),
				'theme-install.php'  => array( 'browse', 'theme-information', 'upload-tab' ),
				'update.php'         => array( 'update-selected', 'upgrade-plugin', 'activate-plugin', 'install-plugin', 'upload-plugin', 'upload-plugin-cancel-overwrite', 'upgrade-theme', 'update-selected-themes', 'install-theme', 'upload-theme', 'upload-theme-cancel-overwrite' ),
			),
			'N10' => array(
				'export.php' => array( 'screen', 'download' ),
				'import.php' => array( 'catalog' ),
				'admin.php'  => array( 'importer' ),
			),
		);
	}

	/**
	 * Returns exact AJAX action families; core still owns their callbacks/nonces.
	 *
	 * @since 0.1.0
	 * @return array<string,array<string>> Registered support groups.
	 */
	public static function pcov_ajax(): array {
		return array(
			'editor'      => array( 'ajax-tag-search', 'get-tagcloud', 'add-tag', 'add-meta', 'delete-meta', 'wp-link-ajax', 'get-permalink', 'sample-permalink', 'inline-save', 'set-post-thumbnail', 'wp-remove-post-lock', 'get-revision-diffs', 'heartbeat', 'parse-embed', 'parse-media-shortcode', 'oembed-cache' ),
			'media'       => array( 'upload-attachment', 'get-attachment', 'query-attachments', 'save-attachment', 'save-attachment-compat', 'save-attachment-order', 'send-attachment-to-editor', 'send-link-to-editor', 'media-create-image-subsizes', 'image-editor', 'imgedit-preview', 'crop-image', 'set-attachment-thumbnail', 'find_posts', 'delete-post', 'trash-post', 'untrash-post', 'delete-page', 'get-post-thumbnail-html' ),
			'terms'       => array( 'ajax-tag-search', 'get-tagcloud', 'add-tag', 'delete-tag', 'inline-save-tax' ),
			'comments'    => array( 'get-comments', 'replyto-comment', 'edit-comment', 'delete-comment', 'dim-comment' ),
			'users'       => array( 'generate-password', 'save-user-color-scheme', 'destroy-sessions', 'send-password-reset' ),
			'menus'       => array( 'add-menu-item', 'menu-get-metabox', 'menu-locations-save', 'menu-quick-search' ),
			'widgets'     => array( 'widgets-order', 'save-widget', 'update-widget', 'delete-inactive-widgets' ),
			'preferences' => array( 'closed-postboxes', 'hidden-columns', 'meta-box-order', 'rest-nonce' ),
			'maintenance' => array( 'query-themes', 'search-plugins', 'search-install-plugins', 'install-plugin', 'activate-plugin', 'update-plugin', 'install-theme', 'update-theme' ),
		);
	}
}
