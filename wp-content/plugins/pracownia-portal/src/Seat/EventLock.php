<?php
/**
 * Port blokady per termin (`event_id`). Wspólna dla zapisu ręcznego, rezerwacji ratalnej,
 * potwierdzenia pierwszej raty, wygaśnięcia i transferu (Punkt 2 §12).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat;

interface EventLock {

	/** @return bool true, gdy blokada uzyskana; false, gdy nie udało się jej uzyskać w czasie oczekiwania. */
	public function acquire( int $eventId ): bool;

	public function release( int $eventId ): void;
}
