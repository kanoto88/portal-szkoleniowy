<?php
use Pracownia\Portal\Domain\BusinessDays;
use Pracownia\Portal\Domain\InstallmentReminders;
use Pracownia\Portal\Domain\InstallmentSchedule;
use Pracownia\Portal\Domain\InstallmentWindow;

$tz  = new DateTimeZone( 'Europe/Warsaw' );
$dt  = static fn( string $s ) => new DateTimeImmutable( $s, new DateTimeZone( 'Europe/Warsaw' ) );

test( 'dni robocze: pn–pt bez świąt, dzień złożenia się nie liczy', static function () use ( $tz, $dt ): void {
	// 2037-03-06 to piątek.
	assert_same( '2037-03-10 23:59:59', BusinessDays::endOfNth( $dt( '2037-03-06 15:00' ), 2, array(), $tz )->format( 'Y-m-d H:i:s' ) ); // pn, wt
	assert_same( '2037-03-11 23:59:59', BusinessDays::endOfNth( $dt( '2037-03-06 15:00' ), 2, array( '2037-03-09' ), $tz )->format( 'Y-m-d H:i:s' ), 'święto w poniedziałek' );
	assert_same( '2037-03-06 23:59:59', BusinessDays::endOfNth( $dt( '2037-03-06 08:00' ), 0, array(), $tz )->format( 'Y-m-d H:i:s' ) );
	assert_same( '2037-03-09 23:59:59', BusinessDays::endOfNth( $dt( '2037-03-07 10:00' ), 1, array(), $tz )->format( 'Y-m-d H:i:s' ), 'sobota → poniedziałek' );
	$threw = false;
	try { BusinessDays::endOfNth( $dt( '2037-03-06' ), -1, array(), $tz ); } catch ( InvalidArgumentException $e ) { $threw = true; }
	assert_true( $threw );
} );

test( 'termin pierwszej wpłaty: dni robocze od wniosku, rezerwacja nie wygasa', static function () use ( $tz, $dt ): void {
	$w = InstallmentWindow::compute( $dt( '2037-03-02 10:00' ), $dt( '2037-04-01 00:00' ), $dt( '2037-05-01 09:00' ), 5, array(), $tz );
	assert_same( 'ok', $w['status'] );
	assert_same( '2037-03-09 23:59:59', $w['first_payment_due_at']->format( 'Y-m-d H:i:s' ) );
	// Termin może wypaść po zamknięciu wniosków i po starcie: nie jest granicą zwolnienia miejsca, tylko progiem alarmu.
	$late = InstallmentWindow::compute( $dt( '2037-03-30 10:00' ), $dt( '2037-04-01 00:00' ), $dt( '2037-04-02 09:00' ), 5, array(), $tz );
	assert_same( 'ok', $late['status'] );
	assert_same( '2037-04-06 23:59:59', $late['first_payment_due_at']->format( 'Y-m-d H:i:s' ) );
	assert_same( 'closed', InstallmentWindow::compute( $dt( '2037-04-02 10:00' ), $dt( '2037-04-01 00:00' ), $dt( '2037-05-01 09:00' ), 5, array(), $tz )['status'], 'po zamknięciu wniosków' );
	assert_same( 'closed', InstallmentWindow::compute( $dt( '2037-05-02 10:00' ), $dt( '2037-06-01 00:00' ), $dt( '2037-05-01 09:00' ), 5, array(), $tz )['status'], 'po starcie pierwszej sesji' );
} );

test( 'harmonogram: walidacja szablonu', static function (): void {
	$ok = array( 'version' => 1, 'items' => array( array( 'amount_minor' => 100000 ), array( 'amount_minor' => 50000, 'due' => '2037-04-15' ), array( 'amount_minor' => 50000, 'due' => '2037-05-15' ) ) );
	assert_same( array(), InstallmentSchedule::validate( $ok, 200000 ) );
	assert_same( 'sum_must_equal_price', InstallmentSchedule::validate( $ok, 200001 )['installment_schedule_template'] );
	assert_same( 'invalid_structure', InstallmentSchedule::validate( 'x', 1 )['installment_schedule_template'] );
	assert_same( 'invalid_structure', InstallmentSchedule::validate( array( 'version' => 2, 'items' => array() ), 1 )['installment_schedule_template'] );
	assert_same( 'between_2_and_24_items', InstallmentSchedule::validate( array( 'version' => 1, 'items' => array( array( 'amount_minor' => 5 ) ) ), 5 )['installment_schedule_template'] );
	$bad = $ok; $bad['items'][1]['amount_minor'] = 500.5;
	assert_same( 'amount_must_be_positive_integer', InstallmentSchedule::validate( $bad, 150000 )['installment_schedule_template'] );
	$bad = $ok; $bad['items'][2]['due'] = '2037-04-15';
	assert_same( 'due_dates_must_increase', InstallmentSchedule::validate( $bad, 200000 )['installment_schedule_template'] );
	$bad = $ok; $bad['items'][1]['due'] = '2037-02-30';
	assert_same( 'invalid_due_date', InstallmentSchedule::validate( $bad, 200000 )['installment_schedule_template'] );
	$bad = $ok; $bad['items'][0]['due'] = '2037-03-01';
	assert_same( 'first_installment_has_no_due_date', InstallmentSchedule::validate( $bad, 200000 )['installment_schedule_template'] );
} );

test( 'harmonogram: migawka — pierwsza rata na termin pierwszej wpłaty, druga musi być później', static function () use ( $tz, $dt ): void {
	$tpl = array( 'version' => 1, 'items' => array( array( 'amount_minor' => 100000 ), array( 'amount_minor' => 50000, 'due' => '2037-04-15' ), array( 'amount_minor' => 50000, 'due' => '2037-05-15' ) ) );
	$s   = InstallmentSchedule::snapshot( $tpl, $dt( '2037-03-11 23:59:59' ), $tz );
	assert_same( array( array( 'number' => 1, 'amount_minor' => 100000, 'due_date' => '2037-03-11' ), array( 'number' => 2, 'amount_minor' => 50000, 'due_date' => '2037-04-15' ), array( 'number' => 3, 'amount_minor' => 50000, 'due_date' => '2037-05-15' ) ), $s );
	assert_same( null, InstallmentSchedule::snapshot( $tpl, $dt( '2037-04-15 23:59:59' ), $tz ), 'druga rata nie po pierwszej' );
} );

test( 'przypomnienia: tydzień przed terminem raty, raz, bez pierwszej raty i opłaconych', static function () use ( $tz, $dt ): void {
	$rows = array(
		array( 'number' => 1, 'due_date' => '2037-03-11', 'status' => 'scheduled', 'reminder_sent_at' => null ),
		array( 'number' => 2, 'due_date' => '2037-04-15', 'status' => 'scheduled', 'reminder_sent_at' => null ),
		array( 'number' => 3, 'due_date' => '2037-05-15', 'status' => 'scheduled', 'reminder_sent_at' => null ),
		array( 'number' => 4, 'due_date' => '2037-04-16', 'status' => 'paid', 'reminder_sent_at' => null ),
		array( 'number' => 5, 'due_date' => '2037-04-16', 'status' => 'scheduled', 'reminder_sent_at' => '2037-04-09 08:00:00' ),
	);
	assert_same( array(), InstallmentReminders::due( $rows, $dt( '2037-04-07 10:00' ), $tz ), 'osiem dni przed' );
	assert_same( array( 2 ), InstallmentReminders::due( $rows, $dt( '2037-04-08 06:00' ), $tz ), 'dokładnie tydzień przed' );
	assert_same( array( 2 ), InstallmentReminders::due( $rows, $dt( '2037-04-15 22:00' ), $tz ), 'w dniu terminu nadal' );
	assert_same( array(), InstallmentReminders::due( $rows, $dt( '2037-04-16 08:00' ), $tz ), 'po terminie obsługuje zaległość, nie przypomnienie' );
	assert_same( array( 3 ), InstallmentReminders::due( $rows, $dt( '2037-05-10 08:00' ), $tz ) );
	assert_same( array( 2 ), InstallmentReminders::due( $rows, $dt( '2037-04-12 08:00' ), $tz, 7 ) );
} );

test( 'raty: kwoty i tekst edytora (parse ↔ format)', static function (): void {
	assert_same( 120050, InstallmentSchedule::minor( '1200,50' ) );
	assert_same( 120000, InstallmentSchedule::minor( '1200' ) );
	assert_same( 150, InstallmentSchedule::minor( '1.5' ) );
	assert_same( null, InstallmentSchedule::minor( '1,234' ) );
	assert_same( null, InstallmentSchedule::minor( '-5' ) );
	$r = InstallmentSchedule::parseLines( "1000,00\n\n 500,50  2037-05-15 \n" );
	assert_same( null, $r['error'] );
	assert_same( array( 'version' => 1, 'items' => array( array( 'amount_minor' => 100000 ), array( 'amount_minor' => 50050, 'due' => '2037-05-15' ) ) ), $r['template'] );
	assert_same( "1000,00\n500,50 2037-05-15", InstallmentSchedule::toLines( $r['template'] ) );
	assert_same( 'invalid_installment_line', InstallmentSchedule::parseLines( '1 2 3' )['error'] );
	assert_same( '', InstallmentSchedule::toLines( null ) );
} );

test( 'rachunek i święta', static function (): void {
	assert_same( '61109010140000071219812874', \Pracownia\Portal\Domain\Iban::normalizePl( 'PL 61 1090-1014 0000 0712 1981 2874' ) );
	assert_same( null, \Pracownia\Portal\Domain\Iban::normalizePl( '61109010140000071219812875' ) );
	assert_same( null, \Pracownia\Portal\Domain\Iban::normalizePl( '123' ) );
	assert_same( '61 1090 1014 0000 0712 1981 2874', \Pracownia\Portal\Domain\Iban::format( '61109010140000071219812874' ) );
	$h = \Pracownia\Portal\Domain\Holidays::parse( "2037-12-25, 2037-01-01\n2037-12-25 2037-02-30 x" );
	assert_same( array( '2037-01-01', '2037-12-25' ), $h['dates'] );
	assert_same( array( '2037-02-30', 'x' ), $h['invalid'] );
} );

test( 'wniosek: walidacja pól, płatnik i NIP', static function (): void {
	$v = static fn( array $o ) => \Pracownia\Portal\Domain\InstallmentRequestValidator::validate( array_merge( array( 'first_name' => 'Anna', 'last_name' => 'Nowak', 'email' => 'Anna@Example.com', 'payer_type' => 'self', 'payer_address' => 'ul. A 1', 'accept' => '1' ), $o ) );
	$ok = $v( array() );
	assert_same( array(), $ok['errors'] );
	assert_same( 'anna@example.com', $ok['clean']['email'] );
	assert_same( 'Anna Nowak', $ok['clean']['payer_name'] );
	assert_same( 'invalid_email', $v( array( 'email' => 'x' ) )['errors']['email'] );
	assert_same( 'must_accept_schedule', $v( array( 'accept' => '' ) )['errors']['accept'] );
	assert_same( 'required', $v( array( 'first_name' => '  ' ) )['errors']['first_name'] );
	assert_same( 'invalid_phone', $v( array( 'phone' => 'abc' ) )['errors']['phone'] );
	assert_same( 'required', $v( array( 'payer_address' => '' ) )['errors']['payer_address'] );
	$co = $v( array( 'payer_type' => 'company', 'payer_name' => 'Firma', 'payer_email' => 'f@example.com', 'payer_tax_id' => '526-025-09-95' ) );
	assert_same( array(), $co['errors'] );
	assert_same( '5260250995', $co['clean']['payer_tax_id'] );
	assert_same( 'invalid_nip', $v( array( 'payer_type' => 'company', 'payer_name' => 'F', 'payer_email' => 'f@example.com', 'payer_tax_id' => '5260250996' ) )['errors']['payer_tax_id'] );
	assert_same( 'invalid_email', $v( array( 'payer_type' => 'other', 'payer_name' => 'Jan', 'payer_email' => '' ) )['errors']['payer_email'] );
	assert_same( 'required', $v( array( 'payer_type' => 'zly' ) )['errors']['payer_type'] );
} );
