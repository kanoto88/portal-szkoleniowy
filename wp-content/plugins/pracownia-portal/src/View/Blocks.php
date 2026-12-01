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
		add_action( 'init', array( self::class, 'register_catalog_blocks' ) );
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

	/** Bloki szkolenia, katalogu i prowadzących (Punkt 3 §7, §9, §11). */
	public static function register_catalog_blocks(): void {
		$training = array(
			'training-summary'  => static fn( array $t ): string => TrainingViews::summary( $t ),
			'training-body'     => static fn( array $t ): string => TrainingViews::body( $t ),
			'training-trainers' => static fn( array $t ): string => EventViews::trainers( array( 'trainers' => $t['trainers'] ) ),
			'training-offer'    => static fn( array $t ): string => TrainingViews::offer( $t ),
		);
		foreach ( $training as $name => $render ) {
			register_block_type(
				'pracownia/' . $name,
				array(
					'api_version'     => 3,
					'uses_context'    => array( 'postId' ),
					'render_callback' => static function ( array $attrs, string $content, \WP_Block $block ) use ( $render ): string {
						$t = TrainingData::load( (int) ( $block->context['postId'] ?? get_the_ID() ) );
						return null === $t ? '' : $render( $t );
					},
				)
			);
		}

		$trainer = array(
			'trainer-profile'   => static fn( array $t ): string => TrainingViews::trainerProfile( $t ),
			'trainer-trainings' => static fn( array $t ): string => TrainingViews::trainerTrainings( self::trainings( TrainerData::trainingIds( (int) $t['id'] ) ) ),
			'trainer-events'    => static fn( array $t ): string => TrainingViews::trainerEvents( self::events( TrainerData::upcomingEventIds( (int) $t['id'] ) ) ),
		);
		foreach ( $trainer as $name => $render ) {
			register_block_type(
				'pracownia/' . $name,
				array(
					'api_version'     => 3,
					'uses_context'    => array( 'postId' ),
					'render_callback' => static function ( array $attrs, string $content, \WP_Block $block ) use ( $render ): string {
						$t = TrainerData::load( (int) ( $block->context['postId'] ?? get_the_ID() ) );
						return null === $t ? '' : $render( $t );
					},
				)
			);
		}

		register_block_type(
			'pracownia/trainer-list',
			array(
				'api_version'     => 3,
				'attributes'      => array( 'limit' => array( 'type' => 'integer', 'default' => 100 ) ),
				'render_callback' => static function ( array $attrs ): string {
					$out = array();
					foreach ( TrainingQuery::trainers( (int) ( $attrs['limit'] ?? 100 ) ) as $id ) {
						$t = TrainerData::load( $id );
						if ( null !== $t ) {
							$out[] = $t;
						}
					}
					return '<div class="psz-trainer-grid">' . TrainingViews::trainerGrid( $out ) . '</div>';
				},
			)
		);

		register_block_type(
			'pracownia/training-list',
			array(
				'api_version'     => 3,
				'attributes'      => array(
					'limit' => array( 'type' => 'integer', 'default' => 12 ),
					'model' => array( 'type' => 'string', 'default' => '' ),
					'paged' => array( 'type' => 'boolean', 'default' => false ),
				),
				'render_callback' => static function ( array $attrs ): string {
					$paged = ! empty( $attrs['paged'] );
					$limit = max( 1, min( 50, (int) ( $attrs['limit'] ?? 12 ) ) );
					$q     = '';
					$model = in_array( (string) ( $attrs['model'] ?? '' ), TrainingQuery::MODELS, true ) ? (string) $attrs['model'] : '';
					$page  = 1;
					if ( $paged ) { // phpcs:disable WordPress.Security.NonceVerification.Recommended
						$q     = isset( $_GET['szukaj'] ) && is_scalar( $_GET['szukaj'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['szukaj'] ) ) : '';
						$rodz  = isset( $_GET['rodzaj'] ) && is_scalar( $_GET['rodzaj'] ) ? sanitize_key( (string) $_GET['rodzaj'] ) : '';
						$model = in_array( $rodz, TrainingQuery::MODELS, true ) ? $rodz : $model;
						$page  = isset( $_GET['strona'] ) ? max( 1, (int) $_GET['strona'] ) : 1;
					} // phpcs:enable
					$res   = TrainingQuery::search( $q, $model, $page, $limit );
					$items = self::trainings( $res['ids'] );
					$html  = $paged ? TrainingViews::filters( $q, $model, $res['total'] ) : '';
					$html .= TrainingViews::cards( $items );
					if ( $paged && ( $res['total'] > $page * $limit || $page > 1 ) ) {
						$base  = remove_query_arg( 'strona' );
						$html .= '<nav class="psz-pagination" aria-label="Strony katalogu">'
							. ( $page > 1 ? '<a rel="prev" href="' . esc_url( 2 === $page ? $base : add_query_arg( 'strona', $page - 1, $base ) ) . '">← Poprzednie</a>' : '' )
							. ( $res['total'] > $page * $limit ? '<a rel="next" href="' . esc_url( add_query_arg( 'strona', $page + 1, $base ) ) . '">Następne →</a>' : '' )
							. '</nav>';
					}
					return '<div class="psz-training-list-wrap">' . $html . '</div>';
				},
			)
		);
	}

	/** @param list<int> $ids @return list<array<string,mixed>> */
	private static function trainings( array $ids ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$t = TrainingData::load( $id );
			if ( null !== $t ) {
				$out[] = $t;
			}
		}
		return $out;
	}

	/** @param list<int> $ids @return list<array<string,mixed>> */
	private static function events( array $ids ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$e = EventData::load( $id );
			if ( null !== $e ) {
				$out[] = $e;
			}
		}
		return $out;
	}

	/** Strona z liczbą miejsc nie może być cachowana dłużej niż stan sprzedaży (Punkt 3 §24, v1.5 A5). */
	public static function no_cache_on_event(): void {
		if ( is_singular( array( PostTypes::EVENT, PostTypes::TRAINING, PostTypes::TRAINER ) ) || is_post_type_archive( array( PostTypes::EVENT, PostTypes::TRAINING, PostTypes::TRAINER ) ) || is_front_page() ) {
			nocache_headers();
		}
	}
}
