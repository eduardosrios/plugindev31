<?php
/**
 * Actual permitted content counters.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Displays actual scoped query totals with their precise status labels.
 *
 * @since 0.1.0
 * @param array $view Real counts and optional permitted destination.
 * @return string Escaped summary widget.
 */
function pcov_render_content_summary( array $view ): string {
	ob_start(); ?><section class="pcov-portal pcov-content pcov-content__summary"><h3><?php echo esc_html( $view['title'] ); ?></h3><dl>
	<?php
	foreach ( $view['counts'] as $count ) :
		?>
	<div><dt><?php echo esc_html( $count['label'] ); ?></dt><dd><?php echo esc_html( number_format_i18n( $count['count'] ) ); ?></dd></div><?php endforeach; ?></dl>
	<?php
	if ( $view['url'] ) :
		?>
	<a href="<?php echo esc_url( $view['url'] ); ?>"><?php esc_html_e( 'Open My Content', 'portalcove' ); ?></a><?php endif; ?></section>
	<?php
	return (string) ob_get_clean();
}
