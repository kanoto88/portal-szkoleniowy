<?php
/**
 * Wynik operacji na miejscu domenowym.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat;

final class SeatResult {

	/** Operacja wykonana w tym wywołaniu. */
	public const DONE = 'done';

	/** Ten sam klucz był już wykonany: zwrócono wcześniejszy wynik, nie zmieniono stanu. */
	public const REPLAYED = 'replayed';

	/** Brak wolnego miejsca (stan minus held stock mniejszy niż 1). */
	public const UNAVAILABLE = 'unavailable';

	/** Nie uzyskano blokady terminu. Nic nie zmieniono. */
	public const LOCK_FAILED = 'lock_failed';

	/** Zdarzenie wymaga ręcznego uzgodnienia; nie wolno ślepo ponawiać. */
	public const NEEDS_RECONCILIATION = 'needs_reconciliation';

	/** Operacja zakończona błędem bez zmiany stanu (np. stan ujemny wycofany). Ten klucz nie nadaje się do ponowienia. */
	public const FAILED = 'failed';

	/** Zapis nie ma aktywnego cyklu domenowego do zwolnienia. */
	public const NOT_OWNED = 'not_owned';

	public function __construct(
		public readonly string $status,
		public readonly ?int $registrationId = null,
		public readonly ?string $reason = null
	) {}

	public function ok(): bool {
		return in_array( $this->status, array( self::DONE, self::REPLAYED ), true );
	}
}
