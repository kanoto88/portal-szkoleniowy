<?php
/**
 * Właściciel miejsca: dokładnie jeden wykonawca zmiany stanu. Punkt 2 §10.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

final class SeatOwner {

	/** Redukcję i przywrócenie stanu wykonuje WooCommerce. */
	public const WC_ORDER = 'wc_order';

	/** Zmianę stanu wykonuje DomainStockService pod blokadą terminu. */
	public const DOMAIN = 'domain';

	/** @return list<string> */
	public static function all(): array {
		return array( self::WC_ORDER, self::DOMAIN );
	}
}
