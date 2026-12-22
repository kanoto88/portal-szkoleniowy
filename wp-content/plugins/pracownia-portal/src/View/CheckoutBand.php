<?php
/**
 * Strona zamówienia w wariancie I (makieta Zamowienie-I): czarny pas ze szkoleniem i ceną zamiast nagłówka „Zamówienie”.
 * Zamieniamy tytuł przy renderowaniu, bo zapisana w bazie kopia szablonu przykrywa plik motywu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\ProductService;

final class CheckoutBand {

	public static function register(): void {
		add_filter( 'render_block_core/post-title', array( self::class, 'title' ), 10, 1 );
	}

	public static function title( string $html ): string {
		if ( is_admin() || ! function_exists( 'is_checkout' ) || ! is_checkout() || ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $html;
		}
		$item = self::item();
		if ( null === $item ) {
			return $html;
		}
		$count = (int) WC()->cart->get_cart_contents_count();
		$msg   = \Pracownia\Portal\Content\CartSingleItem::pull_message();
		return ( '' !== $msg ? '<p class="psz-checkout-replaced" role="status">' . esc_html( $msg ) . '</p>' : '' ) . self::band( $item['title'], $item['meta'], (string) WC()->cart->get_total(), 1 === $count ? '1 miejsce' : $count . ' pozycje' );
	}

	/** @return array{title:string,meta:string}|null */
	public static function item(): ?array {
		foreach ( WC()->cart->get_cart() as $line ) {
			$product = (int) ( $line['product_id'] ?? 0 );
			$event   = (int) get_post_meta( $product, ProductService::EVENT_LINK, true );
			if ( $event > 0 ) {
				$e = EventData::load( $event );
				if ( null !== $e ) {
					$where = $e['is_online'] ? 'Online' : (string) ( $e['location']['city'] ?? '' );
					$names = array_filter( array_map( static fn( array $t ): string => (string) $t['name'], (array) $e['trainers'] ) );
					$meta  = array_filter( array( (string) $e['range'], $where, array() !== $names ? 'prowadzi ' . implode( ', ', $names ) : '' ) );
					return array( 'title' => (string) $e['title'], 'meta' => implode( ' · ', $meta ) );
				}
			}
			$training = (int) get_post_meta( $product, ProductService::TRAINING_LINK, true );
			if ( $training > 0 ) {
				return array( 'title' => get_the_title( $training ), 'meta' => 'Kurs online do samodzielnej pracy' );
			}
		}
		return null;
	}

	public static function band( string $title, string $meta, string $priceHtml, string $note ): string {
		return '<section class="psz-checkout-band"><div class="psz-checkout-band__in"><div>'
			. '<p class="psz-checkout-band__eyebrow">Zamówienie</p><h1 class="psz-checkout-band__title">' . esc_html( $title ) . '</h1>'
			. ( '' !== $meta ? '<p class="psz-checkout-band__meta">' . esc_html( $meta ) . '</p>' : '' )
			. '</div><div class="psz-checkout-band__price"><p class="psz-checkout-band__amount">' . wp_kses_post( $priceHtml ) . '</p><p class="psz-checkout-band__note">brutto · ' . esc_html( $note ) . '</p></div></div></section>';
	}
}
