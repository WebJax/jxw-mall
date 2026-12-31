<?php

/**
 * Run with: wp eval-file tests/shop-logo-export.test.php
 */

function centershop_logo_export_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
			$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
		);
	}
}

function centershop_logo_export_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output.
	}
}

centershop_logo_export_assert_same(
	'Torvet 31 A, 4293 Dianalund',
	centershop_format_shop_address_parts( 'Torvet 31 A', '4293', 'Dianalund' ),
	'Street, postal code and city should form one address line.'
);
centershop_logo_export_assert_same(
	'Torvet 6-8',
	centershop_format_shop_address_parts( 'Torvet 6-8', '', '' ),
	'Street alone should be kept.'
);
centershop_logo_export_assert_same(
	'4293 Dianalund',
	centershop_format_shop_address_parts( '', '4293', 'Dianalund' ),
	'Postal code and city should still form an address when the street is empty.'
);

$rows = centershop_get_shop_logo_export_rows();
centershop_logo_export_assert_true( $rows !== array(), 'Published shops should be included in the logo export.' );
centershop_logo_export_assert_true( isset( $rows[0]['titel'], $rows[0]['adresse'], $rows[0]['logo'] ), 'Each logo export row should include title, address and logo.' );

$with_logo = 0;
foreach ( $rows as $row ) {
	if ( $row['logo'] !== '' ) {
		$with_logo++;
		centershop_logo_export_assert_true( $row['logo_file'] !== '', 'A shop with a logo URL should also have a readable logo file.' );
	}
}
centershop_logo_export_assert_true( $with_logo > 0, 'At least one published shop should have a logo.' );

$used = array();
$first = centershop_shop_logo_zip_name( 'Netto', 1, '/tmp/netto.png', $used );
$second = centershop_shop_logo_zip_name( 'Netto', 2, '/tmp/netto.png', $used );
centershop_logo_export_assert_same( 'netto.png', $first, 'Logo ZIP names should use the shop slug.' );
centershop_logo_export_assert_same( 'netto-2.png', $second, 'Duplicate shop titles should get a unique logo filename.' );

echo "shop-logo-export tests passed\n";
