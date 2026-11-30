<?php
use Pracownia\Portal\Domain\EventRules;

function pz_dt( string $s ): DateTimeImmutable {
	return new DateTimeImmutable( $s, new DateTimeZone( 'UTC' ) );
}
function pz_ev( array $over = array() ): array {
	return array_merge(
		array(
			'domain_status'  => 'normal',
			'capacity_total' => 24,
			'product_id'     => 77,
		),
		$over
	);
}
function pz_sess( array $over = array() ): array {
	return array_merge(
		array(
			'starts_local'   => '2027-03-10 09:00:00',
			'ends_local'     => '2027-03-10 16:00:00',
			'timezone'       => 'Europe/Warsaw',
			'session_status' => 'scheduled',
		),
		$over
	);
}
$pz_long = array( 'delivery_model' => 'scheduled', 'schedule_kind' => 'long_program' );

test( '§6: poprawny termin z jedną sesją', static function (): void {
	global $pz_long;
	assert_same( array(), EventRules::validate( $pz_long, pz_ev(), array( pz_sess() ), true ) );
} );

test( '§6: termin wymaga szkolenia terminowego, pojemności ≥ 1 i znanego statusu', static function (): void {
	global $pz_long;
	assert_same( 'training_must_be_scheduled', EventRules::validate( array( 'delivery_model' => 'self_paced' ), pz_ev(), array( pz_sess() ), true )['training_id'] );
	assert_same( 'positive_integer_required', EventRules::validate( $pz_long, pz_ev( array( 'capacity_total' => 0 ) ), array( pz_sess() ), true )['capacity_total'] );
	assert_same( 'invalid', EventRules::validate( $pz_long, pz_ev( array( 'domain_status' => 'archived' ) ), array( pz_sess() ), true )['domain_status'] );
} );

test( '§6: zwykły termin w sprzedaży wymaga sesji scheduled; odwołany nie', static function (): void {
	global $pz_long;
	assert_same( 'at_least_one_scheduled_required', EventRules::validate( $pz_long, pz_ev(), array(), true )['sessions'] );
	assert_same( 'at_least_one_scheduled_required', EventRules::validate( $pz_long, pz_ev(), array( pz_sess( array( 'session_status' => 'cancelled' ) ) ), true )['sessions'] );
	assert_true( ! isset( EventRules::validate( $pz_long, pz_ev(), array(), false )['sessions'] ), 'wersja robocza bez sesji jest dozwolona' );
	assert_true( ! isset( EventRules::validate( $pz_long, pz_ev( array( 'domain_status' => 'cancelled' ) ), array(), true )['sessions'] ) );
} );

test( '§6: postponed i cancelled mają zamkniętą sprzedaż', static function (): void {
	$now = pz_dt( '2027-01-01 12:00:00' );
	assert_same( true, EventRules::isSaleOpen( 'normal', null, null, $now ) );
	assert_same( false, EventRules::isSaleOpen( 'postponed', null, null, $now ) );
	assert_same( false, EventRules::isSaleOpen( 'cancelled', null, null, $now ) );
	assert_same( false, EventRules::isSaleOpen( 'normal', pz_dt( '2027-02-01 00:00:00' ), null, $now ), 'przed startem sprzedaży' );
	assert_same( false, EventRules::isSaleOpen( 'normal', null, pz_dt( '2027-01-01 12:00:00' ), $now ), 'koniec sprzedaży jest wyłączny' );
} );

test( '§6: okno sprzedaży musi mieć koniec po początku', static function (): void {
	global $pz_long;
	$ev = pz_ev( array( 'sale_start_utc' => pz_dt( '2027-02-01 00:00:00' ), 'sale_end_utc' => pz_dt( '2027-01-01 00:00:00' ) ) );
	assert_same( 'must_be_after_sale_start', EventRules::validate( $pz_long, $ev, array( pz_sess() ), true )['sale_end_utc'] );
} );

test( '§8: sesja — koniec po początku, luka i dubel zmiany czasu, strefa IANA', static function (): void {
	global $pz_long;
	$e = EventRules::validate( $pz_long, pz_ev(), array( pz_sess( array( 'ends_local' => '2027-03-10 09:00:00' ) ) ), true );
	assert_same( 'must_be_after_start', $e['sessions.0.ends_local'] );

	$e = EventRules::validate( $pz_long, pz_ev(), array( pz_sess( array( 'starts_local' => '2027-03-28 02:30:00', 'ends_local' => '2027-03-28 05:00:00' ) ) ), true );
	assert_same( 'nonexistent_local_time', $e['sessions.0.starts_local'] );

	$e = EventRules::validate( $pz_long, pz_ev(), array( pz_sess( array( 'timezone' => '+01:00' ) ) ), true );
	assert_same( 'invalid_timezone', $e['sessions.0.timezone'] );
} );

test( '§4: single_session dopuszcza jedną sesję scheduled', static function (): void {
	$single = array( 'delivery_model' => 'scheduled', 'schedule_kind' => 'single_session' );
	$two    = array( pz_sess(), pz_sess( array( 'starts_local' => '2027-03-11 09:00:00', 'ends_local' => '2027-03-11 16:00:00' ) ) );
	assert_same( 'single_session_allows_one', EventRules::validate( $single, pz_ev(), $two, true )['sessions'] );
	assert_same( array(), EventRules::validate( $single, pz_ev(), array( pz_sess(), pz_sess( array( 'session_status' => 'cancelled' ) ) ), true ), 'odwołana sesja nie liczy się' );
} );

function pz_inst( array $over = array() ): array {
	return pz_ev(
		array_merge(
			array(
				'installments_enabled'                   => true,
				'installment_reservation_business_days'  => 3,
				'installment_grace_business_days'        => 5,
				'installment_business_calendar_id'       => 1,
				'installment_reservation_cap_count'      => 5,
				'installment_schedule_template'          => array( array( 'amount' => '500.00', 'due' => '2027-03-01' ) ),
				'installment_request_closes_at'          => pz_dt( '2027-03-01 00:00:00' ),
			),
			$over
		)
	);
}

test( '§6: raty tylko dla long_program', static function (): void {
	global $pz_long;
	assert_same( array(), EventRules::validate( $pz_long, pz_inst(), array( pz_sess() ), true ) );
	foreach ( array( 'single_session', 'short_program' ) as $kind ) {
		$e = EventRules::validate( array( 'delivery_model' => 'scheduled', 'schedule_kind' => $kind ), pz_inst(), array( pz_sess() ), true );
		assert_same( 'allowed_only_for_long_program', $e['installments_enabled'], $kind );
	}
} );

test( '§6: konfiguracja rat — pola wymagane i zamknięcie wniosków przed pierwszą sesją', static function (): void {
	global $pz_long;
	$sess = array( pz_sess() ); // pierwsza sesja 2027-03-10 08:00 UTC
	assert_same( 'positive_integer_required', EventRules::validate( $pz_long, pz_inst( array( 'installment_grace_business_days' => 0 ) ), $sess, true )['installment_grace_business_days'] );
	assert_same( 'required', EventRules::validate( $pz_long, pz_inst( array( 'installment_business_calendar_id' => null ) ), $sess, true )['installment_business_calendar_id'] );
	assert_same( 'positive_integer_required', EventRules::validate( $pz_long, pz_inst( array( 'installment_reservation_cap_count' => 0 ) ), $sess, true )['installment_reservation_cap_count'] );
	assert_same( 'required', EventRules::validate( $pz_long, pz_inst( array( 'installment_schedule_template' => array() ) ), $sess, true )['installment_schedule_template'] );
	assert_same( 'required', EventRules::validate( $pz_long, pz_inst( array( 'installment_request_closes_at' => null ) ), $sess, true )['installment_request_closes_at'] );
	assert_same( 'must_be_before_first_session', EventRules::validate( $pz_long, pz_inst( array( 'installment_request_closes_at' => pz_dt( '2027-03-10 08:00:00' ) ) ), $sess, true )['installment_request_closes_at'] );
} );

test( '§6, §9: opublikowany termin wymaga produktu; wersja robocza nie', static function (): void {
	global $pz_long;
	assert_same( 'product_required', EventRules::validate( $pz_long, pz_ev( array( 'product_id' => null ) ), array( pz_sess() ), true )['product_id'] );
	assert_same( 'product_required', EventRules::validate( $pz_long, pz_ev( array( 'product_id' => 0 ) ), array( pz_sess() ), true )['product_id'] );
	assert_true( ! isset( EventRules::validate( $pz_long, pz_ev( array( 'product_id' => null ) ), array( pz_sess() ), false )['product_id'] ) );
} );

test( 'P2 Codex: niepoprawna data (tekst zamiast daty) jest błędem, a nie brakiem wartości', static function (): void {
	global $pz_long;
	$e = EventRules::validate( $pz_long, pz_ev( array( 'sale_end_utc' => 'not-a-date', 'sale_start_utc' => '2027-02-30 00:00:00' ) ), array( pz_sess() ), true );
	assert_same( 'invalid_datetime', $e['sale_end_utc'] );
	assert_same( 'invalid_datetime', $e['sale_start_utc'] );
	$i = EventRules::validate( $pz_long, pz_inst( array( 'installment_request_closes_at' => 'jutro' ) ), array( pz_sess() ), true );
	assert_same( 'invalid_datetime', $i['installment_request_closes_at'] );
} );
