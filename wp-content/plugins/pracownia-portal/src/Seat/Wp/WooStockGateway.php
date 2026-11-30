<?php
/**
 * Stan sprzedażowy terminu z WooCommerce (Punkt 2 §9, §11, §12).
 *
 * - zmiana stanu: publiczna funkcja `wc_update_product_stock()`;
 * - held stock: `ReserveStock::get_reserved_stock()`;
 * - odczyt stanu: bezpośrednio z meta `_stock` produktu, żeby pod blokadą nie trafić na pamięć podręczną obiektu.
 *
 * Mapowanie terminu na produkt dostarcza wywołujący (`$productIdForEvent`), bo pole `product_id` terminu
 * (§6) powstanie razem z typem treści `psz_event`.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat\Wp;

use Closure;
use Pracownia\Portal\Seat\StockGateway;

final class WooStockGateway implements StockGateway {

	/** @param Closure(int): int $productIdForEvent */
	public function __construct( private readonly Closure $productIdForEvent ) {}

	private function productId( int $eventId ): int {
		$id = (int) ( $this->productIdForEvent )( $eventId );
		if ( $id <= 0 ) {
			throw new \RuntimeException( "Termin {$eventId} nie ma produktu WooCommerce." );
		}
		return $id;
	}

	public function productStock( int $eventId ): int {
		global $wpdb;

		$value = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock'", $this->productId( $eventId ) ) );
		if ( null === $value ) {
			throw new \RuntimeException( "Produkt terminu {$eventId} nie zarządza stanem magazynowym." );
		}
		return (int) $value;
	}

	public function activeHolds( int $eventId ): int {
		$product = wc_get_product( $this->productId( $eventId ) );
		if ( ! $product ) {
			throw new \RuntimeException( "Brak produktu terminu {$eventId}." );
		}
		if ( ! class_exists( \Automattic\WooCommerce\Checkout\Helpers\ReserveStock::class ) ) {
			throw new \RuntimeException( 'Brak klasy ReserveStock: niewspierana wersja WooCommerce.' );
		}
		global $wpdb;

		// get_reserved_stock() nie sprawdza błędów bazy: nieudane zapytanie wyglądałoby jak „brak blokad”.
		// flush() zeruje last_error, a zapytanie jest jedyne w tej metodzie, więc po nim błąd jest jednoznaczny.
		$wpdb->flush();
		$holds = (int) ( new \Automattic\WooCommerce\Checkout\Helpers\ReserveStock() )->get_reserved_stock( $product, 0 );
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'Błąd odczytu held stock: ' . $wpdb->last_error );
		}
		return $holds;
	}

	public function decrease( int $eventId, int $quantity ): int {
		return $this->change( $eventId, $quantity, 'decrease' );
	}

	public function increase( int $eventId, int $quantity ): int {
		return $this->change( $eventId, $quantity, 'increase' );
	}

	/**
	 * `wc_update_product_stock()` zwraca policzony stan i nie zgłasza błędu nieudanego UPDATE-u, więc sam wynik
	 * nie potwierdza zmiany. Pod blokadą terminu porównujemy stan zapisany w bazie przed i po operacji:
	 * stan bez zmiany oznacza, że mutacja nie została utrwalona, i kończy operację wyjątkiem (serwis zostawia
	 * wtedy zdarzenie do uzgodnienia zamiast raportować sukces). Zbieg okoliczności, w którym równoległa operacja
	 * WooCommerce dokładnie zniweluje naszą zmianę w tej samej chwili, daje fałszywy alarm, nie fałszywy sukces.
	 */
	private function change( int $eventId, int $quantity, string $operation ): int {
		$product = wc_get_product( $this->productId( $eventId ) );
		if ( ! $product ) {
			throw new \RuntimeException( "Brak produktu terminu {$eventId}." );
		}

		$before = $this->productStock( $eventId );
		$new    = wc_update_product_stock( $product, $quantity, $operation );
		if ( false === $new || null === $new ) {
			throw new \RuntimeException( "wc_update_product_stock({$operation}) nie zwróciło nowego stanu." );
		}

		$after = $this->productStock( $eventId );
		if ( $after === $before ) {
			throw new \RuntimeException( "wc_update_product_stock({$operation}) nie zmieniło stanu zapisanego w bazie (stan {$before})." );
		}
		return $after;
	}
}
