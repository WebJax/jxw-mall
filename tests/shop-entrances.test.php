<?php
/**
 * Run with: wp eval-file tests/shop-entrances.test.php
 */

function centershop_entrance_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
			$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
		);
	}
}

function centershop_entrance_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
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

ob_start();
centershop_shop_entrance_quick_edit_box( 'butik_indgang', 'butiksside' );
$quick_edit_html = ob_get_clean();
centershop_entrance_assert_true( str_contains( $quick_edit_html, 'centershop_shop_entrances[]' ), 'Quick Edit should include entrance checkboxes.' );
centershop_entrance_assert_true( str_contains( $quick_edit_html, 'centershop_shop_entrances_quick_edit' ), 'Quick Edit should mark the entrance fields for saving.' );
centershop_entrance_assert_true( str_contains( $quick_edit_html, 'Indgang 1' ), 'Quick Edit should list the floorplan entrances.' );

$shop = get_page_by_path( 'berlin-kebab', OBJECT, 'butiksside' );
centershop_entrance_assert_true( $shop instanceof WP_Post, 'A shop should exist for the Quick Edit save test.' );
$original_entrances = get_post_meta( (int) $shop->ID, CENTERSHOP_SHOP_ENTRANCES_META, true );
$original_ids       = centershop_get_shop_entrance_ids( (int) $shop->ID );
$first_id           = $entrances[0]['id'];
centershop_update_shop_entrance_ids( (int) $shop->ID, array( $first_id ) );
centershop_entrance_assert_same( array( $first_id ), centershop_get_shop_entrance_ids( (int) $shop->ID ), 'Saving entrances should keep the selected entrance.' );
$cell_html = centershop_shop_entrance_list_cell_html( (int) $shop->ID );
centershop_entrance_assert_true( str_contains( $cell_html, 'data-entrance-ids="' . $first_id . '"' ), 'The overview cell should expose the selected entrance ids for Quick Edit.' );
centershop_entrance_assert_true( str_contains( $cell_html, $entrances[0]['number'] ), 'The overview cell should still show the entrance code.' );

if ( is_array( $original_entrances ) && array() !== $original_entrances ) {
	update_post_meta( (int) $shop->ID, CENTERSHOP_SHOP_ENTRANCES_META, $original_entrances );
} else {
	delete_post_meta( (int) $shop->ID, CENTERSHOP_SHOP_ENTRANCES_META );
}
centershop_entrance_assert_same( $original_ids, centershop_get_shop_entrance_ids( (int) $shop->ID ), 'The original shop entrances should be restored after the test.' );

echo "shop-entrances tests passed\n";
