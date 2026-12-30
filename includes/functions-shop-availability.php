<?php
/**
 * Shop vacancy status and shop-list query helpers.
 *
 * A butiksside can be an occupied shop, a coming-soon shop, or a vacant unit
 * marked "Til leje / salg".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stored occupancy values for a shop post.
 *
 * @return array<string, string>
 */
function centershop_get_shop_availability_options() {
	return array(
		'occupied'    => 'Aktiv butik',
		'coming_soon' => 'Kommer snart',
		'for_rent'    => 'Til leje / salg',
	);
}

/**
 * Filter values for the shop-list block, including "all".
 *
 * @return array<string, string>
 */
function centershop_get_shop_availability_filter_options() {
	return array(
		'all'         => 'Alle',
		'occupied'    => 'Aktiv butik',
		'coming_soon' => 'Kommer snart',
		'for_rent'    => 'Til leje / salg',
	);
}

/**
 * Sanitize a stored occupancy value.
 *
 * @param mixed $value Raw value.
 * @return string occupied|for_rent|coming_soon
 */
function centershop_sanitize_shop_availability( $value ) {
	$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
	return ( ( 'for_rent' === $value ) ? 'for_rent' : ( ( 'coming_soon' === $value ) ? 'coming_soon' : 'occupied' ) );
}

/**
 * Sanitize the shop-list status filter.
 *
 * @param mixed $value Raw value.
 * @return string all|occupied|for_rent|coming_soon
 */
function centershop_sanitize_shop_availability_filter( $value ) {
	$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
	if ( in_array( $value, array( 'occupied', 'for_rent', 'coming_soon' ), true ) ) {
		return $value;
	}
	return 'all';
}

/**
 * Sanitize a coming-soon opening date.
 *
 * @param mixed $value Raw date.
 * @return string Y-m-d or empty string.
 */
function centershop_sanitize_coming_soon_date( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return '';
	}

	$date = DateTime::createFromFormat( 'Y-m-d', $value );
	if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
		return '';
	}

	return $value;
}

/**
 * Whether a coming-soon opening date has been reached.
 *
 * @param mixed  $date  Opening date.
 * @param string $today Current date in Y-m-d. Empty uses WordPress local date.
 * @return bool
 */
function centershop_coming_soon_date_is_due( $date, $today = '' ) {
	$date = centershop_sanitize_coming_soon_date( $date );
	if ( '' === $date ) {
		return false;
	}

	if ( '' === $today ) {
		$today = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}

	$today = centershop_sanitize_coming_soon_date( $today );
	if ( '' === $today ) {
		return false;
	}

	return $date <= $today;
}

/**
 * Meta keys that describe the previous shop, not the vacant unit.
 *
 * Address fields stay, because they identify the premises.
 *
 * @return string[]
 */
function centershop_get_shop_identity_meta_keys() {
	return array(
		'butik_payed_name',
		'butik_payed_phone',
		'butik_payed_mail',
		'butik_payed_mail_show',
		'butik_payed_web',
		'butik_payed_fb',
		'butik_payed_fb_id',
		'butik_payed_insta',
		'allround-cpt_logo_id',
		'butik_aabentider',
		'butik_aabentider_v2',
		'butik_aabentider_migrated',
		'butik_payed_payedbutik',
	);
}

/**
 * Sanitize category IDs selected in the shop-list block.
 *
 * @param mixed $categories Raw category IDs.
 * @return int[]
 */
function centershop_sanitize_shop_list_categories( $categories ) {
	if ( ! is_array( $categories ) ) {
		return array();
	}

	$ids = array();
	foreach ( $categories as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}

	return array_values( array_unique( $ids ) );
}

/**
 * Occupancy stored on the shop, without auto-activating a due coming-soon date.
 *
 * @param int $post_id Shop post ID.
 * @return string occupied|for_rent|coming_soon
 */
function centershop_get_stored_shop_availability( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
		return 'occupied';
	}

	return centershop_sanitize_shop_availability( get_post_meta( $post_id, 'butik_availability', true ) );
}

/**
 * Opening date for a coming-soon shop.
 *
 * @param int $post_id Shop post ID.
 * @return string Y-m-d or empty string.
 */
function centershop_get_shop_coming_soon_date( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
		return '';
	}

	return centershop_sanitize_coming_soon_date( get_post_meta( $post_id, 'butik_coming_soon_date', true ) );
}

/**
 * Occupancy for a shop post. Missing meta is treated as occupied.
 *
 * A coming-soon shop whose opening date has been reached is stored as occupied.
 *
 * @param int $post_id Shop post ID.
 * @return string occupied|for_rent|coming_soon
 */
function centershop_get_shop_availability( $post_id ) {
	$availability = centershop_get_stored_shop_availability( $post_id );
	if ( 'coming_soon' !== $availability ) {
		return $availability;
	}

	if ( centershop_coming_soon_date_is_due( centershop_get_shop_coming_soon_date( $post_id ) ) ) {
		centershop_activate_coming_soon_shop( (int) $post_id );
		return 'occupied';
	}

	return 'coming_soon';
}

/**
 * Human-readable occupancy label.
 *
 * @param string $availability occupied|for_rent|coming_soon.
 * @return string
 */
function centershop_get_shop_availability_label( $availability ) {
	$options = centershop_get_shop_availability_options();
	$key     = centershop_sanitize_shop_availability( $availability );
	return $options[ $key ];
}

/**
 * Public label, including the opening date for coming-soon shops.
 *
 * @param int $post_id Shop post ID.
 * @return string
 */
function centershop_get_shop_availability_display_label( $post_id ) {
	$availability = centershop_get_shop_availability( $post_id );
	$label        = centershop_get_shop_availability_label( $availability );

	if ( 'coming_soon' !== $availability ) {
		return $label;
	}

	$date = centershop_get_shop_coming_soon_date( $post_id );
	if ( '' === $date || ! function_exists( 'date_i18n' ) ) {
		return $label;
	}

	return $label . ' · ' . date_i18n( 'j. F Y', strtotime( $date . ' 00:00:00' ) );
}

/**
 * Badge markup for vacant units. Empty string for occupied shops.
 *
 * @param int $post_id Shop post ID.
 * @return string
 */
function centershop_get_shop_availability_badge_html( $post_id ) {
	$availability = centershop_get_shop_availability( $post_id );
	if ( 'for_rent' !== $availability && 'coming_soon' !== $availability ) {
		return '';
	}

	return '<span class="centershop-availability-badge">' . esc_html( centershop_get_shop_availability_display_label( $post_id ) ) . '</span>';
}

/**
 * WP_Query / get_posts args for the shop-list block.
 *
 * @param array $attributes Block attributes.
 * @return array
 */
function centershop_get_shop_list_query_args( $attributes ) {
	$attributes   = is_array( $attributes ) ? $attributes : array();
	$availability = centershop_sanitize_shop_availability_filter( $attributes['availability'] ?? 'all' );
	$categories   = centershop_sanitize_shop_list_categories( $attributes['categories'] ?? array() );

	$args = array(
		'post_type'      => 'butiksside',
		'posts_per_page' => -1,
		'post_status'    => 'publish',
		'orderby'        => 'title',
		'order'          => 'ASC',
	);

	if ( 'for_rent' === $availability ) {
		$args['meta_query'] = array(
			array(
				'key'     => 'butik_availability',
				'value'   => 'for_rent',
				'compare' => '=',
			),
		);
	} elseif ( 'coming_soon' === $availability ) {
		$args['meta_query'] = array(
			array(
				'key'     => 'butik_availability',
				'value'   => 'coming_soon',
				'compare' => '=',
			),
		);
	} else {
		$args['meta_query'] = array(
			'relation' => 'OR',
			array(
				'key'     => 'butik_availability',
				'value'   => 'occupied',
				'compare' => '=',
			),
			array(
				'key'     => 'butik_availability',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => 'butik_availability',
				'value'   => '',
				'compare' => '=',
			),
		);
	}

	if ( ! empty( $categories ) ) {
		$args['tax_query'] = array(
			array(
				'taxonomy' => 'category',
				'field'    => 'term_id',
				'terms'    => $categories,
			),
		);
	}

	return $args;
}

/**
 * Shop categories shown as public filter boxes.
 *
 * @return WP_Term[]
 */
function centershop_get_shop_filter_categories() {
	$parent = get_term_by( 'slug', 'butikker', 'category' );
	$parent_id = ( $parent && ! is_wp_error( $parent ) ) ? (int) $parent->term_id : 0;
	if ( $parent_id <= 0 ) {
		return array();
	}

	$categories = get_terms(
		array(
			'taxonomy'   => 'category',
			'child_of'   => $parent_id,
			'hide_empty' => true,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);

	if ( is_wp_error( $categories ) || ! is_array( $categories ) ) {
		return array();
	}

	return $categories;
}

/**
 * Whether this request is rewriting shop title or content after a status change.
 *
 * @return bool
 */
function centershop_is_updating_shop_post() {
	return ! empty( $GLOBALS['centershop_updating_shop_post'] );
}

/**
 * Update shop title or content without re-running shop save handlers.
 *
 * @param int                  $post_id Shop post ID.
 * @param array<string, mixed> $fields  Post fields to update.
 * @return void
 */
function centershop_update_shop_post_fields( $post_id, $fields ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 || ! is_array( $fields ) || ! function_exists( 'wp_update_post' ) ) {
		return;
	}

	$fields['ID'] = $post_id;
	$GLOBALS['centershop_updating_shop_post'] = true;
	wp_update_post( $fields );
	$GLOBALS['centershop_updating_shop_post'] = false;
}

/**
 * Remember shop content and status before WordPress writes the new save.
 *
 * @param int   $post_id Post ID.
 * @param array $data    Sanitized post data.
 * @return void
 */
function centershop_snapshot_shop_before_save( $post_id, $data ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 || centershop_is_updating_shop_post() ) {
		return;
	}

	$post_type = is_array( $data ) && isset( $data['post_type'] ) ? $data['post_type'] : get_post_type( $post_id );
	if ( 'butiksside' !== $post_type ) {
		return;
	}

	if ( ! isset( $GLOBALS['centershop_shop_before_save'] ) || ! is_array( $GLOBALS['centershop_shop_before_save'] ) ) {
		$GLOBALS['centershop_shop_before_save'] = array();
	}

	$GLOBALS['centershop_shop_before_save'][ $post_id ] = array(
		'content'      => (string) get_post_field( 'post_content', $post_id ),
		'excerpt'      => (string) get_post_field( 'post_excerpt', $post_id ),
		'title'        => (string) get_post_field( 'post_title', $post_id ),
		'availability' => centershop_get_stored_shop_availability( $post_id ),
	);
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'pre_post_update', 'centershop_snapshot_shop_before_save', 10, 2 );
}

/**
 * Snapshot for a shop save, falling back to the current stored values.
 *
 * @param int $post_id Shop post ID.
 * @return array{content: string, excerpt: string, title: string, availability: string}
 */
function centershop_get_shop_save_snapshot( $post_id ) {
	$post_id = (int) $post_id;
	if ( isset( $GLOBALS['centershop_shop_before_save'][ $post_id ] ) && is_array( $GLOBALS['centershop_shop_before_save'][ $post_id ] ) ) {
		return $GLOBALS['centershop_shop_before_save'][ $post_id ];
	}

	return array(
		'content'      => (string) get_post_field( 'post_content', $post_id ),
		'excerpt'      => (string) get_post_field( 'post_excerpt', $post_id ),
		'title'        => (string) get_post_field( 'post_title', $post_id ),
		'availability' => centershop_get_stored_shop_availability( $post_id ),
	);
}

/**
 * Delete previous shop identity so a vacant unit starts clean.
 *
 * @param int $post_id Shop post ID.
 * @return void
 */
function centershop_clear_previous_shop_information( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 ) {
		return;
	}

	foreach ( centershop_get_shop_identity_meta_keys() as $key ) {
		delete_post_meta( $post_id, $key );
	}

	if ( function_exists( 'delete_post_thumbnail' ) ) {
		delete_post_thumbnail( $post_id );
	}

	if ( function_exists( 'wp_set_object_terms' ) ) {
		wp_set_object_terms( $post_id, array(), 'category' );
	}

	if ( defined( 'CENTERSHOP_SHOP_ENTRANCES_META' ) ) {
		delete_post_meta( $post_id, CENTERSHOP_SHOP_ENTRANCES_META );
	}
}

/**
 * Store the latest for-rent / for-sale text for later reuse.
 *
 * @param int    $post_id Shop post ID.
 * @param string $content Vacancy text.
 * @param string $excerpt Vacancy excerpt.
 * @return void
 */
function centershop_archive_shop_for_rent_text( $post_id, $content, $excerpt ) {
	$post_id = (int) $post_id;
	$content = is_string( $content ) ? $content : '';
	$excerpt = is_string( $excerpt ) ? $excerpt : '';

	if ( '' === trim( wp_strip_all_tags( $content ) ) && '' === trim( $excerpt ) ) {
		return;
	}

	update_post_meta( $post_id, 'butik_for_rent_content', $content );
	update_post_meta( $post_id, 'butik_for_rent_excerpt', $excerpt );
}

/**
 * Previously saved for-rent / for-sale text.
 *
 * @param int $post_id Shop post ID.
 * @return array{content: string, excerpt: string}
 */
function centershop_get_archived_shop_for_rent_text( $post_id ) {
	$content = get_post_meta( (int) $post_id, 'butik_for_rent_content', true );
	$excerpt = get_post_meta( (int) $post_id, 'butik_for_rent_excerpt', true );

	return array(
		'content' => is_string( $content ) ? $content : '',
		'excerpt' => is_string( $excerpt ) ? $excerpt : '',
	);
}

/**
 * Apply vacancy wipe, vacancy-text archive, and coming-soon date after a shop save.
 *
 * @param int    $post_id      Shop post ID.
 * @param string $availability Saved occupancy.
 * @param string $coming_soon_date Saved opening date.
 * @return string Final occupancy after date checks.
 */
function centershop_handle_shop_availability_save( $post_id, $availability, $coming_soon_date = '' ) {
	$post_id           = (int) $post_id;
	$availability      = centershop_sanitize_shop_availability( $availability );
	$coming_soon_date  = centershop_sanitize_coming_soon_date( $coming_soon_date );
	$snapshot          = centershop_get_shop_save_snapshot( $post_id );
	$previous          = centershop_sanitize_shop_availability( $snapshot['availability'] );
	$current_content   = (string) get_post_field( 'post_content', $post_id );
	$current_excerpt   = (string) get_post_field( 'post_excerpt', $post_id );

	if ( 'coming_soon' === $availability && centershop_coming_soon_date_is_due( $coming_soon_date ) ) {
		$availability     = 'occupied';
		$coming_soon_date = '';
	}

	if ( 'coming_soon' === $availability && '' !== $coming_soon_date ) {
		update_post_meta( $post_id, 'butik_coming_soon_date', $coming_soon_date );
	} else {
		delete_post_meta( $post_id, 'butik_coming_soon_date' );
	}

	update_post_meta( $post_id, 'butik_availability', $availability );

	if ( 'for_rent' === $availability && 'for_rent' !== $previous ) {
		centershop_clear_previous_shop_information( $post_id );

		$archived = centershop_get_archived_shop_for_rent_text( $post_id );
		$kept_new_text = ( $current_content !== $snapshot['content'] );

		if ( $kept_new_text ) {
			centershop_archive_shop_for_rent_text( $post_id, $current_content, $current_excerpt );
		} elseif ( '' !== $archived['content'] || '' !== $archived['excerpt'] ) {
			centershop_update_shop_post_fields(
				$post_id,
				array(
					'post_content' => $archived['content'],
					'post_excerpt' => $archived['excerpt'],
					'post_title'   => 'Til leje / salg',
				)
			);
		} else {
			centershop_update_shop_post_fields(
				$post_id,
				array(
					'post_content' => '',
					'post_excerpt' => '',
					'post_title'   => 'Til leje / salg',
				)
			);
		}

		if ( $kept_new_text ) {
			centershop_update_shop_post_fields(
				$post_id,
				array(
					'post_title' => 'Til leje / salg',
				)
			);
		}
	}

	if ( 'for_rent' === $previous && 'for_rent' !== $availability ) {
		centershop_archive_shop_for_rent_text( $post_id, $snapshot['content'], $snapshot['excerpt'] );

		if ( $current_content === $snapshot['content'] && $current_excerpt === $snapshot['excerpt'] ) {
			centershop_update_shop_post_fields(
				$post_id,
				array(
					'post_content' => '',
					'post_excerpt' => '',
				)
			);
		}
	}

	if ( 'for_rent' === $availability && 'for_rent' === $previous ) {
		centershop_archive_shop_for_rent_text( $post_id, $current_content, $current_excerpt );
	}

	return $availability;
}

/**
 * Mark one due coming-soon shop as an active shop.
 *
 * @param int $post_id Shop post ID.
 * @return void
 */
function centershop_activate_coming_soon_shop( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 ) {
		return;
	}

	update_post_meta( $post_id, 'butik_availability', 'occupied' );
	delete_post_meta( $post_id, 'butik_coming_soon_date' );
}

/**
 * Convert coming-soon shops whose opening date has been reached.
 *
 * WP-Cron is often disabled on this host, so this also runs on init.
 *
 * @return int Number of shops activated.
 */
function centershop_activate_due_coming_soon_shops() {
	if ( ! function_exists( 'get_posts' ) ) {
		return 0;
	}

	$today = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	$ids   = get_posts(
		array(
			'post_type'      => 'butiksside',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => 'butik_availability',
					'value'   => 'coming_soon',
					'compare' => '=',
				),
				array(
					'key'     => 'butik_coming_soon_date',
					'value'   => $today,
					'compare' => '<=',
					'type'    => 'DATE',
				),
			),
		)
	);

	$count = 0;
	foreach ( $ids as $post_id ) {
		if ( ! centershop_coming_soon_date_is_due( centershop_get_shop_coming_soon_date( $post_id ), $today ) ) {
			continue;
		}
		centershop_activate_coming_soon_shop( (int) $post_id );
		$count++;
	}

	return $count;
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'centershop_activate_due_coming_soon_shops', 20 );
	add_action( 'centershop_activate_coming_soon_shops', 'centershop_activate_due_coming_soon_shops' );
}

/**
 * Keep a daily fallback event for hosts that do run WP-Cron.
 *
 * @return void
 */
function centershop_schedule_coming_soon_activation() {
	if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
		return;
	}

	if ( ! wp_next_scheduled( 'centershop_activate_coming_soon_shops' ) ) {
		wp_schedule_event( time(), 'daily', 'centershop_activate_coming_soon_shops' );
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'centershop_schedule_coming_soon_activation' );
}

/**
 * Clear the coming-soon cron when the plugin is deactivated.
 *
 * @param array $hooks Cron hooks.
 * @return array
 */
function centershop_register_coming_soon_cron_hook( $hooks ) {
	$hooks   = is_array( $hooks ) ? $hooks : array();
	$hooks[] = 'centershop_activate_coming_soon_shops';
	return $hooks;
}
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'centershop_cron_hooks', 'centershop_register_coming_soon_cron_hook' );
}
