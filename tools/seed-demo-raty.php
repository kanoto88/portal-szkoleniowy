<?php
// Dane przykładowe dla rat: roczny program z miesięcznymi spotkaniami, jeden plan czekający na pierwszą wpłatę i jeden
// po zaksięgowanej pierwszej racie (z dokumentem WooCommerce). Uruchamiane przez: wp eval-file tools/seed-demo-raty.php
// Tylko dla serwera testowego. Jednorazowe: powtórne uruchomienie nic nie robi, dopóki nie usuniesz opcji psz_demo_seed_raty.
use Pracownia\Portal\Admin\EventForm;
use Pracownia\Portal\Admin\InstallmentSettings;
use Pracownia\Portal\Admin\TrainingForm;
use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Installments\PaymentPlanService;
use Pracownia\Portal\Installments\PaymentReceiptService;
use Pracownia\Portal\View\EventData;

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}
if ( get_option( 'psz_demo_seed_raty' ) ) {
	echo "Dane rat już istnieją (opcja psz_demo_seed_raty). Pomijam.\n";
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

// Rachunek do wpłat: przykładowy numer (poprawna suma kontrolna), tylko gdy ustawienie jest puste.
if ( '' === InstallmentOptions::bank() ) {
	// Pozostałe ustawienia (święta, dni przed ratą, e-mail Finansów) zostają, jak były.
	$errors = InstallmentSettings::save( array(
		'bank_account'  => '61109010140000071219812874',
		'holidays'      => implode( "\n", InstallmentOptions::holidays() ),
		'reminder_days' => (string) InstallmentOptions::reminderDays(),
		'finance_email' => (string) get_option( InstallmentOptions::FINANCE, '' ),
	) );
	if ( array() !== $errors ) {
		$fail( 'ustawienia rat', $errors );
	}
}

// Prowadząca z dotychczasowych danych (jeśli są).
$trainerIds = get_posts( array( 'post_type' => PostTypes::TRAINER, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ) );
$trainers   = array() === $trainerIds ? array() : array( array( 'trainer_id' => (int) $trainerIds[0], 'role_label' => 'prowadząca' ) );

$title    = 'Roczny program superwizji grupowej (raty)';
$training = $post( PostTypes::TRAINING, $title, array( 'post_excerpt' => 'Program wielomiesięczny: jedno spotkanie w miesiącu, płatność w ratach.' ) );
$errors   = TrainingForm::save( $training, array(
	'delivery_model' => 'scheduled',
	'schedule_kind'  => 'long_program',
	'program'        => "Sześć spotkań, po jednym w miesiącu.\nKażde spotkanie: omówienie przypadków i superwizja grupowa.",
	'goals'          => 'Uczestnik rozwija praktykę zawodową w stałej grupie superwizyjnej.',
	'requirements'   => 'Praca z klientami lub uczniami.',
	'trainers'       => $trainers,
) );
if ( array() !== $errors ) {
	$fail( 'szkolenie rat', $errors );
}
$publish( $training );

// Daty względem dziś, żeby seed działał o każdej porze: pierwsze spotkanie w sobotę co najmniej 60 dni od dziś, kolejne co 4 tygodnie.
$base = new DateTimeImmutable( '+60 days', new DateTimeZone( 'Europe/Warsaw' ) );
$base = $base->modify( 'next saturday' );
$days = array();
$due  = array();
for ( $k = 0; $k < 6; $k++ ) {
	$d      = $base->modify( '+' . ( 28 * $k ) . ' days' );
	$days[] = $d->format( 'Y-m-d' );
	if ( $k > 0 ) {
		$due[] = '400,00 ' . $d->modify( '-8 days' )->format( 'Y-m-d' );
	}
}
$schedule = "400,00\n" . implode( "\n", $due );
$event = $post( PostTypes::EVENT, $title );
$errors = EventForm::save( $event, array(
	'training_id'                           => (string) $training,
	'location_id'                           => '',
	'domain_status'                         => 'normal',
	'capacity_total'                        => '15',
	'price'                                 => '2400,00',
	'invoice_label'                         => $title,
	'sessions'                              => array_map( static fn( string $d ): array => array( 'starts_local' => $d . 'T10:00', 'ends_local' => $d . 'T16:00' ), $days ),
	'installments_enabled'                  => '1',
	'installment_reservation_business_days' => '5',
	'installment_reservation_cap_count'     => '10',
	'installment_request_closes_local'      => $base->modify( '-7 days' )->format( 'Y-m-d' ) . 'T00:00',
	'installment_schedule_text'             => $schedule,
) );
if ( array() !== $errors ) {
	$fail( 'termin rat', $errors );
}
$publish( $event );

// Dwa plany przez usługę domenową (zapis + miejsce `domain`), nie przez ręczne wpisy w tabelach.
$digest = PaymentPlanService::digest( EventData::load( $event ) );
$clean  = static fn( string $email, string $first ): array => array( 'first_name' => $first, 'last_name' => 'Demo', 'email' => $email, 'phone' => '', 'payer_type' => 'self', 'payer_name' => $first . ' Demo', 'payer_email' => $email, 'payer_address' => 'ul. Przykładowa 3, 00-001 Warszawa', 'payer_tax_id' => '' );
$plans  = array();
foreach ( array( array( 'raty-demo-1@example.com', 'Alicja' ), array( 'raty-demo-2@example.com', 'Bartosz' ) ) as $i => $p ) {
	$res = PaymentPlanService::submit( $event, 'demo-raty-seed-' . $event . '-' . ( $i + 1 ) . '-xxxxxxxx', $clean( $p[0], $p[1] ), $digest );
	if ( 'created' !== $res['status'] ) {
		$fail( 'plan ratalny ' . $p[1], $res );
	}
	$plans[] = (int) $res['plan_id'];
}

// Drugi plan: pierwsza rata zaksięgowana przez Finanse (plan aktywny, dokument WooCommerce).
$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$rec    = PaymentReceiptService::record( array( 'plan_id' => $plans[1], 'bank_operation_id' => 'DEMO-' . $plans[1] . '-1', 'amount_minor' => 40000, 'booked_on' => gmdate( 'Y-m-d' ), 'reference' => PaymentPlanService::transferTitle( $plans[1], 1 ), 'operator_id' => (int) ( $admins[0] ?? 1 ) ) );
if ( PaymentReceiptService::RECORDED !== $rec['status'] ) {
	$fail( 'wpłata demo', $rec );
}

update_option( 'psz_demo_seed_raty', gmdate( 'c' ) );
echo 'Dane rat utworzone: termin ' . $event . ", plany " . implode( ', ', $plans ) . ", pierwsza rata zaksięgowana w planie {$plans[1]} (" . $rec['plan_status'] . ").\n";
