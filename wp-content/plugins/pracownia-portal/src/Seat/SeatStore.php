<?php
/**
 * Port trwałości zapisów i cykli miejsca domenowego (`psz_registrations`, `psz_seat_cycles`).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat;

interface SeatStore {

	/** @return int|null id zapisu utworzonego przez operację zajęcia o tym kluczu */
	public function findRegistrationByAcquireKey( string $stockOperationKey ): ?int;

	/** @return int|null id zapisu, którego cykl zwolniono kluczem zwolnienia */
	public function findRegistrationByReleaseKey( string $stockReleaseKey ): ?int;

	/**
	 * Tworzy zapis `domain` i jego aktywny cykl (numer 1 lub kolejny) w jednej transakcji bazy:
	 * `seat_owner = domain`, `seat_acquired_at`, `active_seat_cycle_id`, `stock_operation_key`.
	 *
	 * @param array<string, mixed> $registration pola zapisu (uczestnik, status, źródło, cena…)
	 * @return int id zapisu
	 */
	public function createDomainSeat( int $eventId, array $registration, string $stockOperationKey ): int;

	/** @return array{cycle_id:int, event_id:int}|null aktywny cykl domenowy zapisu albo null */
	public function activeCycle( int $registrationId ): ?array;

	/**
	 * Zamyka aktywny cykl: `released_at`, `stock_release_key`, `seat_released_at`, zerowanie
	 * `active_registration_id` i `active_seat_cycle_id`. Wywoływane dopiero po potwierdzonym przywróceniu stanu.
	 */
	public function closeCycle( int $registrationId, string $stockReleaseKey, string $reason ): void;
}
