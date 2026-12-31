<?php
/**
 * Shop overview flag for centre special hours.
 *
 * Run: wp eval-file tests/opening-hours-list-flag.test.php
 */

function centershop_list_flag_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
	}
}

function centershop_list_flag_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
			$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
		);
	}
}

$columns = jxw_add_follow_special_list_column( butik_edit_columns( array() ) );
centershop_list_flag_assert_true( isset( $columns['butik_follow_special'] ), 'Shop overview should include the special-hours column.' );
centershop_list_flag_assert_true( str_contains( $columns['butik_follow_special'], 'jxw-oh-list-follow-special-all' ), 'The column heading should include a checkbox for the current page.' );
centershop_list_flag_assert_true( str_contains( $columns['butik_follow_special'], 'Specielle tider' ), 'The column heading should be labelled Specielle tider.' );

$own_shop = get_page_by_path( 'berlin-kebab', OBJECT, 'butiksside' );
centershop_list_flag_assert_true( $own_shop instanceof WP_Post, 'A shop with its own hours should exist.' );

$own_raw  = get_post_meta( (int) $own_shop->ID, 'butik_aabentider_v2', true );
$own_data = json_decode( (string) $own_raw, true );
centershop_list_flag_assert_true( is_array( $own_data ), 'Own-hours shop should have structured hours.' );
$own_followed_before = ! empty( $own_data['follow_center_special'] );

$before_days = $own_data['days'] ?? array();
jxw_set_shop_follows_center_special_hours( (int) $own_shop->ID, true );
$after_on = jxw_get_butik_opening_hours( (int) $own_shop->ID );
centershop_list_flag_assert_true( jxw_shop_follows_center_special_hours( (int) $own_shop->ID ), 'The setter should enable the special-hours flag.' );
centershop_list_flag_assert_same( $before_days, $after_on['days'] ?? null, 'Enabling the flag should keep the shop weekday hours.' );

ob_start();
jxw_render_follow_special_list_column( 'butik_follow_special', (int) $own_shop->ID );
$column_html = ob_get_clean();
centershop_list_flag_assert_true( str_contains( $column_html, 'jxw-oh-list-follow-special' ), 'The overview cell should render a checkbox.' );
centershop_list_flag_assert_true( str_contains( $column_html, 'checked' ), 'The overview checkbox should reflect the saved flag.' );

$flagged_html = jxw_render_butik_hours_html( (int) $own_shop->ID );
centershop_list_flag_assert_true( str_contains( $flagged_html, 'Nytårsaftensdag' ), 'A shop flagged from the overview should show centre holiday hours.' );

jxw_set_shop_follows_center_special_hours( (int) $own_shop->ID, false );
update_post_meta( (int) $own_shop->ID, 'butik_aabentider_v2', $own_raw );
centershop_list_flag_assert_same( $own_followed_before, jxw_shop_follows_center_special_hours( (int) $own_shop->ID ), 'The original shop hours should be restored after the test.' );

$html_shop = null;
$shops     = get_posts(
	array(
		'post_type'      => 'butiksside',
		'post_status'    => 'any',
		'posts_per_page' => -1,
	)
);
foreach ( $shops as $shop ) {
	$v2   = get_post_meta( $shop->ID, 'butik_aabentider_v2', true );
	$html = get_post_meta( $shop->ID, 'butik_aabentider', true );
	if ( ( ! is_string( $v2 ) || $v2 === '' ) && is_string( $html ) && trim( $html ) !== '' ) {
		$html_shop = $shop;
		break;
	}
}

if ( $html_shop instanceof WP_Post ) {
	$legacy_html     = get_post_meta( $html_shop->ID, 'butik_aabentider', true );
	$legacy_v2       = get_post_meta( $html_shop->ID, 'butik_aabentider_v2', true );
	$legacy_migrated = get_post_meta( $html_shop->ID, 'butik_aabentider_migrated', true );

	jxw_set_shop_follows_center_special_hours( (int) $html_shop->ID, true );
	$migrated = jxw_get_butik_opening_hours( (int) $html_shop->ID );
	centershop_list_flag_assert_true( is_array( $migrated ), 'Setting the flag on a legacy shop should create structured hours.' );
	centershop_list_flag_assert_true( ! empty( $migrated['follow_center_special'] ), 'A migrated legacy shop should keep the special-hours flag.' );
	centershop_list_flag_assert_true( ! empty( $migrated['days'] ), 'Migration should keep weekday hours.' );

	if ( is_string( $legacy_v2 ) && $legacy_v2 !== '' ) {
		update_post_meta( $html_shop->ID, 'butik_aabentider_v2', $legacy_v2 );
	} else {
		delete_post_meta( $html_shop->ID, 'butik_aabentider_v2' );
	}
	if ( is_string( $legacy_migrated ) && $legacy_migrated !== '' ) {
		update_post_meta( $html_shop->ID, 'butik_aabentider_migrated', $legacy_migrated );
	} else {
		delete_post_meta( $html_shop->ID, 'butik_aabentider_migrated' );
	}
	update_post_meta( $html_shop->ID, 'butik_aabentider', $legacy_html );
}

echo "opening-hours-list-flag.test.php passed\n";
