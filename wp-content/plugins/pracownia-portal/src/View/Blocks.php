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
		add_filter( 'query_vars', static function ( array $vars ): array {
			$vars[] = 'psz_view';
			return $vars;
		} );
		add_action( 'template_redirect', array( self::class, 'no_cache_on_event' ) );
		MegaMenu::register();
		add_action( 'template_redirect', array( self::class, 'redirect_shop_to_events' ), 1 );
	}

	/** Strona Sklep (i archiwa produktów) nie jest używana: katalogiem są terminy. */
	public static function redirect_shop_to_events(): void {
		if ( ! function_exists( 'is_shop' ) || is_admin() ) {
			return;
		}
		if ( is_shop() || is_product_taxonomy() ) {
			$url = get_post_type_archive_link( PostTypes::EVENT );
			if ( $url ) {
				wp_safe_redirect( $url, 301 );
				exit;
			}
		}
	}

	/** Ceny na liście/hero: atrybut showPrice, a na stronie głównej zawsze ukryte (także gdy szablon w bazie go nie ma). @param array<string,mixed> $attrs */
	private static function show_price( array $attrs ): bool {
		return (bool) ( $attrs['showPrice'] ?? true ) && ! is_front_page();
	}

	public static function register_blocks(): void {
		$single = array(
			'event-summary'  => 'summary',
			'event-sessions' => 'sessions',
			'event-program'  => 'program',
			'event-trainers' => 'trainers',
			'event-faq'      => 'faq',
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
						$e  = $id > 0 && PostTypes::EVENT === get_post_type( $id ) && in_array( get_post_status( $id ), array( 'publish', \Pracownia\Portal\Content\LifecycleGuard::ARCHIVED ), true ) ? EventData::load( $id ) : null; // archiwalny termin pozostaje widoczny informacyjnie (sprzedaż blokuje SaleState)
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
					'showPrice'  => array( 'type' => 'boolean', 'default' => true ),
					'showPhoto'  => array( 'type' => 'boolean', 'default' => false ),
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
					$nav = ! empty( $attrs['paged'] ) ? self::pagination( $page, $more, 'Strony listy terminów', 'Wcześniejsze terminy', 'Późniejsze terminy' ) : '';
					return '<div class="psz-event-list-wrap">' . EventViews::cards( $events, self::show_price( $attrs ), ! empty( $attrs['showPhoto'] ) || is_front_page() ) . $nav . '</div>';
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
				'attributes'      => array(
					'limit'     => array( 'type' => 'integer', 'default' => 100 ),
					'directory' => array( 'type' => 'boolean', 'default' => false ),
				),
				'render_callback' => static function ( array $attrs ): string {
					$out = array();
					foreach ( TrainingQuery::trainers( (int) ( $attrs['limit'] ?? 100 ) ) as $id ) {
						$t = TrainerData::load( $id );
						if ( null !== $t ) {
							$out[] = $t;
						}
					}
					if ( ! empty( $attrs['directory'] ) ) {
						return TrainingViews::trainerDirectory( $out );
					}
					return '<div class="psz-trainer-grid">' . TrainingViews::trainerGrid( $out ) . '</div>';
				},
			)
		);

		register_block_type(
			'pracownia/hero-slider',
			array(
				'api_version'     => 3,
				'attributes'      => array(
					'limit'     => array( 'type' => 'integer', 'default' => 4 ),
					'showPrice' => array( 'type' => 'boolean', 'default' => true ),
				),
				'render_callback' => static function ( array $attrs ): string {
					$items = array();
					foreach ( TrainingQuery::hero( (int) ( $attrs['limit'] ?? 4 ) ) as $id ) {
						$t = TrainingData::load( $id );
						if ( null !== $t ) {
							$items[] = $t;
						}
					}
					if ( count( $items ) > 1 ) {
						wp_enqueue_script( 'pracownia-hero', plugins_url( 'assets/hero.js', PRACOWNIA_PORTAL_FILE ), array(), (string) ( filemtime( dirname( PRACOWNIA_PORTAL_FILE ) . '/assets/hero.js' ) ?: PRACOWNIA_PORTAL_VERSION ), true );
					}
					return HeroViews::slider( $items, self::show_price( $attrs ) );
				},
			)
		);

		register_block_type(
			'pracownia/megamenu',
			array(
				'api_version'     => 3,
				'render_callback' => static fn(): string => MegaMenu::render(),
			)
		);

		register_block_type(
			'pracownia/events-browser',
			array(
				'api_version'     => 3,
				'render_callback' => static fn(): string => self::render_events_browser(),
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
					'compact' => array( 'type' => 'boolean', 'default' => false ),
					'showPrice' => array( 'type' => 'boolean', 'default' => true ),
				),
				'render_callback' => static function ( array $attrs ): string {
					$paged = ! empty( $attrs['paged'] );
					$limit = max( 1, min( 50, (int) ( $attrs['limit'] ?? 12 ) ) );
					$q       = '';
					$model   = in_array( (string) ( $attrs['model'] ?? '' ), TrainingQuery::MODELS, true ) ? (string) $attrs['model'] : '';
					$page    = 1;
					$filters = array();
					$options = array();
					$cities  = array();
					if ( $paged ) { // phpcs:disable WordPress.Security.NonceVerification.Recommended
						$q     = isset( $_GET['szukaj'] ) && is_scalar( $_GET['szukaj'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['szukaj'] ) ) : '';
						$rodz  = isset( $_GET['rodzaj'] ) && is_scalar( $_GET['rodzaj'] ) ? sanitize_key( (string) $_GET['rodzaj'] ) : '';
						$model = in_array( $rodz, TrainingQuery::MODELS, true ) ? $rodz : $model;
						$page  = isset( $_GET['strona'] ) ? max( 1, (int) $_GET['strona'] ) : 1;
						$options = TrainingQuery::filterOptions();
						$cities  = EventQuery::cities();
						foreach ( array_keys( TrainingQuery::TAXONOMIES ) as $param ) {
							$slug = isset( $_GET[ $param ] ) && is_scalar( $_GET[ $param ] ) ? sanitize_title( (string) $_GET[ $param ] ) : '';
							// Przyjmujemy tylko istniejące terminy, żeby nie budować zapytań z dowolnych wartości.
							foreach ( $options[ $param ] ?? array() as $o ) {
								if ( $o['slug'] === $slug ) {
									$filters[ $param ] = $slug;
								}
							}
						}
						$city = isset( $_GET['miasto'] ) && is_scalar( $_GET['miasto'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['miasto'] ) ) : '';
						if ( in_array( $city, $cities, true ) ) {
							$filters['miasto'] = $city;
						}
					} // phpcs:enable
					// Katalog bez filtrów to „Wszystkie szkolenia” (z terminami); kursy mają osobną sekcję i zakładkę „Kursy online”.
					$only  = $paged && '' === $q && '' === $model && array() === $filters ? 'scheduled' : $model;
					$res   = TrainingQuery::search( $q, $only, $page, $limit, $filters );
					$items = self::trainings( $res['ids'] );
					if ( $paged ) {
						return self::catalog( $q, $model, $filters, $options, $cities, $page, $limit, $res['total'], $items );
					}
					if ( array() === $items && 'self_paced' === $model && ! empty( $attrs['compact'] ) ) {
						// Strona główna: bez kursów kolumna „Kursy online” znika (CSS :has), a terminy zajmują całą szerokość.
						return '<div class="psz-home-no-courses" hidden></div>';
					}
					return '<div class="psz-training-list-wrap">' . TrainingViews::cards( $items, ! empty( $attrs['compact'] ), self::show_price( $attrs ) ) . '</div>';
				},
			)
		);
	}

	/**
	 * Strona katalogu: pasek z wyszukiwarką, a bez aktywnych filtrów także tematy, najbliższe terminy,
	 * wszystkie szkolenia, kursy online i zaproszenie do kontaktu (makieta C). Z filtrami: wyniki pod paskiem.
	 *
	 * @param array<string,string>                              $filters
	 * @param array<string,list<array{slug:string,name:string}>> $options
	 * @param list<string>                                      $cities
	 * @param list<array<string,mixed>>                         $items
	 */
	private static function catalog( string $q, string $model, array $filters, array $options, array $cities, int $page, int $limit, int $total, array $items ): string {
		$base     = home_url( '/szkolenia/' );
		$discover = '' === $q && '' === $model && array() === $filters && 1 === $page;
		$h        = '<section class="psz-catalog-hero"><div class="psz-catalog__in"><h1>Czego chcesz się nauczyć?</h1>'
			. '<p class="psz-catalog-hero__lead">Szkolenia z terminami na żywo lub online oraz kursy do samodzielnej pracy.</p>'
			. TrainingViews::filterForm( $q, $model, $filters, $options, $cities ) . '</div></section>';

		if ( $discover ) {
			if ( array() !== ( $options['temat'] ?? array() ) ) {
				$h .= '<section class="psz-cat-section psz-cat-topics"><div class="psz-catalog__in"><h2>Wybierz temat</h2><ul class="psz-topic-list">';
				foreach ( $options['temat'] as $o ) {
					$h .= '<li><a class="psz-topic" href="' . esc_url( add_query_arg( 'temat', $o['slug'], $base ) ) . '"><span class="psz-topic__name">' . esc_html( $o['name'] ) . '</span><span class="psz-topic__go">Zobacz →</span></a></li>';
				}
				$h .= '</ul></div></section>';
			}
			$events = self::events( EventQuery::upcoming( 3 ) );
			if ( array() !== $events ) {
				$h .= '<section class="psz-cat-section psz-cat-events"><div class="psz-catalog__in"><div class="psz-cat-head"><h2>Najbliższe terminy</h2><a class="psz-link" href="' . esc_url( home_url( '/terminy/' ) ) . '">Cały kalendarz →</a></div>'
					. EventViews::cards( $events ) . '</div></section>';
			}
		} else {
			$h .= '<div class="psz-catalog__in">' . TrainingViews::activeFilters( $q, $model, $total, $filters, $options ) . '</div>';
		}

		$h .= '<section class="psz-cat-section psz-cat-all"><div class="psz-catalog__in">';
		$h .= $discover
			? '<div class="psz-cat-head"><h2>Wszystkie szkolenia</h2><span class="psz-results">' . esc_html( TrainingViews::countLabel( $total ) ) . '</span></div>'
			: '<h2 class="psz-sr">Wyniki</h2>';
		$h .= TrainingViews::cards( $items ) . self::pagination( $page, $total > $page * $limit, 'Strony katalogu', 'Poprzednie', 'Następne' ) . '</div></section>';

		if ( $discover ) {
			$courses = self::trainings( TrainingQuery::search( '', 'self_paced', 1, 4 )['ids'] );
			if ( array() !== $courses ) {
				$h .= '<section class="psz-cat-section psz-cat-courses"><div class="psz-catalog__in"><h2>Kursy online</h2>' . TrainingViews::cards( $courses ) . '</div></section>';
			}
			$h .= '<section class="psz-cat-section"><div class="psz-catalog__in"><div class="psz-cat-cta"><p>Nie wiesz, co wybrać?</p><a class="psz-btn" href="' . esc_url( home_url( '/kontakt/' ) ) . '">Napisz do nas →</a></div></div></section>';
		}
		return '<div class="psz-training-list-wrap psz-catalog alignfull">' . $h . '</div>';
	}

	/** Filtry listy/kalendarza terminów z adresu (tylko znane klucze i wartości). @return array<string,string> */
	private static function eventFilters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$city   = isset( $_GET['miasto'] ) && is_scalar( $_GET['miasto'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['miasto'] ) ) : '';
		$format = isset( $_GET['format'] ) && is_scalar( $_GET['format'] ) ? sanitize_key( (string) $_GET['format'] ) : '';
		// phpcs:enable
		return array(
			'miasto' => in_array( $city, EventQuery::cities(), true ) ? $city : '',
			'format' => in_array( $format, EventQuery::FORMATS, true ) ? $format : '',
		);
	}

	/** Przeglądarka terminów: przełącznik lista/kalendarz, filtry, lista z paginacją albo kalendarz miesiąca. */
	public static function render_events_browser(): string {
		if ( \Pracownia\Portal\Installments\Endpoint::isInstallmentView() ) {
			return \Pracownia\Portal\Installments\Endpoint::render();
		}
		$view    = 'calendar' === get_query_var( 'psz_view' ) ? 'calendar' : 'list';
		$filters = self::eventFilters();
		$qf      = array( 'city' => $filters['miasto'], 'format' => $filters['format'] );
		$archive = (string) ( get_post_type_archive_link( PostTypes::EVENT ) ?: home_url( '/terminy/' ) );
		$base    = 'calendar' === $view ? trailingslashit( $archive ) . 'kalendarz/' : $archive;
		$cities  = EventQuery::cities();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$month = isset( $_GET['miesiac'] ) && is_scalar( $_GET['miesiac'] ) && 1 === preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', (string) $_GET['miesiac'] ) ? (string) $_GET['miesiac'] : '';
		$page  = isset( $_GET['strona'] ) ? max( 1, (int) $_GET['strona'] ) : 1;
		// phpcs:enable

		$h = CalendarViews::tabs( $view, $filters );
		if ( 'calendar' === $view ) {
			$cur   = gmdate( 'Y-m' );
			$max   = gmdate( 'Y-m', (int) strtotime( '+36 months' ) );
			$month = '' === $month ? ( EventQuery::firstUpcomingMonth( $qf ) ?? $cur ) : $month;
			$month = max( $cur, min( $max, $month ) );
			$y     = (int) substr( $month, 0, 4 );
			$m     = (int) substr( $month, 5, 2 );
			$sess  = EventQuery::sessionsInMonth( $y, $m, $qf );
			$data  = array();
			foreach ( array_unique( array_column( $sess, 'event_id' ) ) as $id ) {
				$e = EventData::load( (int) $id );
				if ( null !== $e ) {
					$data[ (int) $id ] = $e;
				}
			}
			return '<div class="psz-events-browser">' . $h . CalendarViews::filters( $base, $filters, $cities, $month )
				. CalendarViews::calendar( $y, $m, $sess, $data, $filters, $base ) . '</div>';
		}

		$limit = 20;
		$ids   = EventQuery::upcoming( $limit + 1, 0, ( $page - 1 ) * $limit, 0, $qf );
		$more  = count( $ids ) > $limit;
		$cards = array();
		foreach ( array_slice( $ids, 0, $limit ) as $id ) {
			$e = EventData::load( $id );
			if ( null !== $e ) {
				$cards[] = $e;
			}
		}
		return '<div class="psz-events-browser">' . $h . CalendarViews::filters( $base, $filters, $cities, null )
			. EventViews::table( $cards ) . self::pagination( $page, $more, 'Strony listy terminów', 'Wcześniejsze terminy', 'Późniejsze terminy' ) . '</div>';
	}

	private static function pagination( int $page, bool $more, string $label, string $prev, string $next ): string {
		if ( $page <= 1 && ! $more ) {
			return '';
		}
		$base = remove_query_arg( 'strona' );
		return '<nav class="psz-pagination" aria-label="' . esc_attr( $label ) . '">'
			. ( $page > 1 ? '<a rel="prev" href="' . esc_url( 2 === $page ? $base : add_query_arg( 'strona', $page - 1, $base ) ) . '">← ' . esc_html( $prev ) . '</a>' : '' )
			. ( $more ? '<a rel="next" href="' . esc_url( add_query_arg( 'strona', $page + 1, $base ) ) . '">' . esc_html( $next ) . ' →</a>' : '' )
			. '</nav>';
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
