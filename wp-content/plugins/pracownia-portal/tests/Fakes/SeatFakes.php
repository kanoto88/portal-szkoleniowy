<?php
// Atrapy portów w pamięci: pozwalają testować logikę §12 bez WordPressa, WooCommerce i bazy.

use Pracownia\Portal\Seat\EventLock;
use Pracownia\Portal\Seat\EventLog;
use Pracownia\Portal\Seat\SeatStore;
use Pracownia\Portal\Seat\StockGateway;

final class FakeEventLog implements EventLog {
	/** @var array<string, string> */
	public array $events = array();
	/** @var array<string, array{0:string,1:int,2:string}> */
	public array $meta = array();
	public bool $failOnUnresolvedCheck = false;

	public function begin( string $idempotencyKey, string $entityType, int $entityId, string $eventType ): ?string {
		if ( isset( $this->events[ $idempotencyKey ] ) ) {
			return $this->events[ $idempotencyKey ];
		}
		$this->events[ $idempotencyKey ] = self::STARTED;
		$this->meta[ $idempotencyKey ]   = array( $entityType, $entityId, $eventType );
		return null;
	}

	public function hasUnresolved( string $entityType, int $entityId, string $eventType ): bool {
		if ( $this->failOnUnresolvedCheck ) {
			throw new RuntimeException( 'awaria odczytu dziennika' );
		}
		foreach ( $this->meta as $key => $m ) {
			if ( $m === array( $entityType, $entityId, $eventType ) && in_array( $this->events[ $key ], array( self::STARTED, self::NEEDS_RECONCILIATION ), true ) ) {
				return true;
			}
		}
		return false;
	}

	public function finish( string $idempotencyKey, string $status, ?string $reason = null ): void {
		$this->events[ $idempotencyKey ] = $status;
	}
}

final class FakeLock implements EventLock {
	/** @var array<int, bool> */
	public array $held = array();
	public bool $failToAcquire = false;
	/** Wywoływane raz tuż przed przyznaniem blokady: pozwala wpleść równoległą operację (przeplot). */
	public $beforeAcquire = null;

	public function acquire( int $eventId ): bool {
		if ( null !== $this->beforeAcquire ) {
			$hook                = $this->beforeAcquire;
			$this->beforeAcquire = null;
			$hook();
		}
		if ( $this->failToAcquire || ! empty( $this->held[ $eventId ] ) ) {
			return false;
		}
		$this->held[ $eventId ] = true;
		return true;
	}

	public function release( int $eventId ): void {
		unset( $this->held[ $eventId ] );
	}
}

final class FakeStock implements StockGateway {
	public int $stock;
	public int $holds = 0;
	public int $decreaseCalls = 0;
	public int $increaseCalls = 0;
	/** Gdy ustawione, decrease() zwraca tę wartość zamiast faktycznego stanu (symulacja stanu ujemnego). */
	public ?int $forcedDecreaseResult = null;

	public function __construct( int $stock ) {
		$this->stock = $stock;
	}

	public function productStock( int $eventId ): int {
		return $this->stock;
	}

	public function activeHolds( int $eventId ): int {
		return $this->holds;
	}

	public function decrease( int $eventId, int $quantity ): int {
		++$this->decreaseCalls;
		$this->stock -= $quantity;
		return $this->forcedDecreaseResult ?? $this->stock;
	}

	public function increase( int $eventId, int $quantity ): int {
		++$this->increaseCalls;
		$this->stock += $quantity;
		return $this->stock;
	}
}

final class FakeSeatStore implements SeatStore {
	/** @var array<int, array<string, mixed>> */
	public array $registrations = array();
	public bool $failOnCreate   = false;
	public bool $failOnClose    = false;
	private int $nextId         = 1;

	public function findRegistrationByAcquireKey( string $stockOperationKey ): ?int {
		foreach ( $this->registrations as $id => $r ) {
			if ( $r['acquire_key'] === $stockOperationKey ) {
				return $id;
			}
		}
		return null;
	}

	public function findRegistrationByReleaseKey( string $stockReleaseKey ): ?int {
		foreach ( $this->registrations as $id => $r ) {
			if ( $r['release_key'] === $stockReleaseKey ) {
				return $id;
			}
		}
		return null;
	}

	public function createDomainSeat( int $eventId, array $registration, string $stockOperationKey ): int {
		if ( $this->failOnCreate ) {
			throw new RuntimeException( 'awaria zapisu po redukcji stanu' );
		}
		$id                        = $this->nextId++;
		$this->registrations[ $id ] = $registration + array(
			'event_id'    => $eventId,
			'seat_owner'  => 'domain',
			'acquire_key' => $stockOperationKey,
			'release_key' => null,
			'active'      => true,
		);
		return $id;
	}

	public function activeCycle( int $registrationId ): ?array {
		$r = $this->registrations[ $registrationId ] ?? null;
		return ( $r && $r['active'] ) ? array( 'cycle_id' => $registrationId, 'event_id' => $r['event_id'] ) : null;
	}

	public function closeCycle( int $registrationId, string $stockReleaseKey, string $reason ): void {
		if ( $this->failOnClose ) {
			throw new RuntimeException( 'awaria zamknięcia cyklu po przywróceniu stanu' );
		}
		$this->registrations[ $registrationId ]['active']      = false;
		$this->registrations[ $registrationId ]['release_key'] = $stockReleaseKey;
	}

	public function activeCount(): int {
		return count( array_filter( $this->registrations, static fn( $r ) => $r['active'] ) );
	}
}
