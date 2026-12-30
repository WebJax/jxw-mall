<?php
/**
 * Shop entrance links and floorplan entrance helpers.
 *
 * Indgange ligger som symboler på grundplanen. Butikker knyttes til dem
 * på samme måde som kategorier, så den nærmeste indgang kan vises.
 *
 * @package CenterShop
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const CENTERSHOP_SHOP_ENTRANCES_META = 'centershop_shop_entrances';
const CENTERSHOP_ENTRANCE_ICON       = 'number';
const CENTERSHOP_ENTRANCE_CODE_MAX   = 8;

/**
 * Option name for saved floorplan markers.
 */
function centershop_floorplan_markers_option(): string {
	return 'centershop_floorplan_markers';
}

/**
 * Extract an entrance code from a label such as "Indgang 3" or "Indgang A".
 *
 * @param string $label Marker label.
 */
function centershop_entrance_code_from_label( string $label ): string {
	$label = trim( $label );
	if ( '' === $label ) {
		return '';
	}

	if ( preg_match( '/^indgang\s+(.{1,' . CENTERSHOP_ENTRANCE_CODE_MAX . '})$/iu', $label, $matches ) ) {
		return trim( (string) $matches[1] );
	}

	return '';
}

/**
 * Keep a stored marker id, or return an empty string.
 *
 * @param mixed $id Raw id.
 */
function centershop_sanitize_marker_id( $id ): string {
	if ( ! is_string( $id ) && ! is_numeric( $id ) ) {
		return '';
	}

	$id = strtolower( trim( (string) $id ) );
	if ( ! preg_match( '/^[a-z0-9_-]{4,32}$/', $id ) ) {
		return '';
	}

	return $id;
}

/**
 * Create a unique marker id.
 *
 * @param array<string, true> $used Ids already taken.
 */
function centershop_new_marker_id( array $used ): string {
	do {
		$id = 'ent' . strtolower( wp_generate_password( 8, false, false ) );
	} while ( isset( $used[ $id ] ) );

	return $id;
}

/**
 * Normalize one floorplan marker so entrances have an id and a visible code.
 *
 * Markers labelled "Indgang 1" are treated as entrances even if they were saved
 * as facilities.
 *
 * @param array<string, mixed> $marker Raw marker.
 * @param array<string, true>  $used   Ids already taken.
 * @return array<string, mixed>
 */
function centershop_prepare_floorplan_marker( array $marker, array &$used ): array {
	$label = isset( $marker['label'] ) ? trim( (string) $marker['label'] ) : '';
	$code  = centershop_entrance_code_from_label( $label );
	$kind  = ( isset( $marker['kind'] ) && 'entrance' === $marker['kind'] ) ? 'entrance' : 'facility';

	if ( '' !== $code ) {
		$kind = 'entrance';
	}

	$number = isset( $marker['number'] ) ? trim( (string) $marker['number'] ) : '';
	if ( 'entrance' === $kind && '' === $number && '' !== $code ) {
		$number = $code;
	}
	if ( function_exists( 'mb_substr' ) ) {
		$number = mb_substr( $number, 0, CENTERSHOP_ENTRANCE_CODE_MAX );
	} else {
		$number = substr( $number, 0, CENTERSHOP_ENTRANCE_CODE_MAX );
	}

	$id = centershop_sanitize_marker_id( $marker['id'] ?? '' );
	if ( '' === $id || isset( $used[ $id ] ) ) {
		$id = centershop_new_marker_id( $used );
	}
	$used[ $id ] = true;

	$icon = isset( $marker['icon'] ) ? sanitize_key( (string) $marker['icon'] ) : '';
	if ( 'entrance' === $kind ) {
		$icon               = CENTERSHOP_ENTRANCE_ICON;
		$marker['icon_id']  = 0;
		$marker['icon_url'] = '';
	}

	$bg = isset( $marker['bg'] ) ? strtolower( trim( (string) $marker['bg'] ) ) : '';
	if ( 'entrance' === $kind && ( '' === $bg || '#1d2327' === $bg ) ) {
		$marker['bg'] = '#c2410c';
	}

	$marker['id']     = $id;
	$marker['kind']   = $kind;
	$marker['number'] = 'entrance' === $kind ? $number : '';
	if ( '' !== $icon ) {
		$marker['icon'] = $icon;
	}

	return $marker;
}

/**
 * Normalize a marker list and report whether anything changed.
 *
 * @param mixed $markers Raw markers.
 * @return array{markers: array<int, array<string, mixed>>, changed: bool}
 */
function centershop_normalize_floorplan_markers( $markers ): array {
	if ( ! is_array( $markers ) ) {
		return array(
			'markers' => array(),
			'changed' => false,
		);
	}

	$used    = array();
	$out     = array();
	$changed = false;

	foreach ( array_values( $markers ) as $marker ) {
		if ( ! is_array( $marker ) ) {
			$changed = true;
			continue;
		}

		$prepared = centershop_prepare_floorplan_marker( $marker, $used );
		if ( $prepared !== $marker ) {
			$changed = true;
		}
		$out[] = $prepared;
	}

	return array(
		'markers' => $out,
		'changed' => $changed,
	);
}

/**
 * Persist entrance ids and codes on saved markers.
 */
function centershop_maybe_migrate_floorplan_entrances(): void {
	$stored = get_option( centershop_floorplan_markers_option(), array() );
	$result = centershop_normalize_floorplan_markers( $stored );
	if ( $result['changed'] ) {
		update_option( centershop_floorplan_markers_option(), $result['markers'] );
	}
}
add_action( 'init', 'centershop_maybe_migrate_floorplan_entrances', 20 );

/**
 * Saved markers after entrance normalization.
 *
 * @return array<int, array<string, mixed>>
 */
function centershop_get_floorplan_markers(): array {
	$stored = get_option( centershop_floorplan_markers_option(), array() );
	$result = centershop_normalize_floorplan_markers( $stored );
	return $result['markers'];
}

/**
 * Public label for an entrance.
 *
 * @param array<string, mixed> $entrance Entrance marker.
 */
function centershop_entrance_public_label( array $entrance ): string {
	$label = isset( $entrance['label'] ) ? trim( (string) $entrance['label'] ) : '';
	if ( '' !== $label ) {
		return $label;
	}

	$number = isset( $entrance['number'] ) ? trim( (string) $entrance['number'] ) : '';
	if ( '' !== $number ) {
		return sprintf(
			/* translators: %s: entrance number or letter */
			__( 'Indgang %s', 'centershop_txtdomain' ),
			$number
		);
	}

	return __( 'Indgang', 'centershop_txtdomain' );
}

/**
 * Entrances currently placed on the floorplan.
 *
 * @return array<int, array{id: string, number: string, label: string, x: string, y: string}>
 */
function centershop_get_floorplan_entrances(): array {
	$entrances = array();

	foreach ( centershop_get_floorplan_markers() as $marker ) {
		if ( ! isset( $marker['kind'] ) || 'entrance' !== $marker['kind'] ) {
			continue;
		}

		$id = centershop_sanitize_marker_id( $marker['id'] ?? '' );
		if ( '' === $id ) {
			continue;
		}

		$entrances[] = array(
			'id'     => $id,
			'number' => isset( $marker['number'] ) ? (string) $marker['number'] : '',
			'label'  => centershop_entrance_public_label( $marker ),
			'x'      => isset( $marker['x'] ) ? (string) $marker['x'] : '',
			'y'      => isset( $marker['y'] ) ? (string) $marker['y'] : '',
		);
	}

	usort(
		$entrances,
		static function ( array $a, array $b ): int {
			return strnatcasecmp( $a['number'] !== '' ? $a['number'] : $a['label'], $b['number'] !== '' ? $b['number'] : $b['label'] );
		}
	);

	return $entrances;
}

/**
 * Keep only entrance ids that still exist on the map.
 *
 * @param mixed $ids Raw ids.
 * @return string[]
 */
function centershop_sanitize_shop_entrance_ids( $ids ): array {
	if ( ! is_array( $ids ) ) {
		$ids = ( '' === $ids || null === $ids ) ? array() : array( $ids );
	}

	$allowed = array();
	foreach ( centershop_get_floorplan_entrances() as $entrance ) {
		$allowed[ $entrance['id'] ] = true;
	}

	$clean = array();
	foreach ( $ids as $id ) {
		$id = centershop_sanitize_marker_id( $id );
		if ( '' === $id || ! isset( $allowed[ $id ] ) || in_array( $id, $clean, true ) ) {
			continue;
		}
		$clean[] = $id;
	}

	return $clean;
}

/**
 * Entrance ids linked to a shop.
 *
 * @param int $shop_id Shop post ID.
 * @return string[]
 */
function centershop_get_shop_entrance_ids( int $shop_id ): array {
	if ( $shop_id <= 0 ) {
		return array();
	}

	return centershop_sanitize_shop_entrance_ids( get_post_meta( $shop_id, CENTERSHOP_SHOP_ENTRANCES_META, true ) );
}

/**
 * Entrance records linked to a shop.
 *
 * @param int $shop_id Shop post ID.
 * @return array<int, array{id: string, number: string, label: string, x: string, y: string}>
 */
function centershop_get_shop_entrances( int $shop_id ): array {
	$ids     = centershop_get_shop_entrance_ids( $shop_id );
	$by_id   = array();
	$matched = array();

	foreach ( centershop_get_floorplan_entrances() as $entrance ) {
		$by_id[ $entrance['id'] ] = $entrance;
	}

	foreach ( $ids as $id ) {
		if ( isset( $by_id[ $id ] ) ) {
			$matched[] = $by_id[ $id ];
		}
	}

	return $matched;
}

/**
 * Short codes for the entrances linked to a shop, for lists and export.
 *
 * @param int $shop_id Shop post ID.
 */
function centershop_get_shop_entrance_codes( int $shop_id ): string {
	$codes = array();
	foreach ( centershop_get_shop_entrances( $shop_id ) as $entrance ) {
		$codes[] = '' !== $entrance['number'] ? $entrance['number'] : $entrance['label'];
	}

	return implode( ', ', $codes );
}

/**
 * Public HTML for the nearest entrance on a shop.
 *
 * @param int $shop_id Shop post ID.
 */
function centershop_shop_entrances_html( int $shop_id ): string {
	$entrances = centershop_get_shop_entrances( $shop_id );
	if ( array() === $entrances ) {
		return '';
	}

	$labels = array();
	foreach ( $entrances as $entrance ) {
		$labels[] = $entrance['label'];
	}

	$heading = 1 === count( $labels )
		? __( 'Nærmeste indgang', 'centershop_txtdomain' )
		: __( 'Nærmeste indgange', 'centershop_txtdomain' );

	return '<p class="butik-naermeste-indgang"><span class="butik-naermeste-indgang__label">'
		. esc_html( $heading )
		. ':</span> '
		. esc_html( implode( ', ', $labels ) )
		. '</p>';
}

/**
 * Published shops linked to an entrance.
 *
 * @param string $entrance_id Entrance marker id.
 * @return array<int, array{id: int, name: string, url: string}>
 */
function centershop_get_entrance_shops( string $entrance_id ): array {
	$entrance_id = centershop_sanitize_marker_id( $entrance_id );
	if ( '' === $entrance_id ) {
		return array();
	}

	$shops = get_posts(
		array(
			'post_type'      => 'butiksside',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few shops, admin-assigned links.
				array(
					'key'     => CENTERSHOP_SHOP_ENTRANCES_META,
					'value'   => '"' . $entrance_id . '"',
					'compare' => 'LIKE',
				),
			),
		)
	);

	$out = array();
	foreach ( $shops as $shop ) {
		if ( ! in_array( $entrance_id, centershop_get_shop_entrance_ids( (int) $shop->ID ), true ) ) {
			continue;
		}

		$name = get_post_meta( $shop->ID, 'butik_payed_name', true );
		if ( ! is_string( $name ) || '' === $name ) {
			$name = get_the_title( $shop );
		}

		$url = get_permalink( $shop );
		$out[] = array(
			'id'   => (int) $shop->ID,
			'name' => $name,
			'url'  => is_string( $url ) ? $url : '',
		);
	}

	return $out;
}

/**
 * HTML list of shops closest to an entrance.
 *
 * @param string $entrance_id Entrance marker id.
 */
function centershop_entrance_shops_html( string $entrance_id ): string {
	$shops = centershop_get_entrance_shops( $entrance_id );
	if ( array() === $shops ) {
		return '';
	}

	$html = '<div class="floorplan-popup__entrances"><p class="floorplan-popup__entrances-title">'
		. esc_html__( 'Butikker tættest på denne indgang', 'centershop_txtdomain' )
		. '</p><ul>';

	foreach ( $shops as $shop ) {
		$html .= '<li>';
		if ( '' !== $shop['url'] ) {
			$html .= '<a href="' . esc_url( $shop['url'] ) . '">' . esc_html( $shop['name'] ) . '</a>';
		} else {
			$html .= esc_html( $shop['name'] );
		}
		$html .= '</li>';
	}

	$html .= '</ul></div>';

	return $html;
}

/**
 * Metabox: choose the nearest entrance, like the category checklist.
 */
function centershop_shop_entrance_metabox(): void {
	global $post;

	if ( ! $post instanceof WP_Post ) {
		return;
	}

	wp_nonce_field( 'centershop_save_shop_entrances', 'centershop_shop_entrances_nonce' );

	$entrances = centershop_get_floorplan_entrances();
	$selected  = centershop_get_shop_entrance_ids( (int) $post->ID );

	echo '<p class="description">' . esc_html__( 'Vælg den eller de indgange, butikken ligger tættest på.', 'centershop_txtdomain' ) . '</p>';

	if ( array() === $entrances ) {
		echo '<p>' . esc_html__( 'Der er ingen indgange på grundplanen endnu. Tilføj dem under Grundplan.', 'centershop_txtdomain' ) . '</p>';
		return;
	}

	echo '<ul class="centershop-shop-entrances">';
	foreach ( $entrances as $entrance ) {
		$id = 'centershop-shop-entrance-' . $entrance['id'];
		echo '<li><label for="' . esc_attr( $id ) . '">';
		echo '<input type="checkbox" name="centershop_shop_entrances[]" id="' . esc_attr( $id ) . '" value="' . esc_attr( $entrance['id'] ) . '" ' . checked( in_array( $entrance['id'], $selected, true ), true, false ) . ' /> ';
		echo esc_html( $entrance['label'] );
		if ( '' !== $entrance['number'] && false === stripos( $entrance['label'], $entrance['number'] ) ) {
			echo ' (' . esc_html( $entrance['number'] ) . ')';
		}
		echo '</label></li>';
	}
	echo '</ul>';
}

/**
 * Save the entrance checkboxes on a shop.
 *
 * @param int     $post_id Shop post ID.
 * @param WP_Post $post    Shop post.
 */
function centershop_save_shop_entrances( int $post_id, $post ): void {
	if ( ! $post instanceof WP_Post || 'butiksside' !== $post->post_type ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( function_exists( 'centershop_is_updating_shop_post' ) && centershop_is_updating_shop_post() ) {
		return;
	}

	if ( ! isset( $_POST['centershop_shop_entrances_nonce'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['centershop_shop_entrances_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'centershop_save_shop_entrances' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$raw = isset( $_POST['centershop_shop_entrances'] ) ? wp_unslash( $_POST['centershop_shop_entrances'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
	centershop_update_shop_entrance_ids( $post_id, $raw );
}
add_action( 'save_post', 'centershop_save_shop_entrances', 20, 2 );

/**
 * Store the entrance ids linked to a shop.
 *
 * @param int   $shop_id Shop post ID.
 * @param mixed $raw_ids Raw entrance ids.
 */
function centershop_update_shop_entrance_ids( int $shop_id, $raw_ids ): void {
	$ids = centershop_sanitize_shop_entrance_ids( $raw_ids );

	if ( array() === $ids ) {
		delete_post_meta( $shop_id, CENTERSHOP_SHOP_ENTRANCES_META );
		return;
	}

	update_post_meta( $shop_id, CENTERSHOP_SHOP_ENTRANCES_META, $ids );
}

/**
 * Hidden entrance ids for Quick Edit, plus the visible codes.
 *
 * @param int $shop_id Shop post ID.
 */
function centershop_shop_entrance_list_cell_html( int $shop_id ): string {
	$ids   = centershop_get_shop_entrance_ids( $shop_id );
	$codes = centershop_get_shop_entrance_codes( $shop_id );

	return '<span class="centershop-shop-entrance-ids hidden" data-entrance-ids="' . esc_attr( implode( ',', $ids ) ) . '"></span>'
		. esc_html( '' !== $codes ? $codes : '—' );
}

/**
 * Entrance checkboxes in the shop Quick Edit row.
 *
 * @param string $column_name Current column.
 * @param string $post_type   Current post type.
 */
function centershop_shop_entrance_quick_edit_box( string $column_name, string $post_type ): void {
	if ( 'butiksside' !== $post_type || 'butik_indgang' !== $column_name ) {
		return;
	}

	$entrances = centershop_get_floorplan_entrances();
	?>
	<fieldset class="inline-edit-col-right centershop-quick-edit-entrances">
		<div class="inline-edit-col">
			<span class="title"><?php echo esc_html__( 'Indgang', 'centershop_txtdomain' ); ?></span>
			<input type="hidden" name="centershop_shop_entrances_quick_edit" value="1" />
			<?php if ( array() === $entrances ) : ?>
				<p class="description"><?php echo esc_html__( 'Der er ingen indgange på grundplanen endnu.', 'centershop_txtdomain' ); ?></p>
			<?php else : ?>
				<ul class="centershop-shop-entrances">
					<?php foreach ( $entrances as $entrance ) : ?>
						<li>
							<label>
								<input type="checkbox"
									name="centershop_shop_entrances[]"
									value="<?php echo esc_attr( $entrance['id'] ); ?>" />
								<?php echo esc_html( $entrance['label'] ); ?>
							</label>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</fieldset>
	<?php
}
add_action( 'quick_edit_custom_box', 'centershop_shop_entrance_quick_edit_box', 10, 2 );

/**
 * Save entrance checkboxes from Quick Edit.
 *
 * @param int $post_id Shop post ID.
 */
function centershop_save_shop_entrances_quick_edit( int $post_id ): void {
	if ( ! isset( $_POST['_inline_edit'], $_POST['centershop_shop_entrances_quick_edit'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['_inline_edit'] ) );
	if ( ! wp_verify_nonce( $nonce, 'inlineeditnonce' ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( function_exists( 'centershop_is_updating_shop_post' ) && centershop_is_updating_shop_post() ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( 'butiksside' !== get_post_type( $post_id ) ) {
		return;
	}

	$raw = isset( $_POST['centershop_shop_entrances'] ) ? wp_unslash( $_POST['centershop_shop_entrances'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
	centershop_update_shop_entrance_ids( $post_id, $raw );
}
add_action( 'save_post_butiksside', 'centershop_save_shop_entrances_quick_edit' );

/**
 * Scripts for filling entrance checkboxes in Quick Edit.
 *
 * @param string $hook Current admin page hook.
 */
function centershop_enqueue_shop_entrance_quick_edit_assets( string $hook ): void {
	if ( 'edit.php' !== $hook ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || 'butiksside' !== $screen->post_type ) {
		return;
	}

	$plugin_file = dirname( __DIR__ ) . '/jxw-mall.php';

	wp_enqueue_script(
		'centershop-shop-entrance-quick-edit',
		plugins_url( 'js/shop-entrance-quick-edit.js', $plugin_file ),
		array( 'jquery', 'inline-edit-post' ),
		(string) filemtime( dirname( __DIR__ ) . '/js/shop-entrance-quick-edit.js' ),
		true
	);
}
add_action( 'admin_enqueue_scripts', 'centershop_enqueue_shop_entrance_quick_edit_assets' );
