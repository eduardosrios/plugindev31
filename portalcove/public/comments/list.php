<?php
/**
 * Authorized native comment table.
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
 * Renders only server-authorized rows and finite action references.
 *
 * @since 0.1.0
 * @param array $model Authorized list model and trusted transport.
 * @return string Escaped component HTML.
 */
function pcov_comment_list( array $model ): string {
	$labels   = array(
		'approve'    => __( 'Approve', 'portalcove' ),
		'unapprove'  => __( 'Unapprove', 'portalcove' ),
		'quick_edit' => __( 'Quick edit', 'portalcove' ),
		'spam'       => __( 'Mark as spam', 'portalcove' ),
		'trash'      => __( 'Move to trash', 'portalcove' ),
	);
	$statuses = array(
		'all'        => __( 'All active comments', 'portalcove' ),
		'approved'   => __( 'Approved', 'portalcove' ),
		'unapproved' => __( 'Pending', 'portalcove' ),
		'spam'       => __( 'Spam', 'portalcove' ),
		'trash'      => __( 'Trash', 'portalcove' ),
	);
	$instance = $model['instance_id'];
	ob_start();
	?>
	<section class="pcov-comments pcov-content" id="<?php echo esc_attr( $instance ); ?>" data-pcov-comments="<?php echo esc_attr( wp_json_encode( $model['transport'] ) ); ?>">
		<h2><?php esc_html_e( 'Comments', 'portalcove' ); ?></h2>
		<p><?php esc_html_e( 'Manage comments on content you are permitted to review.', 'portalcove' ); ?></p>
		<form data-pcov-comment-filters>
			<div class="pcov-comments__field">
			<label for="<?php echo esc_attr( $instance . '-type' ); ?>"><?php esc_html_e( 'Content type', 'portalcove' ); ?></label>
			<select id="<?php echo esc_attr( $instance . '-type' ); ?>" name="post_type">
				<?php foreach ( $model['post_types'] as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $model['filters']['post_type'] ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			</div>
			<div class="pcov-comments__field">
			<label for="<?php echo esc_attr( $instance . '-status' ); ?>"><?php esc_html_e( 'Status', 'portalcove' ); ?></label>
			<select id="<?php echo esc_attr( $instance . '-status' ); ?>" name="status">
				<?php foreach ( $statuses as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $model['filters']['status'] ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			</div>
			<div class="pcov-comments__field">
			<label for="<?php echo esc_attr( $instance . '-search' ); ?>"><?php esc_html_e( 'Search comments', 'portalcove' ); ?></label>
			<input type="search" id="<?php echo esc_attr( $instance . '-search' ); ?>" name="search" value="<?php echo esc_attr( $model['filters']['search'] ); ?>" maxlength="200">
			</div>
			<div class="pcov-comments__field">
			<label for="<?php echo esc_attr( $instance . '-per-page' ); ?>"><?php esc_html_e( 'Comments per page', 'portalcove' ); ?></label>
			<select id="<?php echo esc_attr( $instance . '-per-page' ); ?>" name="per_page">
				<?php foreach ( array_unique( array( 10, 20, 50, 100, $model['filters']['per_page'] ) ) as $size ) : ?>
					<option value="<?php echo esc_attr( (string) $size ); ?>" <?php selected( $size, $model['filters']['per_page'] ); ?>><?php echo esc_html( (string) $size ); ?></option>
				<?php endforeach; ?>
			</select>
			</div>
			<button type="submit"><?php esc_html_e( 'Filter', 'portalcove' ); ?></button>
		</form>
		<p data-pcov-comment-feedback role="status" aria-live="polite" tabindex="-1"></p>
		<form data-pcov-comment-bulk>
			<label for="<?php echo esc_attr( $instance . '-bulk' ); ?>"><?php esc_html_e( 'Selected comments', 'portalcove' ); ?></label>
			<select id="<?php echo esc_attr( $instance . '-bulk' ); ?>" name="action">
				<?php foreach ( $labels as $key => $label ) : ?>
					<?php if ( 'quick_edit' !== $key ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endif; ?>
				<?php endforeach; ?>
			</select>
			<button type="submit"><?php esc_html_e( 'Apply to selected comments', 'portalcove' ); ?></button>
			<p><?php esc_html_e( 'Only checked comments on this page are selected. Every item is checked again before any change.', 'portalcove' ); ?></p>
			<div class="pcov-content__table-wrap" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Comments table', 'portalcove' ); ?>">
				<table>
					<caption>
					<?php
						/* translators: %d: Authorized comment count for these filters. */
						echo esc_html( sprintf( __( '%d permitted comments match these filters.', 'portalcove' ), $model['total'] ) );
					?>
					</caption>
					<thead><tr>
						<th scope="col"><label><input type="checkbox" data-pcov-comment-select-all> <?php esc_html_e( 'Select page', 'portalcove' ); ?></label></th>
						<th scope="col"><?php esc_html_e( 'Author', 'portalcove' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Comment', 'portalcove' ); ?></th>
						<th scope="col"><?php esc_html_e( 'In response to', 'portalcove' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status and actions', 'portalcove' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $model['items'] as $item ) : ?>
							<tr data-pcov-comment-row="<?php echo esc_attr( (string) $item['ref']['id'] ); ?>" data-pcov-comment-ref="<?php echo esc_attr( wp_json_encode( $item['ref'] ) ); ?>">
								<td><label><input type="checkbox" name="selected" value="<?php echo esc_attr( (string) $item['ref']['id'] ); ?>" <?php disabled( array() === $item['actions'] ); ?>>
									<span>
									<?php
										/* translators: %d: Native comment identifier. */
										echo esc_html( sprintf( __( 'Select comment %d', 'portalcove' ), $item['ref']['id'] ) );
									?>
									</span></label></td>
								<td><?php echo esc_html( $item['author'] ); ?></td>
								<td><?php echo esc_html( $item['excerpt'] ); ?><br><small><?php echo esc_html( $item['date'] ); ?></small></td>
								<td><?php echo esc_html( $item['parent_title'] ); ?></td>
								<td><?php echo esc_html( $statuses[ $item['status'] ] ); ?>
									<?php foreach ( $item['actions'] as $action ) : ?>
										<button type="button" data-pcov-comment-action="<?php echo esc_attr( $action ); ?>"><?php echo esc_html( $labels[ $action ] ); ?></button>
									<?php endforeach; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						<?php if ( array() === $model['items'] ) : ?>
							<tr><td colspan="5"><?php esc_html_e( 'No permitted comments match these filters.', 'portalcove' ); ?></td></tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</form>
		<div data-pcov-comment-editor></div>
		<nav aria-label="<?php esc_attr_e( 'Comment pages', 'portalcove' ); ?>">
			<button type="button" data-pcov-comment-page="<?php echo esc_attr( (string) max( 1, $model['filters']['page'] - 1 ) ); ?>" <?php disabled( 1 === $model['filters']['page'] ); ?>><?php esc_html_e( 'Previous', 'portalcove' ); ?></button>
			<span>
			<?php
				/* translators: 1: Current page. 2: Total permitted pages. */
				echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'portalcove' ), $model['filters']['page'], $model['pages'] ) );
			?>
			</span>
			<button type="button" data-pcov-comment-page="<?php echo esc_attr( (string) min( $model['pages'], $model['filters']['page'] + 1 ) ); ?>" <?php disabled( $model['pages'] === $model['filters']['page'] ); ?>><?php esc_html_e( 'Next', 'portalcove' ); ?></button>
		</nav>
		<button type="button" data-pcov-comment-refresh><?php esc_html_e( 'Refresh current comments', 'portalcove' ); ?></button>
	</section>
	<?php
	return (string) ob_get_clean();
}
