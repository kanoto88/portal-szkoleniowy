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
$trainer = it_post( \Pracownia\Portal\Content\PostTypes::TRAINER, 'publish', array(), 'Anna Smoke' );
\Pracownia\Portal\Content\TrainerRelations::setForTraining( $training, array( array( 'trainer_id' => $trainer, 'role_label' => 'psychoterapeutka' ) ) );
// Wcześniejsza data niż w testach integracyjnych (2037), żeby termin był na pierwszej stronie listy.
list( $event ) = vw_event( array( 'sessions' => array( array( 'starts_local' => '2036-01-10T09:00', 'ends_local' => '2036-01-10T16:00' ) ) ), $training );
wp_update_post( array( 'ID' => $training, 'post_status' => 'publish' ) );
list( $draft ) = vw_event( array(), $training, 'draft' );

file_put_contents( '/tmp/psz-event-url.txt', get_permalink( $event ) );
file_put_contents( '/tmp/psz-draft-url.txt', home_url( '/terminy/' . get_post_field( 'post_name', $draft ) . '/' ) );
file_put_contents( '/tmp/psz-training-url.txt', get_permalink( $training ) );
file_put_contents( '/tmp/psz-trainer-url.txt', get_permalink( $trainer ) );
echo "Seed OK: {$event} / {$draft}\n";
