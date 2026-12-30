<?php
/**
 * Run with: wp eval-file tests/shop-entrances.test.php
 */

function centershop_entrance_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException(
			$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true )
		);
	}
}

function centershop_entrance_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

centershop_entrance_assert_same( '3', centershop_entrance_code_from_label( 'Indgang 3' ), 'Numeric entrance labels should yield the number.' );
centershop_entrance_assert_same( 'A', centershop_entrance_code_from_label( 'Indgang A' ), 'Letter entrance labels should yield the letter.' );
centershop_entrance_assert_same( '', centershop_entrance_code_from_label( 'Toiletter' ), 'Facility labels should not be treated as entrances.' );

$used    = array();
$prepared = centershop_prepare_floorplan_marker(
	array(
		'kind'   => 'facility',
		'label'  => 'Indgang 2',
		'icon'   => 'lockers',
		'number' => '',
	),
	$used
);
centershop_entrance_assert_same( 'entrance', $prepared['kind'], 'A marker labelled Indgang 2 should become an entrance.' );
centershop_entrance_assert_same( '2', $prepared['number'], 'The entrance code should be taken from the label.' );
centershop_entrance_assert_same( 'number', $prepared['icon'], 'Entrances should show the code without an icon.' );
centershop_entrance_assert_true( '' !== $prepared['id'], 'Prepared markers should get a stable id.' );

$letter = centershop_prepare_floorplan_marker(
	array(
		'kind'   => 'entrance',
		'label'  => 'Indgang B',
		'icon'   => 'number',
		'number' => 'B',
		'id'     => 'entletter1',
	),
	$used
);
centershop_entrance_assert_same( 'B', $letter['number'], 'Letter codes should be kept.' );
centershop_entrance_assert_same( 'number', $letter['icon'], 'Letter codes should stay on the numbered entrance marker.' );
centershop_entrance_assert_same( 'entletter1', $letter['id'], 'A valid existing id should be kept.' );

$entrances = centershop_get_floorplan_entrances();
centershop_entrance_assert_true( count( $entrances ) >= 5, 'The saved floorplan should expose the five entrances.' );
foreach ( $entrances as $entrance ) {
	centershop_entrance_assert_true( '' !== $entrance['id'], 'Each entrance should have an id.' );
	centershop_entrance_assert_true( '' !== $entrance['number'], 'Each entrance should show its number or letter.' );
}

echo "shop-entrances tests passed\n";
