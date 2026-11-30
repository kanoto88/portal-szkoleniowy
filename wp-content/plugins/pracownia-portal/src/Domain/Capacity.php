<?php
/**
 * Rachunek pojemności terminu. Punkt 2 §11 i §13.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

final class Capacity {

	/**
	 * Bieżąca dostępność: saleable_now = max(0, product_stock - active_woocommerce_holds).
	 * Rekordów zapisów nie odejmuje się ponownie (§11).
	 */
	public static function saleableNow( int $productStock, int $activeHolds ): int {
		return max( 0, $productStock - $activeHolds );
	}

	/**
	 * Audyt: capacity_total = product_stock + active_wc_owned_seats + active_domain_owned_seats.
	 * Held stock nie wchodzi do równania. Ujemny stan produktu to osobny błąd krytyczny (§13).
	 * Raport nie naprawia niczego automatycznie.
	 *
	 * @return array{expected:int, difference:int, balanced:bool, negative_stock:bool}
	 */
	public static function audit( int $capacityTotal, int $productStock, int $activeWcOwnedSeats, int $activeDomainOwnedSeats ): array {
		$expected   = $productStock + $activeWcOwnedSeats + $activeDomainOwnedSeats;
		$difference = $capacityTotal - $expected;

		return array(
			'expected'       => $expected,
			'difference'     => $difference,
			'balanced'       => 0 === $difference,
			'negative_stock' => $productStock < 0,
		);
	}
}
