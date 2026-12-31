<?php

/**
 * Run with: wp eval-file tests/floorplan-isometric.test.php
 */

function centershop_iso_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
	}
}

function centershop_iso_assert_close( $expected, $actual, $message, $delta = 0.02 ) {
	if ( abs( (float) $expected - (float) $actual ) > $delta ) {
		throw new RuntimeException(
			$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
		);
	}
}

$origin = CenterShop_FloorPlan_Isometric::project( 0, 0 );
centershop_iso_assert_close( 0, $origin['x'], 'Origin X should stay at 0.' );
centershop_iso_assert_close( 0, $origin['y'], 'Origin Y should stay at 0.' );

$east = CenterShop_FloorPlan_Isometric::project( 100, 0 );
centershop_iso_assert_close( 86.603, $east['x'], 'East movement should follow cos(30).' );
centershop_iso_assert_close( 50, $east['y'], 'East movement should follow sin(30).' );

$south = CenterShop_FloorPlan_Isometric::project( 0, 100 );
centershop_iso_assert_close( -86.603, $south['x'], 'South movement should follow -cos(30).' );
centershop_iso_assert_close( 50, $south['y'], 'South movement should follow sin(30).' );

$rectangle = array(
	array( 'x' => 0.0, 'y' => 0.0 ),
	array( 'x' => 100.0, 'y' => 0.0 ),
	array( 'x' => 100.0, 'y' => 80.0 ),
	array( 'x' => 0.0, 'y' => 80.0 ),
);
$rect_unit = CenterShop_FloorPlan_Isometric::extrude_unit( $rectangle );
centershop_iso_assert_true( 4 === count( $rect_unit['roof'] ), 'A rectangle roof should keep four corners.' );
centershop_iso_assert_true( 2 === count( $rect_unit['walls'] ), 'A rectangle should show the south and east walls.' );
centershop_iso_assert_close( 180, $rect_unit['depth'], 'Rectangle depth should use the farthest x+y corner.' );
$rect_shades = array_column( $rect_unit['walls'], 'shade' );
sort( $rect_shades );
centershop_iso_assert_true( array( 'left', 'right' ) === $rect_shades, 'A rectangle should shade the south wall light and the east wall dark.' );

$ccw_rectangle = array_reverse( $rectangle );
$ccw_unit      = CenterShop_FloorPlan_Isometric::extrude_unit( $ccw_rectangle );
$ccw_shades    = array_column( $ccw_unit['walls'], 'shade' );
sort( $ccw_shades );
centershop_iso_assert_true( 2 === count( $ccw_unit['walls'] ), 'A counter-clockwise rectangle should still show two camera-facing walls.' );
centershop_iso_assert_true( array( 'left', 'right' ) === $ccw_shades, 'Counter-clockwise winding should keep the same wall shades.' );

$l_shape = array(
	array( 'x' => 0.0, 'y' => 0.0 ),
	array( 'x' => 80.0, 'y' => 0.0 ),
	array( 'x' => 80.0, 'y' => 40.0 ),
	array( 'x' => 40.0, 'y' => 40.0 ),
	array( 'x' => 40.0, 'y' => 90.0 ),
	array( 'x' => 0.0, 'y' => 90.0 ),
);
$l_unit = CenterShop_FloorPlan_Isometric::extrude_unit( $l_shape );
centershop_iso_assert_true( 6 === count( $l_unit['roof'] ), 'An L-shaped roof should keep six corners.' );
centershop_iso_assert_true( count( $l_unit['walls'] ) > 2, 'An L-shaped unit should expose more than two camera-facing walls.' );

$scene = CenterShop_FloorPlan_Isometric::build_scene(
	array(
		array(
			'label'  => 'Far',
			'points' => '0.10,0.10 0.20,0.10 0.20,0.20 0.10,0.20',
		),
		array(
			'label'  => 'Near',
			'points' => '0.70,0.70 0.85,0.70 0.85,0.85 0.70,0.85',
		),
	),
	1000,
	500
);
centershop_iso_assert_true( 2 === count( $scene['units'] ), 'Both units should be projected.' );
centershop_iso_assert_true( 'Far' === $scene['units'][0]['source']['label'], 'Far units should be drawn first.' );
centershop_iso_assert_true( 'Near' === $scene['units'][1]['source']['label'], 'Near units should be drawn last.' );

$long_scene = CenterShop_FloorPlan_Isometric::build_scene(
	array(
		array(
			'label'  => 'Long west',
			'points' => '0.05,0.10 0.15,0.10 0.15,0.80 0.05,0.80',
		),
		array(
			'label'  => 'East neighbor',
			'points' => '0.16,0.10 0.28,0.10 0.28,0.28 0.16,0.28',
		),
	),
	1000,
	500
);
centershop_iso_assert_true( 'Long west' === $long_scene['units'][0]['source']['label'], 'A long west unit should stay behind its east neighbor.' );
centershop_iso_assert_true( 'East neighbor' === $long_scene['units'][1]['source']['label'], 'The east neighbor should be drawn on top of the long west unit.' );
centershop_iso_assert_true( $scene['view_box']['width'] > 1 && $scene['view_box']['height'] > 1, 'The scene should get a usable viewBox.' );

$marker = CenterShop_FloorPlan_Isometric::marker_percentages( 0.5, 0.5, 1000, 500, $scene['view_box'] );
centershop_iso_assert_true( $marker['x'] > 0 && $marker['x'] < 100, 'Projected marker X should land inside the view.' );
centershop_iso_assert_true( $marker['y'] > 0 && $marker['y'] < 100, 'Projected marker Y should land inside the view.' );

/**
 * Whether a point lies inside a polygon.
 *
 * @param array{x: float, y: float}             $point Point.
 * @param array<int, array{x: float, y: float}> $poly  Polygon.
 */
function centershop_iso_point_in_poly( array $point, array $poly ): bool {
	$inside = false;
	$count  = count( $poly );
	for ( $i = 0, $j = $count - 1; $i < $count; $j = $i++ ) {
		$yi = $poly[ $i ]['y'];
		$yj = $poly[ $j ]['y'];
		$xi = $poly[ $i ]['x'];
		$xj = $poly[ $j ]['x'];
		$dy = ( $yj - $yi ) ?: 1e-9;
		$intersect = ( ( $yi > $point['y'] ) !== ( $yj > $point['y'] ) )
			&& ( $point['x'] < ( ( $xj - $xi ) * ( $point['y'] - $yi ) / $dy ) + $xi );
		if ( $intersect ) {
			$inside = ! $inside;
		}
	}
	return $inside;
}

$edge_scene = CenterShop_FloorPlan_Isometric::build_scene(
	array(
		array(
			'label'  => 'Front edge',
			'points' => '0.82,0.78 0.96,0.78 0.96,0.94 0.82,0.94',
		),
	),
	1000,
	500
);
$floor_poly = array();
foreach ( $edge_scene['floor'] as $corner ) {
	$floor_poly[] = CenterShop_FloorPlan_Isometric::project( $corner['x'], $corner['y'] );
}
foreach ( $edge_scene['units'] as $unit ) {
	foreach ( $unit['roof'] as $point ) {
		centershop_iso_assert_true( centershop_iso_point_in_poly( $point, $floor_poly ), 'A roof corner should stay on the floor plate.' );
		centershop_iso_assert_true(
			centershop_iso_point_in_poly(
				array(
					'x' => $point['x'],
					'y' => $point['y'] + CenterShop_FloorPlan_Isometric::WALL_HEIGHT,
				),
				$floor_poly
			),
			'A wall base should stay on the floor plate.'
		);
	}
	foreach ( $unit['walls'] as $wall ) {
		foreach ( $wall['points'] as $point ) {
			centershop_iso_assert_true( centershop_iso_point_in_poly( $point, $floor_poly ), 'Every wall corner should stay on the floor plate.' );
		}
	}
}

$svg = CenterShop_FloorPlan_Isometric::render_svg( $scene['units'], $scene['floor'], $scene['view_box'] );
centershop_iso_assert_true( str_contains( $svg, 'floorplan-iso-floor-plate' ), 'The isometric floor should use a palette class.' );
centershop_iso_assert_true( str_contains( $svg, 'floorplan-iso-wall--left' ) || str_contains( $svg, 'floorplan-iso-wall--right' ), 'Isometric walls should expose shade classes for the palette.' );
centershop_iso_assert_true( ! str_contains( $svg, 'fill="#C9B390"' ), 'Wall colours should come from CSS variables, not hardcoded fills.' );

echo "floorplan-isometric tests passed\n";
