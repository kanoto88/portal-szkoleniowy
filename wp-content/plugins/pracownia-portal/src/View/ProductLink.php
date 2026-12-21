<?php
/**
 * Produkty WooCommerce są ukryte (sprzedajemy terminy i kursy), więc link do produktu (koszyk, mini-koszyk,
 * zamówienie) prowadzi do terminu albo szkolenia, a sama strona produktu przekierowuje tam.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\ProductService;

final class ProductLink {

	public static function register(): void {
		add_filter( 'post_type_link', array( self::class, 'link' ), 20, 2 );
		add_action( 'template_redirect', array( self::class, 'redirect' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( self::class, 'already_in_cart' ), 100, 2 );
	}

	/**
	 * Przycisk zakupu to link /zamowienie/?add-to-cart=ID. Ponowne kliknięcie, odświeżenie zamówienia albo powrót
	 * dodawały komunikat „Nie możesz dodać kolejnej sztuki…”, który WooCommerce trzymał w sesji i pokazywał później.
	 * Gdy produkt (sprzedawany pojedynczo) już jest w koszyku, po prostu nic nie dodajemy, bez komunikatu.
	 */
	public static function already_in_cart( bool $ok, int $productId ): bool {
		if ( ! $ok || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $ok;
		}
		$product = wc_get_product( $productId );
		if ( ! $product || ! $product->is_sold_individually() ) {
			return $ok;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) ( $item['product_id'] ?? 0 ) === $productId ) {
				return false;
			}
		}
		return $ok;
	}

	public static function link( string $url, \WP_Post $post ): string {
		if ( 'product' !== $post->post_type ) {
			return $url;
		}
		return self::target( (int) $post->ID ) ?? $url;
	}

	public static function redirect(): void {
		if ( ! is_singular( 'product' ) ) {
			return;
		}
		$to = self::target( (int) get_queried_object_id() );
		if ( null !== $to ) {
			wp_safe_redirect( $to, 302 );
			exit;
		}
	}

	public static function target( int $productId ): ?string {
		foreach ( array( ProductService::EVENT_LINK, ProductService::TRAINING_LINK ) as $key ) {
			$id = (int) get_post_meta( $productId, $key, true );
			if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
				$url = get_permalink( $id );
				return is_string( $url ) ? $url : null;
			}
		}
		return null;
	}
}
