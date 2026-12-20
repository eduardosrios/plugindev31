<?php
/**
 * Short current-product instructions and explicit safe original starters.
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
 * Renders only an owner-authorized model in the existing admin frame.
 *
 * @since 0.1.0
 * @param array $view Actual navigation, nullable guide URL and fixed starter catalog.
 */
function pcov_render_instructions( array $view ): void {
	$navigation = $view['navigation'];
	$categories = array(
		'content'      => __( 'Content', 'portalcove' ),
		'registration' => __( 'Registration', 'portalcove' ),
		'profile'      => __( 'Profiles', 'portalcove' ),
		'terms'        => __( 'Categories and tags', 'portalcove' ),
		'portal'       => __( 'Portals', 'portalcove' ),
	);
	?>
<section class="pcov-admin__panel" aria-labelledby="pcov-instructions-start">
	<h2 id="pcov-instructions-start"><?php esc_html_e( 'Build a controlled frontend workspace', 'portalcove' ); ?></h2>
	<p><?php esc_html_e( 'PortalCove brings permitted content, account and dashboard work to the frontend. Saved audiences control visibility; current native permissions and saved action rules control each operation.', 'portalcove' ); ?></p>
	<?php if ( null !== $view['guide_url'] ) : ?>
		<p><a href="<?php echo esc_url( $view['guide_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full Documentation', 'portalcove' ); ?></a></p>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'The full guide is not available here yet. Use this quick reference and the current screens below.', 'portalcove' ); ?></p>
	<?php endif; ?>
	<ol>
		<li><a href="<?php echo esc_url( $navigation['tools']['url'] ); ?>"><?php echo esc_html( $navigation['tools']['label'] ); ?></a> — <?php esc_html_e( 'Review Setup report before applying missing pages. Keep existing pages and settings unless you explicitly choose a change.', 'portalcove' ); ?></li>
		<li><a href="<?php echo esc_url( $navigation['forms']['url'] ); ?>"><?php echo esc_html( $navigation['forms']['label'] ); ?></a> — <?php esc_html_e( 'Choose a target, configure fields, then review validation, audience, ownership and explicit allowed transitions. Save a draft before enabling it.', 'portalcove' ); ?></li>
		<li><a href="<?php echo esc_url( $navigation['dashboards']['url'] ); ?>"><?php echo esc_html( $navigation['dashboards']['label'] ); ?></a> — <?php esc_html_e( 'Arrange actual permitted destinations. A visible panel does not grant its native operation or object permissions.', 'portalcove' ); ?></li>
		<li><a href="<?php echo esc_url( $navigation['settings']['url'] ); ?>"><?php echo esc_html( $navigation['settings']['label'] ); ?></a> <?php esc_html_e( 'and', 'portalcove' ); ?> <a href="<?php echo esc_url( $navigation['access']['url'] ); ?>"><?php echo esc_html( $navigation['access']['label'] ); ?></a> — <?php esc_html_e( 'Choose real account and portal pages, profile form mappings and permitted audiences. Enabling a draft form does not configure or publish an account page.', 'portalcove' ); ?></li>
		<li><?php esc_html_e( 'Place a saved enabled component with its PortalCove block, widget or shortcode. Use the actual saved identifier shown in its configuration. Test with the intended member role before sharing the page.', 'portalcove' ); ?></li>
	</ol>
</section>
<section class="pcov-admin__panel" aria-labelledby="pcov-instructions-decisions">
	<h2 id="pcov-instructions-decisions"><?php esc_html_e( 'Settings that change the result', 'portalcove' ); ?></h2>
	<ul>
		<li><?php esc_html_e( 'Draft definitions are editable setup work. Enabled definitions can be used only where the saved placement, audience, field rules and native permissions permit them.', 'portalcove' ); ?></li>
		<li><?php esc_html_e( 'Pending submissions remain subject to ordinary moderation. Allowed statuses and allowed transitions are separate settings; selecting a status does not grant a transition.', 'portalcove' ); ?></li>
		<li><?php esc_html_e( 'Registration roles, admission review and profile form mappings affect account workflows. Keep privileged roles and sensitive fields outside public forms.', 'portalcove' ); ?></li>
		<li><a href="<?php echo esc_url( $navigation['notifications']['url'] ); ?>"><?php echo esc_html( $navigation['notifications']['label'] ); ?></a>, <a href="<?php echo esc_url( $navigation['email-transport']['url'] ); ?>"><?php echo esc_html( $navigation['email-transport']['label'] ); ?></a> <?php esc_html_e( 'and', 'portalcove' ); ?> <a href="<?php echo esc_url( $navigation['billing']['url'] ); ?>"><?php echo esc_html( $navigation['billing']['label'] ); ?></a> — <?php esc_html_e( 'Configure optional delivery or payment services deliberately. A missing key or setup warning means live service validation remains unavailable; ordinary local editing remains usable.', 'portalcove' ); ?></li>
	</ul>
</section>
<section class="pcov-admin__panel pcov-instructions__starters" aria-labelledby="pcov-instructions-starters">
	<h2 id="pcov-instructions-starters"><?php esc_html_e( 'Start with an original example', 'portalcove' ); ?></h2>
	<p><?php esc_html_e( 'Each command creates one draft form or disabled dashboard. It creates no account, content, term, page or public access. Review and edit it through the existing screens before enabling or placing it.', 'portalcove' ); ?></p>
	<p class="description"><?php esc_html_e( 'Choosing an example again preserves the original identity and your edits. Opening it requires current permission and original command ownership. Removed or uncertain originals are not regenerated. Reactivation creates nothing.', 'portalcove' ); ?></p>
	<?php foreach ( $categories as $category => $label ) : ?>
		<h3><?php echo esc_html( $label ); ?></h3>
		<table class="widefat striped">
			<caption class="screen-reader-text"><?php echo esc_html( $label ); ?></caption>
			<thead><tr><th scope="col"><?php esc_html_e( 'Example', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Action', 'portalcove' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $view['starters'] as $starter ) : ?>
				<?php
				if ( $starter['category'] !== $category ) {
					continue; }
				?>
				<tr>
					<th scope="row"><?php echo esc_html( $starter['title'] ); ?><p class="description"><?php echo esc_html( $starter['description'] ); ?></p><details><summary><?php esc_html_e( 'Next steps', 'portalcove' ); ?></summary><ol>
					<?php
					foreach ( $starter['next_steps'] as $step ) :
						?>
						<li><?php echo esc_html( $step ); ?></li><?php endforeach; ?></ol></details></th>
					<td>
						<form method="post" action="<?php echo esc_url( $view['action_url'] ); ?>">
							<input type="hidden" name="action" value="pcov_create_starter">
							<input type="hidden" name="starter_id" value="<?php echo esc_attr( $starter['id'] ); ?>">
							<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $starter['nonce'] ); ?>">
							<button class="button" type="submit" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: Original starter title. */ __( 'Create or open %s', 'portalcove' ), $starter['title'] ) ); ?>"><?php esc_html_e( 'Create or open example', 'portalcove' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endforeach; ?>
</section>
<section class="pcov-admin__panel" aria-labelledby="pcov-instructions-recovery">
	<h2 id="pcov-instructions-recovery"><?php esc_html_e( 'When an action stops', 'portalcove' ); ?></h2>
	<ul>
		<li><?php esc_html_e( 'For a revision conflict, keep your unsaved text, reload the current definition and review the newer values before saving again.', 'portalcove' ); ?></li>
		<li><?php esc_html_e( 'For denied access, check the intended actor, current native capability, saved audience, field visibility and exact object permission. Hiding a control cannot grant or repair authority.', 'portalcove' ); ?></li>
		<li><?php esc_html_e( 'For an uncertain or interrupted command, inspect its existing result before any new action. Do not repeatedly create, pay or submit to guess whether it completed.', 'portalcove' ); ?></li>
		<li><a href="<?php echo esc_url( $navigation['delivery']['url'] ); ?>"><?php echo esc_html( $navigation['delivery']['label'] ); ?></a> <?php esc_html_e( 'and', 'portalcove' ); ?> <a href="<?php echo esc_url( $navigation['tools']['url'] ); ?>"><?php echo esc_html( $navigation['tools']['label'] ); ?></a> — <?php esc_html_e( 'Review current delivery failures and relevant setup or health reports. Use explicit recovery actions for the affected operation.', 'portalcove' ); ?></li>
		<li><a href="<?php echo esc_url( $navigation['export-import']['url'] ); ?>"><?php echo esc_html( $navigation['export-import']['label'] ); ?></a> — <?php esc_html_e( 'Review configuration portability before applying it. Existing forms, pages and identifiers are not disposable examples.', 'portalcove' ); ?></li>
	</ul>
</section>
	<?php
}
