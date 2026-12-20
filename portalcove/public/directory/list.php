<?php
/**
 * Scoped responsive native directory collection views.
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
 * Renders only the current authorized directory collection DTO.
 *
 * @since 0.1.0
 * @param array $model Current scoped rows, counts and validated query.
 * @param array $config Current saved display configuration.
 * @param array $view Trusted local URLs and unique instance identity.
 * @return string Escaped instance-scoped directory markup.
 */
function pcov_directory_list_view( array $model, array $config, array $view ): string {
	$instance = wp_unique_id( 'pcov-directory-' );
	$base     = $view['base_url'] ?? '';
	if ( ! is_string( $base ) || ! Pcov_Context::pcov_local_url( $base ) ) {
		return '';
	}
	$query = $model['query'];
	ob_start();
	?>
	<section class="pcov-directory" id="<?php echo esc_attr( $instance ); ?>" aria-label="<?php echo esc_attr( $config['title'] ); ?>">
		<header class="pcov-directory__heading"><h2><?php echo esc_html( $config['title'] ); ?></h2><p><?php echo esc_html__( 'Browse the members listed in this directory.', 'portalcove' ); ?></p></header>
		<form class="pcov-directory__filters" method="get" action="<?php echo esc_url( $base ); ?>">
			<input type="hidden" name="pcov_directory" value="<?php echo esc_attr( (string) $config['id'] ); ?>">
			<label for="<?php echo esc_attr( $instance . '-search' ); ?>"><?php echo esc_html__( 'Search members', 'portalcove' ); ?></label>
			<input id="<?php echo esc_attr( $instance . '-search' ); ?>" type="search" name="pcov_search" maxlength="100" value="<?php echo esc_attr( $query['search'] ); ?>">
			<label for="<?php echo esc_attr( $instance . '-role' ); ?>"><?php echo esc_html__( 'Role', 'portalcove' ); ?></label>
			<select id="<?php echo esc_attr( $instance . '-role' ); ?>" name="pcov_role"><option value=""><?php echo esc_html__( 'All listed roles', 'portalcove' ); ?></option>
			<?php foreach ( $config['roles'] as $role ) : ?>
				<option value="<?php echo esc_attr( $role ); ?>" <?php selected( $query['role'], $role ); ?>><?php echo esc_html( wp_roles()->role_names[ $role ] ?? $role ); ?></option>
			<?php endforeach; ?>
			</select>
			<?php foreach ( $config['filters'] as $field_id => $choices ) : ?>
				<label for="<?php echo esc_attr( $instance . '-' . $field_id ); ?>"><?php echo esc_html( $view['labels'][ $field_id ] ?? __( 'Profile filter', 'portalcove' ) ); ?></label>
				<select id="<?php echo esc_attr( $instance . '-' . $field_id ); ?>" name="pcov_filters[<?php echo esc_attr( $field_id ); ?>]"><option value=""><?php echo esc_html__( 'Any', 'portalcove' ); ?></option>
				<?php foreach ( $choices as $choice ) : ?>
					<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $query['filters'][ $field_id ] ?? '', $choice ); ?>><?php echo esc_html( $choice ); ?></option>
				<?php endforeach; ?>
				</select>
			<?php endforeach; ?>
			<label for="<?php echo esc_attr( $instance . '-sort' ); ?>"><?php echo esc_html__( 'Sort', 'portalcove' ); ?></label><select id="<?php echo esc_attr( $instance . '-sort' ); ?>" name="pcov_sort">
			<?php
			$sort_labels = array(
				'name_asc'  => __( 'Name: A to Z', 'portalcove' ),
				'name_desc' => __( 'Name: Z to A', 'portalcove' ),
				'newest'    => __( 'Newest members', 'portalcove' ),
				'oldest'    => __( 'Oldest members', 'portalcove' ),
			);
			?>
			<?php foreach ( $config['sorts'] as $sort ) : ?>
				<option value="<?php echo esc_attr( $sort ); ?>" <?php selected( $query['sort'], $sort ); ?>><?php echo esc_html( $sort_labels[ $sort ] ); ?></option>
			<?php endforeach; ?>
			</select>
			<label for="<?php echo esc_attr( $instance . '-layout' ); ?>"><?php echo esc_html__( 'Layout', 'portalcove' ); ?></label><select id="<?php echo esc_attr( $instance . '-layout' ); ?>" name="pcov_layout">
			<?php
			$layout_labels = array(
				'list'  => __( 'List', 'portalcove' ),
				'grid'  => __( 'Grid', 'portalcove' ),
				'table' => __( 'Table', 'portalcove' ),
			);
			?>
			<?php foreach ( $config['layouts'] as $layout ) : ?>
				<option value="<?php echo esc_attr( $layout ); ?>" <?php selected( $query['layout'], $layout ); ?>><?php echo esc_html( $layout_labels[ $layout ] ); ?></option>
			<?php endforeach; ?>
			</select><button type="submit"><?php echo esc_html__( 'Apply filters', 'portalcove' ); ?></button>
			<a href="<?php echo esc_url( add_query_arg( 'pcov_directory', $config['id'], $base ) ); ?>"><?php echo esc_html__( 'Reset', 'portalcove' ); ?></a>
		</form>
		<p class="pcov-directory__count" role="status">
		<?php
		/* translators: %s: number of currently listed members matching the selected filters. */
		echo esc_html( sprintf( _n( '%s listed member', '%s listed members', $model['total'], 'portalcove' ), number_format_i18n( $model['total'] ) ) );
		?>
		</p>
		<?php if ( array() === $model['items'] ) : ?>
			<p><?php echo esc_html__( 'No listed members match these filters.', 'portalcove' ); ?></p>
		<?php elseif ( 'table' === $query['layout'] ) : ?>
			<div class="pcov-directory__table"><table><caption><?php echo esc_html( $config['title'] ); ?></caption><thead><tr><th scope="col"><?php echo esc_html__( 'Member', 'portalcove' ); ?></th>
			<?php
			foreach ( $config['list_field_ids'] as $field_id ) :
				?>
				<th scope="col"><?php echo esc_html( $view['labels'][ $field_id ] ?? __( 'Profile detail', 'portalcove' ) ); ?></th><?php endforeach; ?>
			</tr></thead><tbody>
			<?php foreach ( $model['items'] as $profile ) : ?>
				<tr><th scope="row"><a href="<?php echo esc_url( $profile['url'] ); ?>"><?php echo esc_html( $profile['name'] ); ?></a></th>
				<?php
				foreach ( $config['list_field_ids'] as $field_id ) :
					?>
					<td>
					<?php
					if ( isset( $profile['fields'][ $field_id ] ) ) {
										pcov_directory_field_view( $profile['fields'][ $field_id ], $config['bio_length'] ); }
					?>
</td><?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
			</tbody></table></div>
		<?php else : ?>
			<div class="pcov-directory__items pcov-directory__items--<?php echo esc_attr( $query['layout'] ); ?>">
			<?php foreach ( $model['items'] as $profile ) : ?>
				<article class="pcov-directory__member"><h3><a href="<?php echo esc_url( $profile['url'] ); ?>"><?php echo esc_html( $profile['name'] ); ?></a></h3><dl>
				<?php
				foreach ( $profile['fields'] as $field ) :
					?>
					<dt><?php echo esc_html( $field['label'] ); ?></dt><dd><?php pcov_directory_field_view( $field, $config['bio_length'] ); ?></dd><?php endforeach; ?>
				</dl></article>
			<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php pcov_directory_pagination_view( $model['query']['page'], $model['total_pages'], $view['page_url'] ?? null ); ?>
	</section>
	<?php
	return (string) ob_get_clean();
}

/**
 * Prints one already authorized selected public value without executing embedded HTML.
 *
 * @since 0.1.0
 * @param array $field Authorized public display DTO.
 * @param int   $bio_length Configured biography preview length.
 */
function pcov_directory_field_view( array $field, int $bio_length ): void {
	$value = $field['value'];
	if ( is_bool( $value ) ) {
		echo esc_html( $value ? __( 'Yes', 'portalcove' ) : __( 'No', 'portalcove' ) );
	} elseif ( is_scalar( $value ) ) {
		if ( 'email' === $field['type'] && is_email( (string) $value ) ) {
			echo '<a href="' . esc_url( 'mailto:' . $value ) . '">' . esc_html( (string) $value ) . '</a>';
		} elseif ( 'url' === $field['type'] && in_array( wp_parse_url( (string) $value, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) {
			echo '<a href="' . esc_url( (string) $value ) . '" rel="nofollow noopener noreferrer">' . esc_html( (string) $value ) . '</a>';
		} elseif ( mb_strlen( (string) $value ) > $bio_length ) {
			echo '<details><summary>' . esc_html( mb_substr( (string) $value, 0, $bio_length ) ) . '… ' . esc_html__( 'Read more', 'portalcove' ) . '</summary><p>' . esc_html( (string) $value ) . '</p></details>';
		} else {
			echo esc_html( (string) $value );
		}
	} elseif ( is_array( $value ) ) {
		foreach ( $value as $item ) {
			if ( is_array( $item ) && isset( $item['url'], $item['mime'], $item['name'] ) ) {
				if ( str_starts_with( $item['mime'], 'image/' ) ) {
					echo '<img class="pcov-directory__image" src="' . esc_url( $item['url'] ) . '" alt="' . esc_attr( $item['alt'] ) . '" loading="lazy">';
				} else {
					echo '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . '</a> ';
				}
			} elseif ( is_scalar( $item ) ) {
				echo '<span>' . esc_html( (string) $item ) . '</span> ';
			} elseif ( is_array( $item ) ) {
				echo '<dl>';
				foreach ( $item as $id => $part ) {
					if ( is_scalar( $part ) ) {
						echo '<dt>' . esc_html( $field['children'][ $id ] ?? __( 'Profile detail', 'portalcove' ) ) . '</dt><dd>' . esc_html( (string) $part ) . '</dd>';
					}
				}
				echo '</dl>';
			}
		}
	}
}

/**
 * Prints bounded real page destinations supplied by the owning read transport.
 *
 * @since 0.1.0
 * @param int           $page Current validated page.
 * @param int           $pages Actual scoped page count.
 * @param callable|null $url Current safe page URL builder.
 */
function pcov_directory_pagination_view( int $page, int $pages, ?callable $url ): void {
	if ( $pages < 2 || null === $url ) {
		return;
	}
	echo '<nav class="pcov-directory__pagination" aria-label="' . esc_attr__( 'Pages', 'portalcove' ) . '">';
	foreach ( array(
		$page - 1 => __( 'Previous', 'portalcove' ),
		$page + 1 => __( 'Next', 'portalcove' ),
	) as $destination => $label ) {
		if ( $destination < 1 || $destination > $pages ) {
			continue;
		}
		$link = $url( $destination );
		if ( is_string( $link ) && Pcov_Context::pcov_local_url( $link ) ) {
			echo '<a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a>';
		}
	}
	/* translators: 1: current page number, 2: number of authorized pages. */
	echo '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'portalcove' ), $page, $pages ) ) . '</span></nav>';
}

/**
 * Prints one labeled finite configuration control.
 *
 * @since 0.1.0
 * @param string $key Fixed configuration path.
 * @param string $label Customer label.
 * @param mixed  $value Current saved value.
 * @param string $type Fixed bool, number, nullable, ids, lines, select, multi or text control.
 * @param array  $choices Actual bounded native or saved field choices.
 */
function pcov_directory_setting_view( string $key, string $label, mixed $value, string $type = 'text', array $choices = array() ): void {
	$id = wp_unique_id( 'pcov-directory-setting-' );
	echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><br>';
	if ( 'select' === $type || 'multi' === $type ) {
		echo '<select id="' . esc_attr( $id ) . '" data-pcov-setting="' . esc_attr( $key ) . '" data-pcov-type="' . esc_attr( $type ) . '"' . ( 'multi' === $type ? ' multiple size="4"' : '' ) . '>';
		foreach ( $choices as $choice => $name ) {
			$selected = 'multi' === $type ? in_array( (string) $choice, (array) $value, true ) : (string) $choice === (string) $value;
			echo '<option value="' . esc_attr( (string) $choice ) . '"' . selected( $selected, true, false ) . '>' . esc_html( (string) $name ) . '</option>';
		}
		echo '</select>';
	} elseif ( 'lines' === $type || 'ids' === $type ) {
		echo '<textarea id="' . esc_attr( $id ) . '" rows="3" data-pcov-setting="' . esc_attr( $key ) . '" data-pcov-type="' . esc_attr( $type ) . '">' . esc_textarea( implode( PHP_EOL, (array) $value ) ) . '</textarea>';
	} else {
		echo '<input id="' . esc_attr( $id ) . '" data-pcov-setting="' . esc_attr( $key ) . '" data-pcov-type="' . esc_attr( $type ) . '" type="' . esc_attr( 'bool' === $type ? 'checkbox' : ( 'number' === $type ? 'number' : 'text' ) ) . '" value="' . esc_attr( is_scalar( $value ) ? (string) $value : '' ) . '"' . ( 'bool' === $type ? checked( $value, true, false ) : '' ) . '>';
	}
	echo '</p>';
}

/**
 * Renders the complete protected directory configuration with ordinary native controls.
 *
 * @since 0.1.0
 * @param array $config Current validated configuration; protected controller authorizes before calling.
 * @param array $view Fixed endpoint, nonce, settings revision and current public field choices.
 * @return string Current labeled settings form, without a JSON editor.
 */
function pcov_directory_configuration_view( array $config, array $view ): string {
	$roles = array();
	foreach ( wp_roles()->roles as $role => $definition ) {
		$roles[ $role ] = translate_user_role( $definition['name'] ); }
	$fields = $view['fields'];
	$types  = array();
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $type ) {
		if ( ! in_array( $name, array( 'attachment', 'revision' ), true ) ) {
			$types[ $name ] = $type->labels->name; }
	}
	$layouts = array(
		'list'  => __( 'List', 'portalcove' ),
		'grid'  => __( 'Grid', 'portalcove' ),
		'table' => __( 'Table', 'portalcove' ),
	);
	$sorts   = array(
		'name_asc'  => __( 'Name, A to Z', 'portalcove' ),
		'name_desc' => __( 'Name, Z to A', 'portalcove' ),
		'newest'    => __( 'Newest members', 'portalcove' ),
		'oldest'    => __( 'Oldest members', 'portalcove' ),
	);
	$auth    = array(
		'any'        => __( 'Anyone', 'portalcove' ),
		'logged_in'  => __( 'Logged-in members', 'portalcove' ),
		'logged_out' => __( 'Logged-out visitors', 'portalcove' ),
	);
	ob_start();
	echo '<form class="pcov-directory" data-pcov-directory-settings="' . esc_attr( wp_json_encode( $view ) ) . '"><h2>' . esc_html__( 'Directory settings', 'portalcove' ) . '</h2><p>' . esc_html__( 'Only explicitly listed, admitted users in the selected roles can appear. Public fields must also be marked public in the saved user form. Empty member lists publish nobody.', 'portalcove' ) . '</p><fieldset><legend>' . esc_html__( 'People and access', 'portalcove' ) . '</legend>';
	pcov_directory_setting_view( 'title', __( 'Directory title', 'portalcove' ), $config['title'] );
	foreach ( array(
		'enabled' => __( 'Enable this directory', 'portalcove' ),
		'public'  => __( 'Allow public visitors', 'portalcove' ),
	) as $key => $label ) {
		pcov_directory_setting_view( $key, $label, $config[ $key ], 'bool' ); }
	pcov_directory_setting_view( 'roles', __( 'Listed member roles', 'portalcove' ), $config['roles'], 'multi', $roles );
	foreach ( array(
		'listed_user_ids'   => __( 'Listed WordPress user IDs, one per line', 'portalcove' ),
		'excluded_user_ids' => __( 'Excluded WordPress user IDs, one per line', 'portalcove' ),
		'plan_ids'          => __( 'Required saved plan IDs, one per line', 'portalcove' ),
	) as $key => $label ) {
		pcov_directory_setting_view( $key, $label, $config[ $key ], 'ids' ); }
	pcov_directory_setting_view( 'audience.authentication', __( 'Viewer sign-in requirement', 'portalcove' ), $config['audience']['authentication'], 'select', $auth );
	pcov_directory_setting_view( 'audience.roles', __( 'Allowed viewer roles; empty means no role restriction', 'portalcove' ), $config['audience']['roles'], 'multi', $roles );
	pcov_directory_setting_view( 'audience.user_ids', __( 'Allowed viewer user IDs; empty means no user restriction', 'portalcove' ), $config['audience']['user_ids'], 'ids' );
	echo '<p>' . esc_html__( 'Public directories require Anyone with no viewer role, user or plan restrictions. Private directories apply all saved viewer restrictions.', 'portalcove' ) . '</p></fieldset><fieldset><legend>' . esc_html__( 'Fields and layout', 'portalcove' ) . '</legend>';
	pcov_directory_setting_view( 'form_id', __( 'Saved user form ID; save and reload after changing the form', 'portalcove' ), $config['form_id'], 'number' );
	pcov_directory_setting_view( 'field_ids', __( 'Public profile fields', 'portalcove' ), $config['field_ids'], 'multi', $fields );
	pcov_directory_setting_view( 'list_field_ids', __( 'Directory list fields', 'portalcove' ), $config['list_field_ids'], 'multi', $fields );
	pcov_directory_setting_view( 'email_link', __( 'Publish an email link when the email field is selected', 'portalcove' ), $config['email_link'], 'bool' );
	pcov_directory_setting_view( 'layouts', __( 'Available directory layouts', 'portalcove' ), $config['layouts'], 'multi', $layouts );
	pcov_directory_setting_view( 'default_layout', __( 'Default directory layout', 'portalcove' ), $config['default_layout'], 'select', $layouts );
	pcov_directory_setting_view(
		'profile_layout',
		__( 'Profile layout', 'portalcove' ),
		$config['profile_layout'],
		'select',
		array(
			'stacked' => __( 'Stacked', 'portalcove' ),
			'columns' => __( 'Two columns', 'portalcove' ),
		)
	);
	pcov_directory_setting_view( 'per_page', __( 'Members and activity entries per page', 'portalcove' ), $config['per_page'], 'number' );
	pcov_directory_setting_view( 'sorts', __( 'Available sorting', 'portalcove' ), $config['sorts'], 'multi', $sorts );
	pcov_directory_setting_view( 'default_sort', __( 'Default sorting', 'portalcove' ), $config['default_sort'], 'select', $sorts );
	pcov_directory_setting_view( 'bio_length', __( 'Biography excerpt length', 'portalcove' ), $config['bio_length'], 'number' );
	pcov_directory_setting_view( 'post_types', __( 'Published activity content types', 'portalcove' ), $config['post_types'], 'multi', $types );
	echo '</fieldset><fieldset><legend>' . esc_html__( 'Avatar and cover', 'portalcove' ) . '</legend>';
	foreach ( array(
		'avatar_field_id' => __( 'Avatar field', 'portalcove' ),
		'cover_field_id'  => __( 'Cover field', 'portalcove' ),
	) as $key => $label ) {
		pcov_directory_setting_view( $key, $label, $config[ $key ], 'nullable', array() ); }
	echo '<p>' . esc_html__( 'Enter the saved public image field ID. Leave blank to use no image. Owners use the current profile form upload, crop and rotate controls; the profile Save action applies changes.', 'portalcove' ) . '</p>';
	pcov_directory_setting_view( 'avatar_size', __( 'Avatar size in pixels', 'portalcove' ), $config['avatar_size'], 'number' );
	pcov_directory_setting_view(
		'avatar_shape',
		__( 'Avatar shape', 'portalcove' ),
		$config['avatar_shape'],
		'select',
		array(
			'square'  => __( 'Square', 'portalcove' ),
			'rounded' => __( 'Rounded', 'portalcove' ),
		)
	);
	pcov_directory_setting_view( 'allow_owner_images', __( 'Show the actual owner profile editor', 'portalcove' ), $config['allow_owner_images'], 'bool' );
	echo '</fieldset><fieldset><legend>' . esc_html__( 'Profile sections, filters and actions', 'portalcove' ) . '</legend><p>' . esc_html__( 'Sections appear in the order shown. Move them with the Up and Down buttons. Activity includes only currently permitted published content and approved comments.', 'portalcove' ) . '</p>';
	foreach ( array( 'tabs', 'filters', 'actions' ) as $collection ) {
		echo '<section data-pcov-settings-collection="' . esc_attr( $collection ) . '"><h3>' . esc_html( 'tabs' === $collection ? __( 'Profile sections', 'portalcove' ) : ( 'filters' === $collection ? __( 'Field filters', 'portalcove' ) : __( 'Profile action links', 'portalcove' ) ) ) . '</h3>';
		$rows   = 'filters' === $collection ? array_map(
			static fn( string $id, array $values ): array => array(
				'field_id' => $id,
				'choices'  => $values,
			),
			array_keys( $config['filters'] ),
			array_values( $config['filters'] )
		) : $config[ $collection ];
		$rows[] = 'tabs' === $collection ? array(
			'id'            => '',
			'label'         => '',
			'kind'          => 'fields',
			'field_ids'     => array(),
			'audience'      => array(
				'authentication' => 'any',
				'roles'          => array(),
				'user_ids'       => array(),
			),
			'profile_roles' => array(),
		) : ( 'actions' === $collection ? array(
			'label'      => '',
			'url'        => '',
			'audience'   => array(
				'authentication' => 'any',
				'roles'          => array(),
				'user_ids'       => array(),
			),
			'owner_only' => false,
		) : array(
			'field_id' => '',
			'choices'  => array(),
		) );
		$last   = array_key_last( $rows );
		foreach ( $rows as $index => $row ) {
			echo $index === $last ? '<template>' : '';
			echo '<fieldset data-pcov-settings-row><legend>' . esc_html__( 'Item', 'portalcove' ) . '</legend>';
			if ( 'tabs' === $collection ) {
				pcov_directory_setting_view( 'id', __( 'Section key', 'portalcove' ), $row['id'] );
				pcov_directory_setting_view(
					'kind',
					__( 'Section content', 'portalcove' ),
					$row['kind'],
					'select',
					array(
						'fields'   => __( 'Public fields', 'portalcove' ),
						'posts'    => __( 'Published posts', 'portalcove' ),
						'comments' => __( 'Approved comments', 'portalcove' ),
						'files'    => __( 'Public files', 'portalcove' ),
						'activity' => __( 'Dated activity', 'portalcove' ),
					)
				);
				pcov_directory_setting_view( 'field_ids', __( 'Section fields', 'portalcove' ), $row['field_ids'], 'multi', $fields );
				pcov_directory_setting_view( 'profile_roles', __( 'Show on profiles with these roles; empty means all listed roles', 'portalcove' ), $row['profile_roles'], 'multi', $roles );
			}
			if ( 'filters' === $collection ) {
				pcov_directory_setting_view( 'field_id', __( 'Public field', 'portalcove' ), $row['field_id'], 'select', array( '' => __( 'Select a public field', 'portalcove' ) ) + $fields );
				pcov_directory_setting_view( 'choices', __( 'Offered filter values, one per line', 'portalcove' ), $row['choices'], 'lines' );
			} else {
				pcov_directory_setting_view( 'label', __( 'Label', 'portalcove' ), $row['label'] );
				pcov_directory_setting_view( 'audience.authentication', __( 'Viewer sign-in requirement', 'portalcove' ), $row['audience']['authentication'], 'select', $auth );
				pcov_directory_setting_view( 'audience.roles', __( 'Viewer roles; empty means all', 'portalcove' ), $row['audience']['roles'], 'multi', $roles );
				pcov_directory_setting_view( 'audience.user_ids', __( 'Viewer user IDs; empty means all', 'portalcove' ), $row['audience']['user_ids'], 'ids' );
			}
			if ( 'actions' === $collection ) {
				pcov_directory_setting_view( 'url', __( 'Local destination URL', 'portalcove' ), $row['url'] );
				pcov_directory_setting_view( 'owner_only', __( 'Show only to the profile owner', 'portalcove' ), $row['owner_only'], 'bool' );
			}
			echo '<button type="button" data-pcov-settings-up>' . esc_html__( 'Up', 'portalcove' ) . '</button> <button type="button" data-pcov-settings-down>' . esc_html__( 'Down', 'portalcove' ) . '</button> <button type="button" data-pcov-settings-remove>' . esc_html__( 'Remove item', 'portalcove' ) . '</button></fieldset>';
			echo $index === $last ? '</template>' : '';
		}
		echo '<button type="button" data-pcov-settings-add>' . esc_html__( 'Add item', 'portalcove' ) . '</button></section>';
	}
	pcov_directory_setting_view( 'start_tab', __( 'Initial section key', 'portalcove' ), $config['start_tab'] );
	echo '</fieldset><fieldset><legend>' . esc_html__( 'Profile page and search engines', 'portalcove' ) . '</legend>';
	pcov_directory_setting_view( 'page_id', __( 'Published directory page ID', 'portalcove' ), $config['page_id'], 'number' );
	pcov_directory_setting_view( 'seo', __( 'Enable public profile search-engine metadata and pretty links', 'portalcove' ), $config['seo'], 'bool' );
	pcov_directory_setting_view( 'profile_base', __( 'Profile path below the directory page', 'portalcove' ), $config['profile_base'] );
	pcov_directory_setting_view(
		'profile_key',
		__( 'Profile URL identifier', 'portalcove' ),
		$config['profile_key'],
		'select',
		array(
			'id'       => __( 'User ID', 'portalcove' ),
			'username' => __( 'Public user slug', 'portalcove' ),
		)
	);
	echo '<p>' . esc_html__( 'Search-engine metadata is disabled unless the directory is public and the member remains listed. The public user slug may match the login name; choose User ID to avoid publishing that slug. Existing publicly published image URLs remain public WordPress media.', 'portalcove' ) . '</p></fieldset><button type="submit">' . esc_html__( 'Save directory', 'portalcove' ) . '</button><p role="status" aria-live="polite" data-pcov-settings-feedback></p></form>';
	return (string) ob_get_clean();
}
