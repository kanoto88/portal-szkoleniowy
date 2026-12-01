<?php
/**
 * Dynamiczne bloki widoków terminu. Punkt 3 §21.3. Renderują po stronie serwera i nie pozwalają
 * zmienić ceny, stanu miejsc ani uprawnień przez treść bloku (atrybuty to tylko limit i filtr listy).
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\PostTypes;

final class Blocks {

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_blocks' ) );
		add_action( 'template_redirect', array( self::class, 'no_cache_on_event' ) );
	}

	public static function register_blocks(): void {
		$single = array(
			'event-summary'  => 'summary',
			'event-sessions' => 'sessions',
			'event-program'  => 'program',
			'event-trainers' => 'trainers',
			'event-practical' => 'practical',
		);
		foreach ( $single as $name => $method ) {
			register_block_type(
				'pracownia/' . $name,
				array(
					'api_version'     => 3,
					'uses_context'    => array( 'postId' ),
					'render_callback' => static function ( array $attrs, string $content, \WP_Block $block ) use ( $method ): string {
						$id = (int) ( $block->context['postId'] ?? get_the_ID() );
						$e  = $id > 0 && PostTypes::EVENT === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? EventData::load( $id ) : null;
						return null === $e ? '' : EventViews::$method( $e );
					},
				)
			);
		}

		register_block_type(
			'pracownia/event-list',
			array(
				'api_version'     => 3,
				'attributes'      => array(
					'limit'      => array( 'type' => 'integer', 'default' => 6 ),
					'trainingId' => array( 'type' => 'integer', 'default' => 0 ),
					'paged'      => array( 'type' => 'boolean', 'default' => false ),
				),
				'render_callback' => static function ( array $attrs ): string {
					$limit = max( 1, min( 50, (int) ( $attrs['limit'] ?? 6 ) ) ); // < max zapytania (100), by zmieścić element kontrolny następnej strony
					$page  = ! empty( $attrs['paged'] ) ? max( 1, (int) ( $_GET['strona'] ?? 1 ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					// Pobieramy o jeden więcej, by wiedzieć, czy jest następna strona.
					$ids   = EventQuery::upcoming( $limit + 1, (int) ( $attrs['trainingId'] ?? 0 ), ( $page - 1 ) * $limit );
					$more  = count( $ids ) > $limit;
					$ids   = array_slice( $ids, 0, $limit );
					$events = array();
					foreach ( $ids as $id ) {
						$e = EventData::load( $id );
						if ( null !== $e ) {
							$events[] = $e;
						}
					}
					$nav = '';
					if ( ! empty( $attrs['paged'] ) && ( $page > 1 || $more ) ) {
						$base = remove_query_arg( 'strona' );
						$nav  = '<nav class="psz-pagination" aria-label="Strony listy terminów">'
							. ( $page > 1 ? '<a rel="prev" href="' . esc_url( 2 === $page ? $base : add_query_arg( 'strona', $page - 1, $base ) ) . '">← Wcześniejsze terminy</a>' : '' )
							. ( $more ? '<a rel="next" href="' . esc_url( add_query_arg( 'strona', $page + 1, $base ) ) . '">Późniejsze terminy →</a>' : '' )
							. '</nav>';
					}
					return '<div class="psz-event-list-wrap">' . EventViews::cards( $events ) . $nav . '</div>';
				},
			)
		);
	}

	/** Strona z liczbą miejsc nie może być cachowana dłużej niż stan sprzedaży (Punkt 3 §24, v1.5 A5). */
	public static function no_cache_on_event(): void {
		if ( is_singular( PostTypes::EVENT ) || is_post_type_archive( PostTypes::EVENT ) || is_front_page() ) {
			nocache_headers();
		}
	}
}
