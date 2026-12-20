<?php
/**
 * Fixed internal operation names.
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
 * Keeps application action identity independent of request values.
 *
 * @since 0.1.0
 */
final class Pcov_Operations {
	/**
	 * Selected policy action names; transport handlers register separately.
	 *
	 * @since 0.1.0
	 * @var string[]
	 */
	private const PCOV_KEYS = array(
		'pcov_content_list',
		'pcov_content_read',
		'pcov_content_create',
		'pcov_content_edit',
		'pcov_content_trash',
		'pcov_content_untrash',
		'pcov_content_delete',
		'pcov_content_duplicate',
		'pcov_content_preview',
		'pcov_content_transition',
		'pcov_submission_save_draft',
		'pcov_submission_submit',
		'pcov_guest_save_draft',
		'pcov_guest_submit',
		'pcov_term_list',
		'pcov_term_read',
		'pcov_term_create',
		'pcov_term_edit',
		'pcov_term_delete',
		'pcov_term_assign',
		'pcov_auth_login',
		'pcov_auth_logout',
		'pcov_auth_request_reset',
		'pcov_auth_reset_password',
		'pcov_auth_change_password',
		'pcov_auth_social_sign_in',
		'pcov_account_register',
		'pcov_account_request_review',
		'pcov_account_approve',
		'pcov_account_deny',
		'pcov_account_verify',
		'pcov_profile_read',
		'pcov_profile_edit',
		'pcov_user_list',
		'pcov_user_create',
		'pcov_user_edit',
		'pcov_user_export',
		'pcov_guest_open',
		'pcov_guest_resolve',
		'pcov_guest_verify',
		'pcov_guest_expire',
		'pcov_asset_begin',
		'pcov_asset_write_chunk',
		'pcov_asset_complete',
		'pcov_asset_resolve',
		'pcov_asset_bind',
		'pcov_asset_read',
		'pcov_asset_remove',
		'pcov_asset_promote',
		'pcov_message_threads',
		'pcov_message_read',
		'pcov_message_send',
		'pcov_message_hide_for_me',
		'pcov_billing_quote',
		'pcov_billing_create_order',
		'pcov_billing_checkout',
		'pcov_billing_apply_event',
		'pcov_billing_manual_approve',
		'pcov_billing_manual_reject',
		'pcov_billing_read_order',
		'pcov_entitlement_check',
		'pcov_entitlement_assign',
		'pcov_entitlement_replace',
		'pcov_entitlement_transition',
		'pcov_usage_reserve',
		'pcov_usage_commit',
		'pcov_usage_release',
		'pcov_usage_restore_permanent_delete',
		'pcov_notification_dispatch',
		'pcov_notification_list',
		'pcov_notification_retry',
		'pcov_notification_cancel',
		'pcov_notification_work',
		'pcov_enrollment_dispatch',
		'pcov_definition_read',
		'pcov_definition_save',
		'pcov_settings_read',
		'pcov_settings_save',
		'pcov_preferences_read',
		'pcov_preferences_save',
		'pcov_announcement_dismiss',
		'pcov_role_list',
		'pcov_role_create',
		'pcov_role_edit',
		'pcov_role_assign',
		'pcov_role_delete',
		'pcov_native_resolve',
		'pcov_native_authorize',
		'pcov_directory_list',
		'pcov_directory_read',
		'pcov_report_read',
		'pcov_activity_record',
		'pcov_configuration_export',
		'pcov_configuration_inspect',
		'pcov_configuration_import',
		'pcov_tool_run',
		'pcov_document_create',
		'pcov_document_read',
		'pcov_comment_list',
		'pcov_comment_edit',
		'pcov_comment_transition',
		'pcov_adapter_execute',
		'pcov_provider_event_verify',
	);

	/**
	 * Returns finite internal action names without granting their execution.
	 *
	 * @since 0.1.0
	 * @return string[] Exact policy registry.
	 */
	public static function pcov_keys(): array {
		return self::PCOV_KEYS;
	}
}
