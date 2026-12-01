<?php
use Pracownia\Portal\Admin\InstallmentSettings;
use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Installments\InstallmentJobs;
use Pracownia\Portal\Installments\PaymentPlanService;

/** Przechwytuje wp_mail na czas wywołania. @return list<array<string,mixed>> */
function rp_capture( callable $fn, bool $succeed = true ): array {
	$sent = array();
	$hook = static function ( $short, $atts ) use ( &$sent, $succeed ) {
		$sent[] = $atts;
		return $succeed;
	};
	add_filter( 'pre_wp_mail', $hook, 10, 2 );
	try {
		$fn();
	} finally {
		remove_filter( 'pre_wp_mail', $hook, 10 );
	}
	return $sent;
}

function rp_plan( string $email = 'rp@example.com' ): int {
	$event = rw_event( 10 );
	$res   = PaymentPlanService::submit( $event, 'klucz-rp-' . substr( md5( $email ), 0, 10 ) . 'aaaa', rw_clean( $email ), rw_digest( $event ) );
	assert_same( 'created', $res['status'], json_encode( $res ) );
	return (int) $res['plan_id'];
}

test( 'przypomnienia rat: tydzień przed terminem, raz na ratę, tylko plany po pierwszej wpłacie', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'rem1@example.com' );
	$tz   = wp_timezone();
	$now  = new DateTimeImmutable( '2037-05-08 08:00:00', $tz ); // rata 2 ma termin 2037-05-15: dokładnie 7 dni

	// Plan „reserved” (pierwsza wpłata nie zaksięgowana) nie dostaje przypomnień o kolejnych ratach.
	$mails = rp_capture( static fn() => InstallmentJobs::run( $now ) );
	assert_same( 0, count( array_filter( $mails, static fn( $m ) => false !== strpos( (string) $m['subject'], 'Rata 2' ) && 'rem1@example.com' === $m['to'] ) ) );

	$wpdb->update( $wpdb->prefix . 'psz_payment_plans', array( 'status' => 'active' ), array( 'id' => $plan ) );
	$wpdb->update( $wpdb->prefix . 'psz_payment_installments', array( 'status' => 'paid' ), array( 'plan_id' => $plan, 'installment_number' => 1 ) );

	$early = rp_capture( static fn() => InstallmentJobs::run( $now->modify( '-1 day' ) ) );
	assert_same( 0, count( array_filter( $early, static fn( $m ) => false !== strpos( (string) $m['subject'], 'Rata 2' ) && 'rem1@example.com' === $m['to'] ) ), '8 dni przed terminem jeszcze nie' );

	$mails = rp_capture( static fn() => InstallmentJobs::run( $now ) );
	$rate2 = array_values( array_filter( $mails, static fn( $m ) => false !== strpos( (string) $m['subject'], 'Rata 2' ) && 'rem1@example.com' === $m['to'] ) );
	assert_same( 1, count( $rate2 ), 'jedno przypomnienie o racie 2' );
	assert_true( false !== strpos( $rate2[0]['message'], 'PSZ-' . $plan . '-R2' ) && false !== strpos( $rate2[0]['message'], '400,00' ) && false !== strpos( $rate2[0]['message'], '2037-05-15' ), $rate2[0]['message'] );
	assert_true( null !== $wpdb->get_var( $wpdb->prepare( "SELECT reminder_sent_at FROM {$wpdb->prefix}psz_payment_installments WHERE plan_id = %d AND installment_number = 2", $plan ) ), 'znacznik wysłania' );

	$again = rp_capture( static fn() => InstallmentJobs::run( $now->modify( '+1 hour' ) ) );
	assert_same( 0, count( array_filter( $again, static fn( $m ) => false !== strpos( (string) $m['subject'], 'Rata 2' ) && 'rem1@example.com' === $m['to'] ) ), 'nie dwa razy' );

	// Rata 3 dopiero przy jej tygodniu (termin 2037-06-15).
	$r3 = rp_capture( static fn() => InstallmentJobs::run( new DateTimeImmutable( '2037-06-09 08:00:00', $tz ) ) );
	assert_same( 1, count( array_filter( $r3, static fn( $m ) => false !== strpos( (string) $m['subject'], 'Rata 3' ) && 'rem1@example.com' === $m['to'] ) ) );
} );

test( 'przypomnienia rat: nieudana wysyłka cofa znacznik, a opłacona rata nie dostaje przypomnienia', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'rem2@example.com' );
	$wpdb->update( $wpdb->prefix . 'psz_payment_plans', array( 'status' => 'active' ), array( 'id' => $plan ) );
	$now = new DateTimeImmutable( '2037-05-10 08:00:00', wp_timezone() );

	rp_capture( static fn() => InstallmentJobs::run( $now ), false );
	assert_same( null, $wpdb->get_var( $wpdb->prepare( "SELECT reminder_sent_at FROM {$wpdb->prefix}psz_payment_installments WHERE plan_id = %d AND installment_number = 2", $plan ) ), 'po błędzie wysyłki znacznik wraca' );
	$ok = rp_capture( static fn() => InstallmentJobs::run( $now ) );
	assert_true( count( array_filter( $ok, static fn( $m ) => 'rem2@example.com' === $m['to'] ) ) >= 1, 'kolejne uruchomienie ponawia' );

	$plan3 = rp_plan( 'rem3@example.com' );
	$wpdb->update( $wpdb->prefix . 'psz_payment_plans', array( 'status' => 'active' ), array( 'id' => $plan3 ) );
	$wpdb->update( $wpdb->prefix . 'psz_payment_installments', array( 'status' => 'paid' ), array( 'plan_id' => $plan3, 'installment_number' => 2 ) );
	$none = rp_capture( static fn() => InstallmentJobs::run( $now ) );
	assert_same( 0, count( array_filter( $none, static fn( $m ) => 'rem3@example.com' === $m['to'] && false !== strpos( (string) $m['subject'], 'Rata 2' ) ) ) );
} );

test( 'alert dla Finansów: brak pierwszej wpłaty po terminie, raz na plan, miejsce zostaje zajęte', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'alert@example.com' ); // rw_event() nadpisuje ustawienia rat, więc e-mail Finansów ustawiamy po nim.
	InstallmentSettings::save( array( 'bank_account' => '61109010140000071219812874', 'holidays' => '', 'reminder_days' => '7', 'finance_email' => 'finanse@example.com' ) );
	assert_same( 'finanse@example.com', InstallmentOptions::financeEmail() );
	$event = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $plan ) );
	$stock = rw_stock( $event );
	$due   = new DateTimeImmutable( (string) $wpdb->get_var( $wpdb->prepare( "SELECT first_payment_due_at FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $plan ) ), new DateTimeZone( 'UTC' ) );

	$before = rp_capture( static fn() => InstallmentJobs::run( $due->modify( '-1 hour' ) ) );
	assert_same( 0, count( array_filter( $before, static fn( $m ) => 'finanse@example.com' === $m['to'] ) ), 'przed terminem brak alertu' );

	$after = rp_capture( static fn() => InstallmentJobs::run( $due->modify( '+1 hour' ) ) );
	$alert = array_values( array_filter( $after, static fn( $m ) => 'finanse@example.com' === $m['to'] && false !== strpos( (string) $m['subject'], 'plan ' . $plan ) ) );
	assert_same( 1, count( $alert ) );
	assert_true( false !== strpos( $alert[0]['message'], 'alert@example.com' ) && false !== strpos( $alert[0]['message'], 'PSZ-' . $plan . '-R1' ) );

	$twice = rp_capture( static fn() => InstallmentJobs::run( $due->modify( '+2 days' ) ) );
	assert_same( 0, count( array_filter( $twice, static fn( $m ) => false !== strpos( (string) $m['subject'], 'plan ' . $plan ) ) ), 'alert tylko raz' );
	assert_same( 'reserved', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $plan ) ), 'plan nie wygasa' );
	assert_same( $stock, rw_stock( $event ), 'miejsce nadal zajęte' );

	$bad = InstallmentSettings::save( array( 'bank_account' => '61109010140000071219812874', 'holidays' => '', 'reminder_days' => '7', 'finance_email' => 'nie-email' ) );
	assert_same( array( 'finance_email' ), array_keys( $bad ) );
	InstallmentSettings::save( array( 'bank_account' => '61109010140000071219812874', 'holidays' => '', 'reminder_days' => '7', 'finance_email' => '' ) );
	assert_same( (string) get_option( 'admin_email' ), InstallmentOptions::financeEmail(), 'domyślnie administrator' );
} );

test( 'zadanie rat jest zaplanowane cyklicznie', static function (): void {
	InstallmentJobs::schedule();
	$scheduled = function_exists( 'as_has_scheduled_action' ) ? as_has_scheduled_action( InstallmentJobs::HOOK, array(), InstallmentJobs::GROUP ) : false !== wp_next_scheduled( InstallmentJobs::HOOK );
	assert_true( (bool) $scheduled );
} );

test( 'przypomnienia rat: brak wysyłki do płatnika cofa znacznik, błąd kopii dla uczestnika nie blokuje', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'rem4@example.com' );
	$wpdb->update( $wpdb->prefix . 'psz_payment_plans', array( 'status' => 'active' ), array( 'id' => $plan ) );
	$payer = (string) $wpdb->get_var( $wpdb->prepare( "SELECT email FROM {$wpdb->prefix}psz_installment_payers WHERE plan_id = %d", $plan ) );
	$other = 'uczestnik-inny@example.com';
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_registrations r JOIN {$wpdb->prefix}psz_payment_plans p ON p.registration_id = r.id SET r.participant_email = %s WHERE p.id = %d", $other, $plan ) );
	$now = new DateTimeImmutable( '2037-05-10 08:00:00', wp_timezone() );
	$col = static fn() => $wpdb->get_var( $wpdb->prepare( "SELECT reminder_sent_at FROM {$wpdb->prefix}psz_payment_installments WHERE plan_id = %d AND installment_number = 2", $plan ) );

	$sent = array();
	$hook = static function ( $short, $atts ) use ( &$sent, $payer ) {
		$sent[] = $atts['to'];
		return $atts['to'] !== $payer; // płatnik: błąd
	};
	add_filter( 'pre_wp_mail', $hook, 10, 2 );
	InstallmentJobs::run( $now );
	remove_filter( 'pre_wp_mail', $hook, 10 );
	assert_same( null, $col(), 'błąd wysyłki do płatnika: ponowienie' );
	assert_true( ! in_array( $other, $sent, true ), 'kopia nie idzie przed płatnikiem' );

	$hook2 = static function ( $short, $atts ) use ( $other ) {
		return $atts['to'] !== $other; // uczestnik: błąd
	};
	add_filter( 'pre_wp_mail', $hook2, 10, 2 );
	InstallmentJobs::run( $now );
	remove_filter( 'pre_wp_mail', $hook2, 10 );
	assert_true( null !== $col(), 'błąd kopii nie blokuje' );
} );
