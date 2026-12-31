<?php

/**
 * Run with: wp eval-file tests/floorplan-palette.test.php
 */

function centershop_palette_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
	}
}

$plan = CenterShop_FloorPlan::get_instance();
$palettes = $plan->get_palettes();
$required = array(
	'iso_floor',
	'iso_floor_side_light',
	'iso_floor_side_dark',
	'iso_wall_light',
	'iso_wall_dark',
	'iso_wall_light_hover',
	'iso_wall_dark_hover',
	'iso_roof',
	'iso_roof_hover',
	'plan_floor',
	'plan_room',
	'plan_room_hover',
	'area_color',
);

centershop_palette_assert_true( isset( $palettes['light-gray'], $palettes['dark-gray'], $palettes['green'], $palettes['brown'], $palettes['sand'] ), 'All five palettes should exist.' );

foreach ( $palettes as $palette_id => $palette ) {
	foreach ( $required as $key ) {
		centershop_palette_assert_true( ! empty( $palette[ $key ] ) && sanitize_hex_color( $palette[ $key ] ), $palette_id . ' is missing a valid ' . $key . ' colour.' );
	}
	centershop_palette_assert_true( $palette['area_color'] === $palette['iso_wall_light'], $palette_id . ' should use the middle swatch as the default area colour.' );
}

centershop_palette_assert_true( 'brown' === $plan->sanitize_palette_id( 'unknown' ), 'Unknown palettes should fall back to brown.' );
centershop_palette_assert_true( 'sand' === $plan->sanitize_palette_id( 'sand' ), 'Known palette ids should be kept.' );
centershop_palette_assert_true( str_contains( $plan->palette_style_attr( 'green' ), '--fp-iso-roof:' ), 'Palette CSS variables should include the 3D roof colour.' );
centershop_palette_assert_true( str_contains( $plan->palette_style_attr( 'green' ), '--fp-plan-room-hover:' ), 'Palette CSS variables should include the 2D hover colour.' );
centershop_palette_assert_true( str_contains( $plan->palette_style_attr( 'green' ), '--fp-area-color:#8fb089' ), 'Palette CSS variables should include the middle area colour.' );

echo "floorplan-palette tests passed\n";
