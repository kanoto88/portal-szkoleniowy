<?php
/**
 * Możliwość zakupu ukrytego produktu terminu lub kursu. Punkt 2 §6, §9.
 *
 * Produkt jest opublikowany w WooCommerce, żeby portal mógł dodać go do koszyka, więc sam
 * `catalog_visibility` nie zamyka zakupu po znanym id. Produkt terminu jest kupowalny tylko
 * dla opublikowanego terminu w oknie sprzedaży i ze statusem `normal`; produkt kursu tylko
 * dla opublikowanego szkolenia. WooCommerce sprawdza `is_purchasable()` przy dodawaniu do koszyka
 * i przy walidacji zamówienia, więc ten filtr działa także przy checkout.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Domain\EventRules;

final class PurchaseGuard {

	public static function register(): void {
		add_filter( 'woocommerce_is_purchasable', array( self::class, 'filter' ), 20, 2 );
	}

	/** @param mixed $purchasable @param mixed $product @return mixed */
	public static function filter( $purchasable, $product ) {
		if ( ! $purchasable || ! $product instanceof \WC_Product ) {
			return $purchasable;
		}
		$id      = $product->get_id();
		$eventId = (int) get_post_meta( $id, ProductService::EVENT_LINK, true );
		if ( $eventId > 0 ) {
			return self::eventSaleOpen( $eventId, $id );
		}
		$trainingId = (int) get_post_meta( $id, ProductService::TRAINING_LINK, true );
		if ( $trainingId > 0 ) {
			return PostTypes::TRAINING === get_post_type( $trainingId )
				&& 'publish' === get_post_status( $trainingId )
				&& (int) get_post_meta( $trainingId, Fields::PREFIX . 'course_product_id', true ) === $id;
		}
		return $purchasable;
	}

	private static function eventSaleOpen( int $eventId, int $productId ): bool {
		if ( PostTypes::EVENT !== get_post_type( $eventId ) || 'publish' !== get_post_status( $eventId ) ) {
			return false;
		}
		$event = Fields::read( $eventId, Fields::EVENT );
		if ( (int) ( $event['product_id'] ?? 0 ) !== $productId ) {
			return false;
		}
		$start = $event['sale_start_utc'];
		$end   = $event['sale_end_utc'];
		// Niepoprawna zapisana data nie zdejmuje ograniczenia: sprzedaż pozostaje zamknięta.
		if ( ( null !== $start && ! $start instanceof DateTimeImmutable ) || ( null !== $end && ! $end instanceof DateTimeImmutable ) ) {
			return false;
		}
		return EventRules::isSaleOpen( (string) ( $event['domain_status'] ?? '' ), $start, $end, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
	}
}
