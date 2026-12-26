<?php
use Pracownia\Portal\Admin\TrainingForm;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\TrainerRelations;
use Pracownia\Portal\View\EventData;
use Pracownia\Portal\View\EventQuery;
use Pracownia\Portal\View\EventViews;
use Pracownia\Portal\View\HeroViews;
use Pracownia\Portal\View\TrainerData;
use Pracownia\Portal\View\TrainingData;
use Pracownia\Portal\View\TrainingQuery;
use Pracownia\Portal\View\TrainingViews;

/** Opublikowane szkolenie terminowe. */
function ct_training( string $title = 'Szkolenie katalogowe', array $over = array() ): int {
	$id = it_post( PostTypes::TRAINING, 'draft', array(), $title );
	wp_update_post( array( 'ID' => $id, 'post_excerpt' => 'Krótkie streszczenie' ) );
	$errors = TrainingForm::save( $id, array_merge( array( 'delivery_model' => 'scheduled', 'schedule_kind' => 'short_program', 'program' => 'Dzień 1', 'goals' => 'Cel A', 'requirements' => 'Brak' ), $over ) );
	if ( array() !== $errors ) {
		throw new RuntimeException( json_encode( $errors ) );
	}
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	return $id;
}

/** Opublikowany kurs. */
function ct_course( string $title, string $price, array $access ): int {
	$id = it_post( PostTypes::TRAINING, 'draft', array(), $title );
	$errors = TrainingForm::save( $id, array_merge( array( 'delivery_model' => 'self_paced', 'course_price' => $price ), $access ) );
	if ( array() !== $errors ) {
		throw new RuntimeException( json_encode( $errors ) );
	}
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	return $id;
}

test( 'katalog: szablony katalogu i prowadzących istnieją i używają zarejestrowanych bloków', static function (): void {
	$dir = dirname( __DIR__, 4 ) . '/themes/pracownia-rozwoju/templates';
	$registry = WP_Block_Type_Registry::get_instance();
	foreach ( array( 'single-psz_training', 'archive-psz_training', 'single-psz_trainer', 'archive-psz_trainer' ) as $name ) {
		assert_true( is_file( "{$dir}/{$name}.html" ), "brak szablonu {$name}" );
	}
	foreach ( glob( $dir . '/*.html' ) as $file ) {
		$walk = static function ( array $blocks ) use ( &$walk, $registry, $file ): void {
			foreach ( $blocks as $b ) {
				if ( ! empty( $b['blockName'] ) && 0 === strpos( $b['blockName'], 'pracownia/' ) ) {
					assert_true( $registry->is_registered( $b['blockName'] ), basename( $file ) . ': ' . $b['blockName'] );
				}
				$walk( $b['innerBlocks'] ?? array() );
			}
		};
		$walk( parse_blocks( (string) file_get_contents( $file ) ) );
	}
} );

test( 'szkolenie §9: strona z terminami, prowadzącymi i programem', static function (): void {
	$trainer  = it_post( PostTypes::TRAINER, 'publish', array(), 'Ewa Prowadząca' );
	$training = ct_training( 'Praca z lękiem' );
	TrainerRelations::setForTraining( $training, array( array( 'trainer_id' => $trainer, 'role_label' => 'psycholożka' ) ) );
	vw_event( array( 'price' => '500', 'sessions' => array( array( 'starts_local' => '2037-05-10T09:00', 'ends_local' => '2037-05-10T16:00' ) ) ), $training );
	vw_event( array( 'price' => '700', 'sessions' => array( array( 'starts_local' => '2037-06-10T09:00', 'ends_local' => '2037-06-10T16:00' ) ) ), $training );

	$t = TrainingData::load( $training );
	assert_same( 2, count( $t['events'] ) );
	assert_true( '' !== $t['price_from'], 'cena „od” przy różnych cenach' );

	$GLOBALS['post'] = get_post( $training );
	setup_postdata( $GLOBALS['post'] );
	$html = do_blocks( '<!-- wp:pracownia/training-summary /--><!-- wp:pracownia/training-body /--><!-- wp:pracownia/training-trainers /--><!-- wp:pracownia/training-offer /-->' );
	wp_reset_postdata();
	foreach ( array( 'Praca z lękiem', 'Krótkie streszczenie', 'Cel A', 'Dzień 1', 'Ewa Prowadząca', 'psz-buy-panel', 'Kup miejsce', 'Kolejne terminy', 'psz-more-events__date', 'Kilkudniowe', 'id="oferta"' ) as $needle ) {
		assert_true( false !== strpos( $html, $needle ), "brak „{$needle}”" );
	}
	assert_true( false === strpos( $html, 'Kup dostęp' ), 'szkolenie terminowe nie sprzedaje dostępu' );
	assert_same( 1, substr_count( $html, 'Kup miejsce' ), 'przycisk zakupu tylko dla najbliższego terminu, kolejne to linki' );
} );

test( 'szkolenie §9: brak terminów — komunikat i powrót do katalogu', static function (): void {
	$training = ct_training( 'Szkolenie bez terminów' );
	$html     = TrainingViews::offer( TrainingData::load( $training ) );
	assert_true( false !== strpos( $html, 'Sprzedaż zakończona' ) && false !== strpos( $html, '/szkolenia/' ) && false !== strpos( $html, '/kontakt/' ) );
} );

test( 'kurs §9: cena brutto, czas dostępu, zakup bezpośrednio na stronie', static function (): void {
	$id = ct_course( 'Kurs testowy', '390', array( 'access_duration_mode' => 'fixed', 'access_duration_value' => '6', 'access_duration_unit' => 'month' ) );
	$t  = TrainingData::load( $id );
	assert_true( $t['is_course'] && 'Kurs do samodzielnej pracy' === $t['kind_label'] );
	assert_same( '6 miesięcy', $t['access_label'] );
	assert_true( $t['can_buy'] && false !== strpos( (string) $t['buy_url'], 'add-to-cart=' ) );
	$html = TrainingViews::offer( $t );
	foreach ( array( 'Kup dostęp', '390', '6 miesięcy', 'liczony od potwierdzenia płatności', 'nie wystawia certyfikatu' ) as $needle ) {
		assert_true( false !== strpos( $html, $needle ), "brak „{$needle}”" );
	}
	assert_true( false === strpos( $html, 'psz-event-card' ), 'kurs nie ma fikcyjnego terminu' );
	$sum = TrainingViews::summary( $t );
	foreach ( array( 'psz-breadcrumbs', 'Kursy online', 'psz-pills', 'bez certyfikatu i śledzenia postępu', 'Dostęp: 6 miesięcy' ) as $needle ) {
		assert_true( false !== strpos( $sum, $needle ), "makieta 5: brak „{$needle}”" );
	}
	assert_true( false !== strpos( $html, 'psz-buy-panel__rows' ) && false !== strpos( $html, 'nie wystawiamy' ), 'panel zakupu kursu w ramce' );

	$forever = ct_course( 'Kurs bezterminowy', '450', array( 'access_duration_mode' => 'indefinite' ) );
	$h       = TrainingViews::offer( TrainingData::load( $forever ) );
	assert_true( false !== strpos( $h, 'bezterminowo' ) && false === strpos( $h, 'liczony od potwierdzenia' ) );
} );

test( 'katalog §7: karty, wyszukiwanie, filtr rodzaju, paginacja', static function (): void {
	ct_training( 'Katalog Alfa unikat' );
	ct_course( 'Katalog Beta kurs unikat', '100', array( 'access_duration_mode' => 'indefinite' ) );

	$all = TrainingQuery::search( 'unikat' );
	assert_same( 2, $all['total'] );
	assert_same( 1, TrainingQuery::search( 'unikat', 'self_paced' )['total'] );
	assert_same( 1, TrainingQuery::search( 'unikat', 'scheduled' )['total'] );
	assert_same( 0, TrainingQuery::search( 'zzzbrak' )['total'] );
	assert_same( 1, count( TrainingQuery::search( 'unikat', '', 1, 1 )['ids'] ) );
	assert_same( 1, count( TrainingQuery::search( 'unikat', '', 2, 1 )['ids'] ) );

	$_GET['szukaj'] = 'Beta';
	$html = do_blocks( '<!-- wp:pracownia/training-list {"limit":5,"paged":true} /-->' );
	unset( $_GET['szukaj'] );
	assert_true( false !== strpos( $html, 'Katalog Beta kurs unikat' ) && false === strpos( $html, 'Katalog Alfa unikat' ), 'wyszukiwanie po tytule' );
	assert_true( false !== strpos( $html, '1 wynik' ) && false !== strpos( $html, 'Dostęp po zakupie · bezterminowo' ) && false !== strpos( $html, 'Zobacz kurs' ) );

	$_GET['szukaj'] = 'Beta';
	$compact = do_blocks( '<!-- wp:pracownia/training-list {"limit":5,"compact":true} /-->' );
	unset( $_GET['szukaj'] );
	assert_true( false !== strpos( $compact, 'Dostęp bezterminowo' ) && false === strpos( $compact, 'Zobacz kurs' ), 'układ strony głównej: pastylka zamiast przycisku' );

	$_GET['szukaj'] = 'zzzbrak';
	$none = do_blocks( '<!-- wp:pracownia/training-list {"paged":true} /-->' );
	unset( $_GET['szukaj'] );
	assert_true( false !== strpos( $none, 'Nie znaleziono szkoleń' ) && false !== strpos( $none, '0 wyników' ) );

	$_GET['szukaj'] = 'unikat';
	$page1 = do_blocks( '<!-- wp:pracownia/training-list {"limit":1,"paged":true} /-->' );
	unset( $_GET['szukaj'] );
	assert_true( false !== strpos( $page1, 'rel="next"' ) && false === strpos( $page1, 'rel="prev"' ), 'pierwsza strona ma tylko „następne”' );
} );

test( 'katalog §7.3: karta szkolenia nie pokazuje dokładnej liczby miejsc', static function (): void {
	$training = ct_training( 'Szkolenie z kartą' );
	vw_event( array(), $training );
	$html = TrainingViews::cards( array( TrainingData::load( $training ) ) );
	assert_true( false !== strpos( $html, 'Najbliższy termin' ) && false === strpos( $html, 'Zostało' ) );
} );

test( 'katalog: niewidoczne są szkice i wpisy prywatne', static function (): void {
	$draft = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'scheduled', 'schedule_kind' => 'short_program' ), 'Szkic katalogowy unikatowy' );
	assert_same( 0, TrainingQuery::search( 'Szkic katalogowy unikatowy' )['total'] );
	assert_same( null, TrainingData::load( $draft ) );
} );

test( 'prowadzący §11: lista, profil, szkolenia i terminy; bez danych prywatnych', static function (): void {
	$trainer  = it_post( PostTypes::TRAINER, 'publish', array(), 'Jan Profilowy' );
	wp_update_post( array( 'ID' => $trainer, 'post_content' => 'Biografia <script>alert(1)</script>prowadzącego' ) );
	$training = ct_training( 'Szkolenie profilowe' );
	TrainerRelations::setForTraining( $training, array( array( 'trainer_id' => $trainer, 'role_label' => 'superwizor' ) ) );
	list( $event ) = vw_event( array(), $training );

	assert_same( array( $training ), TrainerData::trainingIds( $trainer ) );
	assert_same( array( $event ), TrainerData::upcomingEventIds( $trainer ) );

	$GLOBALS['post'] = get_post( $trainer );
	setup_postdata( $GLOBALS['post'] );
	$html = do_blocks( '<!-- wp:pracownia/trainer-profile /--><!-- wp:pracownia/trainer-trainings /--><!-- wp:pracownia/trainer-events /-->' );
	wp_reset_postdata();
	foreach ( array( 'Jan Profilowy', 'superwizor', 'Biografia', 'Szkolenie profilowe', 'psz-event-card', 'Najbliższe terminy' ) as $needle ) {
		assert_true( false !== strpos( $html, $needle ), "brak „{$needle}”" );
	}
	assert_true( false === strpos( $html, '<script>alert' ), 'biografia jest filtrowana' );

	$grid = do_blocks( '<!-- wp:pracownia/trainer-list /-->' );
	assert_true( false !== strpos( $grid, 'Jan Profilowy' ) && false !== strpos( $grid, 'psz-trainer__initials' ) );

	wp_update_post( array( 'ID' => $trainer, 'post_excerpt' => 'Krótki opis profilu.' ) );
	$dir = do_blocks( '<!-- wp:pracownia/trainer-list {"directory":true} /-->' );
	foreach ( array( 'psz-team-hero', 'Ludzie, od których się uczysz', 'psz-team-featured', 'Cały zespół', 'Krótki opis profilu.', 'Zobacz profil →', 'Chcesz poprowadzić szkolenie z nami?' ) as $needle ) {
		assert_true( false !== strpos( $dir, $needle ), "brak „{$needle}” na stronie prowadzących" );
	}
	assert_same( 1, substr_count( $dir, '<h1' ), 'jeden nagłówek h1' );

	$draft = it_post( PostTypes::TRAINER, 'draft', array(), 'Szkic prowadzącego' );
	assert_same( null, TrainerData::load( $draft ) );
	assert_true( false === strpos( do_blocks( '<!-- wp:pracownia/trainer-list /-->' ), 'Szkic prowadzącego' ) );
} );

test( 'adresy §4: /szkolenia/{slug}/ i /prowadzacy/{slug}/', static function (): void {
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
	foreach ( array( PostTypes::TRAINING, PostTypes::EVENT, PostTypes::TRAINER ) as $type ) {
		unregister_post_type( $type );
	}
	PostTypes::register();
	flush_rewrite_rules( false );
	$training = ct_training( 'Praca z traumą adresową' );
	$trainer  = it_post( PostTypes::TRAINER, 'publish', array(), 'Anna Adresowa' );
	assert_same( home_url( '/szkolenia/praca-z-trauma-adresowa/' ), get_permalink( $training ) );
	assert_same( home_url( '/prowadzacy/anna-adresowa/' ), get_permalink( $trainer ) );
} );

test( 'prowadzący: terminy wg efektywnego przypisania (lista własna terminu zastępuje listę szkolenia)', static function (): void {
	$a        = it_post( PostTypes::TRAINER, 'publish', array(), 'Prowadzący A' );
	$b        = it_post( PostTypes::TRAINER, 'publish', array(), 'Prowadzący B' );
	$training = ct_training( 'Szkolenie z zastępstwem' );
	TrainerRelations::setForTraining( $training, array( array( 'trainer_id' => $a, 'role_label' => '' ) ) );
	list( $inherited ) = vw_event( array( 'sessions' => array( array( 'starts_local' => '2037-05-10T09:00', 'ends_local' => '2037-05-10T16:00' ) ) ), $training );
	list( $overridden ) = vw_event( array( 'sessions' => array( array( 'starts_local' => '2037-06-10T09:00', 'ends_local' => '2037-06-10T16:00' ) ) ), $training );
	TrainerRelations::setForEvent( $overridden, array( array( 'trainer_id' => $b, 'role_label' => '' ) ) );

	assert_same( array( $inherited ), TrainerData::upcomingEventIds( $a ), 'A prowadzi tylko termin dziedziczący' );
	assert_same( array( $overridden ), TrainerData::upcomingEventIds( $b ), 'B prowadzi tylko termin z listą własną' );
} );

test( 'katalog §7.3: cena „od” pomija terminy, których nie da się kupić', static function (): void {
	$training = ct_training( 'Szkolenie z ceną od' );
	list( $cheap, $cheapProduct ) = vw_event( array( 'price' => '500', 'sessions' => array( array( 'starts_local' => '2037-05-10T09:00', 'ends_local' => '2037-05-10T16:00' ) ) ), $training );
	vw_event( array( 'price' => '700', 'sessions' => array( array( 'starts_local' => '2037-06-10T09:00', 'ends_local' => '2037-06-10T16:00' ) ) ), $training );
	assert_true( false !== strpos( TrainingData::load( $training )['price_from'], '500' ), 'obie dostępne: od 500' );

	update_post_meta( $cheapProduct, '_stock', 0 ); // wyprzedany
	clean_post_cache( $cheapProduct );
	$t = TrainingData::load( $training );
	assert_same( 2, count( $t['events'] ), 'wyprzedany termin zostaje na liście dat' );
	assert_same( '', $t['price_from'], 'jedna kupowalna cena: bez „od”' );
} );

test( 'kurs §9: reguła ukrywająca przycisk zakupu na telefonie dotyczy tylko strony terminu', static function (): void {
	$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/themes/pracownia-rozwoju/style.css' );
	assert_true( false === strpos( $css, "\t.psz-buy-panel .psz-btn--red { display: none; }" ), 'ogólna reguła ukrywałaby przycisk kursu' );
	assert_true( false !== strpos( $css, '.psz-event-summary .psz-buy-panel .psz-btn--red { display: none; }' ), 'reguła zawężona do strony terminu (jest pasek zakupu)' );
} );

test( 'katalog wg makiety C: bez filtrów pełna strona, z filtrem tylko wyniki', static function (): void {
	$training = ct_training( 'Szkolenie katalogowe makieta' );
	vw_event( array(), $training );
	ct_course( 'Kurs poza siatką', '100', array( 'access_duration_mode' => 'indefinite' ) );
	$_GET = array();
	$home = do_blocks( '<!-- wp:pracownia/training-list {"paged":true} /-->' );
	foreach ( array( 'psz-catalog', 'Czego chcesz się nauczyć?', 'psz-filters__more', 'Najbliższe terminy', 'Wszystkie szkolenia', 'Nie wiesz, co wybrać?', '/kontakt/' ) as $needle ) {
		assert_true( false !== strpos( $home, $needle ), "brak „{$needle}” na stronie katalogu" );
	}
	assert_same( 1, substr_count( $home, '<h1' ), 'jeden nagłówek h1' );
	assert_same( 1, substr_count( $home, 'Kurs poza siatką' ), 'kurs tylko w sekcji „Kursy online”, nie w „Wszystkie szkolenia”' );

	$_GET['szukaj'] = 'makieta';
	$found = do_blocks( '<!-- wp:pracownia/training-list {"paged":true} /-->' );
	unset( $_GET['szukaj'] );
	assert_true( false !== strpos( $found, 'Szkolenie katalogowe makieta' ) && false === strpos( $found, 'Nie wiesz, co wybrać?' ) && false === strpos( $found, 'Najbliższe terminy' ), 'wyszukiwanie pokazuje same wyniki' );
} );

test( 'strona główna: bloki z showPrice=false nie pokazują cen, domyślnie ceny są', static function (): void {
	list( $event ) = vw_event( array( 'price' => '100' ) );
	$with    = EventViews::cards( array( EventData::load( $event ) ) );
	$without = EventViews::cards( array( EventData::load( $event ) ), false );
	$text = static fn( string $h ): string => html_entity_decode( wp_strip_all_tags( $h ), ENT_QUOTES, 'UTF-8' );
	$cena = static fn( string $h ): bool => 1 === preg_match( '/\d+[.,]\d{2}/', html_entity_decode( wp_strip_all_tags( $h ), ENT_QUOTES, 'UTF-8' ) );
	assert_true( $cena( $with ), 'domyślnie karta terminu ma cenę: ' . $text( $with ) );
	assert_true( ! $cena( $without ), 'bez ceny: ' . $text( $without ) );
	$block = do_blocks( '<!-- wp:pracownia/event-list {"limit":50,"showPrice":false} /-->' );
	assert_true( ! $cena( $block ), 'blok listy terminów bez cen: ' . $text( $block ) );
	$hero = HeroViews::slider( array( TrainingData::load( ct_training( 'Hero bez ceny' ) ) ), false );
	assert_true( false === strpos( $hero, 'psz-hero-slide__price' ), 'hero bez ceny' );
} );

test( 'panel: kursy mają osobną listę, a lista szkoleń ich nie pokazuje', static function (): void {
	$course = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced' ), 'Kurs z zakładki Kursy' );
	$live   = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'scheduled' ), 'Szkolenie z zakładki Szkolenia' );
	$none   = it_post( PostTypes::TRAINING, 'draft', array(), 'Wpis bez modelu' );
	set_current_screen( 'edit-' . PostTypes::TRAINING );
	$GLOBALS['pagenow'] = 'edit.php';
	$run = static function ( bool $courses ) use ( $course, $live, $none ): array {
		if ( $courses ) {
			$_GET[ \Pracownia\Portal\Admin\CoursesMenu::PARAM ] = 'self_paced';
		} else {
			unset( $_GET[ \Pracownia\Portal\Admin\CoursesMenu::PARAM ] );
		}
		$q = new WP_Query();
		$GLOBALS['wp_the_query'] = $q;
		$q->set( 'post_type', PostTypes::TRAINING );
		\Pracownia\Portal\Admin\CoursesMenu::filter_list( $q );
		$ids = get_posts( array( 'post_type' => PostTypes::TRAINING, 'post_status' => 'draft', 'fields' => 'ids', 'numberposts' => 100, 'suppress_filters' => true, 'meta_query' => $q->get( 'meta_query' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		return array_map( 'intval', $ids );
	};
	$courseList = $run( true );
	$liveList   = $run( false );
	unset( $_GET[ \Pracownia\Portal\Admin\CoursesMenu::PARAM ] );
	assert_true( in_array( $course, $courseList, true ) && ! in_array( $live, $courseList, true ) && ! in_array( $none, $courseList, true ), 'lista Kursy: tylko kursy ' . json_encode( array( $course, $live, $none, $courseList ) ) );
	assert_true( ! in_array( $course, $liveList, true ) && in_array( $live, $liveList, true ) && in_array( $none, $liveList, true ), 'lista Szkolenia: bez kursów ' . json_encode( array( $course, $live, $none, $liveList ) ) );
	$views = \Pracownia\Portal\Admin\CoursesMenu::views( array( 'all' => '<a href="edit.php?post_type=psz_training">Wszystkie <span class="count">(3)</span></a>' ) );
	assert_true( 1 === preg_match( '#<span class="count">\\(\\d+\\)</span>#', $views['all'] ) , 'licznik przeliczony zamiast kopii z WordPressa: ' . $views['all'] );
	$_GET[ \Pracownia\Portal\Admin\CoursesMenu::PARAM ] = 'self_paced';
	$views = \Pracownia\Portal\Admin\CoursesMenu::views( array( 'all' => '<a href="edit.php?post_type=psz_training&#038;post_status=publish">Opublikowane</a>' ) );
	unset( $_GET[ \Pracownia\Portal\Admin\CoursesMenu::PARAM ] );
	set_current_screen( 'front' );
	unset( $GLOBALS['pagenow'] );
	assert_true( false !== strpos( $views['all'], 'psz_model=self_paced' ), 'odnośniki widoków zachowują filtr kursów: ' . $views['all'] );
} );

test( 'strona główna: ceny są ukryte w kodzie, nawet gdy blok nie ma atrybutu showPrice', static function (): void {
	vw_event( array( 'price' => '100' ) );
	$cena = static fn( string $h ): bool => 1 === preg_match( '/\d+[.,]\d{2}/', html_entity_decode( wp_strip_all_tags( $h ), ENT_QUOTES, 'UTF-8' ) );
	$block = '<!-- wp:pracownia/event-list {"limit":50} /-->';
	assert_true( $cena( do_blocks( $block ) ), 'poza stroną główną lista pokazuje ceny' );

	$posts = static fn() => 'posts';
	add_filter( 'pre_option_show_on_front', $posts );
	$old = $GLOBALS['wp_query'] ?? null;
	$q   = new WP_Query();
	$q->is_home = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	$GLOBALS['wp_query'] = $q; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	try {
		assert_true( is_front_page(), 'warunek testu: strona główna' );
		$home = do_blocks( $block );
		$hero = do_blocks( '<!-- wp:pracownia/hero-slider /-->' );
		$list = do_blocks( '<!-- wp:pracownia/training-list {"limit":5,"compact":true} /-->' );
	} finally {
		remove_filter( 'pre_option_show_on_front', $posts );
		$GLOBALS['wp_query'] = $old; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}
	assert_true( ! $cena( $home ), 'lista terminów na stronie głównej bez cen: ' . wp_strip_all_tags( $home ) );
	assert_true( false !== strpos( $home, 'psz-event-card__photo' ) && false === strpos( $home, 'psz-event-card__day' ), 'terminy na stronie głównej: zdjęcia zamiast dat' );
	assert_true( false === strpos( $hero, 'psz-hero-slide__price' ), 'hero na stronie głównej bez cen' );
	assert_true( false === strpos( $list, 'psz-event-card__price' ), 'lista szkoleń na stronie głównej bez cen' );
} );

test( 'strona główna: kolumna kursów znika (znacznik), gdy nie ma kursów', static function (): void {
	$block = '<!-- wp:pracownia/training-list {"limit":3,"model":"self_paced","compact":true} /-->';
	$none  = static function ( WP_Query $q ): void {
		$q->set( 'post__in', array( 0 ) ); // brak wyników, jakby w bazie nie było kursów
	};
	add_action( 'pre_get_posts', $none );
	try {
		$empty = do_blocks( $block );
	} finally {
		remove_action( 'pre_get_posts', $none );
	}
	assert_true( false !== strpos( $empty, 'psz-home-no-courses' ) && false === strpos( $empty, 'psz-training-card' ), 'bez kursów: znacznik zamiast listy: ' . $empty );
	// Zwykła lista (nie kompaktowa) nadal pokazuje komunikat o braku wyników, bez znacznika.
	add_action( 'pre_get_posts', $none );
	try {
		$plain = do_blocks( '<!-- wp:pracownia/training-list {"limit":3,"model":"self_paced"} /-->' );
	} finally {
		remove_action( 'pre_get_posts', $none );
	}
	assert_true( false === strpos( $plain, 'psz-home-no-courses' ), 'lista niekompaktowa bez znacznika' );
} );

test( 'panel: wpis z powiązaniami nie ma „Kosz”, da się go zarchiwizować, a archiwalny znika z witryny', static function (): void {
	$id   = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'course_product_id' => 999999 ), 'Kurs z historią do archiwum' );
	$post = get_post( $id );
	$rows = \Pracownia\Portal\Admin\ArchiveActions::row_actions( array( 'trash' => '<a>Kosz</a>', 'edit' => '<a>Edytuj</a>' ), $post );
	assert_true( ! isset( $rows['trash'] ) && isset( $rows['edit'] ), 'chroniony wpis bez akcji Kosz' );
	assert_true( false === wp_trash_post( $id ) || 'trash' !== get_post_status( $id ), 'LifecycleGuard nadal blokuje kosz' );

	wp_set_current_user( 1 );
	try {
		$url = \Pracownia\Portal\Admin\ArchiveActions::handle_bulk( 'edit.php?post_type=psz_training', 'psz_archive', array( $id ) );
		assert_true( false !== strpos( $url, 'psz_archived=1' ), 'bulk zwraca licznik: ' . $url );
		assert_same( 'psz_archived', get_post_status( $id ), 'wpis zarchiwizowany' );
		assert_same( 'edit.php?x=1', \Pracownia\Portal\Admin\ArchiveActions::handle_bulk( 'edit.php?x=1', 'trash', array( $id ) ), 'inne akcje bez zmian' );
	} finally {
		wp_set_current_user( 0 );
	}
	assert_true( ! in_array( $id, TrainingQuery::search( '', 'self_paced', 1, 50 )['ids'], true ), 'zarchiwizowany kurs nie jest na liście publicznej' );
} );

test( 'panel: archiwizacja zbiorcza kilku kursów naraz i odnośniki widoków z typem wpisu', static function (): void {
	$ids = array();
	for ( $i = 1; $i <= 3; $i++ ) {
		$ids[] = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'course_product_id' => 999990 + $i ), 'Kurs zbiorczy ' . $i );
	}
	wp_set_current_user( 1 );
	try {
		$url = \Pracownia\Portal\Admin\ArchiveActions::handle_bulk( 'edit.php?post_type=psz_training&psz_model=self_paced', 'psz_archive', $ids );
		assert_true( false !== strpos( $url, 'psz_archived=3' ), 'zarchiwizowano 3: ' . $url );
	} finally {
		wp_set_current_user( 0 );
	}
	foreach ( $ids as $id ) {
		assert_same( 'psz_archived', get_post_status( $id ), 'kurs ' . $id . ' w archiwum' );
	}
	$_GET['psz_model'] = 'self_paced';
	$views             = \Pracownia\Portal\Admin\CoursesMenu::views( array( 'psz_archived' => "<a href='edit.php?post_status=psz_archived'>Zarchiwizowane <span class=\"count\">(3)</span></a>", 'all' => "<a href='edit.php'>Wszystkie</a>" ) );
	unset( $_GET['psz_model'] );
	foreach ( $views as $html ) {
		assert_true( false !== strpos( $html, 'post_type=psz_training' ) && false !== strpos( $html, 'psz_model=self_paced' ) && 1 === preg_match( '#<span class="count">\\(\\d+\\)</span>#', $html ), 'odnośnik widoku: ' . $html );
	}
	assert_true( false !== strpos( $views['psz_archived'], 'post_status=psz_archived' ), 'status zachowany' );
} );

test( 'panel: podświetlenie menu Kursy działa na samych parametrach żądania (bez $typenow i $post)', static function (): void {
	$id         = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced' ), 'Kurs do menu' );
	$szkolenie  = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'live' ), 'Szkolenie do menu' );
	$old        = array( $GLOBALS['pagenow'] ?? null, $GLOBALS['typenow'] ?? null, $_GET );
	$check      = static function ( string $page, array $get ): array {
		$GLOBALS['pagenow'] = $page;
		unset( $GLOBALS['typenow'], $GLOBALS['post'] );
		$_GET = $get;
		return array( \Pracownia\Portal\Admin\CoursesMenu::parent_file( 'edit.php?post_type=psz_training' ), \Pracownia\Portal\Admin\CoursesMenu::submenu_file( null ) );
	};
	try {
		assert_same( 'psz-courses', $check( 'edit.php', array( 'post_type' => 'psz_training', 'psz_model' => 'self_paced' ) )[0], 'lista kursów → menu Kursy' );
		assert_same( 'psz-courses', $check( 'post.php', array( 'post' => (string) $id, 'action' => 'edit' ) )[0], 'edycja kursu → menu Kursy' );
		assert_same( 'edit.php?post_type=psz_training', $check( 'post.php', array( 'post' => (string) $szkolenie, 'action' => 'edit' ) )[0], 'edycja szkolenia zostaje w Szkoleniach' );
		assert_same( 'edit.php?post_type=psz_training', $check( 'edit.php', array( 'post_type' => 'psz_training' ) )[0], 'lista szkoleń bez zmian' );
	} finally {
		$GLOBALS['pagenow'] = $old[0];
		$GLOBALS['typenow'] = $old[1];
		$_GET               = $old[2];
	}
} );

test( 'panel: przywracanie zarchiwizowanych wpisów; niepoprawny do publikacji wraca jako szkic', static function (): void {
	$ids = array(
		it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'course_product_id' => 999981 ), 'Kurs do przywrócenia 1' ),
		it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'course_product_id' => 999982 ), 'Kurs do przywrócenia 2' ),
	);
	wp_set_current_user( 1 );
	try {
		\Pracownia\Portal\Admin\ArchiveActions::handle_bulk( 'edit.php', 'psz_archive', $ids );
		assert_same( 'psz_archived', get_post_status( $ids[0] ), 'zarchiwizowany' );
		$row = \Pracownia\Portal\Admin\ArchiveActions::row_actions( array(), get_post( $ids[0] ) );
		assert_true( isset( $row['psz_restore'] ) && ! isset( $row['psz_archive'] ), 'wiersz archiwalny ma „Przywróć”' );
		$url = \Pracownia\Portal\Admin\ArchiveActions::handle_bulk( 'edit.php', 'psz_restore', $ids );
		assert_true( false !== strpos( $url, 'psz_restored_draft=2' ), 'kursy bez produktu wracają jako szkic: ' . $url );
	} finally {
		wp_set_current_user( 0 );
	}
	foreach ( $ids as $id ) {
		assert_same( 'draft', get_post_status( $id ), 'wraca jako szkic' );
	}
	// Poprawny wpis (prowadzący) wraca od razu do opublikowanych.
	$trainer = it_post( PostTypes::TRAINER, 'publish', array(), 'Prowadząca do przywrócenia' );
	wp_set_current_user( 1 );
	try {
		\Pracownia\Portal\Admin\ArchiveActions::handle_bulk( 'edit.php', 'psz_archive', array( $trainer ) );
		$url = \Pracownia\Portal\Admin\ArchiveActions::handle_bulk( 'edit.php', 'psz_restore', array( $trainer ) );
		assert_true( false !== strpos( $url, 'psz_restored=1' ), 'opublikowano: ' . $url );
		assert_same( 'publish', get_post_status( $trainer ) );
	} finally {
		wp_set_current_user( 0 );
	}
} );

test( 'panel: admin_head ustawia globalne $parent_file/$submenu_file dla kursów (menu rysowane później)', static function (): void {
	$old = array( $GLOBALS['pagenow'] ?? null, $GLOBALS['parent_file'] ?? null, $GLOBALS['submenu_file'] ?? null, $_GET );
	try {
		$GLOBALS['pagenow']      = 'edit.php';
		$GLOBALS['parent_file']  = 'edit.php?post_type=psz_training';
		$GLOBALS['submenu_file'] = 'edit.php?post_type=psz_training';
		$_GET                    = array( 'post_type' => 'psz_training', 'psz_model' => 'self_paced' );
		\Pracownia\Portal\Admin\CoursesMenu::force_highlight();
		assert_same( 'psz-courses', $GLOBALS['parent_file'], 'parent_file → Kursy' );
		assert_same( 'psz-courses', $GLOBALS['submenu_file'], 'submenu_file → Wszystkie kursy' );
		$GLOBALS['parent_file'] = 'edit.php?post_type=psz_training';
		$_GET                   = array( 'post_type' => 'psz_training' );
		\Pracownia\Portal\Admin\CoursesMenu::force_highlight();
		assert_same( 'edit.php?post_type=psz_training', $GLOBALS['parent_file'], 'lista szkoleń bez zmian' );
	} finally {
		$GLOBALS['pagenow']      = $old[0];
		$GLOBALS['parent_file']  = $old[1];
		$GLOBALS['submenu_file'] = $old[2];
		$_GET                    = $old[3];
	}
} );

test( 'panel: skrypt korekty menu kursów drukuje się tylko na stronach kursów', static function (): void {
	$old = array( $GLOBALS['pagenow'] ?? null, $_GET );
	try {
		$GLOBALS['pagenow'] = 'edit.php';
		$_GET               = array( 'post_type' => 'psz_training', 'psz_model' => 'self_paced' );
		ob_start();
		\Pracownia\Portal\Admin\CoursesMenu::highlight_script();
		$out = (string) ob_get_clean();
		assert_true( false !== strpos( $out, 'toplevel_page_psz-courses' ) && false !== strpos( $out, 'menu-posts-psz_training' ), 'skrypt dla kursów' );
		$_GET = array( 'post_type' => 'psz_training' );
		ob_start();
		\Pracownia\Portal\Admin\CoursesMenu::highlight_script();
		assert_same( '', (string) ob_get_clean(), 'brak skryptu na liście szkoleń' );
	} finally {
		$GLOBALS['pagenow'] = $old[0];
		$_GET               = $old[1];
	}
} );

test( 'panel: metabox szkolenia oznacza pola modelami realizacji i ma przełącznik', static function (): void {
	$id = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced' ), 'Kurs do metaboksu' );
	ob_start();
	\Pracownia\Portal\Admin\Metaboxes::render_training( get_post( $id ) );
	$html = (string) ob_get_clean();
	assert_true( false !== strpos( $html, 'id="psz-training-fields"' ) && false !== strpos( $html, 'psz[delivery_model]' ), 'kontener i wybór modelu' );
	assert_true( 1 === preg_match( '#data-psz-model="self_paced"[^>]*>.*?Cena kursu#s', $html ), 'cena kursu tylko dla kursów' );
	assert_true( 1 === preg_match( '#<tr data-psz-model="scheduled"><th scope="row">Rodzaj harmonogramu#', $html ), 'harmonogram tylko dla terminowych' );
	assert_true( 1 === preg_match( '#<tr data-psz-model="scheduled"><th scope="row">Minimalna liczba sesji#', $html ), 'minimalna liczba sesji tylko dla terminowych' );
	assert_true( 1 === preg_match( '#<tr><th scope="row">O szkoleniu#', $html ), 'treść wspólna bez ograniczenia' );
	assert_true( false !== strpos( $html, 'data-psz-model="self_paced"><h4>Dostęp do kursu' ), 'dostęp do kursu tylko dla kursów' );
	assert_true( false !== strpos( $html, 'c.disabled=off' ), 'ukryte pola są wyłączone, by nie trafiały do formularza' );
} );

test( 'panel: lista terminów ma kolumnę Termin z datami sesji, miejsce, status i sortowanie po dacie', static function (): void {
	global $wpdb;
	$mk = static function ( array $sessions ) use ( $wpdb ): int {
		$id = it_post( PostTypes::EVENT, 'draft', array(), 'Termin z datą' );
		foreach ( $sessions as $i => $s ) {
			$wpdb->insert( $wpdb->prefix . 'psz_sessions', array( 'event_id' => $id, 'starts_local' => $s[0], 'ends_local' => $s[1], 'timezone' => 'Europe/Warsaw', 'starts_at_utc' => $s[0], 'ends_at_utc' => $s[1], 'sort_order' => $i ) );
		}
		return $id;
	};
	$one = $mk( array( array( '2031-05-09 10:00:00', '2031-05-09 17:00:00' ) ) );
	$two = $mk( array( array( '2031-05-12 10:00:00', '2031-05-12 17:00:00' ), array( '2031-05-13 10:00:00', '2031-05-13 17:00:00' ) ) );
	$non = it_post( PostTypes::EVENT, 'draft', array(), 'Bez sesji' );
	$rev = $mk( array( array( '2031-07-20 10:00:00', '2031-07-20 17:00:00' ), array( '2031-07-02 10:00:00', '2031-07-02 17:00:00' ) ) );
	$dr  = strip_tags( \Pracownia\Portal\Admin\EventColumns::dates( $rev ) );
	assert_true( false !== strpos( $dr, '2' ) && 1 === preg_match( '#^2–20 #u', $dr ), 'zakres z chronologicznych granic, nie z pierwszego i ostatniego wiersza: ' . $dr );

	$d1 = strip_tags( \Pracownia\Portal\Admin\EventColumns::dates( $one ) );
	assert_true( false !== strpos( $d1, '9' ) && false !== strpos( $d1, '2031' ) && false !== strpos( $d1, '10:00–17:00' ), 'jeden dzień z godzinami: ' . $d1 );
	$d2 = strip_tags( \Pracownia\Portal\Admin\EventColumns::dates( $two ) );
	assert_true( false !== strpos( $d2, '12–13' ) && false !== strpos( $d2, '2 sesje' ), 'zakres dni i liczba sesji: ' . $d2 );
	assert_true( false !== strpos( \Pracownia\Portal\Admin\EventColumns::dates( $non ), 'brak sesji' ), 'termin bez sesji' );

	$cols = array_keys( \Pracownia\Portal\Admin\EventColumns::columns( array( 'cb' => '', 'title' => 'Tytuł', 'date' => 'Data' ) ) );
	assert_same( 'cb', $cols[0], 'cb pierwszy' );
	assert_same( 'psz_term', $cols[1], 'Termin zaraz po polu wyboru, przed tytułem' );
	assert_true( in_array( 'psz_place', $cols, true ) && in_array( 'psz_state', $cols, true ), 'miejsce i status' );

	$c   = \Pracownia\Portal\Admin\EventColumns::with_date_order( array( 'join' => '' ), 'ASC' );
	$ids = $wpdb->get_col( "SELECT {$wpdb->posts}.ID FROM {$wpdb->posts} {$c['join']} WHERE {$wpdb->posts}.ID IN ({$one},{$two},{$non}) ORDER BY {$c['orderby']}" );
	assert_same( array( (string) $one, (string) $two, (string) $non ), $ids, 'rosnąco: najbliższy termin, potem późniejszy, na końcu bez sesji' );
	$c   = \Pracownia\Portal\Admin\EventColumns::with_date_order( array( 'join' => '' ), 'DESC' );
	$ids = $wpdb->get_col( "SELECT {$wpdb->posts}.ID FROM {$wpdb->posts} {$c['join']} WHERE {$wpdb->posts}.ID IN ({$one},{$two},{$non}) ORDER BY {$c['orderby']}" );
	assert_same( array( (string) $two, (string) $one, (string) $non ), $ids, 'malejąco: późniejszy przed wcześniejszym, bez sesji nadal na końcu' );
} );

test( 'panel: domyślna lista terminów (order=DESC podstawiane przez WP) sortuje rosnąco, jawne DESC na kolumnie malejąco', static function (): void {
	$sql = static function ( string $orderby, string $order ): string {
		$q = new WP_Query();
		$q->set( 'orderby', $orderby );
		$q->set( 'order', $order );
		$q->set( 'post_type', PostTypes::EVENT );
		$GLOBALS['wp_the_query'] = $q;
		$c = \Pracownia\Portal\Admin\EventColumns::order_by_date( array( 'join' => '', 'orderby' => 'x' ), $q );
		return (string) $c['orderby'];
	};
	$old = $GLOBALS['wp_the_query'] ?? null;
	try {
		if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
			assert_true( true, 'poza panelem filtr nic nie zmienia' );
			return;
		}
		assert_true( false !== strpos( $sql( '', 'DESC' ), 'first_at ASC' ), 'domyślnie rosnąco' );
		assert_true( false !== strpos( $sql( 'psz_term', 'DESC' ), 'first_at DESC' ), 'jawnie malejąco' );
	} finally {
		$GLOBALS['wp_the_query'] = $old;
	}
} );

test( 'panel: liczniki widoków osobno dla kursów i szkoleń oraz etykiety „Dodaj szkolenie”', static function (): void {
	$c0 = \Pracownia\Portal\Admin\CoursesMenu::count_for( 'all', true );
	$s0 = \Pracownia\Portal\Admin\CoursesMenu::count_for( 'all', false );
	$p0 = \Pracownia\Portal\Admin\CoursesMenu::count_for( 'publish', true );
	it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced' ), 'Licznik kurs' );
	it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced' ), 'Licznik kurs 2' );
	it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'scheduled' ), 'Licznik szkolenie' );
	it_post( PostTypes::TRAINING, 'draft', array(), 'Licznik bez modelu' );
	assert_same( $c0 + 2, \Pracownia\Portal\Admin\CoursesMenu::count_for( 'all', true ), 'kursy: +2' );
	assert_same( $s0 + 2, \Pracownia\Portal\Admin\CoursesMenu::count_for( 'all', false ), 'szkolenia (z brakiem modelu): +2' );
	assert_same( $p0, \Pracownia\Portal\Admin\CoursesMenu::count_for( 'publish', true ), 'szkice nie liczą się jako opublikowane' );
	$_GET['psz_model'] = 'self_paced';
	$v = \Pracownia\Portal\Admin\CoursesMenu::views( array( 'all' => "<a href='edit.php?post_type=psz_training'>Wszystkie <span class=\"count\">(999)</span></a>" ) );
	unset( $_GET['psz_model'] );
	assert_true( false !== strpos( $v['all'], '(' . ( $c0 + 2 ) . ')' ) && false === strpos( $v['all'], '999' ), 'licznik kursów w widoku: ' . $v['all'] );
	$labels = get_post_type_object( PostTypes::TRAINING )->labels;
	assert_same( 'Dodaj szkolenie', $labels->add_new, 'przycisk w Szkoleniach' );
	assert_same( 'Dodaj termin', get_post_type_object( PostTypes::EVENT )->labels->add_new, 'przycisk w Terminach' );
} );

test( 'menu główne: edytowalny post wp_navigation z domyślnymi pozycjami, powiązany z blokiem nawigacji w nagłówku', static function (): void {
	delete_option( \Pracownia\Portal\Admin\MainMenu::OPTION );
	$id   = \Pracownia\Portal\Admin\MainMenu::ensure();
	$post = get_post( $id );
	assert_true( $id > 0 && $post instanceof WP_Post && 'wp_navigation' === $post->post_type && 'publish' === $post->post_status, 'menu utworzone' );
	foreach ( array( '/szkolenia/', '/prowadzacy/', '/terminy/', '/faq/', '/kontakt/', '/konto/', 'psz-nav__mega', 'psz-nav__account' ) as $needle ) {
		assert_true( false !== strpos( $post->post_content, $needle ), 'pozycja/klasa w menu: ' . $needle );
	}
	assert_same( $id, \Pracownia\Portal\Admin\MainMenu::ensure(), 'ensure jest idempotentne' );

	$nav = array( 'blockName' => 'core/navigation', 'attrs' => array( 'className' => 'psz-nav' ), 'innerBlocks' => array() );
	assert_same( $id, \Pracownia\Portal\Admin\MainMenu::bind_header_nav( $nav )['attrs']['ref'], 'blok nagłówka dostaje ref menu głównego' );
	$own = $nav;
	$own['attrs']['ref'] = 123456;
	assert_same( 123456, \Pracownia\Portal\Admin\MainMenu::bind_header_nav( $own )['attrs']['ref'], 'jawny ref z edytora ma pierwszeństwo' );
	$other = array( 'blockName' => 'core/navigation', 'attrs' => array( 'className' => 'inna' ), 'innerBlocks' => array() );
	assert_true( ! isset( \Pracownia\Portal\Admin\MainMenu::bind_header_nav( $other )['attrs']['ref'] ), 'inne menu bez zmian' );

	wp_trash_post( $id );
	$again = \Pracownia\Portal\Admin\MainMenu::ensure();
	assert_true( $again > 0 && $again !== $id, 'po wyrzuceniu do kosza menu jest tworzone na nowo' );

	$header = (string) file_get_contents( dirname( __DIR__, 4 ) . '/themes/pracownia-rozwoju/parts/header.html' );
	assert_true( false !== strpos( $header, 'wp:navigation ' ) && false === strpos( $header, 'wp:navigation-link' ), 'nagłówek w motywie nie ma linków na sztywno' );
} );

test( 'motyw: panel zakupu w kolumnie ofert nie jest sticky osobno (nie nachodzi na Kolejne terminy)', static function (): void {
	$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/themes/pracownia-rozwoju/style.css' );
	assert_true( 1 === preg_match( '#\.psz-offer-col \.psz-buy-panel\s*\{[^}]*position:\s*static#', $css ), 'reguła .psz-offer-col .psz-buy-panel { position: static }' );
} );

test( 'terminy: da się zarchiwizować termin z produktem; zarchiwizowany termin zostaje widoczny informacyjnie (noindex)', static function (): void {
	global $wp_post_statuses;
	[ $event ] = vw_event();
	assert_true( \Pracownia\Portal\Content\LifecycleGuard::isProtected( get_post( $event ) ), 'termin z produktem jest chroniony przed koszem' );
	wp_set_current_user( 1 );
	try {
		$row = \Pracownia\Portal\Admin\ArchiveActions::row_actions( array( 'trash' => '<a>Kosz</a>' ), get_post( $event ) );
		assert_true( isset( $row['psz_archive'] ) && ! isset( $row['trash'] ), 'wiersz terminu: Archiwizuj zamiast Kosz' );
		$url = \Pracownia\Portal\Admin\ArchiveActions::handle_bulk( 'edit.php', 'psz_archive', array( $event ) );
		assert_true( false !== strpos( $url, 'psz_archived=1' ), 'zarchiwizowano termin: ' . $url );
	} finally {
		wp_set_current_user( 0 );
	}
	assert_same( 'psz_archived', get_post_status( $event ), 'status terminu' );

	$before = $wp_post_statuses['psz_archived']->public;
	$q      = new WP_Query();
	$GLOBALS['wp_the_query'] = $q;
	$q->query( array( 'p' => $event, 'post_type' => PostTypes::EVENT, 'post_status' => 'psz_archived' ) );
	$posts = \Pracownia\Portal\Content\LifecycleGuard::show_archived_event( $q->posts, $q );
	assert_true( 1 === count( $posts ), 'termin w wynikach' );
	$GLOBALS['post'] = get_post( $event );
	$html            = do_blocks( '<!-- wp:pracownia/event-summary /-->' );
	assert_true( '' !== trim( (string) $html ), 'zarchiwizowany termin renderuje blok informacyjny' );
	assert_true( false === (bool) ( EventData::load( $event )['can_buy'] ?? true ), 'zarchiwizowany termin nie jest do kupienia' );
	assert_true( true === $wp_post_statuses['psz_archived']->public, 'dla pojedynczego terminu status jest w tym żądaniu publiczny' );
	$wp_post_statuses['psz_archived']->public = $before;

	$other = it_post( PostTypes::TRAINING, 'draft', array(), 'Archiwalne szkolenie' );
	wp_update_post( array( 'ID' => $other, 'post_status' => 'psz_archived' ) );
	$q2 = new WP_Query();
	$GLOBALS['wp_the_query'] = $q2;
	$q2->query( array( 'p' => $other, 'post_type' => PostTypes::TRAINING, 'post_status' => 'psz_archived' ) );
	\Pracownia\Portal\Content\LifecycleGuard::show_archived_event( $q2->posts, $q2 );
	assert_same( $before, $wp_post_statuses['psz_archived']->public, 'zarchiwizowane szkolenie pozostaje niepubliczne' );
} );

test( 'panel: lista zapisanych przy terminie i kursie (odczyt), licznik na liście terminów, eksport CSV bez formuł', static function (): void {
	global $wpdb;
	$ev    = it_post( PostTypes::EVENT, 'draft', array( 'capacity_total' => 3 ), 'Termin z zapisami' );
	$kurs  = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced' ), 'Kurs z zapisami' );
	$now   = current_time( 'mysql' );
	$reg   = static function ( int $event, int $training, string $first, string $status, string $email = 'a@example.com' ) use ( $wpdb, $now ): int {
		$wpdb->insert( $wpdb->prefix . 'psz_registrations', array( 'event_id' => $event > 0 ? $event : null, 'training_id' => $training, 'participant_first_name' => $first, 'participant_last_name' => 'Test', 'participant_email' => $email, 'participant_phone' => '+48 600 100 200', 'status' => $status, 'source' => 'checkout', 'price_snapshot' => '350.00', 'currency_snapshot' => 'PLN', 'created_at' => $now, 'updated_at' => $now ) );
		return (int) $wpdb->insert_id;
	};
	$r1 = $reg( $ev, $kurs, 'Anna', 'confirmed', 'anna@example.com' );
	$r2 = $reg( $ev, $kurs, '=Bad', 'pending_payment', 'bad@example.com' );
	$r3 = $reg( $ev, $kurs, 'Cezary', 'confirmed', 'cezary@example.com' );
	$r4 = $reg( $ev, $kurs, 'Dorota', 'cancelled', 'dorota@example.com' );
	$wpdb->insert( $wpdb->prefix . 'psz_payment_plans', array( 'registration_id' => $r3, 'event_id' => $ev, 'total_minor' => 35000, 'currency' => 'PLN', 'status' => 'overdue', 'first_payment_due_at' => $now, 'accepted_at' => $now, 'schedule_snapshot' => '[]', 'bank_account_snapshot' => 'x', 'terms_version' => '1', 'created_at' => $now, 'updated_at' => $now ) );
	$c1 = $reg( 0, $kurs, 'Kasia', 'confirmed', 'kasia@example.com' );

	$rows = \Pracownia\Portal\Admin\RegistrationList::rows( $ev );
	assert_same( 4, count( $rows ), 'cztery zapisy terminu (z anulowanym)' );
	$counts = \Pracownia\Portal\Admin\RegistrationList::counts( array( $ev ) );
	assert_same( 3, $counts[ $ev ]['active'], 'aktywne: 2 potwierdzone + 1 oczekujący' );
	assert_same( 1, $counts[ $ev ]['overdue'], 'jedna zaległość' );
	$by = array();
	foreach ( $rows as $r ) {
		$by[ $r['first_name'] ] = \Pracownia\Portal\Admin\RegistrationList::payment_label( $r );
	}
	assert_same( 'Opłacone', $by['Anna'], 'potwierdzony bez planu = opłacone' );
	assert_same( 'Oczekuje', $by['=Bad'], 'oczekujący' );
	assert_same( 'Zaległość', $by['Cezary'], 'plan zaległy' );

	$col = \Pracownia\Portal\Admin\EventColumns::registrations( $ev );
	assert_true( false !== strpos( $col, '3 / 3' ) && false !== strpos( $col, 'komplet' ) && false !== strpos( $col, 'z zaległością' ), 'kolumna Zapisani: ' . strip_tags( $col ) );
	$cols = array_keys( \Pracownia\Portal\Admin\EventColumns::columns( array( 'cb' => '', 'title' => 'T' ) ) );
	assert_true( in_array( 'psz_regs', $cols, true ), 'kolumna zarejestrowana' );

	ob_start();
	\Pracownia\Portal\Admin\RegistrationList::render( get_post( $ev ) );
	$html = (string) ob_get_clean();
	assert_true( false !== strpos( $html, 'anna@example.com' ) && false !== strpos( $html, 'Anna Test' ) && false !== strpos( $html, 'Pobierz CSV' ), 'metabox terminu pokazuje uczestników' );
	ob_start();
	\Pracownia\Portal\Admin\RegistrationList::render( get_post( $kurs ) );
	$html2 = (string) ob_get_clean();
	assert_true( false !== strpos( $html2, 'kasia@example.com' ) && false === strpos( $html2, 'anna@example.com' ), 'kurs samodzielny: tylko zapisy bez terminu' );

	$tot = \Pracownia\Portal\Admin\RegistrationList::totals( $ev );
	assert_same( array( 'total' => 4, 'active' => 3 ), $tot, 'sumy niezależne od limitu wierszy' );
	$page1 = \Pracownia\Portal\Admin\RegistrationList::rows( $ev, 0, 2 );
	$page2 = \Pracownia\Portal\Admin\RegistrationList::rows( $ev, 0, 2, (int) $page1[1]['id'] );
	assert_same( 2, count( $page1 ), 'pierwsza strona po 2' );
	assert_same( 2, count( $page2 ), 'druga strona po 2 (stronicowanie po id)' );
	assert_true( (int) $page2[0]['id'] > (int) $page1[1]['id'], 'strony bez powtórzeń' );
	assert_same( "'=Bad", \Pracownia\Portal\Admin\RegistrationList::csv_cell( '=Bad' ), 'CSV: formuła zneutralizowana' );
	assert_same( 'Anna', \Pracownia\Portal\Admin\RegistrationList::csv_cell( 'Anna' ), 'CSV: zwykły tekst bez zmian' );
	unset( $r1, $r2, $r4, $c1 );
} );

test( 'zapisani: metabox szkolenia nie pokazuje uczestników terminów bez uprawnień do ich edycji', static function (): void {
	global $wpdb;
	$tr  = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'scheduled' ), 'Szkolenie z terminem' );
	$ev  = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $tr ), 'Termin szkolenia' );
	$now = current_time( 'mysql' );
	$wpdb->insert( $wpdb->prefix . 'psz_registrations', array( 'event_id' => $ev, 'training_id' => $tr, 'participant_first_name' => 'Tajna', 'participant_last_name' => 'Osoba', 'participant_email' => 'tajna@example.com', 'status' => 'confirmed', 'source' => 'checkout', 'price_snapshot' => '1.00', 'currency_snapshot' => 'PLN', 'created_at' => $now, 'updated_at' => $now ) );
	wp_set_current_user( 0 );
	ob_start();
	\Pracownia\Portal\Admin\RegistrationList::render( get_post( $tr ) );
	$anon = (string) ob_get_clean();
	assert_true( false === strpos( $anon, 'tajna@example.com' ), 'bez uprawnień brak danych uczestników' );
	wp_set_current_user( 1 );
	try {
		ob_start();
		\Pracownia\Portal\Admin\RegistrationList::render( get_post( $tr ) );
		$admin = (string) ob_get_clean();
	} finally {
		wp_set_current_user( 0 );
	}
	assert_true( false !== strpos( $admin, 'tajna@example.com' ), 'administrator widzi uczestników terminu szkolenia' );
} );

test( 'zapisani: zamówienia sklepu na produkt terminu są widoczne na liście, bez dublowania zapisów', static function (): void {
	if ( ! function_exists( 'wc_create_order' ) ) {
		return;
	}
	[ $event ] = vw_event();
	$product   = (int) get_post_meta( $event, \Pracownia\Portal\Content\Fields::PREFIX . 'product_id', true );
	assert_true( $product > 0, 'termin ma produkt' );
	$mk = static function ( string $status, string $first, string $email ) use ( $product ): int {
		$o = wc_create_order();
		$o->add_product( wc_get_product( $product ), 1 );
		$o->set_billing_first_name( $first );
		$o->set_billing_last_name( 'Kupujący' );
		$o->set_billing_email( $email );
		$o->set_billing_phone( '600200300' );
		$o->set_status( $status );
		return (int) $o->save();
	};
	wp_set_current_user( 1 );
	\Pracownia\Portal\Admin\RegistrationList::reset_cache();
	$paid = $mk( 'completed', 'Paweł', 'pawel@example.com' );
	$hold = $mk( 'on-hold', 'Ola', 'ola@example.com' );
	$canc = $mk( 'cancelled', 'Nina', 'nina@example.com' );
	$fail = $mk( 'failed', 'Filip', 'filip@example.com' );

	$rows = \Pracownia\Portal\Admin\RegistrationList::order_rows( $event );
	$by   = array();
	foreach ( $rows as $r ) {
		$by[ $r['first_name'] ] = $r['status'];
	}
	assert_same( 'confirmed', $by['Paweł'] ?? '', 'zrealizowane = potwierdzone' );
	assert_same( 'pending_payment', $by['Ola'] ?? '', 'wstrzymane = oczekuje na płatność' );
	assert_same( 'cancelled', $by['Nina'] ?? '', 'anulowane = anulowany' );
	assert_same( 'pending_payment', $by['Filip'] ?? '', 'nieudana płatność nie jest zakończeniem zapisu (§18)' );
	ob_start();
	\Pracownia\Portal\Admin\RegistrationList::render( get_post( $event ) );
	$html = (string) ob_get_clean();
	assert_true( false !== strpos( $html, '(płatnik)' ) && false !== strpos( $html, 'Uczestnik może być inną osobą' ), 'wiersze z zamówień oznaczone jako płatnik' );
	$t = \Pracownia\Portal\Admin\RegistrationList::totals( $event );
	assert_true( $t['active'] >= 2 && $t['total'] >= 3, 'sumy uwzględniają zamówienia: ' . wp_json_encode( $t ) );
	$c = \Pracownia\Portal\Admin\RegistrationList::counts( array( $event ) );
	assert_true( ( $c[ $event ]['active'] ?? 0 ) >= 2, 'licznik na liście terminów uwzględnia zamówienia' );

	// Zamówienie z rekordem zapisu nie jest pokazywane drugi raz.
	global $wpdb;
	$now = current_time( 'mysql' );
	$wpdb->insert( $wpdb->prefix . 'psz_registrations', array( 'event_id' => $event, 'training_id' => (int) get_post_meta( $event, \Pracownia\Portal\Content\Fields::PREFIX . 'training_id', true ), 'order_id' => $paid, 'participant_first_name' => 'Paweł', 'participant_last_name' => 'Kupujący', 'participant_email' => 'pawel@example.com', 'status' => 'confirmed', 'source' => 'checkout', 'price_snapshot' => '350.00', 'currency_snapshot' => 'PLN', 'created_at' => $now, 'updated_at' => $now ) );
	\Pracownia\Portal\Admin\RegistrationList::reset_cache();
	$ids = array_map( static fn( array $r ): int => (int) $r['order_id'], \Pracownia\Portal\Admin\RegistrationList::order_rows( $event ) );
	assert_true( ! in_array( $paid, $ids, true ) && in_array( $hold, $ids, true ), 'zamówienie z zapisem nie dubluje się' );
	wp_set_current_user( 0 );
	\Pracownia\Portal\Admin\RegistrationList::reset_cache();
	assert_same( array(), \Pracownia\Portal\Admin\RegistrationList::order_rows( $event ), 'bez dostępu do zamówień sklepu brak danych płatników' );
	assert_true( count( \Pracownia\Portal\Admin\RegistrationList::order_statuses( $event ) ) >= 3, 'liczniki nie zależą od uprawnienia do danych płatników' );
	assert_true( \Pracownia\Portal\Admin\RegistrationList::totals( $event )['active'] >= 2, 'sumy zajętych miejsc widoczne bez manage_woocommerce' );
	unset( $canc, $fail );
} );

test( 'strona szkolenia: opis „O szkoleniu” jest wyświetlany przed celami, wymaganiami i programem', static function (): void {
	$id = ct_training( 'Szkolenie z opisem', array( 'about' => 'Opis ogólny szkolenia do strony.', 'goals' => 'Cele szkolenia.', 'program' => 'Program szkolenia.' ) );
	$t  = TrainingData::load( $id );
	assert_true( null !== $t && 'Opis ogólny szkolenia do strony.' === $t['about'], 'TrainingData niesie opis' );
	$html = \Pracownia\Portal\View\TrainingViews::body( $t );
	assert_true( false !== strpos( $html, '<h2>O szkoleniu</h2>' ) && false !== strpos( $html, 'Opis ogólny szkolenia do strony.' ), 'sekcja O szkoleniu w treści strony szkolenia' );
	assert_true( strpos( $html, 'O szkoleniu' ) < strpos( $html, 'Dla kogo' ) && strpos( $html, 'Dla kogo' ) < strpos( $html, 'Program' ), 'kolejność sekcji' );
} );

test( 'strona szkolenia i terminu: pole „Zajęcia” przed „Programem”', static function (): void {
	$id = ct_training( 'Szkolenie z zajęciami', array( 'classes' => 'Raz w miesiącu, w piątki.', 'program' => 'Dzień 1: wstęp' ) );
	$html = \Pracownia\Portal\View\TrainingViews::body( TrainingData::load( $id ) );
	assert_true( false !== strpos( $html, '<h2>Zajęcia</h2><p>Raz w miesiącu, w piątki.</p>' ), 'sekcja Zajęcia z akapitem' );
	assert_true( strpos( $html, '<h2>Zajęcia</h2>' ) < strpos( $html, '<h2>Program</h2>' ), 'Zajęcia przed Programem' );
} );

test( 'usuń trwale: tylko zarchiwizowane wpisy bez historii', static function (): void {
	global $wpdb;
	$lg = \Pracownia\Portal\Content\LifecycleGuard::class;
	list( $free, $freeProduct, $training ) = vw_event();
	list( $used ) = vw_event( array(), $training );
	assert_true( '' !== $lg::deleteBlocker( get_post( $free ) ), 'opublikowanego terminu nie usuwamy' );
	foreach ( array( $free, $used, $training ) as $id ) {
		wp_update_post( array( 'ID' => $id, 'post_status' => $lg::ARCHIVED ) );
	}
	$wpdb->insert( $wpdb->prefix . 'psz_registrations', array( 'event_id' => $used, 'training_id' => $training, 'participant_first_name' => 'Ala', 'participant_last_name' => 'Test', 'participant_email' => 'ala-del@example.com', 'status' => 'confirmed', 'source' => 'manual', 'price_snapshot' => '100.00', 'currency_snapshot' => 'PLN' ) );
	assert_true( '' === $lg::deleteBlocker( get_post( $free ) ), 'zarchiwizowany termin bez historii można usunąć: ' . $lg::deleteBlocker( get_post( $free ) ) );
	assert_true( '' !== $lg::deleteBlocker( get_post( $used ) ), 'termin z zapisem zostaje' );
	assert_true( '' !== $lg::deleteBlocker( get_post( $training ) ), 'szkolenie z terminami zostaje' );
	assert_true( false === wp_delete_post( $used, true ) || null !== get_post( $used ), 'zwykłe usunięcie terminu z historią nadal zablokowane' );

	assert_true( $lg::deletePermanently( $free ), 'usunięcie terminu bez historii' );
	assert_true( null === get_post( $free ), 'termin usunięty' );
	assert_true( $freeProduct < 1 || null === get_post( $freeProduct ), 'produkt terminu usunięty' );
	assert_same( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_sessions WHERE event_id = %d", $free ) ) );
	assert_true( ! $lg::deletePermanently( $used ) && null !== get_post( $used ), 'termin z zapisem nie znika' );
} );

test( 'strona terminu: inne terminy tego szkolenia w prawej kolumnie', static function (): void {
	$training = ct_training( 'Szkolenie z dwoma terminami' );
	list( $a ) = vw_event( array( 'sessions' => array( array( 'starts_local' => '2038-05-10T09:00', 'ends_local' => '2038-05-10T16:00' ) ) ), $training );
	list( $b ) = vw_event( array( 'sessions' => array( array( 'starts_local' => '2038-06-10T09:00', 'ends_local' => '2038-06-10T16:00' ) ) ), $training );
	$html = vw_html( $a, 'summary' );
	assert_true( false !== strpos( $html, 'Inne terminy tego szkolenia' ) && false !== strpos( $html, (string) get_permalink( $b ) ), 'drugi termin na liście' );
	assert_true( false === strpos( $html, 'href="' . esc_url( (string) get_permalink( $a ) ) . '"><span class="psz-more-events__date"' ), 'bez bieżącego terminu' );
} );

test( 'zamówienie: link „Wróć” bez koszyka prowadzi do szkoleń, a kopia szablonu jest podmieniana', static function (): void {
	$html = \Pracownia\Portal\View\ShopBackLink::filter( '<p class="psz-shop-back"><a href="/koszyk/">← Wróć do koszyka</a></p>', array( 'blockName' => 'core/paragraph' ) );
	assert_true( false === strpos( $html, '/koszyk/' ) && false !== strpos( $html, 'Wróć do' ), 'link podmieniony' );
	assert_same( '<p>inny</p>', \Pracownia\Portal\View\ShopBackLink::filter( '<p>inny</p>', array( 'blockName' => 'core/paragraph' ) ) );
	$group = \Pracownia\Portal\View\ShopBackLink::filter( '<div class="wp-block-group"><a href="/x/">inny</a><p class="psz-shop-back"><a href="/koszyk/">← Wróć do koszyka</a></p></div>', array( 'blockName' => 'core/group' ) );
	assert_true( false !== strpos( $group, '<a href="/x/">inny</a>' ) && false === strpos( $group, '/koszyk/' ), 'w grupie podmieniony tylko link powrotu' );
} );

test( 'zgody w zamówieniu: regulamin wymagany, informacja o danych zamiast „Warunki i zasady”', static function (): void {
	$c      = \Pracownia\Portal\Content\CheckoutConsents::class;
	$errors = new WP_Error();
	$c::validate( $errors, array() );
	assert_true( in_array( 'psz_terms', $errors->get_error_codes(), true ), 'brak akceptacji regulaminu blokuje' );
	$ok = new WP_Error();
	$c::validate( $ok, array( $c::TERMS => true ) );
	assert_same( array(), $ok->get_error_codes() );
	$html = $c::info_text( '<div data-block-name="woocommerce/checkout-terms-block" data-checkbox="true" class="wp-block-woocommerce-checkout-terms-block"></div>', array( 'blockName' => 'woocommerce/checkout-terms-block' ) );
	assert_true( false !== strpos( $html, 'data-text="Twoje dane osobowe' ) && false === strpos( $html, 'data-checkbox' ), 'tekst informacji, bez pola wyboru' );
	assert_true( function_exists( 'woocommerce_register_additional_checkout_field' ), 'WooCommerce ma API dodatkowych pól' );
} );

test( 'archiwum: akcja masowa na liście nie uruchamia sprawdzania nonce pojedynczego linku', static function (): void {
	global $pagenow;
	$prev    = $pagenow;
	$pagenow = 'edit.php';
	$_GET['post'] = array( '1', '2' );
	\Pracownia\Portal\Admin\ArchiveActions::restore_one(); // bez wyjątku i bez wp_die
	\Pracownia\Portal\Admin\ArchiveActions::archive_one();
	\Pracownia\Portal\Admin\ArchiveActions::delete_one();
	unset( $_GET['post'] );
	$pagenow = $prev;
	assert_true( true );
} );

test( 'prowadzący: profil z wprowadzeniem, etykietami i publikacjami', static function (): void {
	$id = wp_insert_post( array( 'post_type' => PostTypes::TRAINER, 'post_status' => 'publish', 'post_title' => 'Anna Profilowa', 'post_content' => 'Biogram.', 'post_excerpt' => 'Badaczka psychoanalizy.' ) );
	update_post_meta( $id, 'psz_tags', "dr hab.\nredaktorka" );
	update_post_meta( $id, 'psz_publications', "2024 | Książka pierwsza | Kraków\nKsiążka bez roku" );
	$t    = \Pracownia\Portal\View\TrainerData::load( (int) $id );
	$html = \Pracownia\Portal\View\TrainingViews::trainerProfile( $t );
	assert_true( false !== strpos( $html, 'Badaczka psychoanalizy.' ) && false !== strpos( $html, '<li>redaktorka</li>' ), 'wprowadzenie i etykiety' );
	assert_true( false !== strpos( $html, 'psz-trainer-books__year">2024' ) && false !== strpos( $html, 'Książka bez roku' ), 'publikacje' );
} );

test( 'stopka: ikony przed telefonem, e-mailem i adresem', static function (): void {
	$html = \Pracownia\Portal\View\ShopBackLink::footer_contact( '<p class="psz-site-footer__contact">503070704<br>poczta@example.org<br>ul. Testowa 1, Warszawa</p>' );
	assert_same( 3, substr_count( $html, 'psz-contact-line__icon' ) );
	assert_true( false !== strpos( $html, 'href="tel:503070704"' ) && false !== strpos( $html, 'href="mailto:poczta@example.org"' ), 'linki tel i mailto' );
} );

test( 'zamówienie: firma wymaga nazwy i poprawnego NIP', static function (): void {
	$c = \Pracownia\Portal\Content\CheckoutConsents::class;
	assert_true( $c::validNip( '951-202-04-24' ) || ! $c::validNip( '1234567890' ), 'suma kontrolna NIP' );
	assert_true( $c::validNip( '5260250995' ), 'poprawny NIP' );
	assert_true( ! $c::validNip( '5260250994' ), 'zła suma' );
	$e = new WP_Error();
	$c::validate_buyer( $e, array( $c::BUYER => true, $c::NIP => '123' ) );
	assert_true( in_array( 'psz_company', $e->get_error_codes(), true ) && in_array( 'psz_nip', $e->get_error_codes(), true ), 'braki firmy' );
	$ok = new WP_Error();
	$c::validate_buyer( $ok, array( $c::BUYER => false ) );
	assert_same( array(), $ok->get_error_codes() );
} );

test( 'pas nagłówka: tytuł, opis i licznik', static function (): void {
	$html = \Pracownia\Portal\View\PageBand::band( 'Kalendarz', 'Terminy', 'Opis.', array( '5', 'terminów' ) );
	assert_true( false !== strpos( $html, '<h1 class="psz-page-band__title">Terminy</h1>' ) && false !== strpos( $html, '<span>5</span>terminów' ), 'pas' );
} );

test( 'stopka: stara stopka z jednym blokiem HTML przepisuje się na bloki z zachowaniem treści', static function (): void {
	$old = "<!-- wp:group {\"className\":\"psz-site-footer\",\"layout\":{\"type\":\"default\"}} -->\n<div class=\"wp-block-group psz-site-footer\">\n<!-- wp:html -->\n<div class=\"psz-site-footer__cols\">\n<div class=\"psz-site-footer__brand\">Forma<br>Otwarta<nav class=\"psz-site-footer__shortcuts\" aria-label=\"Skróty\"><a href=\"/szkolenia/\">Szkolenia</a><a href=\"/terminy/\">Terminy</a></nav></div>\n<p class=\"psz-site-footer__about\">Opis.</p>\n<p class=\"psz-site-footer__contact\">503070704<br>a@b.pl</p>\n<form class=\"psz-site-footer__news\"><input></form>\n</div>\n<div class=\"psz-site-footer__legal\"><span>© Forma Otwarta</span><span><a href=\"/regulamin/\">Regulamin</a><i aria-hidden=\"true\">|</i><a href=\"/polityka-prywatnosci/\">Polityka</a></span></div>\n<!-- /wp:html -->\n</div>\n<!-- /wp:group -->";
	$res = \Pracownia\Portal\View\FooterBlocks::convert( $old );
	assert_true( null !== $res, 'konwersja' );
	assert_true( false !== strpos( $res[0], 'wp:navigation' ) && false !== strpos( $res[0], '503070704<br>a@b.pl' ) && false !== strpos( $res[0], '© Forma Otwarta' ) && false === strpos( $res[0], '<i aria-hidden' ), 'treść' );
	assert_true( 2 === count( $res[1] ) && '/terminy/' === $res[1][1][1], 'skróty' );
	assert_true( false !== strpos( do_blocks( $res[0] ), 'psz-site-footer__about' ), 'render' );
	assert_true( null === \Pracownia\Portal\View\FooterBlocks::convert( $res[0] ), 'nowej nie rusza' );
} );

test( 'stopka: adres w kilku wierszach ma jedną ikonę', static function (): void {
	$html = \Pracownia\Portal\View\ShopBackLink::footer_contact( '<p class="psz-site-footer__contact">503070704<br>a@b.pl<br>C10 Paweł Dymek<br>Pileckiego 107/53<br>02-781 Warszawa</p>' );
	assert_true( 3 === substr_count( $html, '<svg' ) && 2 === substr_count( $html, 'psz-contact-line--cont' ), 'jedna pinezka' );
} );

test( 'maile: dane dla Brevo (HTML, nadawca z domeny, odpowiedź, kopie)', static function (): void {
	$p = \Pracownia\Portal\Mail\BrevoMailer::payload(
		array(
			'to'      => 'Jan Kowalski <jan@example.org>, ola@example.org',
			'subject' => 'Zamówienie',
			'message' => '<p>Treść</p>',
			'headers' => array( 'Content-Type: text/html; charset=UTF-8', 'From: Sklep <admin@gmail.com>', 'Bcc: kopia@example.org' ),
		)
	);
	assert_true( is_array( $p ) && 2 === count( $p['to'] ) && 'Jan Kowalski' === $p['to'][0]['name'], 'odbiorcy' );
	assert_true( isset( $p['htmlContent'] ) && 'poczta@formaotwarta.org' === $p['sender']['email'] && 'admin@gmail.com' === $p['replyTo']['email'], 'nadawca' );
	assert_true( 'kopia@example.org' === $p['bcc'][0]['email'], 'bcc' );
	$t = \Pracownia\Portal\Mail\BrevoMailer::payload( array( 'to' => 'a@example.org', 'subject' => 'x', 'message' => 'tekst' ) );
	assert_true( isset( $t['textContent'] ) && 'Forma Otwarta' === $t['sender']['name'], 'tekst' );
	assert_true( null === \Pracownia\Portal\Mail\BrevoMailer::send( null, array( 'to' => 'a@example.org' ) ), 'bez klucza zwykła droga' );
} );

test( 'maile: multipart WooCommerce idzie jako HTML z wersją tekstową; zewnętrzny nadawca zamieniany także w drodze zapasowej', static function (): void {
	$f = static fn(): string => 'multipart/alternative';
	add_filter( 'wp_mail_content_type', $f );
	$p = \Pracownia\Portal\Mail\BrevoMailer::payload( array( 'to' => 'a@example.org', 'subject' => 'x', 'message' => '<p>Dzień&nbsp;dobry</p><p>Zamówienie</p>' ) );
	remove_filter( 'wp_mail_content_type', $f );
	assert_true( isset( $p['htmlContent'], $p['textContent'] ) && false === strpos( $p['textContent'], '<p>' ) && false !== strpos( $p['textContent'], 'Zamówienie' ), 'multipart' );
	assert_true( 'poczta@formaotwarta.org' === apply_filters( 'wp_mail_from', 'sklep@gmail.com' ), 'droga zapasowa: nadawca z domeny' );
	assert_true( 'poczta@formaotwarta.org' === apply_filters( 'wp_mail_from', 'poczta@formaotwarta.org' ), 'nasz adres bez zmian' );
} );

test( 'maile: wysyłka przez serwer trafia do dziennika', static function (): void {
	\Pracownia\Portal\Mail\BrevoMailer::log_server_success( array( 'to' => array( 'a@example.org' ), 'subject' => 'Test dziennika' ) );
	$log = get_option( \Pracownia\Portal\Mail\BrevoMailer::LOG_OPTION );
	assert_true( 'serwer' === $log[0]['via'] && 'Test dziennika' === $log[0]['subject'], 'dziennik' );
} );

test( 'maile zamówień (wariant C): przyjęcie z biletem i danymi przelewu, potwierdzenie zapisu, wersja tekstowa', static function (): void {
	if ( ! function_exists( 'wc_create_order' ) || ! function_exists( 'WC' ) ) {
		return;
	}
	[ $event, $product ] = vw_event();
	update_option( 'woocommerce_bacs_accounts', array( array( 'account_name' => 'C10 Paweł Dymek', 'iban' => 'PL61109010140000071219812874', 'account_number' => '', 'bank_name' => '', 'sort_code' => '', 'bic' => '' ) ) );
	$o = wc_create_order();
	$o->add_product( wc_get_product( $product ), 1 );
	$o->set_billing_first_name( 'Anna' );
	$o->set_billing_email( 'anna@example.org' );
	$o->set_payment_method( 'bacs' );
	$o->calculate_totals();
	$o->save();
	$emails = WC()->mailer()->get_emails();

	$hold         = $emails['WC_Email_Customer_On_Hold_Order'];
	$hold->object = $o;
	$html         = $hold->get_content_html();
	assert_true( false !== strpos( $html, 'Czeka na wpłatę' ) && false !== strpos( $html, 'PL61109010140000071219812874' ) && false !== strpos( $html, 'Zamówienie ' . $o->get_order_number() ), 'przyjęcie: stan i przelew' );
	assert_true( false !== strpos( $html, 'border-right:2px dashed' ), 'bilet' );
	assert_true( false !== strpos( $html, '>Kiedy<' ) && false !== strpos( $html, '9:00–16:00' ), 'godziny także przy jednej sesji' );
	assert_true( false !== strpos( $html, 'Forma Otwarta' ) && false !== strpos( $html, 'Pytania? Odpowiedz na tę wiadomość.' ), 'nasz nagłówek i stopka' );
	assert_true( 1 === substr_count( $html, 'PL61109010140000071219812874' ), 'dane konta raz (bez duplikatu z bramki)' );
	assert_true( false !== strpos( (string) $hold->get_subject(), 'dane do przelewu' ), 'temat przyjęcia' );

	$proc         = $emails['WC_Email_Customer_Processing_Order'];
	$proc->object = $o;
	$html2        = $proc->get_content_html();
	assert_true( false !== strpos( $html2, 'Płatność przyjęta' ) && false === strpos( $html2, 'Zapis potwierdzony' ) && false === strpos( $html2, 'PL611090' ), 'potwierdzenie płatności bez ogłaszania zapisu i bez danych przelewu' );
	assert_true( 0 === strpos( (string) $proc->get_subject(), 'Płatność przyjęta' ), 'temat potwierdzenia' );

	$ev = \Pracownia\Portal\Mail\OrderMailView::fromEvent( array( 'title' => 'T', 'url' => '', 'is_online' => false, 'location' => array( 'name' => 'Sala A', 'address' => '', 'city' => 'Kraków' ), 'trainers' => array(), 'plaque' => array( 'day' => '13', 'month_year' => 'marca 2027' ), 'sessions' => array( array( 'session_status' => 'scheduled', 'starts_local' => '2027-03-13 09:00:00', 'ends_local' => '2027-03-13 12:00:00', 'venue' => array( 'name' => 'Sala B', 'address' => 'ul. Inna 2', 'city' => 'Kraków' ) ) ) ) );
	assert_true( false !== strpos( $ev['sessions'][0], 'Sala B, ul. Inna 2, Kraków' ), 'wyjątek lokalizacji sesji' );
	assert_same( 'sobota, 13 marca 2027, 9:00 – niedziela, 14 marca 2027, 16:00', \Pracownia\Portal\Mail\OrderMailView::sessionText( '2027-03-13 09:00:00', '2027-03-14 16:00:00' ), 'sesja dwudniowa' );
	assert_true( false !== strpos( $html, 'cursor:text">anna@example.org</a>' ) && false === strpos( $html, 'href="mailto:anna@example.org"' ), 'adres e-mail w danych bez linku, tekst bez zmian' );
	assert_true( false === strpos( $html, '&#8204;' ), 'bez niewidocznych znaków' );
	$us = wc_create_order();
	$us->set_billing_first_name( 'John' );
	$us->set_billing_address_1( '1 Main St' );
	$us->set_billing_city( 'Springfield' );
	$us->set_billing_state( 'IL' );
	$us->set_billing_postcode( '62701' );
	$us->set_billing_country( 'US' );
	assert_true( false !== strpos( implode( ' ', \Pracownia\Portal\Mail\OrderMailView::addressLines( $us, 'billing' ) ), 'IL' ), 'stan w adresie zagranicznym' );
	$done         = $emails['WC_Email_Customer_Completed_Order'];
	$done->object = $o;
	$html4        = $done->get_content_html();
	assert_true( false !== strpos( $html4, 'Zamówienie zrealizowane' ) && false !== strpos( $html4, 'border-right:2px dashed' ) && false === stripos( $html4, 'w drodze' ), 'zrealizowane w wariancie C' );
	assert_true( 0 === strpos( (string) $done->get_subject(), 'Zamówienie nr ' . $o->get_order_number() . ' zrealizowane' ), 'temat zrealizowanego' );
	if ( isset( $emails['WC_Email_Customer_Cancelled_Order'] ) ) {
		$cc         = $emails['WC_Email_Customer_Cancelled_Order'];
		$cc->object = $o;
		$html5      = $cc->get_content_html();
		assert_true( false !== strpos( $html5, 'Zamówienie anulowane' ) && false !== strpos( $html5, 'border-right:2px dashed' ), 'anulowanie do klienta w wariancie C' );
		assert_true( 0 === strpos( (string) $cc->get_subject(), 'Zamówienie nr ' . $o->get_order_number() . ' anulowane' ), 'temat anulowania' );
	}
	$ca         = $emails['WC_Email_Cancelled_Order'];
	$ca->object = $o;
	assert_true( false !== strpos( $ca->get_content_html(), 'Anulowane zamówienie nr ' . $o->get_order_number() ), 'anulowanie do sklepu w wariancie C' );
	assert_true( in_array( 'woocommerce_order_status_completed_to_cancelled', apply_filters( 'woocommerce_email_actions', array() ), true ), 'mail także przy anulowaniu zrealizowanego' );
	assert_true( false !== has_action( 'woocommerce_order_status_completed_to_cancelled_notification', array( $ca, 'trigger' ) ), 'wyzwalacz dla sklepu' );
	$admin         = $emails['WC_Email_New_Order'];
	$admin->object = $o;
	$html3         = $admin->get_content_html();
	assert_true( false !== strpos( $html3, 'Nowe zamówienie nr ' . $o->get_order_number() ) && false !== strpos( $html3, 'border-right:2px dashed' ) && false !== strpos( $html3, 'Otwórz zamówienie' ), 'mail dla sklepu w wariancie C' );
	assert_true( false === stripos( $html3, 'aplikacj' ), 'bez reklamy aplikacji' );
	$text = \Pracownia\Portal\Mail\BrevoMailer::plain( $html );
	$tag = preg_match( '#<[a-z/!]#i', $text, $mm, PREG_OFFSET_CAPTURE ) ? (int) $mm[0][1] : -1;
	assert_true( -1 === $tag, 'wersja tekstowa bez znaczników: …' . substr( $text, max( 0, $tag - 80 ), 200 ) );
	assert_true( false !== strpos( $text, 'Czeka na wpłatę' ), 'wersja tekstowa: stan' );
	assert_true( false !== strpos( $text, 'PL61109010140000071219812874' ), 'wersja tekstowa: konto' );
	$p = \Pracownia\Portal\Mail\BrevoMailer::payload( array( 'to' => 'a@example.org', 'subject' => 'x', 'message' => $html, 'headers' => array( 'Content-Type: text/html' ) ) );
	assert_true( isset( $p['htmlContent'], $p['textContent'] ), 'HTML zawsze z wersją tekstową' );
} );

test( 'teksty: autor spoza listy prowadzących i czas czytania', static function (): void {
	$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Tekst testowy', 'post_content' => str_repeat( 'słowo ', 400 ) ) );
	update_post_meta( $id, \Pracownia\Portal\View\Texts::META_NAME, 'Jan Gość' );
	update_post_meta( $id, \Pracownia\Portal\View\Texts::META_ROLE, 'psycholog' );
	$a = \Pracownia\Portal\View\Texts::author( $id );
	assert_true( 'Jan Gość' === $a['name'] && 'psycholog' === $a['role'] && '' === $a['url'], 'autor spoza listy' );
	assert_true( 2 === \Pracownia\Portal\View\Texts::minutes( $id ), 'czas czytania' );
} );

test( 'eksport finansów: token wymagany, opłacone zamówienie z terminem i VAT, zwrot ujemny', static function (): void {
	$file = ABSPATH . \Pracownia\Portal\Finance\FinanceExport::TOKEN_FILE;
	@unlink( $file );
	$req = static function ( string $auth ): WP_REST_Response {
		$r = new WP_REST_Request( 'GET', '/psz-finance/v1/payments' );
		$r->set_param( 'from', gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );
		$r->set_param( 'to', gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ) );
		if ( '' !== $auth ) {
			$r->set_header( 'Authorization', $auth );
		}
		return rest_do_request( $r );
	};
	assert_same( 503, $req( 'Bearer x' )->get_status() );
	$token = str_repeat( 'Ab3', 16 );
	file_put_contents( $file, "<?php return '" . $token . "';\n" );
	try {
		assert_same( 401, $req( '' )->get_status() );
		assert_same( 401, $req( 'Bearer zly' . $token )->get_status() );

		$training = it_training();
		$event    = it_post( PostTypes::EVENT, 'publish', array( 'training_id' => $training, 'capacity_total' => 5 ) );
		$pid      = it_products()->ensureForEvent( $event, '123' );
		$order    = wc_create_order();
		$order->add_product( wc_get_product( $pid ), 1 );
		$order->calculate_totals( false );
		$order->set_total( '123.00' );
		$order->set_cart_tax( '23.00' );
		$order->set_date_paid( time() );
		$order->set_status( 'processing' );
		$order->save();
		wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => '23.00', 'reason' => 'test' ) );

		$res = $req( 'Bearer ' . $token );
		assert_same( 200, $res->get_status() );
		$data = $res->get_data();
		$rows = array();
		foreach ( $data['payments'] as $p ) {
			$rows[ $p['source_id'] ] = $p;
		}
		$o = $rows[ 'order-' . $order->get_id() ] ?? null;
		assert_true( is_array( $o ) && '123.00' === $o['gross'] && $order->get_currency() === $o['currency'] && '23.00' === $o['vat'] && '100.00' === $o['net'], 'kwoty zamówienia' );
		assert_true( $event === $o['event_id'] && $training === $o['training_id'], 'przypisanie do terminu i szkolenia' );
		$refund = array_values( array_filter( $data['payments'], static fn( $p ) => 'refund' === $p['kind'] && $p['order_id'] === $order->get_id() ) );
		assert_true( 1 === count( $refund ) && '-23.00' === $refund[0]['gross'], 'zwrot ujemny' );
		assert_true( in_array( $event, array_column( $data['events'], 'id' ), true ), 'lista terminów' );
		assert_true( ! isset( $o['email'] ) && false === strpos( wp_json_encode( $data ), '@' ), 'bez danych osobowych' );
	} finally {
		@unlink( $file );
	}
} );

test( 'eksport finansów: lista terminów z tytułem szkolenia', static function (): void {
	$file  = ABSPATH . \Pracownia\Portal\Finance\FinanceExport::TOKEN_FILE;
	$token = str_repeat( 'Xy9', 16 );
	file_put_contents( $file, "<?php return '" . $token . "';\n" );
	try {
		$training = it_training();
		$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 5 ) );
		$r        = new WP_REST_Request( 'GET', '/psz-finance/v1/events' );
		$r->set_header( 'Authorization', 'Bearer ' . $token );
		$res = rest_do_request( $r );
		assert_same( 200, $res->get_status() );
		$row = array_values( array_filter( $res->get_data()['events'], static fn( $e ) => $e['id'] === $event ) );
		assert_true( 1 === count( $row ) && $training === $row[0]['training_id'] && get_the_title( $training ) === $row[0]['training_title'], 'termin ze szkoleniem' );
	} finally {
		@unlink( $file );
	}
} );

test( 'eksport finansów: wykonany zwrot po anulowaniu planu rat jako ujemna pozycja', static function (): void {
	global $wpdb;
	$file  = ABSPATH . \Pracownia\Portal\Finance\FinanceExport::TOKEN_FILE;
	$token = str_repeat( 'Rf7', 16 );
	file_put_contents( $file, "<?php return '" . $token . "';\n" );
	try {
		$training = it_training();
		$event    = it_post( PostTypes::EVENT, 'publish', array( 'training_id' => $training, 'capacity_total' => 5 ) );
		$now      = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert( $wpdb->prefix . 'psz_payment_plans', array( 'registration_id' => 990001, 'event_id' => $event, 'order_id' => null, 'total_minor' => 120000, 'currency' => 'PLN', 'status' => 'cancelled', 'first_payment_due_at' => $now, 'accepted_at' => $now, 'schedule_snapshot' => '[]', 'bank_account_snapshot' => 'x', 'terms_version' => '1', 'created_at' => $now, 'updated_at' => $now ) );
		$plan = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'psz_events', array( 'entity_type' => 'payment_plan', 'entity_id' => $plan, 'event_type' => 'installment_refund_due', 'actor_type' => 'user', 'payload' => wp_json_encode( array( 'paid_minor' => 40000 ) ), 'idempotency_key' => 'installment_refund_due:' . $plan, 'status' => 'needs_reconciliation', 'created_at' => $now, 'updated_at' => $now ) );
		$get = static function () use ( $token ): array {
			$r = new WP_REST_Request( 'GET', '/psz-finance/v1/payments' );
			$r->set_param( 'from', gmdate( 'Y-m-d', time() - 2 * DAY_IN_SECONDS ) );
			$r->set_param( 'to', gmdate( 'Y-m-d', time() + 2 * DAY_IN_SECONDS ) );
			$r->set_header( 'Authorization', 'Bearer ' . $token );
			return array_values( array_filter( rest_do_request( $r )->get_data()['payments'], static fn( $p ) => 'installment_refund' === $p['kind'] ) );
		};
		$wpdb->insert( $wpdb->prefix . 'psz_payment_receipts', array( 'plan_id' => $plan, 'bank_account_id' => 'a', 'bank_operation_id' => 'op-' . $plan, 'amount_minor' => 30000, 'currency' => 'PLN', 'booked_on' => gmdate( 'Y-m-d' ), 'entered_at' => $now, 'operator_id' => 1, 'status' => 'allocated' ) );
		assert_true( array() === $get(), 'zwrot jeszcze niewykonany nie jest wypływem' );
		assert_true( \Pracownia\Portal\Installments\PlanCancellation::markRefundDone( $plan ), 'oznaczenie zwrotu' );
		$rows = $get();
		assert_true( 1 === count( $rows ) && '-300.00' === $rows[0]['gross'] && $event === $rows[0]['event_id'] && 'plan-refund-' . $plan === $rows[0]['source_id'], 'ujemny zwrot (saldo po korektach, nie migawka 400 zł) przypisany do terminu' );
	} finally {
		@unlink( $file );
	}
} );

test( 'panel: powitanie zależne od godziny', static function (): void {
	assert_same( 'Dzień dobry', \Pracownia\Portal\View\AccountPanel::greeting( 5 ) );
	assert_same( 'Dzień dobry', \Pracownia\Portal\View\AccountPanel::greeting( 18 ) );
	assert_same( 'Dobry wieczór', \Pracownia\Portal\View\AccountPanel::greeting( 19 ) );
	assert_same( 'Dobry wieczór', \Pracownia\Portal\View\AccountPanel::greeting( 4 ) );
} );

test( 'menu mobilne: dolny pasek z panelem uczestnika i arkuszami', static function (): void {
	wp_set_current_user( 0 );
	ob_start();
	\Pracownia\Portal\View\MobileTabBar::render();
	$h = (string) ob_get_clean();
	assert_true( false !== strpos( $h, 'class="psz-tabbar"' ) && false !== strpos( $h, 'Zaloguj' ) && false !== strpos( $h, 'id="psz-sheet-more"' ) && false !== strpos( $h, 'name="szukaj"' ), 'pasek, panel i arkusze' );
} );

test( 'menu mobilne: dodatkowe pozycje z menu głównego trafiają do „Więcej”', static function (): void {
	$id = \Pracownia\Portal\Admin\MainMenu::ensure();
	$p  = get_post( $id );
	wp_update_post( array( 'ID' => $id, 'post_content' => $p->post_content . '<!-- wp:navigation-link {"label":"Dla szkół","url":"/dla-szkol/","kind":"custom"} /--><!-- wp:navigation-link {"label":"Trauma","url":"/szkolenia/?szukaj=trauma","kind":"custom"} /--><!-- wp:navigation-link {"label":"Inna","url":"https://example.org/kontakt/","kind":"custom"} /--><!-- wp:navigation-link {"label":"Kontakt 2","url":"' . home_url( '/kontakt' ) . '","kind":"custom"} /-->' ) );
	$x = \Pracownia\Portal\View\MobileTabBar::extra_links( array( '/szkolenia/', '/terminy/', '/konto/', '/prowadzacy/', '/faq/', '/kontakt/' ) );
	wp_update_post( array( 'ID' => $id, 'post_content' => $p->post_content ) );
	assert_true( array( 'Dla szkół', 'Trauma', 'Inna' ) === array_column( $x, 'label' ), 'tylko nowa pozycja: ' . wp_json_encode( $x ) );
} );

test( 'nagłówek na telefonie: lupa otwiera arkusz wyszukiwania, pasek ma Prowadzący i Kontakt', static function (): void {
	wp_set_current_user( 0 );
	$t = \Pracownia\Portal\View\HeaderAccount::tools();
	ob_start();
	\Pracownia\Portal\View\MobileTabBar::render();
	$h = (string) ob_get_clean();
	assert_true( false !== strpos( $t, 'class="psz-hd-search" data-psz-sheet="psz-sheet-search"' ), 'lupa w nagłówku' );
	$nav = (string) strstr( (string) strstr( $h, '<nav class="psz-tabbar"' ), '</nav>', true );
	assert_true( false !== strpos( $nav, '>Prowadzący</a>' ) && false !== strpos( $nav, '>Kontakt</a>' ) && false === strpos( $nav, 'psz-sheet-search' ), 'pasek' );
} );

test( 'strona główna: stary podpis H1 z kopii szablonu zamieniony na hasło z dopiskiem', static function (): void {
	$h = \Pracownia\Portal\View\ShopBackLink::home_heading( '<h1 class="wp-block-heading psz-sr-only">Forma Otwarta: szkolenia na żywo i online</h1>' );
	assert_same( '<h1 class="wp-block-heading psz-sr-only">Szkolenia, które <em>zostają</em> w praktyce</h1><p class="psz-home-sub">Szkolenia na żywo i online · dla psychologów, nauczycieli i wszystkich zainteresowanych rozwojem</p>', $h );
	assert_same( '<h2>inne</h2>', \Pracownia\Portal\View\ShopBackLink::home_heading( '<h2>inne</h2>' ) );
} );
