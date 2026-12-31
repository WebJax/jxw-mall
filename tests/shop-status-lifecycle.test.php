<?php

define( 'ABSPATH', __DIR__ );

require_once dirname( __DIR__ ) . '/includes/functions-shop-availability.php';

function assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
	}
}

function assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
			$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
		);
	}
}

function test_sanitize_coming_soon_date() {
	assert_same( '2027-01-15', centershop_sanitize_coming_soon_date( '2027-01-15' ), 'Valid opening dates should be kept.' );
	assert_same( '', centershop_sanitize_coming_soon_date( '15-01-2027' ), 'Danish date order should be rejected.' );
	assert_same( '', centershop_sanitize_coming_soon_date( '2027-02-31' ), 'Impossible dates should be rejected.' );
	assert_same( '', centershop_sanitize_coming_soon_date( '' ), 'Empty dates should stay empty.' );
}

function test_coming_soon_date_is_due() {
	assert_true( centershop_coming_soon_date_is_due( '2026-12-29', '2026-12-29' ), 'Opening date today should be due.' );
	assert_true( centershop_coming_soon_date_is_due( '2026-12-28', '2026-12-29' ), 'Past opening dates should be due.' );
	assert_true( ! centershop_coming_soon_date_is_due( '2026-12-30', '2026-12-29' ), 'Future opening dates should not be due.' );
	assert_true( ! centershop_coming_soon_date_is_due( '', '2026-12-29' ), 'Missing opening dates should not auto-activate.' );
}

function test_shop_identity_meta_keys_keep_address() {
	$keys = centershop_get_shop_identity_meta_keys();

	assert_true( in_array( 'butik_payed_phone', $keys, true ), 'Previous shop phone should be cleared.' );
	assert_true( in_array( 'allround-cpt_logo_id', $keys, true ), 'Previous shop logo should be cleared.' );
	assert_true( in_array( 'butik_aabentider_v2', $keys, true ), 'Previous shop hours should be cleared.' );
	assert_true( ! in_array( 'butik_payed_adress', $keys, true ), 'Unit address should be kept.' );
	assert_true( ! in_array( 'butik_payed_postal', $keys, true ), 'Unit postal code should be kept.' );
	assert_true( ! in_array( 'butik_payed_city', $keys, true ), 'Unit city should be kept.' );
}

function test_sanitize_coming_soon_availability() {
	assert_same( 'coming_soon', centershop_sanitize_shop_availability( 'coming_soon' ), 'coming_soon should be kept.' );
	assert_same( 'coming_soon', centershop_sanitize_shop_availability_filter( 'coming_soon' ), 'coming_soon filter should be kept.' );
}

test_sanitize_coming_soon_date();
test_coming_soon_date_is_due();
test_shop_identity_meta_keys_keep_address();
test_sanitize_coming_soon_availability();

echo "shop-status-lifecycle tests passed\n";
