<?php
use Pracownia\Portal\Domain\AccessDuration;
use Pracownia\Portal\Domain\StoreTimezone;

function pz_exp( string $activatedUtc, string $mode, ?int $v, ?string $u ): ?string {
	$r = AccessDuration::expiresAtUtc( new DateTimeImmutable( $activatedUtc, new DateTimeZone( 'UTC' ) ), $mode, $v, $u, 'Europe/Warsaw' );
	return $r ? $r->format( 'Y-m-d H:i:s' ) : null;
}

test( '§4: bezterminowo daje null', static function (): void {
	assert_same( null, pz_exp( '2026-03-01 10:00:00', 'indefinite', null, null ) );
} );

test( '§4: day — dzień aktywacji jest dniem pierwszym, koniec 23:59:59 czasu sklepu', static function (): void {
	// 1 dzień: kończy się tego samego dnia o 23:59:59 w Warszawie (zima UTC+1 => 22:59:59 UTC)
	assert_same( '2026-01-10 22:59:59', pz_exp( '2026-01-10 08:00:00', 'fixed', 1, 'day' ) );
	assert_same( '2026-01-16 22:59:59', pz_exp( '2026-01-10 08:00:00', 'fixed', 7, 'day' ) );
} );

test( '§4: moment aktywacji późnym wieczorem UTC liczy się wg daty w strefie sklepu', static function (): void {
	// 23:30 UTC 10 stycznia = 00:30 11 stycznia w Warszawie
	assert_same( '2026-01-11 22:59:59', pz_exp( '2026-01-10 23:30:00', 'fixed', 1, 'day' ) );
} );

test( '§4: month — odpowiadająca data, a przy braku dnia ostatni dzień miesiąca', static function (): void {
	assert_same( '2026-02-15 22:59:59', pz_exp( '2026-01-15 09:00:00', 'fixed', 1, 'month' ) );
	assert_same( '2026-02-28 22:59:59', pz_exp( '2026-01-31 09:00:00', 'fixed', 1, 'month' ) );
	assert_same( '2026-07-15 21:59:59', pz_exp( '2026-01-15 09:00:00', 'fixed', 6, 'month' ), '6 miesięcy, czas letni UTC+2' );
} );

test( '§4: year — 29 lutego plus rok kończy się 28 lutego', static function (): void {
	assert_same( '2025-02-28 22:59:59', pz_exp( '2024-02-29 09:00:00', 'fixed', 1, 'year' ) );
	assert_same( '2028-02-29 22:59:59', pz_exp( '2024-02-29 09:00:00', 'fixed', 4, 'year' ) );
} );

test( '§4: przejście przez granicę roku przy miesiącach', static function (): void {
	assert_same( '2027-01-15 22:59:59', pz_exp( '2026-12-15 09:00:00', 'fixed', 1, 'month' ) );
} );

test( '§4: niepoprawne warunki rzucają wyjątek', static function (): void {
	foreach ( array( array( 'fixed', null, 'day' ), array( 'fixed', 0, 'day' ), array( 'fixed', 2, 'week' ), array( 'other', 1, 'day' ) ) as $c ) {
		$thrown = false;
		try {
			pz_exp( '2026-01-10 08:00:00', $c[0], $c[1], $c[2] );
		} catch ( InvalidArgumentException $e ) {
			$thrown = true;
		}
		assert_true( $thrown, 'powinien rzucić dla ' . json_encode( $c ) );
	}
} );

test( '§4: stałe przesunięcie UTC nie jest strefą IANA', static function (): void {
	assert_same( true, StoreTimezone::isIana( 'Europe/Warsaw' ) );
	assert_same( false, StoreTimezone::isIana( '+01:00' ) );
	assert_same( false, StoreTimezone::isIana( 'UTC+1' ) );
	assert_same( false, StoreTimezone::isIana( '' ) );
} );

test( '§8: czas lokalny → UTC, w tym luka i dubel zmiany czasu', static function (): void {
	$ok = StoreTimezone::localToUtc( '2026-07-01 10:00:00', 'Europe/Warsaw' );
	assert_same( '2026-07-01 08:00:00', $ok['utc']->format( 'Y-m-d H:i:s' ) );

	$gap = StoreTimezone::localToUtc( '2026-03-29 02:30:00', 'Europe/Warsaw' );
	assert_same( 'nonexistent_local_time', $gap['error'] );

	$dup = StoreTimezone::localToUtc( '2026-10-25 02:30:00', 'Europe/Warsaw' );
	assert_same( 'ambiguous_local_time', $dup['error'] );

	assert_same( 'invalid_local_time', StoreTimezone::localToUtc( '2026-02-30 10:00:00', 'Europe/Warsaw' )['error'] );
	assert_same( 'invalid_timezone', StoreTimezone::localToUtc( '2026-07-01 10:00:00', '+02:00' )['error'] );
} );
