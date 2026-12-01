<?php
// Dane do testu HTTP: jeden opublikowany termin i jeden szkic. Uruchamiane przez wp eval-file.
if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}

require dirname( __DIR__ ) . '/helpers.php';
require __DIR__ . '/support.php';
foreach ( glob( __DIR__ . '/*Test.php' ) as $file ) {
	require $file; // tylko definicje pomocników; testy są rejestrowane, nie uruchamiane
}

$training = it_training();
wp_update_post( array( 'ID' => $training, 'post_title' => 'Praca z traumą' ) );
list( $event ) = vw_event( array(), $training );
list( $draft ) = vw_event( array(), $training, 'draft' );

file_put_contents( '/tmp/psz-event-url.txt', get_permalink( $event ) );
file_put_contents( '/tmp/psz-draft-url.txt', home_url( '/terminy/' . get_post_field( 'post_name', $draft ) . '/' ) );
echo "Seed OK: {$event} / {$draft}\n";
