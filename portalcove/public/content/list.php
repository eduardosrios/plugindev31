<?php
/**
 * Scoped content collection markup.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Renders one independent collection with real filters and allowed actions.
 *
 * @since 0.1.0
 * @param array $view Current authorized view model.
 * @return string Escaped component markup.
 */
function pcov_render_content_list( array $view ): string {
	$transport = $view['transport'];
	$filters   = $view['filters'];
	$available = null !== $transport['list_url'];
	ob_start();
	?>
	<section class="pcov-portal pcov-content" id="<?php echo esc_attr( $view['instance_id'] ); ?>" data-pcov-content="<?php echo esc_attr( $view['instance_id'] ); ?>" data-pcov-transport="<?php echo esc_attr( wp_json_encode( $transport ) ); ?>" data-pcov-page-current="<?php echo esc_attr( (string) $view['page'] ); ?>" data-pcov-form="<?php echo esc_attr( (string) $view['anchor_form_id'] ); ?>" data-pcov-presentation="<?php echo esc_attr( $view['settings']['presentation'] ); ?>">
		<header class="pcov-content__header"><div><h2 tabindex="-1"><?php echo esc_html( $view['settings']['title'] ); ?></h2>
		<?php
		if ( $view['settings']['show_count'] ) :
			?>
			<p>
			<?php
			echo esc_html(
				sprintf( /* translators: %s: number of permitted matching content records. */
					_n( '%s matching record', '%s matching records', $view['total'], 'portalcove' ),
					number_format_i18n( $view['total'] )
				)
			);
			?>
				</p><?php endif; ?></div>
		<?php
		if ( $view['can_create'] && null !== $transport['editor_url'] && null !== $transport['page_url'] ) :
			?>
			<a class="pcov-content__primary" href="
			<?php
			echo esc_url(
				add_query_arg(
					array(
						'pcov_content_form' => $view['anchor_form_id'],
						'pcov_content_edit' => 0,
					),
					$transport['page_url'] ?? ''
				)
			);
			?>
			" data-pcov-open="create" data-pcov-form-id="<?php echo esc_attr( (string) $view['form']['form_id'] ); ?>"><?php esc_html_e( 'Add Content', 'portalcove' ); ?></a><?php endif; ?></header>
		<?php
		if ( '' !== $view['author_bio'] ) :
			?>
			<p class="pcov-content__bio"><?php echo esc_html( $view['author_bio'] ); ?></p><?php endif; ?>
		<div class="pcov-content__feedback" data-pcov-feedback role="status" aria-live="polite" tabindex="-1" hidden></div>
		<?php
		if ( ! $available ) :
			?>
			<p class="pcov-content__notice"><?php esc_html_e( 'Interactive content routes are not configured. The current permitted results remain available below.', 'portalcove' ); ?></p><?php endif; ?>
		<form class="pcov-content__filters" data-pcov-filters method="get" action="<?php echo esc_url( $transport['page_url'] ?? '' ); ?>">
			<label><?php esc_html_e( 'Search', 'portalcove' ); ?><input type="search" name="search" maxlength="200" value="<?php echo esc_attr( $filters['search'] ?? '' ); ?>" /></label>
			<label><?php esc_html_e( 'Content Form', 'portalcove' ); ?><select name="form_id">
			<?php
			foreach ( $view['forms'] as $form ) :
				?>
				<option data-pcov-type="<?php echo esc_attr( $form['target']['type'] ); ?>" value="<?php echo esc_attr( (string) $form['form_id'] ); ?>" <?php selected( $view['form']['form_id'], $form['form_id'] ); ?>>
				<?php
				echo esc_html(
					$form['title'] ?? sprintf( /* translators: %d: saved content form identifier. */
						__( 'Form %d', 'portalcove' ),
						$form['form_id']
					)
				);
				?>
										</option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Content Type', 'portalcove' ); ?><select name="post_type">
			<?php
			foreach ( array_unique( array_map( static fn( $form ) => $form['target']['type'], $view['forms'] ) ) as $type ) :
				$type_object = get_post_type_object( $type );
				?>
				<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $view['form']['target']['type'], $type ); ?>><?php echo esc_html( $type_object ? $type_object->labels->singular_name : $type ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Status', 'portalcove' ); ?><select name="status"><option value=""><?php esc_html_e( 'All Allowed Statuses', 'portalcove' ); ?></option>
			<?php
			foreach ( $view['form']['workflow']['allowed_statuses'] ?? array( 'draft', 'pending' ) as $state ) :
				$status = get_post_status_object( $state );
				if ( ! $status ) {
					continue; }
				?>
				<option value="<?php echo esc_attr( $state ); ?>" <?php selected( $filters['status'] ?? '', $state ); ?>><?php echo esc_html( $status->label ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'From', 'portalcove' ); ?><input type="date" name="date_from" value="<?php echo esc_attr( $filters['date_from'] ?? '' ); ?>" /></label>
			<label><?php esc_html_e( 'To', 'portalcove' ); ?><input type="date" name="date_to" value="<?php echo esc_attr( $filters['date_to'] ?? '' ); ?>" /></label>
			<?php
			if ( $view['tag_options'] ) :
				?>
				<label><?php esc_html_e( 'Tags', 'portalcove' ); ?><select multiple name="tag_ids">
				<?php
				foreach ( $view['tag_options'] as $tag ) :
					?>
				<option value="<?php echo esc_attr( (string) $tag['id'] ); ?>" <?php selected( in_array( $tag['id'], $filters['tag_ids'] ?? array(), true ) ); ?>><?php echo esc_html( $tag['label'] ); ?></option><?php endforeach; ?></select></label><?php endif; ?>
			<label><?php esc_html_e( 'Sort By', 'portalcove' ); ?><select name="orderby">
			<?php
			foreach ( array(
				'date'     => __( 'Date', 'portalcove' ),
				'modified' => __( 'Modified', 'portalcove' ),
				'title'    => __( 'Title', 'portalcove' ),
			) as $key => $label ) :
				?>
	<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['orderby'] ?? 'date', $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Order', 'portalcove' ); ?><select name="order"><option value="desc" <?php selected( $filters['order'] ?? 'desc', 'desc' ); ?>><?php esc_html_e( 'Descending', 'portalcove' ); ?></option><option value="asc" <?php selected( $filters['order'] ?? 'desc', 'asc' ); ?>><?php esc_html_e( 'Ascending', 'portalcove' ); ?></option></select></label>
			<label><?php esc_html_e( 'Per Page', 'portalcove' ); ?><select name="per_page">
			<?php
			foreach ( array_unique( array( 10, 20, 50, 100, $view['per_page'] ) ) as $size ) :
				?>
				<option value="<?php echo esc_attr( (string) $size ); ?>" <?php selected( $view['per_page'], $size ); ?>><?php echo esc_html( (string) $size ); ?></option><?php endforeach; ?></select></label>
			<div class="pcov-content__filter-actions"><button type="submit"><?php esc_html_e( 'Apply Filters', 'portalcove' ); ?></button><button type="button" data-pcov-reset><?php esc_html_e( 'Reset', 'portalcove' ); ?></button></div>
		</form>
		<?php
		if ( $view['preferences'] ) :
			?>
			<details class="pcov-content__preferences"><summary><?php esc_html_e( 'Screen Options', 'portalcove' ); ?></summary><form data-pcov-preferences data-pcov-revision="<?php echo esc_attr( (string) $view['preferences']['revision'] ); ?>">
			<?php
			foreach ( $view['settings']['columns'] as $column ) :
				?>
			<label><input type="checkbox" name="columns" value="<?php echo esc_attr( $column ); ?>" <?php checked( in_array( $column, $view['columns'], true ) ); ?> <?php disabled( 'title', $column ); ?> /><?php echo esc_html( pcov_content_column_label( $column, $view['form'] ) ); ?></label><?php endforeach; ?><button type="submit" <?php disabled( null === $transport['preferences_url'] ); ?>><?php esc_html_e( 'Save My Screen Options', 'portalcove' ); ?></button></form></details><?php endif; ?>
		<?php
		if ( ! $view['items'] ) :
			?>
			<div class="pcov-content__empty"><p><?php echo esc_html( $view['settings']['empty_text'] ); ?></p>
			<?php
			if ( $view['can_create'] && null !== $transport['editor_url'] && null !== $transport['page_url'] ) :
				?>
			<a href="
						<?php
						echo esc_url(
							add_query_arg(
								array(
									'pcov_content_form' => $view['anchor_form_id'],
									'pcov_content_edit' => 0,
								),
								$transport['page_url'] ?? ''
							)
						);
						?>
			" data-pcov-open="create" data-pcov-form-id="<?php echo esc_attr( (string) $view['form']['form_id'] ); ?>"><?php esc_html_e( 'Add Content', 'portalcove' ); ?></a><?php endif; ?></div>
		<?php else : ?>
			<?php
			if ( null !== $transport['action_url'] ) :
				?>
				<div class="pcov-content__bulk"><label><input type="checkbox" data-pcov-select-all /><?php esc_html_e( 'Select Visible Records', 'portalcove' ); ?></label><button type="button" data-pcov-bulk="trash"><?php esc_html_e( 'Move Selected to Trash', 'portalcove' ); ?></button></div><?php endif; ?>
		<div class="pcov-content__table-wrap" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Content records', 'portalcove' ); ?>"><table><caption class="screen-reader-text"><?php echo esc_html( $view['settings']['title'] ); ?></caption><thead><tr><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'portalcove' ); ?></span></th>
			<?php
			foreach ( $view['columns'] as $column ) :
				?>
			<th scope="col"><?php echo esc_html( pcov_content_column_label( $column, $view['form'] ) ); ?></th><?php endforeach; ?></tr></thead><tbody>
			<?php
			foreach ( $view['items'] as $row ) :
				?>
				<tr data-pcov-record="<?php echo esc_attr( (string) $row['id'] ); ?>" data-pcov-revision="<?php echo esc_attr( (string) $row['revision'] ); ?>"><td><input type="checkbox" data-pcov-select aria-label="
				<?php
				echo esc_attr(
					sprintf( /* translators: %s: title of the selected content record. */
						__( 'Select %s', 'portalcove' ),
						$row['title']
					)
				);
				?>
										" <?php disabled( ! in_array( 'trash', $row['actions'], true ) ); ?> /></td>
				<?php
				foreach ( $view['columns'] as $column ) :
					?>
				<td><?php if ( 'actions' === $column ) : ?>
			<div class="pcov-content__row-actions">
					<?php
					if ( $row['view_url'] ) :
						?>
				<a href="<?php echo esc_url( $row['view_url'] ); ?>"><?php esc_html_e( 'View', 'portalcove' ); ?></a><?php endif; ?>
					<?php
					if ( in_array( 'edit', $row['actions'], true ) && null !== $transport['editor_url'] && null !== $transport['page_url'] ) :
						?>
					<a href="
						<?php
						echo esc_url(
							add_query_arg(
								array(
									'pcov_content_form' => $view['anchor_form_id'],
									'pcov_content_edit' => $row['id'],
								),
								$transport['page_url'] ?? ''
							)
						);
						?>
	" data-pcov-open="edit" data-pcov-record-id="<?php echo esc_attr( (string) $row['id'] ); ?>" data-pcov-form-id="<?php echo esc_attr( (string) $row['form_id'] ); ?>"><?php esc_html_e( 'Edit', 'portalcove' ); ?></a><?php endif; ?>
					<?php
					foreach ( array(
						'duplicate' => __( 'Duplicate', 'portalcove' ),
						'trash'     => __( 'Move to Trash', 'portalcove' ),
						'untrash'   => __( 'Restore', 'portalcove' ),
					) as $action => $label ) :
						if ( ! in_array( $action, $row['actions'], true ) || null === $transport['action_url'] ) {
								continue; }
						?>
	<button type="button" data-pcov-action="<?php echo esc_attr( $action ); ?>"><?php echo esc_html( $label ); ?></button><?php endforeach; ?>
					<?php echo wp_kses( pcov_render_content_review( $row, null !== $transport['action_url'] ), pcov_content_html_allowlist() ); ?>
					<?php
					if ( $row['form_error'] ) :
						?>
				<span class="pcov-content__notice"><?php echo esc_html( $row['form_error'] ); ?></span><?php endif; ?></div>
					<?php
							elseif ( str_starts_with( $column, 'field:' ) && in_array( 'edit', $row['actions'], true ) && $view['inline_available'] && in_array( substr( $column, 6 ), $view['settings']['inline_fields'], true ) && null !== $transport['editor_url'] ) :
								?>
							<span><?php echo esc_html( pcov_content_cell( $column, $row ) ); ?></span><button type="button" data-pcov-open="inline" data-pcov-field-id="<?php echo esc_attr( substr( $column, 6 ) ); ?>" data-pcov-record-id="<?php echo esc_attr( (string) $row['id'] ); ?>" data-pcov-form-id="<?php echo esc_attr( (string) $row['form_id'] ); ?>"><?php esc_html_e( 'Edit Field', 'portalcove' ); ?></button>
								<?php
							elseif ( 'image' === $column && isset( $row['details']['image']['url'] ) ) :
								?>
				<img class="pcov-content__thumbnail" src="<?php echo esc_url( $row['details']['image']['url'] ); ?>" alt="<?php echo esc_attr( $row['details']['image']['alt'] ?? '' ); ?>" width="64" height="64" loading="lazy" />
								<?php
							else :
								echo esc_html( pcov_content_cell( $column, $row ) );
								endif;
							?>
			</td><?php endforeach; ?></tr><?php endforeach; ?>
		</tbody></table></div>
		<nav class="pcov-content__pagination" aria-label="<?php esc_attr_e( 'Content pages', 'portalcove' ); ?>"><button type="button" data-pcov-page="<?php echo esc_attr( (string) max( 1, $view['page'] - 1 ) ); ?>" <?php disabled( ! $available || $view['page'] <= 1 ); ?>><?php esc_html_e( 'Previous', 'portalcove' ); ?></button><span>
			<?php
			echo esc_html(
				sprintf( /* translators: 1: current page number, 2: number of permitted result pages. */
					__( 'Page %1$d of %2$d', 'portalcove' ),
					$view['page'],
					$view['pages']
				)
			);
			?>
															</span><button type="button" data-pcov-page="<?php echo esc_attr( (string) ( $view['page'] + 1 ) ); ?>" <?php disabled( ! $available || $view['page'] >= $view['pages'] ); ?>><?php esc_html_e( 'Next', 'portalcove' ); ?></button></nav>
		<?php endif; ?>
		<dialog class="pcov-content__dialog" data-pcov-editor-dialog aria-label="<?php esc_attr_e( 'Content editor', 'portalcove' ); ?>"><button type="button" data-pcov-close><?php esc_html_e( 'Close', 'portalcove' ); ?></button><div data-pcov-editor-body></div></dialog>
		<dialog class="pcov-content__confirm" data-pcov-confirm aria-label="<?php esc_attr_e( 'Confirm Content Action', 'portalcove' ); ?>"><h3><?php esc_html_e( 'Confirm Action', 'portalcove' ); ?></h3><p data-pcov-confirm-text></p><div class="pcov-content__confirm-actions"><button type="button" data-pcov-confirm-cancel><?php esc_html_e( 'Cancel', 'portalcove' ); ?></button><button type="button" data-pcov-confirm-accept><?php esc_html_e( 'Continue', 'portalcove' ); ?></button></div></dialog>
	</section>
	<?php
	return (string) ob_get_clean();
}
/**
 * Returns the human label of an actual supported column.
 *
 * @since 0.1.0
 * @param string $column Saved finite column.
 * @param array  $form Saved schema for field labels.
 * @return string Human label.
 */
function pcov_content_column_label( string $column, array $form ): string {
	$labels = array(
		'title'    => __( 'Title', 'portalcove' ),
		'status'   => __( 'Status', 'portalcove' ),
		'modified' => __( 'Modified', 'portalcove' ),
		'date'     => __( 'Date', 'portalcove' ),
		'author'   => __( 'Author', 'portalcove' ),
		'category' => __( 'Categories', 'portalcove' ),
		'excerpt'  => __( 'Excerpt', 'portalcove' ),
		'image'    => __( 'Image', 'portalcove' ),
		'payment'  => __( 'Payment', 'portalcove' ),
		'actions'  => __( 'Actions', 'portalcove' ),
	);
	if ( isset( $labels[ $column ] ) ) {
		return $labels[ $column ]; }
	foreach ( $form['schema']['fields'] ?? array() as $field ) {
		if ( 'field:' . $field['id'] === $column ) {
			return $field['label']; }
	}
	return __( 'Field', 'portalcove' );
}
/**
 * Formats authorized scalar or flat multi-value output without raw HTML or secret data.
 *
 * @since 0.1.0
 * @param string $column Current selected column.
 * @param array  $row Authorized allowlisted row.
 * @return string Safe text for final contextual escaping.
 */
function pcov_content_cell( string $column, array $row ): string {
	if ( 'title' === $column ) {
		return '' === trim( $row['title'] ) ? __( '(Untitled)', 'portalcove' ) : $row['title']; }
	if ( 'status' === $column ) {
		$status = get_post_status_object( $row['state'] );
		return $status ? $status->label : $row['state']; }
	if ( 'modified' === $column ) {
		return $row['modified_at']; }
	$value = str_starts_with( $column, 'field:' ) ? ( $row['field_values'][ substr( $column, 6 ) ] ?? '' ) : ( $row['details'][ $column ] ?? '' );
	if ( is_scalar( $value ) ) {
		return (string) $value; }
	if ( is_array( $value ) && array_is_list( $value ) ) {
		return implode( ', ', array_map( static fn( $item ) => is_scalar( $item ) ? (string) $item : '', $value ) ); }
	return '';
}
