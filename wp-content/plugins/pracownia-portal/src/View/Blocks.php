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
				),
				'render_callback' => static function ( array $attrs ): string {
					$events = array();
					foreach ( EventQuery::upcoming( (int) ( $attrs['limit'] ?? 6 ), (int) ( $attrs['trainingId'] ?? 0 ) ) as $id ) {
						$e = EventData::load( $id );
						if ( null !== $e ) {
							$events[] = $e;
						}
					}
					return '<div class="psz-event-list-wrap">' . EventViews::cards( $events ) . '</div>';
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
