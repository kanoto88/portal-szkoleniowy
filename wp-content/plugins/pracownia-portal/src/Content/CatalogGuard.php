<?php
/**
 * Ukrycie produktów terminów i kursów na listach Store API. Punkt 2 §9.
 *
 * Sama widoczność `hidden` nie zamyka tej ścieżki: lista Store API zwraca takie produkty.
 * Wyłączamy je z kolekcji produktów i danych kolekcji, ale zostawiamy dostęp po id,
 * bo interfejs portalu dodaje je do koszyka właśnie przez Store API.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

final class CatalogGuard {

	private const COLLECTION_ROUTE = '#^/wc/store(/v\d+)?/products(/collection-data)?/?$#';

	private static bool $collection = false;

	public static function register(): void {
		add_filter( 'rest_pre_dispatch', array( self::class, 'on_dispatch' ), 10, 3 );
		add_action( 'pre_get_posts', array( self::class, 'exclude' ) );
	}

	/** @param mixed $result */
	public static function on_dispatch( $result, $server, $request ) {
		self::$collection = 1 === preg_match( self::COLLECTION_ROUTE, (string) $request->get_route() );
		return $result;
	}

	public static function exclude( \WP_Query $query ): void {
		if ( ! self::$collection ) {
			return;
		}
		$types = (array) $query->get( 'post_type' );
		if ( ! in_array( 'product', $types, true ) ) {
			return;
		}
		$meta   = (array) $query->get( 'meta_query' );
		$meta[] = array(
			'key'     => ProductService::EVENT_LINK,
			'compare' => 'NOT EXISTS',
		);
		$meta[] = array(
			'key'     => ProductService::TRAINING_LINK,
			'compare' => 'NOT EXISTS',
		);
		$query->set( 'meta_query', $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	}
}
