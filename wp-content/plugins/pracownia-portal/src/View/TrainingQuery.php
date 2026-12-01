<?php
/**
 * Zapytania katalogu szkoleń i prowadzących. Punkt 3 §7.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\PostTypes;

final class TrainingQuery {

	public const MODELS = array( 'scheduled', 'self_paced' );

	/**
	 * @param string $model ''|scheduled|self_paced
	 * @return array{ids:list<int>,total:int}
	 */
	public static function search( string $q = '', string $model = '', int $page = 1, int $perPage = 12 ): array {
		$args = array(
			'post_type'              => PostTypes::TRAINING,
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'posts_per_page'         => max( 1, min( 50, $perPage ) ),
			'paged'                  => max( 1, $page ),
			'no_found_rows'          => false,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		);
		if ( '' !== trim( $q ) ) {
			$args['s'] = trim( $q );
		}
		if ( in_array( $model, self::MODELS, true ) ) {
			$args['meta_query'] = array( array( 'key' => 'psz_delivery_model', 'value' => $model ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
		$query = new \WP_Query( $args );
		return array( 'ids' => array_map( 'intval', $query->posts ), 'total' => (int) $query->found_posts );
	}

	/** @return list<int> opublikowani prowadzący, alfabetycznie */
	public static function trainers( int $limit = 100 ): array {
		$ids = get_posts(
			array(
				'post_type'        => PostTypes::TRAINER,
				'post_status'      => 'publish',
				'fields'           => 'ids',
				'orderby'          => 'title',
				'order'            => 'ASC',
				'numberposts'      => max( 1, min( 100, $limit ) ),
				'suppress_filters' => false,
			)
		);
		return array_map( 'intval', $ids );
	}
}
