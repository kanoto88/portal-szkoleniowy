<?php
/**
 * Ukryte produkty WooCommerce terminu i kursu. Punkt 2 §9.
 *
 * Termin `scheduled`: jeden produkt prosty, zarządzanie stanem, stan początkowy = capacity_total,
 * sprzedaż pojedyncza, ukryty w katalogu. Kurs `self_paced`: jeden produkt prosty bez stanu.
 * Powiązanie jest dwustronne (`psz_product_id` / `psz_course_product_id` w treści i `_psz_event_id`
 * / `_psz_training_id` w produkcie), dzięki czemu przerwana operacja nie zostawia drugiego produktu.
 * Stan produktu po utworzeniu zmienia wyłącznie serwis miejsc (§12), nie ta klasa.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

use RuntimeException;
use Pracownia\Portal\Seat\EventLock;
use WC_Product_Simple;

final class ProductService {

	public const EVENT_LINK    = '_psz_event_id';
	public const TRAINING_LINK = '_psz_training_id';

	public function __construct( private readonly EventLock $lock ) {}

	/**
	 * @param string $price cena jako tekst `123` lub `123.45` (źródłem prawdy jest produkt, §2)
	 * @return int id produktu; wywołanie jest idempotentne
	 */
	public function ensureForEvent( int $eventId, string $price ): int {
		if ( PostTypes::EVENT !== get_post_type( $eventId ) ) {
			throw new RuntimeException( 'To nie jest termin.' );
		}
		self::assertPrice( $price );
		$capacity = (int) get_post_meta( $eventId, Fields::PREFIX . 'capacity_total', true );
		if ( $capacity < 1 ) {
			throw new RuntimeException( 'Termin wymaga pojemności większej od zera.' );
		}

		if ( ! $this->lock->acquire( $eventId ) ) {
			throw new RuntimeException( 'Nie udało się uzyskać blokady terminu.' );
		}
		try {
			$existing = $this->existing( $eventId, self::EVENT_LINK, Fields::PREFIX . 'product_id' );
			$label = (string) get_post_meta( $eventId, Fields::PREFIX . 'invoice_label', true );
			$name  = '' !== $label ? $label : get_the_title( $eventId );
			if ( $existing > 0 ) {
				$this->syncDetails( $existing, $name, $price );
				return $existing;
			}

			$product = $this->newProduct( $name, $price );
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $capacity );
			$product->set_backorders( 'no' );
			$product->update_meta_data( self::EVENT_LINK, $eventId );
			$id = $this->save( $product );

			update_post_meta( $eventId, Fields::PREFIX . 'product_id', $id );
			return $id;
		} finally {
			$this->lock->release( $eventId );
		}
	}

	/** Produkt kursu `self_paced`: bez stanu magazynowego i held stock. */
	public function ensureForCourse( int $trainingId, string $price ): int {
		if ( PostTypes::TRAINING !== get_post_type( $trainingId ) ) {
			throw new RuntimeException( 'To nie jest szkolenie.' );
		}
		if ( 'self_paced' !== get_post_meta( $trainingId, Fields::PREFIX . 'delivery_model', true ) ) {
			throw new RuntimeException( 'Produkt kursu dotyczy wyłącznie szkolenia self_paced.' );
		}
		self::assertPrice( $price );

		// Blokada po id szkolenia z przesunięciem poza zakres id terminów nie jest potrzebna:
		// ta sama blokada GET_LOCK dla id wpisu, bo id wpisów szkoleń i terminów są rozłączne.
		if ( ! $this->lock->acquire( $trainingId ) ) {
			throw new RuntimeException( 'Nie udało się uzyskać blokady szkolenia.' );
		}
		try {
			$existing = $this->existing( $trainingId, self::TRAINING_LINK, Fields::PREFIX . 'course_product_id' );
			$label = (string) get_post_meta( $trainingId, Fields::PREFIX . 'course_invoice_label', true );
			$name  = '' !== $label ? $label : get_the_title( $trainingId );
			if ( $existing > 0 ) {
				$this->syncDetails( $existing, $name, $price );
				return $existing;
			}
			$product = $this->newProduct( $name, $price );
			$product->set_manage_stock( false );
			$product->update_meta_data( self::TRAINING_LINK, $trainingId );
			$id = $this->save( $product );

			update_post_meta( $trainingId, Fields::PREFIX . 'course_product_id', $id );
			return $id;
		} finally {
			$this->lock->release( $trainingId );
		}
	}

	/**
	 * Nazwa i cena dla nowych zakupów podążają za terminem (§6, §9). Zmieniamy wyłącznie te dwa pola:
	 * stan zostaje, a pozycje istniejących zamówień mają własną kopię nazwy i ceny.
	 */
	private function syncDetails( int $productId, string $name, string $price ): void {
		$product = wc_get_product( $productId );
		if ( ! $product ) {
			throw new RuntimeException( 'Powiązany produkt nie istnieje.' );
		}
		$changed = false;
		if ( $product->get_name() !== $name ) {
			$product->set_name( $name );
			$changed = true;
		}
		if ( abs( (float) $product->get_regular_price() - (float) $price ) >= 0.005 ) {
			$product->set_regular_price( $price );
			$changed = true;
		}
		if ( $changed ) {
			$this->save( $product );
		}
	}

	private function newProduct( string $name, string $price ): WC_Product_Simple {
		$p = new WC_Product_Simple();
		$p->set_name( $name );
		$p->set_status( 'publish' );
		$p->set_catalog_visibility( 'hidden' );
		$p->set_virtual( true );
		$p->set_sold_individually( true );
		$p->set_regular_price( $price );
		return $p;
	}

	private function save( \WC_Product $product ): int {
		$id = (int) $product->save();
		if ( $id < 1 ) {
			throw new RuntimeException( 'Nie udało się zapisać produktu.' );
		}
		return $id;
	}

	/**
	 * Istniejący produkt: z meta wpisu, a gdy go brak (przerwana operacja), z odwrotnego powiązania.
	 * Przywraca brakujące powiązanie we wpisie.
	 */
	private function existing( int $postId, string $linkKey, string $postMetaKey ): int {
		$id = (int) get_post_meta( $postId, $postMetaKey, true );
		if ( $id > 0 && 'product' === get_post_type( $id ) && (int) get_post_meta( $id, $linkKey, true ) === $postId ) {
			return $id;
		}
		$found = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 2,
				'meta_key'       => $linkKey, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $postId, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( count( $found ) > 1 ) {
			throw new RuntimeException( 'Do jednego wpisu przypisano więcej niż jeden produkt; wymagana diagnostyka.' );
		}
		if ( 1 === count( $found ) ) {
			update_post_meta( $postId, $postMetaKey, (int) $found[0] );
			return (int) $found[0];
		}
		return 0;
	}

	private static function assertPrice( string $price ): void {
		if ( 1 !== preg_match( '/^\d+(\.\d{1,2})?$/', $price ) ) {
			throw new RuntimeException( 'Cena musi mieć postać 123 lub 123.45.' );
		}
	}
}
