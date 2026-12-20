<?php
/**
 * Authorized taxonomy collection markup.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Renders one independent native term management component.
 *
 * @since 0.1.0
 * @param array $view Actual scoped page and root transport.
 * @return string Escaped semantic markup.
 */
function pcov_render_taxonomy_list( array $view ): string {
	$page      = $view['page'];
	$transport = $view['transport'];
	$pages     = max( 1, (int) ceil( $page['total'] / $page['per_page'] ) );
	ob_start(); ?>
	<section class="pcov-portal pcov-content pcov-taxonomy" id="<?php echo esc_attr( $view['instance_id'] ); ?>" data-pcov-taxonomy="<?php echo esc_attr( $page['taxonomy'] ); ?>" data-pcov-instance="<?php echo esc_attr( $view['instance_id'] ); ?>" data-pcov-transport="<?php echo esc_attr( wp_json_encode( $transport ) ); ?>" data-pcov-page="<?php echo esc_attr( (string) $page['page'] ); ?>">
	<header class="pcov-content__header"><div><h2 tabindex="-1"><?php echo esc_html( $view['title'] ); ?></h2><p><?php echo esc_html( sprintf( /* translators: %s: permitted matching term count. */ __( '%s matching terms', 'portalcove' ), number_format_i18n( $page['total'] ) ) ); ?></p></div>
	<?php
	if ( $view['can_create'] && $transport['editor_url'] && $transport['page_url'] ) :
		?>
		<a class="pcov-content__primary" data-pcov-term-edit="0" href="
		<?php
		echo esc_url(
			add_query_arg(
				array(
					'pcov_taxonomy'  => $page['taxonomy'],
					'pcov_term_edit' => 0,
				),
				$transport['page_url']
			)
		);
		?>
		"><?php esc_html_e( 'Add Term', 'portalcove' ); ?></a><?php endif; ?></header>
	<div class="pcov-content__feedback" data-pcov-term-feedback role="status" aria-live="polite" tabindex="-1" hidden></div>
	<form data-pcov-term-filters class="pcov-content__filters" method="get" action="<?php echo esc_url( $transport['page_url'] ?? '' ); ?>"><label><?php esc_html_e( 'Search Terms', 'portalcove' ); ?><input type="search" name="search" maxlength="200" value="<?php echo esc_attr( $view['query']['search'] ?? '' ); ?>" /></label><label><?php esc_html_e( 'Sort By', 'portalcove' ); ?><select name="orderby">
	<?php
	foreach ( array(
		'name'    => __( 'Name', 'portalcove' ),
		'slug'    => __( 'Slug', 'portalcove' ),
		'term_id' => __( 'Term ID', 'portalcove' ),
	) as $key => $label ) :
		?>
			<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $view['query']['orderby'] ?? 'name', $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label><label><?php esc_html_e( 'Order', 'portalcove' ); ?><select name="order"><option value="ASC" <?php selected( strtoupper( $view['query']['order'] ?? 'ASC' ), 'ASC' ); ?>><?php esc_html_e( 'Ascending', 'portalcove' ); ?></option><option value="DESC" <?php selected( strtoupper( $view['query']['order'] ?? 'ASC' ), 'DESC' ); ?>><?php esc_html_e( 'Descending', 'portalcove' ); ?></option></select></label><button type="submit"><?php esc_html_e( 'Apply Filters', 'portalcove' ); ?></button><button type="button" data-pcov-term-reset><?php esc_html_e( 'Reset', 'portalcove' ); ?></button></form>
	<?php
	if ( ! $page['items'] ) :
		?>
		<p class="pcov-content__empty"><?php esc_html_e( 'No permitted terms match these filters.', 'portalcove' ); ?></p><?php else : ?>
	<div class="pcov-content__table-wrap" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'Taxonomy terms', 'portalcove' ); ?>"><table><caption class="screen-reader-text"><?php echo esc_html( $view['title'] ); ?></caption><thead><tr><th scope="col"><?php esc_html_e( 'Name', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Slug', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Parent Term ID', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Actions', 'portalcove' ); ?></th></tr></thead><tbody>
											<?php
											foreach ( $page['items'] as $term ) :
												?>
				<tr data-pcov-term-id="<?php echo esc_attr( (string) $term['resource']['id'] ); ?>" data-pcov-term-revision="<?php echo esc_attr( (string) $term['resource']['revision'] ); ?>"><td>
												<?php
												if ( $term['image'] ) :
													?>
				<img class="pcov-content__thumbnail" src="<?php echo esc_url( $term['image']['url'] ); ?>" alt="<?php echo esc_attr( $term['image']['alt'] ); ?>" width="64" height="64" loading="lazy" /><?php endif; ?><?php echo esc_html( $term['name'] ); ?></td><td><?php echo esc_html( $term['slug'] ); ?></td><td><?php echo esc_html( (string) $term['parent'] ); ?></td><td><div class="pcov-content__row-actions">
												<?php
												if ( in_array( 'edit', $term['actions'], true ) && $transport['editor_url'] && $transport['page_url'] ) :
													?>
	<a data-pcov-term-edit="<?php echo esc_attr( (string) $term['resource']['id'] ); ?>" href="
													<?php
													echo esc_url(
														add_query_arg(
															array(
																'pcov_taxonomy'  => $page['taxonomy'],
																'pcov_term_edit' => $term['resource']['id'],
															),
															$transport['page_url']
														)
													);
													?>
	"><?php esc_html_e( 'Edit', 'portalcove' ); ?></a><?php endif; ?>
												<?php
												if ( in_array( 'delete', $term['actions'], true ) && $transport['delete_url'] ) :
													?>
	<button type="button" data-pcov-term-delete><?php esc_html_e( 'Delete', 'portalcove' ); ?></button><?php endif; ?></div></td></tr><?php endforeach; ?>
	</tbody></table></div><?php endif; ?>
	<nav class="pcov-content__pagination" aria-label="<?php esc_attr_e( 'Term pages', 'portalcove' ); ?>"><button type="button" data-pcov-term-page="<?php echo esc_attr( (string) max( 1, $page['page'] - 1 ) ); ?>" <?php disabled( ! $transport['list_url'] || $page['page'] <= 1 ); ?>><?php esc_html_e( 'Previous', 'portalcove' ); ?></button><span><?php echo esc_html( sprintf( /* translators: 1: current page, 2: matching page count. */ __( 'Page %1$d of %2$d', 'portalcove' ), $page['page'], $pages ) ); ?></span><button type="button" data-pcov-term-page="<?php echo esc_attr( (string) ( $page['page'] + 1 ) ); ?>" <?php disabled( ! $transport['list_url'] || $page['page'] >= $pages ); ?>><?php esc_html_e( 'Next', 'portalcove' ); ?></button></nav>
	<dialog class="pcov-content__dialog" data-pcov-term-dialog aria-label="<?php esc_attr_e( 'Term Editor', 'portalcove' ); ?>"><button type="button" data-pcov-term-close><?php esc_html_e( 'Cancel', 'portalcove' ); ?></button><div data-pcov-term-editor></div></dialog>
	<dialog class="pcov-content__confirm" data-pcov-term-confirm aria-label="<?php esc_attr_e( 'Delete Term', 'portalcove' ); ?>"><h3><?php esc_html_e( 'Delete Term', 'portalcove' ); ?></h3><p><?php esc_html_e( 'This permanently removes the term. Native WordPress rules update its content relationships and hierarchy. This action cannot be undone.', 'portalcove' ); ?></p><button type="button" data-pcov-term-confirm-cancel><?php esc_html_e( 'Cancel', 'portalcove' ); ?></button><button type="button" data-pcov-term-confirm-delete><?php esc_html_e( 'Delete Permanently', 'portalcove' ); ?></button></dialog>
	</section>
	<?php
	return (string) ob_get_clean();
}
