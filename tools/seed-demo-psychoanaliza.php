<?php
// Dane przykładowe: roczne szkolenie „Z parą i do pary” (treść wg strony szkoleniapsychoanalityczne.pl, dane do przeglądu).
// Roczny program: 10 spotkań raz w miesiącu, 3000 zł, płatność jednorazowa albo w ratach. Daty względem dziś.
// Uruchamiane przez: wp eval-file tools/seed-demo-psychoanaliza.php. Jednorazowe (opcja psz_demo_seed_psychoanaliza).
use Pracownia\Portal\Admin\EventForm;
use Pracownia\Portal\Admin\TrainingForm;
use Pracownia\Portal\Content\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}
if ( get_option( 'psz_demo_seed_psychoanaliza' ) ) {
	echo "Dane szkolenia psychoanalitycznego już istnieją. Pomijam.\n";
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

$trainer = $post( PostTypes::TRAINER, 'Julia Jastrzębska', array( 'post_content' => 'Certyfikowana psychoterapeutka Polskiego Towarzystwa Psychoterapii Psychoanalitycznej oraz superwizorka terapii par i rodzin tego towarzystwa.' ) );
$publish( $trainer );

$title    = 'Z parą i do pary: psychoanalityczna terapia par';
$training = $post( PostTypes::TRAINING, $title, array( 'post_excerpt' => 'Roczne szkolenie z terapii par w ujęciu psychoanalitycznym: seminarium teoretyczne i superwizja terapii z parą.' ) );
$errors   = TrainingForm::save( $training, array(
	'delivery_model' => 'scheduled',
	'schedule_kind'  => 'long_program',
	'program'        => implode( "\n", array(
		'Spotkania raz w miesiącu, godz. 10:00–13:15: półtorej godziny seminarium i półtorej godziny superwizji. Pierwsze i ostatnie spotkanie na żywo, pozostałe online. Grupa 11–14 osób.',
		'1. Proces konsultacyjny, przyjmowanie i nieprzyjmowanie pary do terapii, setting w psychoanalitycznej terapii par.',
		'2. Pojęcie stanu umysłu pary Mary Morgan, psychoanalityczne rozumienie pary.',
		'3. System projekcyjny w parze, nieświadomy dobór partnera/ki, wspólna nieświadoma fantazja, obrona i przekonania.',
		'4. Pojęcie kompleksu Edypa i dynamika edypalna w parze.',
		'5. Przeniesienie i przeciwprzeniesienie w terapii pary.',
		'6. Para jako kontener.',
		'7. Trudności dzielenia przestrzeni psychicznej: narcyzm w parze.',
		'8. Seks i seksualność pary.',
		'9. Przemoc w parze.',
		'10. Kończenie procesu terapii pary. Podsumowanie seminarium.',
	) ),
	'goals'          => 'Podstawowe pojęcia, zjawiska i problemy w pracy z parą w ujęciu psychoanalitycznym; praca na publikacjach polskojęzycznych i superwizja terapii z parą.',
	'requirements'   => "Dla osób pracujących lub zaczynających pracę z parami i zainteresowanych podejściem psychoanalitycznym.\nDla psychoterapeutów z różnych nurtów, pracujących co najmniej 2 lata.\nDla osób pracujących psychoanalitycznie, początkujących w pracy z parami.",
	'trainers'       => array( array( 'trainer_id' => $trainer, 'role_label' => 'prowadząca' ) ),
) );
if ( array() !== $errors ) {
	$fail( 'szkolenie psychoanalityczne', $errors );
}
$publish( $training );

// 10 spotkań co 4 tygodnie, w soboty, od pierwszej soboty co najmniej 45 dni od dziś.
$base = ( new DateTimeImmutable( '+45 days', new DateTimeZone( 'Europe/Warsaw' ) ) )->modify( 'next saturday' );
$days = array();
for ( $k = 0; $k < 10; $k++ ) {
	$days[] = $base->modify( '+' . ( 28 * $k ) . ' days' )->format( 'Y-m-d' );
}
// 3000 zł w 5 ratach po 600 zł: pierwsza przy zapisie, kolejne w odstępach 8 tygodni, każda co najmniej 8 dni przed spotkaniem.
$due = array();
for ( $k = 1; $k < 5; $k++ ) {
	$due[] = '600,00 ' . $base->modify( '+' . ( 56 * $k ) . ' days' )->modify( '-8 days' )->format( 'Y-m-d' );
}
$event  = $post( PostTypes::EVENT, $title );
$errors = EventForm::save( $event, array(
	'training_id'                           => (string) $training,
	'location_id'                           => '',
	'domain_status'                         => 'normal',
	'capacity_total'                        => '14',
	'price'                                 => '3000,00',
	'invoice_label'                         => $title,
	'sessions'                              => array_map( static fn( string $d ): array => array( 'starts_local' => $d . 'T10:00', 'ends_local' => $d . 'T13:15' ), $days ),
	'installments_enabled'                  => '1',
	'installment_reservation_business_days' => '5',
	'installment_reservation_cap_count'     => '5',
	'installment_request_closes_local'      => $base->modify( '-7 days' )->format( 'Y-m-d' ) . 'T00:00',
	'installment_schedule_text'             => "600,00\n" . implode( "\n", $due ),
) );
if ( array() !== $errors ) {
	$fail( 'termin psychoanalityczny', $errors );
}
$publish( $event );

update_option( 'psz_demo_seed_psychoanaliza', gmdate( 'c' ) );
echo 'Dane szkolenia psychoanalitycznego utworzone: szkolenie ' . $training . ', termin ' . $event . ", prowadząca {$trainer}.\n";
