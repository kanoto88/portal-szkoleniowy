<?php
// Dane przykładowe: pozostałe szkolenia ze strony szkoleniapsychoanalityczne.pl (treść wg strony, dane do przeglądu):
// „Psychoanaliza pary”, „Psychoanaliza pary 2”, „Jako Freud i nieFreud”, „Poczucie języka”.
// Układ spotkań (dzień tygodnia, godziny, odstęp 4 tygodni, liczba spotkań) jak na stronie, ale daty względem dziś,
// żeby oferta była aktualna. Raty to propozycja do przeglądu (strona nie podaje ich liczby).
// Uruchamiane przez: wp eval-file tools/seed-demo-psychoanaliza-pozostale.php. Jednorazowe (opcja psz_demo_seed_psychoanaliza_pozostale).
use Pracownia\Portal\Admin\EventForm;
use Pracownia\Portal\Admin\TrainingForm;
use Pracownia\Portal\Content\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}
if ( get_option( 'psz_demo_seed_psychoanaliza_pozostale' ) ) {
	echo "Dane pozostałych szkoleń psychoanalitycznych już istnieją. Pomijam.\n";
	return;
}
if ( ! class_exists( EventForm::class ) || ! function_exists( 'wc_get_product' ) ) {
	fwrite( STDERR, "Wtyczka pracownia-portal i WooCommerce muszą być aktywne.\n" );
	exit( 1 );
}

update_option( 'timezone_string', 'Europe/Warsaw' );
update_option( 'gmt_offset', 0 );

$fail = static function ( string $what, $detail ): void {
	fwrite( STDERR, "BŁĄD ({$what}): " . wp_json_encode( $detail ) . "\n" );
	exit( 1 );
};
$post = static function ( string $type, string $title, array $extra = array() ) use ( $fail ): int {
	$id = wp_insert_post( array_merge( array( 'post_type' => $type, 'post_status' => 'draft', 'post_title' => $title ), $extra ), true );
	if ( is_wp_error( $id ) ) {
		$fail( 'wp_insert_post', $id->get_error_message() );
	}
	return (int) $id;
};
$publish = static function ( int $id ) use ( $fail ): void {
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	if ( 'publish' !== get_post_status( $id ) ) {
		$fail( 'publikacja ' . get_the_title( $id ), array( 'status' => get_post_status( $id ) ) );
	}
};

// Prowadzące: Julia Jastrzębska może już istnieć po poprzednim zasilaniu, wtedy ją ponownie wykorzystujemy.
$trainer = static function ( string $name, string $bio ) use ( $post, $publish ): int {
	foreach ( get_posts( array( 'post_type' => PostTypes::TRAINER, 'post_status' => 'any', 'numberposts' => -1 ) ) as $p ) {
		if ( $p->post_title === $name ) {
			return (int) $p->ID;
		}
	}
	$id = $post( PostTypes::TRAINER, $name, array( 'post_content' => $bio ) );
	update_post_meta( $id, 'psz_is_active', true );
	$publish( $id );
	return $id;
};
$julia     = $trainer( 'Julia Jastrzębska', 'Certyfikowana psychoterapeutka Polskiego Towarzystwa Psychoterapii Psychoanalitycznej, superwizorka terapii par i rodzin tego towarzystwa, redaktorka portalu wunderblock.pl. Uczy pisania psychoanalitycznego w Psychoanalitycznej Szkole Psychoterapii w Warszawie.' );
$aleksandra = $trainer( 'Aleksandra Denst-Sadura', 'Psycholożka i socjolożka, certyfikowana psychoterapeutka oraz psychoterapeutka par i rodzin Polskiego Towarzystwa Psychoterapii Psychoanalitycznej, z certyfikatem trenera Polskiego Towarzystwa Psychologicznego.' );
$maja      = $trainer( 'Maja Tuszewska', 'Pedagożka i psycholożka, certyfikowana psychoterapeutka Polskiego Towarzystwa Psychologicznego, analityczka szkoleniowa i superwizorka w Instytucie Analizy Grupowej Rasztów, kandydatka PTPP. Z parami i rodzinami pracuje od około 20 lat.' );
$adam      = $trainer( 'Adam Lipszyc', 'Dr hab., prof. IFiS PAN. Kieruje Centrum Myśli Psychoanalitycznej w Instytucie Filozofii i Socjologii PAN, redaguje czasopismo „Wunderblock. Psychoanaliza i Filozofia”. Zajmuje się filozoficznymi konsekwencjami psychoanalizy i filozofią literatury.' );

// Lokalizacja pierwszego i ostatniego spotkania „Psychoanalizy pary”.
$warszawa = $post( PostTypes::LOCATION, 'Warszawa: miejsce spotkania stacjonarnego' );
update_post_meta( $warszawa, 'psz_address', 'adres do ustalenia z grupą' );
update_post_meta( $warszawa, 'psz_city', 'Warszawa' );
update_post_meta( $warszawa, 'psz_country', 'PL' );
update_post_meta( $warszawa, 'psz_is_active', true );
$publish( $warszawa );

$tz = new DateTimeZone( 'Europe/Warsaw' );

// [tytuł, zajawka, program, cele, wymagania, prowadzący, dzień tygodnia, od ile dni, spotkań, początek, koniec, cena, raty (liczba), pojemność, miejsce stacjonarne pierwszego i ostatniego spotkania]
$courses = array(
	array(
		'title'    => 'Psychoanaliza pary',
		'excerpt'  => 'Roczne szkolenie z psychoanalitycznej terapii par: seminarium teoretyczne i superwizja terapii z parą.',
		'program'  => array(
			'Spotkania raz w miesiącu, w soboty, godz. 10:00–13:15: półtorej godziny seminarium i półtorej godziny superwizji terapii z parą. Pierwsze i ostatnie spotkanie stacjonarnie w Warszawie, pozostałe online. Grupa 10–12 osób.',
			'1. Pierwsze pojawienie się pary w gabinecie i proces konsultacyjny.',
			'2. Budowanie sojuszu terapeutycznego i ustalanie ramy analitycznej.',
			'3. Pojęcie stanu umysłu pary Mary Morgan.',
			'4. Psychoanalityczne rozumienie pary.',
			'5. Wspólna nieświadoma fantazja, obrona i przekonania.',
			'6. Trudności w dzieleniu przestrzeni psychicznej: narcyzm w parze.',
			'7. System projekcyjny w parze.',
			'8. Rozwój psychiczny, biologiczny i seksualny pary.',
			'9. Przeniesienie i przeciwprzeniesienie w terapii pary.',
			'10. Kończenie terapii pary i podsumowanie seminarium.',
		),
		'goals'    => 'Podstawowe pojęcia, zjawiska i problemy w pracy z parą w ujęciu psychoanalitycznym; praca na tekstach polskojęzycznych i superwizja terapii z parą.',
		'requires' => "Dla osób pracujących lub zaczynających pracę z parami i zainteresowanych podejściem psychoanalitycznym.\nDla psychoterapeutów z różnych nurtów, pracujących co najmniej 2 lata.\nDla osób pracujących psychoanalitycznie, początkujących w pracy z parami.",
		'trainers' => array( array( $aleksandra, 'prowadząca' ), array( $maja, 'prowadząca' ) ),
		'weekday'  => 'saturday',
		'offset'   => 50,
		'count'    => 10,
		'from'     => '10:00',
		'to'       => '13:15',
		'price'    => '3000,00',
		'rate'     => '600,00',
		'rates'    => 5,
		'capacity' => 12,
		'onsite'   => $warszawa,
	),
	array(
		'title'    => 'Psychoanaliza pary 2',
		'excerpt'  => 'Kontynuacja seminarium z psychoanalitycznej terapii par: seksualność pary i konfiguracje kompleksu Edypa.',
		'program'  => array(
			'Spotkania raz w miesiącu, w piątki, godz. 17:00–20:15: półtorej godziny seminarium teoretycznego i półtorej godziny superwizji terapii z parą. Głównie online, spotkania stacjonarne możliwe za zgodą grupy. Grupa 12–14 osób.',
			'1. Nienawiść i miłość w parze oraz rozgrywany dramat edypalny.',
			'2. Związek jako scena ciągłego przepracowywania nierozwiązanych relacji edypalnych.',
			'3. Dylemat klaustro-agorafobiczny w parach: być blisko czy daleko.',
			'4. Bolesna prawda o tym, że nie można mieć wyłącznego posiadania obiektu.',
			'5. Podtrzymywanie fantazji o zlaniu w parze i obrona przed bólem osamotnienia.',
			'6. Utrata pożądania w parze.',
			'7. Wpływ wzorców przywiązania na relację seksualną w parze.',
			'8. Czym relacja seksualna różni się od seksu w parze.',
			'9. Kompulsja powtarzania traumy w parze jako droga do prawdy czekającej na odkrycie.',
			'10. Wybór obiektu miłości jako obrona lub rozwój w parze.',
		),
		'goals'    => 'Pogłębienie pracy z parą w ujęciu psychoanalitycznym: seksualność pary i różne konfiguracje kompleksu Edypa w relacjach.',
		'requires' => "Dla osób, które ukończyły roczne lub półroczne seminarium z psychoanalitycznej pracy z parami i chcą rozwijać swoje umiejętności.\nDla osób pracujących lub zaczynających pracę z parami w podejściu psychoanalitycznym.",
		'trainers' => array( array( $aleksandra, 'prowadząca' ), array( $maja, 'prowadząca' ) ),
		'weekday'  => 'friday',
		'offset'   => 60,
		'count'    => 10,
		'from'     => '17:00',
		'to'       => '20:15',
		'price'    => '3000,00',
		'rate'     => '600,00',
		'rates'    => 5,
		'capacity' => 14,
		'onsite'   => 0,
	),
	array(
		'title'    => 'Jako Freud i nieFreud: żałoba i pragnienie w pismach Freuda i nie tylko',
		'excerpt'  => 'Cykl wspólnej lektury tekstów Freuda i autorów, którzy odpowiadali na jego pytania inaczej lub z nim polemizowali.',
		'program'  => array(
			'12 spotkań online (Zoom), godz. 18:00–21:15, we wspólnej lekturze tekstów klasycznych i późniejszych. Żałoba i pragnienie jako para pojęć prowadząca przez pisma Freuda, także przez idee przestarzałe lub wątpliwe obok tych, które pozostają inspirujące.',
			'Walter Benjamin: melancholia i pragnienie.',
			'Martin Heidegger: lęk i śmierć.',
			'Hannah Arendt: miłość i istota działania.',
			'Theodor Adorno: życie nowoczesne, które nie żyje.',
			'Michel Foucault: natura podmiotu i seksualność.',
			'Julia Kristeva: żałoba i miłość.',
			'Adriana Cavarero: pochylenia.',
			'Anne Dufourmantelle: ryzyko.',
		),
		'goals'    => 'Zrozumienie Freuda jako myśliciela, który zmienił sposób rozumienia człowieka, wspólnot i kultury, oraz lektura autorów, którzy z jego tradycją dyskutują.',
		'requires' => "Dla psychoterapeutów.\nDla osób zainteresowanych psychoanalizą i jej zastosowaniem poza kozetką, do rozumienia zjawisk kulturowych, społecznych i politycznych.",
		'trainers' => array( array( $adam, 'prowadzący' ) ),
		'weekday'  => 'friday',
		'offset'   => 70,
		'count'    => 12,
		'from'     => '18:00',
		'to'       => '21:15',
		'price'    => '3600,00',
		'rate'     => '600,00',
		'rates'    => 6,
		'capacity' => 14,
		'onsite'   => 0,
	),
	array(
		'title'    => 'Poczucie języka: szkolenie z pisania psychoanalitycznego',
		'excerpt'  => 'Seminarium dla psychoterapeutów, którzy chcą pracować nad własnym pisaniem: o pacjentach, świecie, sztuce i wszystkim innym.',
		'program'  => array(
			'9 spotkań online (Zoom) w niedziele, godz. 10:00–13:15. Uczestnicy czytają i omawiają teksty, ale przede wszystkim piszą i omawiają własne.',
			'Seminarium odpowiada na trudność, jaką wielu terapeutów ma z pisaniem, daje przestrzeń na własną narrację oraz narzędzia i wiedzę o pisaniu.',
		),
		'goals'    => 'Praca nad własnym pisaniem z myślą psychoanalitycznie, narzędzia i wiedza o pisaniu, przestrzeń na własną narrację.',
		'requires' => 'Dla psychoterapeutów, którzy chcą pracować nad pisaniem.',
		'trainers' => array( array( $julia, 'prowadząca' ) ),
		'weekday'  => 'sunday',
		'offset'   => 55,
		'count'    => 9,
		'from'     => '10:00',
		'to'       => '13:15',
		'price'    => '2880,00',
		'rate'     => '720,00',
		'rates'    => 4,
		'capacity' => 12,
		'onsite'   => 0,
	),
);

$created = array();
foreach ( $courses as $c ) {
	$title    = $c['title'];
	$training = $post( PostTypes::TRAINING, $title, array( 'post_excerpt' => $c['excerpt'] ) );
	$errors   = TrainingForm::save( $training, array(
		'delivery_model' => 'scheduled',
		'schedule_kind'  => 'long_program',
		'program'        => implode( "\n", $c['program'] ),
		'goals'          => $c['goals'],
		'requirements'   => $c['requires'],
		'trainers'       => array_map( static fn( array $t ): array => array( 'trainer_id' => $t[0], 'role_label' => $t[1] ), $c['trainers'] ),
	) );
	if ( array() !== $errors ) {
		$fail( "szkolenie {$title}", $errors );
	}
	$publish( $training );

	// Spotkania co 4 tygodnie w danym dniu tygodnia, od pierwszego takiego dnia co najmniej $offset dni od dziś.
	$base = ( new DateTimeImmutable( '+' . $c['offset'] . ' days', $tz ) )->modify( 'next ' . $c['weekday'] );
	$days = array();
	for ( $k = 0; $k < $c['count']; $k++ ) {
		$days[] = $base->modify( '+' . ( 28 * $k ) . ' days' )->format( 'Y-m-d' );
	}
	$last     = $c['count'] - 1;
	$sessions = array();
	foreach ( $days as $k => $d ) {
		$row = array( 'starts_local' => $d . 'T' . $c['from'], 'ends_local' => $d . 'T' . $c['to'] );
		if ( $c['onsite'] > 0 && ( 0 === $k || $last === $k ) ) {
			$row['location_id'] = (string) $c['onsite'];
		}
		$sessions[] = $row;
	}
	// Pierwsza rata przy zapisie, kolejne co 8 tygodni, każda co najmniej 8 dni przed spotkaniem.
	$due = array();
	for ( $k = 1; $k < $c['rates']; $k++ ) {
		$due[] = $c['rate'] . ' ' . $base->modify( '+' . ( 56 * $k ) . ' days' )->modify( '-8 days' )->format( 'Y-m-d' );
	}
	$event  = $post( PostTypes::EVENT, $title );
	$errors = EventForm::save( $event, array(
		'training_id'                           => (string) $training,
		'location_id'                           => '',
		'domain_status'                         => 'normal',
		'capacity_total'                        => (string) $c['capacity'],
		'price'                                 => $c['price'],
		'invoice_label'                         => $title,
		'sessions'                              => $sessions,
		'installments_enabled'                  => '1',
		'installment_reservation_business_days' => '5',
		'installment_reservation_cap_count'     => '5',
		'installment_request_closes_local'      => $base->modify( '-7 days' )->format( 'Y-m-d' ) . 'T00:00',
		'installment_schedule_text'             => $c['rate'] . "\n" . implode( "\n", $due ),
	) );
	if ( array() !== $errors ) {
		$fail( "termin {$title}", $errors );
	}
	$publish( $event );
	$created[] = "{$title} (szkolenie {$training}, termin {$event})";
}

update_option( 'psz_demo_seed_psychoanaliza_pozostale', gmdate( 'c' ) );
echo 'Dane pozostałych szkoleń psychoanalitycznych utworzone: ' . implode( '; ', $created ) . ".\n";
