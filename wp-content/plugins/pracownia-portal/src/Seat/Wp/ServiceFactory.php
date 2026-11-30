<?php
/**
 * Składa DomainStockService z implementacjami WordPress/WooCommerce.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat\Wp;

use Closure;
use Pracownia\Portal\Seat\DomainStockService;

final class ServiceFactory {

	/**
	 * @param Closure(int): int $productIdForEvent mapowanie `event_id` na produkt WooCommerce
	 */
	public static function create( Closure $productIdForEvent, int $lockTimeoutSeconds = 5 ): DomainStockService {
		return new DomainStockService(
			new WpdbEventLog(),
			new MysqlEventLock( $lockTimeoutSeconds ),
			new WooStockGateway( $productIdForEvent ),
			new WpdbSeatStore()
		);
	}
}
