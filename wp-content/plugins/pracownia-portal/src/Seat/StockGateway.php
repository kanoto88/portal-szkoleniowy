<?php
/**
 * Port stanu sprzedażowego terminu: stan produktu i held stock WooCommerce.
 * Implementacja używa publicznych operacji WooCommerce (Punkt 2 §9, §12, §32).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat;

interface StockGateway {

	public function productStock( int $eventId ): int;

	/** Aktywne blokady checkoutu (held stock). Nie są zapisywane do stanu produktu. */
	public function activeHolds( int $eventId ): int;

	/** @return int stan produktu po zmniejszeniu */
	public function decrease( int $eventId, int $quantity ): int;

	/** @return int stan produktu po zwiększeniu */
	public function increase( int $eventId, int $quantity ): int;
}
