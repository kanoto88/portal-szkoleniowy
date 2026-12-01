<?php
/**
 * Zapytania katalogu szkoleń i prowadzących. Punkt 3 §7.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\PostTypes;

final class TrainingQuery {

	public const MODELS = array( 'scheduled', 'self_paced' );

	/** Parametr adresu => taksonomia (Punkt 3 §7.2). */
	public const TAXONOMIES = array(
		'temat'  => 'psz_topic',
		'format' => 'psz_format',
		'grupa'  => 'psz_audience',
		'poziom' => 'psz_level',
	);

	/**
	 * @param string               $model   ''|scheduled|self_paced
	 * @param array<string,string> $filters klucze: temat, format, grupa, poziom (slugi terminów), miasto (nazwa)
	 * @return array{ids:list<int>,total:int}
	 */
	public static function search( string $q = '', string $model = '', int $page = 1, int $perPage = 12, array $filters = array() ): array {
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
		$tax = array();
		foreach ( self::TAXONOMIES as $param => $taxonomy ) {
			if ( '' !== (string) ( $filters[ $param ] ?? '' ) ) {
				$tax[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => array( (string) $filters[ $param ] ) );
			}
		}
		if ( array() !== $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( '' !== (string) ( $filters['miasto'] ?? '' ) ) {
			// Szkolenia mające nadchodzący termin w tym mieście; brak takich = brak wyników.
			$ids              = EventQuery::trainingIds( array( 'city' => (string) $filters['miasto'] ) );
			$args['post__in'] = array() === $ids ? array( 0 ) : $ids;
		}
		$query = new \WP_Query( $args );
		return array( 'ids' => array_map( 'intval', $query->posts ), 'total' => (int) $query->found_posts );
	}

	/**
	 * Opcje filtrów: tylko terminy przypisane do opublikowanych szkoleń.
	 *
	 * @return array<string,list<array{slug:string,name:string}>> klucz = parametr adresu
	 */
	public static function filterOptions(): array {
		$out = array();
		foreach ( self::TAXONOMIES as $param => $taxonomy ) {
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true, 'orderby' => 'name' ) );
			$list  = array();
			foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
				$list[] = array( 'slug' => (string) $t->slug, 'name' => (string) $t->name );
			}
			$out[ $param ] = $list;
		}
		return $out;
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

	/**
	 * Szkolenia wskazane do hero (opublikowane, z flagą), wg kolejności z pola, potem alfabetycznie.
	 *
	 * @return list<int>
	 */
	public static function hero( int $limit = 4 ): array {
		$ids   = get_posts(
			array(
				'post_type'        => PostTypes::TRAINING,
				'post_status'      => 'publish',
				'fields'           => 'ids',
				'numberposts'      => 100,
				'meta_key'         => \Pracownia\Portal\Admin\HeroBox::META_FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'suppress_filters' => false,
			)
		);
		$items = array();
		foreach ( $ids as $id ) {
			$order   = (int) get_post_meta( (int) $id, \Pracownia\Portal\Admin\HeroBox::META_ORDER, true );
			$items[] = array( (int) $id, $order > 0 ? $order : 999, mb_strtolower( get_the_title( (int) $id ) ) );
		}
		usort( $items, static fn( array $a, array $b ): int => array( $a[1], $a[2], $a[0] ) <=> array( $b[1], $b[2], $b[0] ) );
		return array_slice( array_column( $items, 0 ), 0, max( 1, min( \Pracownia\Portal\Admin\HeroBox::MAX_SLIDES, $limit ) ) );
	}
}
