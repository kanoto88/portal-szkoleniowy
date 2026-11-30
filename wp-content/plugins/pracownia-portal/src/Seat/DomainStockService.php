<?php
/**
 * Atomowe zajęcie i zwolnienie miejsca domenowego. Punkt 2 §10.2, §10.3, §12.
 *
 * Wszystkie operacje terminu (zapis ręczny, rezerwacja ratalna, potwierdzenie pierwszej raty,
 * wygaśnięcie, transfer) używają tej samej blokady per `event_id`. Operacja ma unikalny klucz
 * idempotencji: powtórzenie zwraca wcześniejszy wynik i nie zmienia stanu.
 *
 * Awaria po mutacji stanu, lecz przed oznaczeniem zdarzenia `done`, zostawia zdarzenie w stanie
 * `started` do ręcznego uzgodnienia. Serwis nie ponawia ślepo i nie próbuje cofać zmiany, której
 * wyniku nie zna (§12).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat;

use Pracownia\Portal\Domain\Capacity;
use Throwable;

final class DomainStockService {

	/**
	 * Najdłuższy klucz operacji. Klucz dziennika to klucz operacji z prefiksem (`seat.acquire:` albo
	 * `seat.release:`, 13 znaków) i musi się zmieścić w kolumnie `idempotency_key` (190 bajtów).
	 */
	public const MAX_KEY_LENGTH = 160;

	public function __construct(
		private readonly EventLog $log,
		private readonly EventLock $lock,
		private readonly StockGateway $stock,
		private readonly SeatStore $store
	) {}

	/**
	 * Zajmuje jedno miejsce terminu i tworzy zapis `domain` z aktywnym cyklem.
	 *
	 * @param array<string, mixed> $registration pola nowego zapisu
	 */
	public function acquire( int $eventId, string $operationKey, array $registration ): SeatResult {
		self::assertKey( $operationKey );

		$logKey   = 'seat.acquire:' . $operationKey;
		$existing = $this->log->begin( $logKey, 'event', $eventId, 'seat_acquire' );

		if ( null !== $existing ) {
			return $this->replay( $existing, $this->store->findRegistrationByAcquireKey( $operationKey ) );
		}

		if ( ! $this->tryLock( $eventId ) ) {
			$this->log->finish( $logKey, EventLog::FAILED, 'lock_failed' );
			return new SeatResult( SeatResult::LOCK_FAILED );
		}

		try {
			// Odczyty nie zmieniają stanu: błąd tutaj kończy operację bez skutków ubocznych.
			try {
				$available = Capacity::saleableNow( $this->stock->productStock( $eventId ), $this->stock->activeHolds( $eventId ) );
			} catch ( Throwable $e ) {
				$this->log->finish( $logKey, EventLog::FAILED, 'read_error' );
				return new SeatResult( SeatResult::FAILED, null, 'read_error' );
			}

			if ( $available < 1 ) {
				$this->log->finish( $logKey, EventLog::FAILED, 'unavailable' );
				return new SeatResult( SeatResult::UNAVAILABLE );
			}

			// Od tego miejsca wynik zmiany stanu może być nieznany, więc błąd zostawia `started`.
			try {
				$newStock = $this->stock->decrease( $eventId, 1 );

				if ( $newStock < 0 ) {
					$this->stock->increase( $eventId, 1 );
					$this->log->finish( $logKey, EventLog::FAILED, 'negative_stock' );
					return new SeatResult( SeatResult::FAILED, null, 'negative_stock' );
				}

				$registrationId = $this->store->createDomainSeat( $eventId, $registration, $operationKey );
				$this->log->finish( $logKey, EventLog::DONE );

				return new SeatResult( SeatResult::DONE, $registrationId );
			} catch ( Throwable $e ) {
				return new SeatResult( SeatResult::NEEDS_RECONCILIATION, null, $e->getMessage() );
			}
		} finally {
			$this->lock->release( $eventId );
		}
	}

	/**
	 * Zwalnia miejsce domenowe zapisu. `seat_released_at` i zamknięcie cyklu następują dopiero
	 * po potwierdzonym przywróceniu stanu (§10.3).
	 *
	 * Zdarzenie zwolnienia powstaje dopiero pod blokadą terminu. Dzięki temu każde zdarzenie
	 * `started` widoczne pod blokadą jest naprawdę niezakończone (poprzedni właściciel blokady
	 * zakończył albo przerwał pracę), więc nie ma fałszywych alarmów ani wyścigu między sprawdzeniem
	 * a utworzeniem zdarzenia.
	 */
	public function release( int $registrationId, string $releaseKey, string $reason ): SeatResult {
		self::assertKey( $releaseKey );

		if ( $this->store->findRegistrationByReleaseKey( $releaseKey ) === $registrationId ) {
			return new SeatResult( SeatResult::REPLAYED, $registrationId );
		}

		$cycle = $this->store->activeCycle( $registrationId );
		if ( null === $cycle ) {
			return new SeatResult( SeatResult::NOT_OWNED, $registrationId );
		}

		$eventId = $cycle['event_id'];
		$logKey  = 'seat.release:' . $releaseKey;

		if ( ! $this->tryLock( $eventId ) ) {
			return new SeatResult( SeatResult::LOCK_FAILED, $registrationId );
		}

		try {
			// Pod blokadą cykl mógł zostać zwolniony przez równoległą operację.
			if ( $this->store->findRegistrationByReleaseKey( $releaseKey ) === $registrationId ) {
				return new SeatResult( SeatResult::REPLAYED, $registrationId );
			}
			if ( null === $this->store->activeCycle( $registrationId ) ) {
				return new SeatResult( SeatResult::NOT_OWNED, $registrationId );
			}

			// Poprzednie zwolnienie mogło przywrócić stan i nie zamknąć cyklu. Kolejne zwolnienie
			// z innym kluczem przywróciłoby to samo miejsce drugi raz, więc czeka na uzgodnienie.
			// Jeśli nie da się sprawdzić, nie zwalniamy: lepiej odmówić niż przywrócić miejsce dwa razy.
			try {
				$unresolved = $this->log->hasUnresolved( 'registration', $registrationId, 'seat_release' );
			} catch ( Throwable $e ) {
				return new SeatResult( SeatResult::FAILED, $registrationId, 'read_error' );
			}
			if ( $unresolved ) {
				return new SeatResult( SeatResult::NEEDS_RECONCILIATION, $registrationId, 'unresolved_release' );
			}

			$existing = $this->log->begin( $logKey, 'registration', $registrationId, 'seat_release' );
			if ( null !== $existing ) {
				return $this->replay( $existing, $registrationId );
			}

			try {
				$this->stock->increase( $eventId, 1 );
				$this->store->closeCycle( $registrationId, $releaseKey, $reason );
				$this->log->finish( $logKey, EventLog::DONE );

				return new SeatResult( SeatResult::DONE, $registrationId );
			} catch ( Throwable $e ) {
				return new SeatResult( SeatResult::NEEDS_RECONCILIATION, $registrationId, $e->getMessage() );
			}
		} finally {
			$this->lock->release( $eventId );
		}
	}

	private static function assertKey( string $key ): void {
		if ( '' === $key || strlen( $key ) > self::MAX_KEY_LENGTH ) {
			throw new \InvalidArgumentException( 'Klucz operacji musi mieć od 1 do ' . self::MAX_KEY_LENGTH . ' bajtów.' );
		}
	}

	private function tryLock( int $eventId ): bool {
		try {
			return $this->lock->acquire( $eventId );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	private function replay( string $status, ?int $registrationId ): SeatResult {
		return match ( $status ) {
			EventLog::DONE   => new SeatResult( SeatResult::REPLAYED, $registrationId ),
			EventLog::FAILED => new SeatResult( SeatResult::FAILED, $registrationId, 'previous_attempt_failed' ),
			default          => new SeatResult( SeatResult::NEEDS_RECONCILIATION, $registrationId, 'previous_attempt_unfinished' ),
		};
	}
}
