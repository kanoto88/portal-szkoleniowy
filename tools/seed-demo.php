<?php
// Dane przykładowe zgodne z makietą strony głównej (wariant 4). Uruchamiane przez: wp eval-file tools/seed-demo.php
// Tylko dla serwera testowego. Jednorazowe: powtórne uruchomienie nic nie robi, dopóki nie usuniesz opcji psz_demo_seed.
use Pracownia\Portal\Admin\EventForm;
use Pracownia\Portal\Admin\TrainingForm;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Seat\Wp\ServiceFactory;

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}
if ( get_option( 'psz_demo_seed' ) ) {
	echo "Dane przykładowe już istnieją (opcja psz_demo_seed). Pomijam.\n";
	return;
}
if ( ! class_exists( EventForm::class ) || ! function_exists( 'wc_get_product' ) ) {
	fwrite( STDERR, "Wtyczka pracownia-portal i WooCommerce muszą być aktywne.\n" );
	exit( 1 );
}

update_option( 'timezone_string', 'Europe/Warsaw' );
update_option( 'gmt_offset', 0 );

$fail = static function ( string $what, array $errors ): void {
	fwrite( STDERR, "BŁĄD ({$what}): " . wp_json_encode( $errors ) . "\n" );
	exit( 1 );
};
$post = static function ( string $type, string $title, array $extra = array() ): int {
	$id = wp_insert_post( array_merge( array( 'post_type' => $type, 'post_status' => 'draft', 'post_title' => $title ), $extra ), true );
	if ( is_wp_error( $id ) ) {
		fwrite( STDERR, 'BŁĄD wp_insert_post: ' . $id->get_error_message() . "\n" );
		exit( 1 );
	}
	return (int) $id;
};
$publish = static function ( int $id ) use ( $fail ): void {
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	if ( 'publish' !== get_post_status( $id ) ) {
		$fail( 'publikacja ' . get_the_title( $id ), array( 'status' => get_post_status( $id ) ) );
	}
};

// Prowadzący.
$trainers = array();
foreach ( array(
	'ak' => array( 'Anna Kowalska', 'psychoterapeutka' ),
	'pn' => array( 'Piotr Nowak', 'psycholog' ),
	'mz' => array( 'Marta Zielińska', 'psychoterapeutka' ),
	'jl' => array( 'Julia Lewicka', 'superwizorka' ),
) as $key => $t ) {
	$id = $post( PostTypes::TRAINER, $t[0], array( 'post_content' => 'Opis prowadzącej/prowadzącego (przykład).' ) );
	update_post_meta( $id, 'psz_is_active', true );
	$publish( $id );
	$trainers[ $key ] = array( 'id' => $id, 'role' => $t[1] );
}

// Lokalizacje.
$loc = array();
foreach ( array( 'krakow' => array( 'Sala szkoleniowa', 'ul. Przykładowa 1', 'Kraków' ), 'warszawa' => array( 'Centrum szkoleń', 'ul. Przykładowa 2', 'Warszawa' ) ) as $k => $l ) {
	$id = $post( PostTypes::LOCATION, $l[0] );
	update_post_meta( $id, 'psz_address', $l[1] );
	update_post_meta( $id, 'psz_city', $l[2] );
	update_post_meta( $id, 'psz_country', 'PL' );
	update_post_meta( $id, 'psz_is_active', true );
	$publish( $id );
	$loc[ $k ] = $id;
}

$tr = static fn( string ...$keys ): array => array_map( static fn( string $k ): array => array( 'trainer_id' => $trainers[ $k ]['id'], 'role_label' => $trainers[ $k ]['role'] ), $keys );

// Szkolenia stacjonarne/online z terminami: [tytuł, opis, prowadzący, miejsce, daty, cena, miejsca, zajęte miejsca]
$events = array(
	array( 'Regulacja emocji w pracy z dziećmi i młodzieżą', 'Dwa dni praktyki dla nauczycieli i psychologów: od rozumienia emocji do konkretnych narzędzi, które zastosujesz w klasie następnego dnia.', array( 'ak', 'pn' ), 'krakow', array( '2027-03-13', '2027-03-14' ), '890', 12, null ),
	array( 'Bliskość i dialog w parze: jak dbać o relację?', 'Seminarium online dla par i terapeutów pracujących z parami.', array( 'mz' ), null, array( '2027-04-10', '2027-04-11' ), '790', 12, 9 ),
	array( 'Profilaktyka wypalenia zawodowego u psychoterapeutów', 'Warsztat o zasobach, granicach i regeneracji w zawodzie pomagania.', array( 'jl', 'ak' ), 'warszawa', array( '2027-06-05', '2027-06-06' ), '990', 12, 12 ),
);
foreach ( $events as $ev ) {
	list( $title, $desc, $keys, $place, $days, $price, $capacity, $taken ) = $ev;
	$training = $post( PostTypes::TRAINING, $title, array( 'post_excerpt' => $desc ) );
	$errors   = TrainingForm::save( $training, array(
		'delivery_model' => 'scheduled',
		'schedule_kind'  => 'short_program',
		'program'        => "Dzień 1: wprowadzenie i ćwiczenia praktyczne\nDzień 2: studia przypadków i plan wdrożenia",
		'goals'          => 'Uczestnik zna podstawowe narzędzia i potrafi zastosować je w praktyce.',
		'requirements'   => 'Brak wymagań wstępnych.',
		'trainers'       => $tr( ...$keys ),
	) );
	if ( array() !== $errors ) {
		$fail( "szkolenie {$title}", $errors );
	}
	$publish( $training );

	$event  = $post( PostTypes::EVENT, $title );
	$errors = EventForm::save( $event, array(
		'training_id'    => (string) $training,
		'location_id'    => null === $place ? '' : (string) $loc[ $place ],
		'domain_status'  => 'normal',
		'capacity_total' => (string) $capacity,
		'price'          => $price,
		'invoice_label'  => $title,
		'sessions'       => array_map( static fn( string $d ): array => array( 'starts_local' => $d . 'T09:00', 'ends_local' => $d . 'T16:00' ), $days ),
	) );
	if ( array() !== $errors ) {
		$fail( "termin {$title}", $errors );
	}
	$publish( $event );
	// Zajęte miejsca tworzymy przez usługę domenową (zapis + cykl miejsca), nie przez ręczną zmianę stanu (Punkt 2 §13).
	if ( $taken > 0 ) {
		$service = ServiceFactory::create( static fn( int $eventId ): int => (int) get_post_meta( $eventId, 'psz_product_id', true ), 5 );
		for ( $i = 1; $i <= $taken; $i++ ) {
			$res = $service->acquire( $event, "demo-seed-{$event}-{$i}", array(
				'training_id'            => $training,
				'participant_first_name' => 'Demo',
				'participant_last_name'  => 'Uczestnik ' . $i,
				'participant_email'      => "demo{$i}@example.com",
				'status'                 => 'installment_requested',
				'source'                 => 'manual',
				'price_snapshot'         => number_format( (float) $price, 2, '.', '' ),
				'currency_snapshot'      => 'PLN',
			) );
			if ( 'done' !== $res->status ) {
				$fail( "zajęcie miejsca {$i} w terminie {$title}", array( 'status' => $res->status ) );
			}
		}
	}
}

// Kursy online (samodzielne): [tytuł, opis, prowadzący, cena, dostęp]
$courses = array(
	array( 'Wprowadzenie do pracy z traumą', 'Kurs online: podstawy pracy z osobami po doświadczeniach traumatycznych.', array( 'ak' ), '390', array( 'access_duration_mode' => 'fixed', 'access_duration_value' => 6, 'access_duration_unit' => 'month' ) ),
	array( 'Techniki regulacji emocji w klasie', 'Kurs online: praktyczne techniki regulacji emocji dla nauczycieli.', array( 'pn' ), '290', array( 'access_duration_mode' => 'fixed', 'access_duration_value' => 12, 'access_duration_unit' => 'month' ) ),
	array( 'Podstawy superwizji', 'Kurs online: wprowadzenie do superwizji w pracy psychoterapeutycznej.', array( 'jl' ), '450', array( 'access_duration_mode' => 'indefinite' ) ),
);
foreach ( $courses as $c ) {
	list( $title, $desc, $keys, $price, $access ) = $c;
	$id     = $post( PostTypes::TRAINING, $title, array( 'post_excerpt' => $desc ) );
	$errors = TrainingForm::save( $id, array_merge( array(
		'delivery_model' => 'self_paced',
		'course_price'   => $price,
		'program'        => 'Program kursu (przykład).',
		'trainers'       => $tr( ...$keys ),
	), $access ) );
	if ( array() !== $errors ) {
		$fail( "kurs {$title}", $errors );
	}
	$publish( $id );
}

update_option( 'psz_demo_seed', gmdate( 'c' ) );
echo "Dane przykładowe utworzone: 4 prowadzących, 2 lokalizacje, 3 terminy, 3 kursy.\n";
