<?php
// Przypisuje przykładowym szkoleniom tematy, formaty, grupy docelowe i poziomy (filtry katalogu, Punkt 3 §7.2).
// Idempotentne: można uruchamiać wielokrotnie. Uruchamiane przez: wp eval-file tools/seed-demo-taksonomie.php
if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}

$map = array(
	'Regulacja emocji w pracy z dziećmi i młodzieżą'        => array( 'psz_topic' => 'Emocje', 'psz_format' => 'Stacjonarne', 'psz_audience' => 'Nauczyciele', 'psz_level' => 'Podstawowy' ),
	'Bliskość i dialog w parze: jak dbać o relację?'          => array( 'psz_topic' => 'Relacje', 'psz_format' => 'Online', 'psz_audience' => 'Pary', 'psz_level' => 'Podstawowy' ),
	'Profilaktyka wypalenia zawodowego u psychoterapeutów'    => array( 'psz_topic' => 'Dobrostan zawodowy', 'psz_format' => 'Stacjonarne', 'psz_audience' => 'Psychoterapeuci', 'psz_level' => 'Zaawansowany' ),
	'Wprowadzenie do pracy z traumą'                          => array( 'psz_topic' => 'Trauma', 'psz_format' => 'Online', 'psz_audience' => 'Psychoterapeuci', 'psz_level' => 'Podstawowy' ),
	'Techniki regulacji emocji w klasie'                      => array( 'psz_topic' => 'Emocje', 'psz_format' => 'Online', 'psz_audience' => 'Nauczyciele', 'psz_level' => 'Podstawowy' ),
	'Podstawy superwizji'                                     => array( 'psz_topic' => 'Superwizja', 'psz_format' => 'Online', 'psz_audience' => 'Psychoterapeuci', 'psz_level' => 'Zaawansowany' ),
);

$done = 0;
foreach ( $map as $title => $terms ) {
	$posts = get_posts( array( 'post_type' => 'psz_training', 'post_status' => 'publish', 'title' => $title, 'numberposts' => 1, 'fields' => 'ids' ) );
	if ( array() === $posts ) {
		echo "Pomijam (brak szkolenia): {$title}\n";
		continue;
	}
	foreach ( $terms as $taxonomy => $name ) {
		$r = wp_set_object_terms( (int) $posts[0], array( $name ), $taxonomy, false );
		if ( is_wp_error( $r ) ) {
			fwrite( STDERR, "BŁĄD {$taxonomy}: " . $r->get_error_message() . "\n" );
			exit( 1 );
		}
	}
	++$done;
}
echo "Taksonomie przypisane: {$done} szkoleń.\n";

// Hero strony głównej: cztery pozycje w stałej kolejności (żywe, online, kurs).
$hero = array(
	'Regulacja emocji w pracy z dziećmi i młodzieżą',
	'Bliskość i dialog w parze: jak dbać o relację?',
	'Wprowadzenie do pracy z traumą',
	'Podstawy superwizji',
);
$n = 0;
foreach ( $hero as $i => $title ) {
	$posts = get_posts( array( 'post_type' => 'psz_training', 'post_status' => 'publish', 'title' => $title, 'numberposts' => 1, 'fields' => 'ids' ) );
	if ( array() !== $posts ) {
		update_post_meta( (int) $posts[0], '_psz_hero', '1' );
		update_post_meta( (int) $posts[0], '_psz_hero_order', (string) ( $i + 1 ) );
		++$n;
	}
}
echo "Hero: {$n} pozycji.\n";
