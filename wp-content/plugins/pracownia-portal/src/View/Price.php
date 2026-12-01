<?php
/**
 * Cena pokazywana na stronach publicznych: brutto, liczona przez WooCommerce, tak jak w kasie.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

final class Price {

	public static function gross( \WC_Product $product ): float {
		$regular = (float) $product->get_regular_price();
		if ( function_exists( 'wc_get_price_including_tax' ) ) {
			return (float) wc_get_price_including_tax( $product, array( 'qty' => 1, 'price' => $regular ) );
		}
		return $regular;
	}

	/** Sformatowana cena brutto albo pusty tekst, gdy produkt nie ma ceny. */
	public static function html( ?\WC_Product $product ): string {
		if ( null === $product || '' === (string) $product->get_regular_price() ) {
			return '';
		}
		return wc_price( self::gross( $product ) );
	}
}
