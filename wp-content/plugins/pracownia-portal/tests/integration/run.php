<?php
// Testy integracyjne na prawdziwym WordPressie, WooCommerce i MySQL.
// Bez declare(strict_types): wp eval-file wykonuje plik przez eval(), co tego nie dopuszcza.
// Uruchomienie (z katalogu WordPressa): wp eval-file wp-content/plugins/pracownia-portal/tests/integration/run.php

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}

require dirname( __DIR__ ) . '/helpers.php';
require __DIR__ . '/support.php';

foreach ( glob( __DIR__ . '/*Test.php' ) as $file ) {
	require $file;
}

exit( run_registered_tests() );
