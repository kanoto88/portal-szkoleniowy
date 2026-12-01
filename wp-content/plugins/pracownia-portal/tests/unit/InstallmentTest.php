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

test( 'okno rezerwacji: wcześniejszy z terminów i ochrona przed pierwszą sesją', static function () use ( $tz, $dt ): void {
	$w = InstallmentWindow::compute( $dt( '2037-03-02 10:00' ), $dt( '2037-04-01 00:00' ), $dt( '2037-05-01 09:00' ), 5, 2, array(), $tz );
	assert_same( 'ok', $w['status'] );
	assert_same( '2037-03-09 23:59:59', $w['reservation_expires_at']->format( 'Y-m-d H:i:s' ) );
	assert_same( '2037-03-11 23:59:59', $w['grace_expires_at']->format( 'Y-m-d H:i:s' ) );

	$cap = InstallmentWindow::compute( $dt( '2037-03-30 10:00' ), $dt( '2037-04-01 00:00' ), $dt( '2037-05-01 09:00' ), 5, 2, array(), $tz );
	assert_same( 'ok', $cap['status'] );
	assert_same( '2037-04-01 00:00:00', $cap['reservation_expires_at']->format( 'Y-m-d H:i:s' ), 'zamknięcie wniosków ogranicza rezerwację' );

	assert_same( 'closed', InstallmentWindow::compute( $dt( '2037-04-02 10:00' ), $dt( '2037-04-01 00:00' ), $dt( '2037-05-01 09:00' ), 5, 2, array(), $tz )['status'] );
	$near = InstallmentWindow::compute( $dt( '2037-03-02 10:00' ), $dt( '2037-03-10 00:00' ), $dt( '2037-03-11 09:00' ), 5, 2, array(), $tz );
	assert_same( 'too_near', $near['status'], 'okres ochronny nie mieści się przed pierwszą sesją' );
	assert_same( null, $near['grace_expires_at'] );
	assert_same( 'ok', InstallmentWindow::compute( $dt( '2037-03-02 10:00' ), $dt( '2037-06-01 00:00' ), $dt( '2037-06-01 09:00' ), 2, 0, array(), $tz )['status'], 'bez okresu ochronnego' );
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

test( 'harmonogram: migawka — pierwsza rata na koniec okresu ochronnego, druga musi być później', static function () use ( $tz, $dt ): void {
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
