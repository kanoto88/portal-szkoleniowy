<?php
require_once dirname( __DIR__ ) . '/Fakes/SeatFakes.php';

use Pracownia\Portal\Domain\Capacity;
use Pracownia\Portal\Seat\DomainStockService;
use Pracownia\Portal\Seat\EventLog;
use Pracownia\Portal\Seat\SeatResult;

function seat_world( int $stock = 5 ): array {
	$log   = new FakeEventLog();
	$lock  = new FakeLock();
	$gw    = new FakeStock( $stock );
	$store = new FakeSeatStore();
	return array( new DomainStockService( $log, $lock, $gw, $store ), $log, $lock, $gw, $store );
}
const REG = array( 'participant_email' => 'a@example.com', 'status' => 'installment_requested' );

test( '§12: zajęcie miejsca zmniejsza stan o 1, tworzy zapis i aktywny cykl, zdarzenie done', static function (): void {
	[ $svc, $log, $lock, $gw, $store ] = seat_world( 5 );
	$r = $svc->acquire( 10, 'op-1', REG );
	assert_same( SeatResult::DONE, $r->status );
	assert_same( 4, $gw->stock );
	assert_same( 1, $store->activeCount() );
	assert_same( EventLog::DONE, $log->events['seat.acquire:op-1'] );
	assert_same( array(), $lock->held, 'blokada zwolniona' );
} );

test( '§10.3: ponowienie z tym samym kluczem zwraca wcześniejszy wynik bez zmiany stanu', static function (): void {
	[ $svc, , , $gw, $store ] = seat_world( 5 );
	$first  = $svc->acquire( 10, 'op-1', REG );
	$second = $svc->acquire( 10, 'op-1', REG );
	assert_same( SeatResult::REPLAYED, $second->status );
	assert_same( $first->registrationId, $second->registrationId );
	assert_same( 4, $gw->stock );
	assert_same( 1, $gw->decreaseCalls );
	assert_same( 1, count( $store->registrations ) );
} );

test( '§11/§12: held stock zmniejsza dostępność, więc zapis ręczny jest odrzucony bez zmiany stanu (test 7)', static function (): void {
	[ $svc, , $lock, $gw, $store ] = seat_world( 2 );
	$gw->holds = 2;
	$r         = $svc->acquire( 10, 'op-1', REG );
	assert_same( SeatResult::UNAVAILABLE, $r->status );
	assert_same( 2, $gw->stock );
	assert_same( 0, $store->activeCount() );
	assert_same( array(), $lock->held );
} );

test( 'ostatnie miejsce: drugi zapis dostaje UNAVAILABLE, stan nie spada poniżej zera (test 1)', static function (): void {
	[ $svc, , , $gw, $store ] = seat_world( 1 );
	assert_same( SeatResult::DONE, $svc->acquire( 10, 'a', REG )->status );
	assert_same( SeatResult::UNAVAILABLE, $svc->acquire( 10, 'b', REG )->status );
	assert_same( 0, $gw->stock );
	assert_same( 1, $store->activeCount() );
} );

test( 'brak blokady: nic nie zmieniono, a ten klucz nie jest ponawiany', static function (): void {
	[ $svc, $log, , $gw, $store ] = seat_world( 3 );
	// Atrapa: blokada zajęta przez kogoś innego.
	$ref = new ReflectionProperty( $svc, 'lock' );
	$ref->getValue( $svc )->failToAcquire = true;

	$r = $svc->acquire( 10, 'op-1', REG );
	assert_same( SeatResult::LOCK_FAILED, $r->status );
	assert_same( 3, $gw->stock );
	assert_same( 0, count( $store->registrations ) );
	assert_same( EventLog::FAILED, $log->events['seat.acquire:op-1'] );

	$again = $svc->acquire( 10, 'op-1', REG );
	assert_same( SeatResult::FAILED, $again->status, 'ten sam klucz po błędzie: nowy klucz potrzebny' );
} );

test( '§12: awaria po redukcji, przed done: zdarzenie zostaje started, brak ślepego ponowienia (test 8)', static function (): void {
	[ $svc, $log, $lock, $gw, $store ] = seat_world( 5 );
	$store->failOnCreate = true;

	$r = $svc->acquire( 10, 'op-1', REG );
	assert_same( SeatResult::NEEDS_RECONCILIATION, $r->status );
	assert_same( 4, $gw->stock, 'stan zmniejszony, wynik nieznany' );
	assert_same( EventLog::STARTED, $log->events['seat.acquire:op-1'] );
	assert_same( array(), $lock->held, 'blokada zwolniona mimo awarii' );

	$store->failOnCreate = false;
	$retry               = $svc->acquire( 10, 'op-1', REG );
	assert_same( SeatResult::NEEDS_RECONCILIATION, $retry->status );
	assert_same( 1, $gw->decreaseCalls, 'brak drugiej redukcji stanu' );
	assert_same( 0, count( $store->registrations ) );
} );

test( '§12 pkt 6: stan ujemny po redukcji jest wycofany i kończy operację błędem', static function (): void {
	[ $svc, $log, , $gw, $store ] = seat_world( 3 );
	$gw->forcedDecreaseResult     = -1;

	$r = $svc->acquire( 10, 'op-1', REG );
	assert_same( SeatResult::FAILED, $r->status );
	assert_same( 'negative_stock', $r->reason );
	assert_same( 3, $gw->stock, 'redukcja wycofana' );
	assert_same( 0, count( $store->registrations ) );
	assert_same( EventLog::FAILED, $log->events['seat.acquire:op-1'] );
} );

test( '§10.3: zwolnienie przywraca stan i zamyka cykl dopiero po przywróceniu', static function (): void {
	[ $svc, , , $gw, $store ] = seat_world( 5 );
	$id = $svc->acquire( 10, 'op-1', REG )->registrationId;

	$r = $svc->release( $id, 'rel-1', 'expired' );
	assert_same( SeatResult::DONE, $r->status );
	assert_same( 5, $gw->stock );
	assert_same( 0, $store->activeCount() );
	assert_same( 'rel-1', $store->registrations[ $id ]['release_key'] );
} );

test( 'test 34: zwolnienie jest jednokrotne: ten sam klucz i inny klucz nie podnoszą stanu drugi raz', static function (): void {
	[ $svc, , , $gw ] = seat_world( 5 );
	$id               = $svc->acquire( 10, 'op-1', REG )->registrationId;
	$svc->release( $id, 'rel-1', 'cancelled' );

	assert_same( SeatResult::REPLAYED, $svc->release( $id, 'rel-1', 'cancelled' )->status );
	assert_same( SeatResult::NOT_OWNED, $svc->release( $id, 'rel-2', 'cancelled' )->status );
	assert_same( 1, $gw->increaseCalls );
	assert_same( 5, $gw->stock );
} );

test( 'zwolnienie: awaria po przywróceniu stanu zostawia started i nie podnosi stanu ponownie', static function (): void {
	[ $svc, $log, $lock, $gw, $store ] = seat_world( 5 );
	$id                                = $svc->acquire( 10, 'op-1', REG )->registrationId;
	$store->failOnClose                = true;

	$r = $svc->release( $id, 'rel-1', 'expired' );
	assert_same( SeatResult::NEEDS_RECONCILIATION, $r->status );
	assert_same( 5, $gw->stock );
	assert_same( EventLog::STARTED, $log->events['seat.release:rel-1'] );
	assert_same( array(), $lock->held );

	$store->failOnClose = false;
	assert_same( SeatResult::NEEDS_RECONCILIATION, $svc->release( $id, 'rel-1', 'expired' )->status );
	assert_same( 1, $gw->increaseCalls );
	assert_same( 1, $store->activeCount(), 'cykl nadal aktywny do ręcznego uzgodnienia' );
} );

test( '§13: audyt pojemności zgodny po serii zajęć i zwolnień', static function (): void {
	[ $svc, , , $gw, $store ] = seat_world( 6 );
	$ids = array();
	foreach ( array( 'a', 'b', 'c', 'd' ) as $k ) {
		$ids[] = $svc->acquire( 10, $k, REG )->registrationId;
	}
	$svc->release( $ids[1], 'r-b', 'cancelled' );

	$audit = Capacity::audit( 6, $gw->stock, 0, $store->activeCount() );
	assert_same( true, $audit['balanced'] );
	assert_same( 3, $store->activeCount() );
	assert_same( 3, $gw->stock );
} );

test( 'P1 Codex: niezakończone zwolnienie blokuje kolejne zwolnienia innym kluczem (stan nie rośnie dwa razy)', static function (): void {
	[ $svc, $log, , $gw, $store ] = seat_world( 5 );
	$id                           = $svc->acquire( 10, 'op-1', REG )->registrationId;
	$store->failOnClose           = true;
	$svc->release( $id, 'rel-1', 'expired' ); // stan przywrócony (5), cykl nadal aktywny
	$store->failOnClose = false;

	$r = $svc->release( $id, 'rel-2', 'manual_cancel' );
	assert_same( SeatResult::NEEDS_RECONCILIATION, $r->status );
	assert_same( 'unresolved_release', $r->reason );
	assert_same( 5, $gw->stock, 'drugie zwolnienie nie podnosi stanu do 6' );
	assert_same( 1, $gw->increaseCalls );
	assert_true( ! isset( $log->events['seat.release:rel-2'] ), 'odrzucenie nie zostawia zdarzenia' );
} );

test( 'po ręcznym uzgodnieniu zwolnienia kolejne zwolnienie nie znajduje cyklu i nie zmienia stanu', static function (): void {
	[ $svc, $log, , $gw, $store ] = seat_world( 5 );
	$id                           = $svc->acquire( 10, 'op-1', REG )->registrationId;
	$store->failOnClose           = true;
	$svc->release( $id, 'rel-1', 'expired' );
	$store->failOnClose = false;

	// Operator uzgadnia: zamyka cykl ręcznie i oznacza zdarzenie jako zakończone.
	$store->closeCycle( $id, 'rel-1', 'reconciled' );
	$log->finish( 'seat.release:rel-1', EventLog::DONE );

	assert_same( SeatResult::REPLAYED, $svc->release( $id, 'rel-1', 'x' )->status );
	assert_same( SeatResult::NOT_OWNED, $svc->release( $id, 'rel-2', 'x' )->status );
	assert_same( 5, $gw->stock );
} );

test( 'niezakończone zwolnienie jednego zapisu nie blokuje zwolnień innych zapisów', static function (): void {
	[ $svc, , , $gw, $store ] = seat_world( 5 );
	$a                        = $svc->acquire( 10, 'op-a', REG )->registrationId;
	$b                        = $svc->acquire( 10, 'op-b', REG )->registrationId;
	$store->failOnClose       = true;
	$svc->release( $a, 'rel-a', 'expired' );
	$store->failOnClose = false;

	assert_same( SeatResult::DONE, $svc->release( $b, 'rel-b', 'expired' )->status );
	assert_same( 5, $gw->stock, '5 - 2 zajęcia + 1 zwolnienie a (cykl otwarty) + 1 zwolnienie b' );
} );

test( 'P1 Codex (wyścig): dwa nakładające się zwolnienia różnymi kluczami nie przywracają miejsca dwa razy', static function (): void {
	[ $svc, $log, $lock, $gw, $store ] = seat_world( 5 );
	$id                                = $svc->acquire( 10, 'op-1', REG )->registrationId; // stan 4

	// Zwolnienie B przeszło wstępne kontrole i czeka na blokadę. W tym czasie zwolnienie A
	// przywraca stan (5) i przerywa się na closeCycle().
	$lock->beforeAcquire = static function () use ( $svc, $store, $id ): void {
		$store->failOnClose = true;
		$svc->release( $id, 'rel-a', 'expired' );
		$store->failOnClose = false;
	};

	$b = $svc->release( $id, 'rel-b', 'manual_cancel' );
	assert_same( SeatResult::NEEDS_RECONCILIATION, $b->status );
	assert_same( 'unresolved_release', $b->reason );
	assert_same( 5, $gw->stock, 'stan przywrócony tylko raz' );
	assert_same( 1, $gw->increaseCalls );
	assert_same( array(), $lock->held );
} );

test( 'zwolnienie bez blokady nie tworzy zdarzenia i można ponowić tym samym kluczem', static function (): void {
	[ $svc, $log, $lock, $gw ] = seat_world( 5 );
	$id                        = $svc->acquire( 10, 'op-1', REG )->registrationId;
	$lock->failToAcquire       = true;
	assert_same( SeatResult::LOCK_FAILED, $svc->release( $id, 'rel-1', 'x' )->status );
	assert_true( ! isset( $log->events['seat.release:rel-1'] ) );

	$lock->failToAcquire = false;
	assert_same( SeatResult::DONE, $svc->release( $id, 'rel-1', 'x' )->status );
	assert_same( 5, $gw->stock );
} );

test( 'P1 Codex: błąd odczytu niezakończonych zdarzeń kończy zwolnienie bez zmiany stanu (fail closed)', static function (): void {
	[ $svc, $log, $lock, $gw, $store ] = seat_world( 5 );
	$id                                = $svc->acquire( 10, 'op-1', REG )->registrationId;
	$log->failOnUnresolvedCheck        = true;

	$r = $svc->release( $id, 'rel-1', 'x' );
	assert_same( SeatResult::FAILED, $r->status );
	assert_same( 'read_error', $r->reason );
	assert_same( 4, $gw->stock, 'stan nie został przywrócony' );
	assert_same( 1, $store->activeCount(), 'cykl nadal aktywny' );
	assert_true( ! isset( $log->events['seat.release:rel-1'] ) );
	assert_same( array(), $lock->held );

	$log->failOnUnresolvedCheck = false;
	assert_same( SeatResult::DONE, $svc->release( $id, 'rel-1', 'x' )->status, 'po naprawie odczytu ten sam klucz działa' );
} );

test( 'P2 Codex: za długi lub pusty klucz operacji jest odrzucany przed jakąkolwiek zmianą', static function (): void {
	[ $svc, $log, , $gw ] = seat_world( 5 );
	foreach ( array( '', str_repeat( 'k', DomainStockService::MAX_KEY_LENGTH + 1 ) ) as $bad ) {
		$threw = false;
		try {
			$svc->acquire( 10, $bad, REG );
		} catch ( InvalidArgumentException $e ) {
			$threw = true;
		}
		assert_true( $threw, 'acquire powinien odrzucić klucz' );
	}
	$threw = false;
	try {
		$svc->release( 1, str_repeat( 'k', 161 ), 'x' );
	} catch ( InvalidArgumentException $e ) {
		$threw = true;
	}
	assert_true( $threw, 'release powinien odrzucić klucz' );
	assert_same( 5, $gw->stock );
	assert_same( array(), $log->events );

	// Klucz o maksymalnej długości z prefiksem mieści się w kolumnie dziennika (190 bajtów).
	assert_true( strlen( 'seat.acquire:' ) + DomainStockService::MAX_KEY_LENGTH <= 190 );
	$ok = $svc->acquire( 10, str_repeat( 'k', DomainStockService::MAX_KEY_LENGTH ), REG );
	assert_same( SeatResult::DONE, $ok->status );
} );
