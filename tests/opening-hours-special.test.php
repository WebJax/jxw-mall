<?php
/**
 * Special centre hours: extra dates and holidays.
 *
 * Run: wp eval-file tests/opening-hours-special.test.php
 */

function centershop_hours_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
	}
}

function centershop_hours_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
			$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
		);
	}
}

$hours = new CenterShop_Shopping_Hours();

$nye_2026 = $hours->resolve_hours_for_date( '2026-12-31' );
centershop_hours_assert_true( ! empty( $nye_2026['override'] ), 'Nytårsaftensdag should override Thursday hours.' );
centershop_hours_assert_same( '09:30', $nye_2026['open'], 'Nytårsaftensdag should open at 09:30.' );
centershop_hours_assert_same( '13:00', $nye_2026['close'], 'Nytårsaftensdag should close at 13:00.' );
centershop_hours_assert_same( 'Nytårsaftensdag', $nye_2026['label'], 'Nytårsaftensdag should keep its holiday name.' );

$nytaar_2027 = $hours->resolve_hours_for_date( '2027-01-01' );
centershop_hours_assert_true( ! empty( $nytaar_2027['override'] ), 'Nytårsdag 2027 should resolve even when the current year is 2026.' );
centershop_hours_assert_true( ! empty( $nytaar_2027['closed'] ), 'Nytårsdag should be closed.' );

$ordinary = $hours->resolve_hours_for_date( '2026-12-30' );
centershop_hours_assert_true( empty( $ordinary['override'] ), 'An ordinary Wednesday should keep weekday hours.' );
centershop_hours_assert_same( '09:30', $ordinary['open'], 'Wednesday should open at 09:30.' );
centershop_hours_assert_same( '17:30', $ordinary['close'], 'Wednesday should close at 17:30.' );

$week_html = do_shortcode( '[shoppingweek]' );
centershop_hours_assert_true( str_contains( $week_html, '13:00' ), 'Week view should show Nytårsaftensdag closing time.' );
centershop_hours_assert_true( str_contains( $week_html, 'Nytårsaftensdag' ), 'Week view should name Nytårsaftensdag.' );

$collected_html = do_shortcode( '[collected-shoppingweek]' );
centershop_hours_assert_true( str_contains( $collected_html, '13:00' ), 'Collected view should show Nytårsaftensdag closing time.' );

$inherit_shop = get_page_by_path( 'shaman-havens-trommer', OBJECT, 'butiksside' );
centershop_hours_assert_true( $inherit_shop instanceof WP_Post, 'The inheriting shop should exist.' );
$shop_html = jxw_render_butik_hours_html( (int) $inherit_shop->ID );
centershop_hours_assert_true( str_contains( $shop_html, '13:00' ), 'A shop that follows centre hours should show Nytårsaftensdag hours.' );
centershop_hours_assert_true( str_contains( $shop_html, 'Nytårsaftensdag' ), 'A shop that follows centre hours should name the holiday.' );

$own_shop = get_page_by_path( 'berlin-kebab', OBJECT, 'butiksside' );
centershop_hours_assert_true( $own_shop instanceof WP_Post, 'A shop with its own hours should exist.' );
$own_raw  = get_post_meta( (int) $own_shop->ID, 'butik_aabentider_v2', true );
$own_data = json_decode( (string) $own_raw, true );
centershop_hours_assert_true( is_array( $own_data ), 'Own-hours shop should have structured hours.' );

$own_data['follow_center_special'] = false;
update_post_meta( (int) $own_shop->ID, 'butik_aabentider_v2', wp_json_encode( $own_data ) );
$own_html = jxw_render_butik_hours_html( (int) $own_shop->ID );
centershop_hours_assert_true( $own_html !== '', 'A shop with its own hours should still render.' );
centershop_hours_assert_true( ! str_contains( $own_html, 'Nytårsaftensdag' ), 'Own weekday hours should stay unchanged until the special-hours flag is checked.' );

$own_data['follow_center_special'] = true;
update_post_meta( (int) $own_shop->ID, 'butik_aabentider_v2', wp_json_encode( $own_data ) );
$flagged_html = jxw_render_butik_hours_html( (int) $own_shop->ID );
update_post_meta( (int) $own_shop->ID, 'butik_aabentider_v2', $own_raw );
centershop_hours_assert_true( str_contains( $flagged_html, '13:00' ), 'The special-hours flag should apply centre holiday hours on a shop with own weekday hours.' );
centershop_hours_assert_true( str_contains( $flagged_html, 'Nytårsaftensdag' ), 'The special-hours flag should name the centre holiday.' );
centershop_hours_assert_true( str_contains( $flagged_html, '11:00' ), 'Own weekday hours should remain on ordinary days.' );

echo "opening-hours-special.test.php passed\n";
