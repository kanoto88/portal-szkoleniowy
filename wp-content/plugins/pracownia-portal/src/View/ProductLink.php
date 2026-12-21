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
