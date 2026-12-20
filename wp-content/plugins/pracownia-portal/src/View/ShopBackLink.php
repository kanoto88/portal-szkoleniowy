<?php
/**
 * Link „Wróć” nad zamówieniem: prowadzi do terminu (albo kursu) z koszyka zamiast do koszyka.
 * Szablon ma stały link do /koszyk/; podmieniamy go przy renderowaniu, bo zapisana w bazie kopia szablonu przykrywa plik.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\ProductService;

final class ShopBackLink {

	public static function register(): void {
		add_filter( 'render_block', array( self::class, 'filter' ), 10, 2 );
	}

	/** @param array<string,mixed> $block */
	public static function filter( string $html, array $block ): string {
		if ( false === strpos( $html, 'psz-shop-back' ) || 'core/paragraph' !== ( $block['blockName'] ?? '' ) ) {
			return $html;
		}
		list( $url, $label ) = self::target();
		return (string) preg_replace( '/<a\b[^>]*>.*?<\/a>/s', '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>', $html, 1 );
	}

	/** @return array{0:string,1:string} adres i tekst linku */
	public static function target(): array {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				$product = (int) ( $item['product_id'] ?? 0 );
				$event   = (int) get_post_meta( $product, ProductService::EVENT_LINK, true );
				if ( $event > 0 && 'publish' === get_post_status( $event ) ) {
					return array( (string) get_permalink( $event ), '← Wróć do terminu' );
				}
				$training = (int) get_post_meta( $product, ProductService::TRAINING_LINK, true );
				if ( $training > 0 && 'publish' === get_post_status( $training ) ) {
					return array( (string) get_permalink( $training ), '← Wróć do kursu' );
				}
			}
		}
		return array( home_url( '/szkolenia/' ), '← Wróć do szkoleń' );
	}
}
