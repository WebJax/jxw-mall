<?php

/**
 * Run with: wp eval-file tests/shop-address-sort.test.php
 */

function centershop_address_sort_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
			$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
		);
	}
}

function centershop_address_sort_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
	}
}

$addresses = array(
	'Torvet 10',
	'Torvet 2',
	'Torvet 2A',
	'Torvet 6-8',
	'Torvet 11 A',
	'Torvet 31A',
	' Torvet 23',
	'Torvet 1',
	'Torvet 39a',
	'Torvet 30B',
	'Torvet 30',
	'Torvet 30A',
	'',
);

usort( $addresses, 'centershop_compare_shop_addresses' );

centershop_address_sort_assert_same(
	array(
		'Torvet 1',
		'Torvet 2',
		'Torvet 2A',
		'Torvet 6-8',
		'Torvet 10',
		'Torvet 11 A',
		' Torvet 23',
		'Torvet 30',
		'Torvet 30A',
		'Torvet 30B',
		'Torvet 31A',
		'Torvet 39a',
		'',
	),
	$addresses,
	'Addresses should sort by house number, then letter suffix.'
);

centershop_address_sort_assert_true(
	centershop_compare_shop_addresses( 'Torvet 2', 'Torvet 10' ) < 0,
	'Torvet 2 should come before Torvet 10.'
);
centershop_address_sort_assert_true(
	centershop_compare_shop_addresses( 'Torvet 9', 'Torvet 10' ) < 0,
	'Torvet 9 should come before Torvet 10.'
);

echo "shop-address-sort tests passed\n";
