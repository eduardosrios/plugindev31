<?php
/**
 * Read-first scoped tools and minimal activity diagnostics.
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
 * Renders actual root-supplied health and activity reports without executing commands.
 *
 * @since 0.1.0
 * @param array $view Frame plus health, activity, tool_action, filter_url, activity_query and links.
 */
function pcov_render_tools( array $view ): void {
	$health    = $view['health'] ?? null;
	$activity  = $view['activity'] ?? null;
	$action    = $view['tool_action'] ?? '';
	$connected = is_string( $action ) && Pcov_Context::pcov_local_url( $action );
	$notice    = $view['notice'] ?? null;
	if ( is_array( $notice ) && in_array( $notice['status'] ?? null, array( 'success', 'error' ), true ) && is_string( $notice['message'] ?? null ) ) {
		?>
		<div class="pcov-admin__notice <?php echo 'error' === $notice['status'] ? 'pcov-admin__notice--error' : ''; ?>" role="<?php echo 'error' === $notice['status'] ? 'alert' : 'status'; ?>"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
		<?php
	}
	?>
	<section class="pcov-admin__panel" aria-labelledby="pcov-health-title">
		<h2 id="pcov-health-title"><?php esc_html_e( 'Portal health', 'portalcove' ); ?></h2>
		<p><?php esc_html_e( 'Review required storage, system pages and configured services before choosing a repair. Repairs preserve existing content and settings.', 'portalcove' ); ?></p>
		<?php if ( is_wp_error( $health ) || ! is_array( $health ) ) : ?>
			<p role="status"><?php echo esc_html( is_wp_error( $health ) ? $health->get_error_message() : __( 'The current health report is unavailable.', 'portalcove' ) ); ?></p>
		<?php else : ?>
			<table class="widefat striped"><caption class="screen-reader-text"><?php esc_html_e( 'Current configuration and required storage checks', 'portalcove' ); ?></caption><thead><tr><th scope="col"><?php esc_html_e( 'Check', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Details', 'portalcove' ); ?></th></tr></thead><tbody>
			<?php foreach ( $health['items'] as $item ) : ?>
				<tr><th scope="row"><?php echo esc_html( $item['label'] ); ?></th><td><?php echo esc_html( pcov_tool_status_label( $item['status'] ) ); ?></td><td><?php echo esc_html( $item['message'] ); ?>
				<?php
				if ( ! empty( $item['missing_columns'] ) ) :
					?>
					<p><?php esc_html_e( 'Missing columns:', 'portalcove' ); ?> <code><?php echo esc_html( implode( ', ', $item['missing_columns'] ) ); ?></code></p><?php endif; ?>
				<?php
				if ( ! empty( $item['url'] ) ) :
					?>
					<a href="<?php echo esc_url( $item['url'] ); ?>"><?php esc_html_e( 'Review configuration', 'portalcove' ); ?></a><?php endif; ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<?php if ( $health['repair_available'] ) : ?>
				<form method="post" action="<?php echo esc_url( $connected ? $action : '' ); ?>" data-pcov-tools-form>
					<input type="hidden" name="pcov_tool" value="health_repair"><input type="hidden" name="report_key" value="<?php echo esc_attr( $health['report_key'] ); ?>"><input type="hidden" name="nonce" value="<?php echo esc_attr( $health['repair_nonce'] ); ?>">
					<p><?php esc_html_e( 'Repair only the missing PortalCove tables or columns shown above. This action does not delete records or reset settings.', 'portalcove' ); ?></p><button type="submit" class="button" <?php disabled( ! $connected ); ?>><?php esc_html_e( 'Repair reported storage', 'portalcove' ); ?></button>
				</form>
			<?php endif; ?>
		<?php endif; ?>
		<p>
		<?php
		foreach ( $view['links'] ?? array() as $link ) :
			?>
			<?php
			if ( is_string( $link['url'] ?? null ) && Pcov_Context::pcov_local_url( $link['url'] ) && is_string( $link['label'] ?? null ) ) :
				?>
			<a href="<?php echo esc_url( $link['url'] ); ?>"><?php echo esc_html( $link['label'] ); ?></a> <?php endif; ?><?php endforeach; ?></p>
	</section>
	<section class="pcov-admin__panel" aria-labelledby="pcov-activity-title">
		<h2 id="pcov-activity-title"><?php esc_html_e( 'Activity diagnostics', 'portalcove' ); ?></h2>
		<p><?php esc_html_e( 'Recent PortalCove administrator actions only. Records contain actor ID, action, category, status and time. Passwords, tokens, content and message bodies are excluded. At most 500 records are kept.', 'portalcove' ); ?></p>
		<?php if ( is_wp_error( $activity ) || ! is_array( $activity ) ) : ?>
			<p role="status"><?php echo esc_html( is_wp_error( $activity ) ? $activity->get_error_message() : __( 'Activity diagnostics are currently unavailable.', 'portalcove' ) ); ?></p>
		<?php else : ?>
			<?php $filter_url = $view['filter_url'] ?? ''; ?>
			<?php if ( is_string( $filter_url ) && Pcov_Context::pcov_local_url( $filter_url ) ) : ?>
				<form method="get" action="<?php echo esc_url( $filter_url ); ?>">
					<input type="hidden" name="page" value="pcov-tools">
					<label for="pcov-activity-search"><?php esc_html_e( 'Find action or actor ID', 'portalcove' ); ?></label> <input id="pcov-activity-search" type="search" name="activity_search" maxlength="96" value="<?php echo esc_attr( $view['activity_query']['search'] ?? '' ); ?>">
					<label for="pcov-activity-category"><?php esc_html_e( 'Category', 'portalcove' ); ?></label> <select id="pcov-activity-category" name="activity_category"><option value=""><?php esc_html_e( 'All categories', 'portalcove' ); ?></option>
					<?php
					foreach ( pcov_activity_categories() as $key => $label ) :
						?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $view['activity_query']['category'] ?? '' ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select> <button class="button" type="submit"><?php esc_html_e( 'Filter activity', 'portalcove' ); ?></button>
				</form>
			<?php endif; ?>
			<p><?php echo esc_html( sprintf( /* translators: %d: retained matching activity count. */ _n( '%d matching record', '%d matching records', $activity['total'], 'portalcove' ), $activity['total'] ) ); ?></p>
			<table class="widefat striped"><caption class="screen-reader-text"><?php esc_html_e( 'Retained PortalCove activity records', 'portalcove' ); ?></caption><thead><tr><th scope="col"><?php esc_html_e( 'Time', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Actor ID', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Action', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Category', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'portalcove' ); ?></th></tr></thead><tbody>
			<?php
			foreach ( $activity['items'] as $event ) :
				?>
				<tr><td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $event['time'] ) ); ?></td><td><?php echo esc_html( (string) $event['actor_id'] ); ?></td><td><code><?php echo esc_html( $event['action'] ); ?></code></td><td><?php echo esc_html( pcov_activity_categories()[ $event['category'] ] ?? $event['category'] ); ?></td><td><?php echo esc_html( pcov_tool_status_label( $event['status'] ) ); ?></td></tr><?php endforeach; ?>
			<?php
			if ( array() === $activity['items'] ) :
				?>
				<tr><td colspan="5"><?php esc_html_e( 'No retained actions match these filters.', 'portalcove' ); ?></td></tr><?php endif; ?>
			</tbody></table>
			<?php
			if ( is_string( $filter_url ) && Pcov_Context::pcov_local_url( $filter_url ) ) :
				?>
				<p>
				<?php
				foreach ( array(
					-1 => __( 'Previous page', 'portalcove' ),
					1  => __( 'Next page', 'portalcove' ),
				) as $direction => $label ) :
					?>
								<?php $next = $activity['page'] + $direction; ?>
					<?php
					if ( $next >= 1 && ( $next - 1 ) * $activity['per_page'] < $activity['total'] ) :
						?>
	<a href="
						<?php
						echo esc_url(
							add_query_arg(
								array(
									'page'              => 'pcov-tools',
									'activity_page'     => $next,
									'activity_search'   => $view['activity_query']['search'] ?? '',
									'activity_category' => $view['activity_query']['category'] ?? '',
								),
								$filter_url
							)
						);
						?>
	"><?php echo esc_html( $label ); ?></a> <?php endif; ?><?php endforeach; ?></p><?php endif; ?>
			<form method="post" action="<?php echo esc_url( $connected ? $action : '' ); ?>" data-pcov-tools-form>
				<input type="hidden" name="pcov_tool" value="activity_retention"><input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) $activity['revision'] ); ?>"><input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'pcov_activity_retention' ) ); ?>">
				<p><label for="pcov-activity-retention"><?php esc_html_e( 'Retain activity for', 'portalcove' ); ?></label> <select id="pcov-activity-retention" name="retention_days" <?php disabled( ! $connected ); ?>>
				<?php
				foreach ( array( 7, 30, 90 ) as $days ) :
					?>
					<option value="<?php echo esc_attr( (string) $days ); ?>" <?php selected( $days, $activity['retention_days'] ); ?>><?php echo esc_html( sprintf( /* translators: %d: activity retention days. */ __( '%d days', 'portalcove' ), $days ) ); ?></option><?php endforeach; ?></select> <button type="submit" class="button" <?php disabled( ! $connected ); ?>><?php esc_html_e( 'Save retention', 'portalcove' ); ?></button></p>
			</form>
			<form method="post" action="<?php echo esc_url( $connected ? $action : '' ); ?>" data-pcov-tools-form data-pcov-confirm="<?php esc_attr_e( 'Clear only PortalCove activity diagnostics? Content, settings and users will remain unchanged.', 'portalcove' ); ?>">
				<input type="hidden" name="pcov_tool" value="activity_clear"><input type="hidden" name="expected_revision" value="<?php echo esc_attr( (string) $activity['revision'] ); ?>"><input type="hidden" name="retention_days" value="<?php echo esc_attr( (string) $activity['retention_days'] ); ?>"><input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'pcov_activity_clear' ) ); ?>">
				<p><label><input type="checkbox" name="confirm_clear" value="1" required <?php disabled( ! $connected ); ?>> <?php esc_html_e( 'I want to clear only these activity records.', 'portalcove' ); ?></label> <button type="submit" class="button" <?php disabled( ! $connected ); ?>><?php esc_html_e( 'Clear activity records', 'portalcove' ); ?></button></p>
			</form>
		<?php endif; ?>
		<?php
		if ( ! $connected ) :
			?>
			<p role="status"><?php esc_html_e( 'Tool actions are waiting for their current server connection.', 'portalcove' ); ?></p><?php endif; ?>
	</section>
	<?php
}

/**
 * Provides familiar labels for the finite safe activity categories.
 *
 * @since 0.1.0
 * @return array Category key to translated label.
 */
function pcov_activity_categories(): array {
	return array(
		'configuration' => __( 'Configuration', 'portalcove' ),
		'content'       => __( 'Content', 'portalcove' ),
		'media'         => __( 'Media', 'portalcove' ),
		'access'        => __( 'Access', 'portalcove' ),
		'billing'       => __( 'Billing', 'portalcove' ),
		'integration'   => __( 'Integration', 'portalcove' ),
	);
}

/**
 * Labels current health and activity states without implying an unknown success.
 *
 * @since 0.1.0
 * @param string $status Fixed report or event state.
 * @return string Translated human-readable state.
 */
function pcov_tool_status_label( string $status ): string {
	$labels = array(
		'ok'      => __( 'Ready', 'portalcove' ),
		'warning' => __( 'Needs attention', 'portalcove' ),
		'error'   => __( 'Unavailable', 'portalcove' ),
		'success' => __( 'Completed', 'portalcove' ),
		'failure' => __( 'Failed', 'portalcove' ),
		'pending' => __( 'Pending', 'portalcove' ),
	);
	return $labels[ $status ] ?? __( 'Unknown', 'portalcove' );
}
