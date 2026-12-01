<?php
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Domain\PolishDate;
use Pracownia\Portal\View\Blocks;
use Pracownia\Portal\View\EventData;
use Pracownia\Portal\View\EventQuery;
use Pracownia\Portal\View\TrainingQuery;

/** Lokalizacja z miastem. */
function cal_loc( string $city, string $name = 'Sala' ): int {
	return it_post( PostTypes::LOCATION, 'publish', array( 'city' => $city, 'is_active' => true ), $name );
}

function cal_session( string $day ): array {
	return array( array( 'starts_local' => $day . 'T09:00', 'ends_local' => $day . 'T16:00' ) );
}

test( 'kalendarz §8.2: reguła adresu /terminy/kalendarz/ i zmienna widoku', static function (): void {
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
	foreach ( array( PostTypes::TRAINING, PostTypes::EVENT, PostTypes::TRAINER ) as $type ) {
		unregister_post_type( $type );
	}
	PostTypes::register();
	flush_rewrite_rules( false );
	$rules = (array) get_option( 'rewrite_rules' );
	assert_same( 'index.php?post_type=psz_event&psz_view=calendar', $rules['^terminy/kalendarz/?$'] ?? null );
	$keys = array_keys( $rules );
	assert_true( array_search( '^terminy/kalendarz/?$', $keys, true ) < array_search( 'terminy/([^/]+)(?:/([0-9]+))?/?$', $keys, true ), 'kalendarz przed pojedynczym terminem' );
	assert_true( in_array( 'psz_view', $GLOBALS['wp']->public_query_vars, true ) || in_array( 'psz_view', apply_filters( 'query_vars', array() ), true ) );
} );

test( 'kalendarz: sesje miesiąca, filtry miasto i format, tylko nadchodzące i opublikowane', static function (): void {
	$krk = cal_loc( 'Kraków' );
	$tr  = it_training();
	list( $inKrk )    = vw_event( array( 'location_id' => (string) $krk, 'sessions' => array_merge( cal_session( '2038-03-05' ), cal_session( '2038-03-06' ) ) ), $tr );
	list( $online )   = vw_event( array( 'sessions' => cal_session( '2038-03-20' ) ), $tr );
	list( $nextMonth ) = vw_event( array( 'sessions' => cal_session( '2038-04-02' ) ), $tr );
	list( $draft )    = vw_event( array( 'sessions' => cal_session( '2038-03-10' ) ), $tr, 'draft' );
	list( $past )     = vw_event( array( 'sessions' => cal_session( '2020-03-10' ) ), $tr );
	$cancelled = vw_event( array( 'sessions' => cal_session( '2038-03-12' ) ), $tr );
	update_post_meta( $cancelled[0], 'psz_domain_status', 'cancelled' );

	$ids = array_column( EventQuery::sessionsInMonth( 2038, 3 ), 'event_id' );
	assert_same( array( $inKrk, $inKrk, $online ), $ids, 'chronologicznie; dwie sesje jednego terminu; bez szkicu, odwołanego i innych miesięcy' );
	assert_same( array(), EventQuery::sessionsInMonth( 2020, 3 ), 'przeszłe terminy nie trafiają do kalendarza' );

	assert_same( array( $inKrk, $inKrk ), array_column( EventQuery::sessionsInMonth( 2038, 3, array( 'city' => 'Kraków' ) ), 'event_id' ) );
	assert_same( array( $online ), array_column( EventQuery::sessionsInMonth( 2038, 3, array( 'format' => 'online' ) ), 'event_id' ) );
	assert_same( array( $inKrk, $inKrk ), array_column( EventQuery::sessionsInMonth( 2038, 3, array( 'format' => 'stacjonarne' ) ), 'event_id' ) );
	assert_same( array(), EventQuery::sessionsInMonth( 2038, 3, array( 'city' => 'Gdynia' ) ) );
	$first = (string) EventQuery::firstUpcomingMonth( array( 'city' => 'Kraków' ) );
	assert_true( 1 === preg_match( '/^\d{4}-\d{2}$/', $first ) && $first <= '2038-03', 'miesiąc startowy: ' . $first );
	assert_true( in_array( 'Kraków', EventQuery::cities(), true ) );
} );

test( 'kalendarz: render — siatka, lista tekstowa, nawigacja miesięcy i filtry w adresach', static function (): void {
	$krk   = cal_loc( 'Kraków' );
	$month = gmdate( 'Y-m', (int) strtotime( '+10 months' ) ); // kalendarz obejmuje 36 miesięcy od dziś
	$title = PolishDate::monthTitle( (int) substr( $month, 0, 4 ), (int) substr( $month, 5, 2 ) );
	list( $event ) = vw_event( array( 'location_id' => (string) $krk, 'sessions' => cal_session( $month . '-14' ) ) );
	set_query_var( 'psz_view', 'calendar' );
	$_GET = array( 'miesiac' => $month, 'miasto' => 'Kraków' );
	try {
		$html = Blocks::render_events_browser();
	} finally {
		$_GET = array();
		set_query_var( 'psz_view', '' );
	}

	foreach ( array( 'psz-calendar__grid', $title, 'psz-calendar__list', 'Kraków', 'rel="prev"', 'rel="next"', 'aria-current="page"', 'Aktywne filtry', 'Usuń filtr: Miasto Kraków', 'kalendarz/' ) as $needle ) {
		assert_true( false !== strpos( $html, $needle ), "brak „{$needle}”" );
	}
	assert_true( false !== strpos( $html, 'miasto=Krak' ), 'filtr zachowany w nawigacji' );
	assert_true( false === strpos( $html, 'Brak terminów w tym miesiącu' ), 'miesiąc z terminem nie jest pusty' );

	$_GET = array( 'miesiac' => gmdate( 'Y-m', (int) strtotime( '+20 months' ) ) );
	set_query_var( 'psz_view', 'calendar' );
	try {
		$empty = Blocks::render_events_browser();
	} finally {
		$_GET = array();
		set_query_var( 'psz_view', '' );
	}
	assert_true( false !== strpos( $empty, 'Brak terminów w tym miesiącu' ) );
} );

test( 'kalendarz: niepoprawne parametry nie psują widoku', static function (): void {
	set_query_var( 'psz_view', 'calendar' );
	foreach ( array( array( 'miesiac' => '2038-13' ), array( 'miesiac' => 'abc' ), array( 'miesiac' => '1999-01' ), array( 'miasto' => "' OR 1=1 --" ), array( 'format' => 'xyz' ) ) as $get ) {
		$_GET = $get;
		$html = Blocks::render_events_browser();
		assert_true( false !== strpos( $html, 'psz-calendar' ), 'renderuje się dla ' . json_encode( $get ) );
		assert_true( false === strpos( $html, "' OR 1=1" ), 'wartość nie trafia do HTML' );
	}
	$_GET = array();
	set_query_var( 'psz_view', '' );
} );

test( 'terminy §8: lista z filtrami miasto/format', static function (): void {
	$wro = cal_loc( 'Wrocław' );
	$tr  = it_training();
	list( $stat ) = vw_event( array( 'location_id' => (string) $wro, 'sessions' => cal_session( '2038-08-01' ) ), $tr );
	list( $onl )  = vw_event( array( 'sessions' => cal_session( '2038-08-02' ) ), $tr );

	assert_same( array( $stat ), EventQuery::upcoming( 50, $tr, 0, 0, array( 'city' => 'Wrocław' ) ) );
	assert_same( array( $onl ), EventQuery::upcoming( 50, $tr, 0, 0, array( 'format' => 'online' ) ) );
	assert_same( array( $stat, $onl ), EventQuery::upcoming( 50, $tr ) );

	$_GET = array( 'miasto' => 'Wrocław' );
	$html = Blocks::render_events_browser();
	$_GET = array();
	assert_true( false !== strpos( $html, 'psz-event-card' ) && false !== strpos( $html, 'Miasto: Wrocław' ) );
	assert_true( false !== strpos( $html, 'href' ) );
} );

test( 'katalog §7.2: filtry temat/format/grupa/poziom i miasto, aktywne filtry usuwalne pojedynczo', static function (): void {
	$training = ct_training( 'Szkolenie filtrowane kwarc' );
	$other    = ct_training( 'Szkolenie inne kwarc' );
	wp_set_object_terms( $training, array( 'Emocje filtr' ), 'psz_topic' );
	wp_set_object_terms( $training, array( 'Nauczyciele filtr' ), 'psz_audience' );
	wp_set_object_terms( $other, array( 'Trauma filtr' ), 'psz_topic' );
	$slug = get_term_by( 'name', 'Emocje filtr', 'psz_topic' )->slug;

	assert_same( array( $training ), TrainingQuery::search( 'kwarc', '', 1, 12, array( 'temat' => $slug ) )['ids'] );
	assert_same( 2, TrainingQuery::search( 'kwarc' )['total'] );
	assert_same( 0, TrainingQuery::search( 'kwarc', '', 1, 12, array( 'grupa' => 'nie-ma-takiej' ) )['total'] );

	$krk = cal_loc( 'Poznań' );
	vw_event( array( 'location_id' => (string) $krk, 'sessions' => cal_session( '2038-09-01' ) ), $training );
	assert_same( array( $training ), TrainingQuery::search( 'kwarc', '', 1, 12, array( 'miasto' => 'Poznań' ) )['ids'] );
	assert_same( 0, TrainingQuery::search( 'kwarc', '', 1, 12, array( 'miasto' => 'Nieistniejące' ) )['total'] );

	$_GET = array( 'szukaj' => 'kwarc', 'temat' => $slug, 'miasto' => 'Poznań' );
	$html = do_blocks( '<!-- wp:pracownia/training-list {"paged":true} /-->' );
	$_GET = array();
	foreach ( array( 'Szkolenie filtrowane kwarc', 'Aktywne filtry', 'Usuń filtr: Temat Emocje filtr', 'Usuń filtr: Miasto Poznań', 'Wyczyść wszystkie filtry', 'name="temat"', 'name="miasto"' ) as $needle ) {
		assert_true( false !== strpos( $html, $needle ), "brak „{$needle}”" );
	}
	assert_true( false === strpos( $html, 'Szkolenie inne kwarc' ), 'filtr zawęża wyniki' );

	$_GET = array( 'szukaj' => 'kwarc', 'temat' => 'nieistniejacy-temat' );
	$ignored = do_blocks( '<!-- wp:pracownia/training-list {"paged":true} /-->' );
	$_GET    = array();
	assert_true( false !== strpos( $ignored, 'Szkolenie inne kwarc' ), 'nieznany termin taksonomii jest ignorowany' );
} );

test( 'daty: nazwa miesiąca w mianowniku', static function (): void {
	assert_same( 'marzec 2027', PolishDate::monthTitle( 2027, 3 ) );
	assert_same( 'grudzień 2027', PolishDate::monthTitle( 2027, 12 ) );
} );

test( 'kalendarz: lista pokazuje dni sesji nieciągłych i stan sprzedaży', static function (): void {
	$month = gmdate( 'Y-m', (int) strtotime( '+5 months' ) );
	$y     = (int) substr( $month, 0, 4 );
	$m     = (int) substr( $month, 5, 2 );
	$events = array( 7 => array(
		'url' => 'http://localhost/terminy/x/', 'title' => 'Program X', 'range' => '5 – 19 ' . PolishDate::monthTitle( $y, $m ),
		'is_online' => false, 'location' => array( 'city' => 'Kraków' ), 'state' => 'sold_out', 'state_label' => 'Wyprzedane',
	) );
	$sessions = array(
		array( 'event_id' => 7, 'starts_local' => $month . '-05 09:00:00' ),
		array( 'event_id' => 7, 'starts_local' => $month . '-19 09:00:00' ),
	);
	$html = \Pracownia\Portal\View\CalendarViews::calendar( $y, $m, $sessions, $events, array(), 'http://localhost/terminy/kalendarz/' );
	assert_true( false !== strpos( $html, '5 ' ) && false !== strpos( $html, '19 ' ), 'oba dni sesji na liście' );
	assert_true( substr_count( $html, 'Wyprzedane' ) >= 2, 'stan sprzedaży w siatce i na liście' );
	assert_true( false !== strpos( $html, 'psz-status--sold_out' ), $html );
} );
