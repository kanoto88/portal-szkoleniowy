<?php
/**
 * Blokada mutacji stanu dla dokumentów ratalnych (flaga `psz_no_stock_mutation`): redukcja, przywrócenie i korekta
 * pozycji przez filtry WooCommerce. Miejscem rządzi wyłącznie `DomainStockService`; flaga utrzymuje
 * `_order_stock_reduced = false`. Filtry są potwierdzane testem integracyjnym na wersji WooCommerce z CI.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Installments;

final class InstallmentOrderStockGuard {

	public static function register(): void {
		add_filter( 'woocommerce_can_reduce_order_stock', array( self::class, 'allow' ), 99, 2 );
		add_filter( 'woocommerce_can_restore_order_stock', array( self::class, 'allow' ), 99, 2 );
		add_filter( 'woocommerce_payment_complete_reduce_order_stock', array( self::class, 'allowId' ), 99, 2 );
		add_filter( 'woocommerce_prevent_adjust_line_item_product_stock', array( self::class, 'preventItem' ), 99, 3 );
	}

	public static function isInstallmentOrder( mixed $order ): bool {
		return $order instanceof \WC_Order && 'yes' === (string) $order->get_meta( InstallmentOrderService::FLAG );
	}

	public static function allow( mixed $can, mixed $order = null ): bool {
		return self::isInstallmentOrder( $order ) ? false : (bool) $can;
	}

	public static function allowId( mixed $can, mixed $orderId = 0 ): bool {
		return self::isInstallmentOrder( wc_get_order( (int) $orderId ) ) ? false : (bool) $can;
	}

	public static function preventItem( mixed $prevent, mixed $item = null, mixed $qty = 0 ): bool {
		if ( $item instanceof \WC_Order_Item && self::isInstallmentOrder( wc_get_order( $item->get_order_id() ) ) ) {
			return true;
		}
		return (bool) $prevent;
	}
}
