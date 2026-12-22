<?php
use Pracownia\Portal\Admin\EventForm;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\TrainerRelations;
use Pracownia\Portal\View\EventData;
use Pracownia\Portal\View\EventQuery;
use Pracownia\Portal\View\EventViews;

/** Opublikowany termin przez formularz edytora. @return array{0:int,1:int,2:int} [termin, produkt, szkolenie] */
function vw_event( array $over = array(), ?int $training = null, string $status = 'publish' ): array {
	ed_tz();
	$training = $training ?? it_training();
	$event    = it_post( PostTypes::EVENT );
	$errors   = EventForm::save( $event, ed_event_input( $training, $over ) );
	if ( array() !== $errors ) {
		throw new RuntimeException( 'Termin testowy niepoprawny: ' . json_encode( $errors ) );
	}
	if ( 'publish' === $status ) {
		wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	}
	return array( $event, (int) get_post_meta( $event, 'psz_product_id', true ), $training );
}

function vw_html( int $eventId, string $method ): string {
	return EventViews::$method( EventData::load( $eventId ) );
}

test( 'widoki: szablony motywu używają wyłącznie zarejestrowanych bloków', static function (): void {
	$dir = dirname( __DIR__, 4 ) . '/themes/pracownia-rozwoju/templates';
	$registry = WP_Block_Type_Registry::get_instance();
	$seen = 0;
	foreach ( glob( $dir . '/*.html' ) as $file ) {
		$walk = static function ( array $blocks ) use ( &$walk, $registry, $file, &$seen ): void {
			foreach ( $blocks as $b ) {
				if ( ! empty( $b['blockName'] ) && 0 === strpos( $b['blockName'], 'pracownia/' ) ) {
					assert_true( $registry->is_registered( $b['blockName'] ), basename( $file ) . ': niezarejestrowany blok ' . $b['blockName'] );
					++$seen;
				}
				$walk( $b['innerBlocks'] ?? array() );
			}
		};
		$walk( parse_blocks( (string) file_get_contents( $file ) ) );
	}
	assert_true( $seen >= 6, 'szablony używają bloków wtyczki' );
	assert_true( is_file( $dir . '/single-psz_event.html' ) && is_file( $dir . '/archive-psz_event.html' ) && is_file( $dir . '/front-page.html' ) );
} );

test( 'widoki §4: adresy archiwów i terminu zgodne ze specyfikacją', static function (): void {
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
	// Typy treści rejestrowane są na init, przed ustawieniem struktury — zarejestruj ponownie.
	foreach ( array( PostTypes::EVENT, PostTypes::TRAINING, PostTypes::TRAINER ) as $type ) {
		unregister_post_type( $type );
	}
	PostTypes::register();
	flush_rewrite_rules( false );
	assert_same( home_url( '/terminy/' ), get_post_type_archive_link( PostTypes::EVENT ) );
	assert_same( home_url( '/szkolenia/' ), get_post_type_archive_link( PostTypes::TRAINING ) );
	assert_same( home_url( '/prowadzacy/' ), get_post_type_archive_link( PostTypes::TRAINER ) );

	$loc = it_post( PostTypes::LOCATION, 'publish', array( 'city' => 'Gdańsk', 'is_active' => true ), 'Sala A' );
	$tr  = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'scheduled', 'schedule_kind' => 'short_program' ), 'Praca z traumą' );
	list( $event ) = vw_event( array( 'location_id' => (string) $loc, 'sessions' => array( array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-14T16:00' ) ) ), $tr, 'draft' );
	assert_same( 'praca-z-trauma-gdansk-2037-03-14', get_post_field( 'post_name', $event ) );
	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	assert_same( home_url( '/terminy/praca-z-trauma-gdansk-2037-03-14/' ), get_permalink( $event ) );

	list( $online ) = vw_event( array(), $tr, 'draft' );
	assert_same( 'praca-z-trauma-online-2037-03-10', get_post_field( 'post_name', $online ) );
} );

test( 'widoki §10: strona terminu — plakieta, cena, miejsca, przycisk zakupu', static function (): void {
	list( $event, $pid ) = vw_event( array( 'sessions' => array( array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-15T16:00' ) ) ) );
	$e = EventData::load( $event );
	assert_same( 'available', $e['state'] );
	assert_same( 12, $e['seats_left'] );
	assert_true( $e['can_buy'] );

	$html = EventViews::summary( $e );
	foreach ( array( 'psz-plaque', 'niedz.', '14–15', 'marca 2037', '9:00–16:00', 'Certyfikat uczestnictwa', 'Zostało 12 z 12 miejsc', 'Kup miejsce', 'add-to-cart=' . $pid, 'cena za jedno miejsce', 'psz-buy-bar', 'Online' ) as $needle ) {
		assert_true( false !== strpos( $html, $needle ), "brak „{$needle}”" );
	}

	assert_same( 'done', it_service()->acquire( $pid, 'vw-1', it_registration( 'vw@example.com' ) )->status );
	assert_true( false !== strpos( vw_html( $event, 'summary' ), 'Zostało 11 z 12 miejsc' ), 'liczba miejsc odświeżona z WooCommerce' );
} );

test( 'widoki §10.3: stany niedostępności nie pokazują przycisku zakupu', static function (): void {
	list( $event, $pid ) = vw_event();
	foreach ( array( 'cancelled' => 'Termin odwołany', 'postponed' => 'Termin przełożony' ) as $status => $label ) {
		update_post_meta( $event, 'psz_domain_status', $status );
		$html = vw_html( $event, 'summary' );
		assert_true( false !== strpos( $html, $label ), $status );
		assert_true( false === strpos( $html, 'Kup miejsce' ), "{$status}: brak przycisku" );
		assert_true( false === strpos( $html, 'psz-buy-bar' ), "{$status}: brak paska mobilnego" );
	}
	update_post_meta( $event, 'psz_domain_status', 'normal' );

	update_post_meta( $event, 'psz_sale_end_utc', '2000-01-01 00:00:00' );
	assert_true( false !== strpos( vw_html( $event, 'summary' ), 'Sprzedaż zakończona' ) );
	assert_true( false === strpos( vw_html( $event, 'summary' ), 'Kup miejsce' ) );
	update_post_meta( $event, 'psz_sale_end_utc', '2099-01-01 00:00:00' );

	update_post_meta( $pid, '_stock', 0 );
	clean_post_cache( $pid );
	$html = vw_html( $event, 'summary' );
	assert_true( false !== strpos( $html, 'Brak miejsc' ) && false === strpos( $html, 'Kup miejsce' ) );
} );

test( 'widoki §10.3: ostatnie miejsca i próg', static function (): void {
	list( $event ) = vw_event( array( 'capacity_total' => '3' ) );
	$html = vw_html( $event, 'summary' );
	assert_true( false !== strpos( $html, 'Ostatnie miejsca' ) && false !== strpos( $html, 'Zostało 3 z 3 miejsc' ) && false !== strpos( $html, 'Kup miejsce' ) );
} );

test( 'widoki: sesje, prowadzący, program i praktyczne informacje', static function (): void {
	$trainer  = it_post( PostTypes::TRAINER, 'publish', array(), 'Anna Kowalska' );
	$training = it_training( array( 'program' => 'Dzień 1: wprowadzenie', 'goals' => 'Nauczysz się regulacji' ) );
	TrainerRelations::setForTraining( $training, array( array( 'trainer_id' => $trainer, 'role_label' => 'psychoterapeutka' ) ) );
	$loc = it_post( PostTypes::LOCATION, 'publish', array( 'city' => 'Kraków', 'address' => 'ul. Długa 1', 'directions' => 'Wejście od podwórza' ), 'Sala B' );
	list( $event ) = vw_event( array( 'location_id' => (string) $loc, 'sessions' => array(
		array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-14T16:00' ),
		array( 'starts_local' => '2037-03-15T10:00', 'ends_local' => '2037-03-15T15:00', 'session_status' => 'cancelled' ),
	) ), $training );

	$sessions = vw_html( $event, 'sessions' );
	assert_true( false !== strpos( $sessions, 'niedziela, 15 marca 2037' ) && false !== strpos( $sessions, '(odwołana)' ) );
	$t = vw_html( $event, 'trainers' );
	assert_true( false !== strpos( $t, 'Anna Kowalska' ) && false !== strpos( $t, 'psychoterapeutka' ), 'prowadzący odziedziczeni ze szkolenia' );
	$p = vw_html( $event, 'program' );
	assert_true( false !== strpos( $p, 'Dzień 1' ) && false !== strpos( $p, 'wprowadzenie' ) && false !== strpos( $p, 'Nauczysz się regulacji' ) );
	$i = vw_html( $event, 'practical' );
	assert_true( false !== strpos( $i, 'Kraków' ) && false !== strpos( $i, 'ul. Długa 1' ) && false !== strpos( $i, 'Wejście od podwórza' ) && false !== strpos( $i, 'Wróć do strony szkolenia' ) );

	$summary = vw_html( $event, 'summary' );
	assert_true( false !== strpos( $summary, 'Kraków, Sala B' ) && false === strpos( $summary, 'Prowadzi:' ), 'brak linii „Prowadzi:” pod leadem' );
} );

test( 'widoki: treść pochodząca z bazy jest escapowana', static function (): void {
	$training = it_training();
	wp_update_post( array( 'ID' => $training, 'post_title' => '<script>alert(1)</script>Szkolenie' ) );
	list( $event ) = vw_event( array(), $training );
	$html = vw_html( $event, 'summary' );
	assert_true( false === strpos( $html, '<script>alert' ), 'tytuł nie jest wstrzyknięty jako HTML' );
	assert_true( false !== strpos( $html, '&lt;script&gt;' ) );
} );

test( 'widoki §8: lista nadchodzących terminów — kolejność, filtry, brak liczby miejsc', static function (): void {
	$training = it_training();
	$later    = vw_event( array( 'sessions' => array( array( 'starts_local' => '2037-09-10T09:00', 'ends_local' => '2037-09-10T16:00' ) ) ), $training );
	$sooner   = vw_event( array( 'sessions' => array( array( 'starts_local' => '2037-05-10T09:00', 'ends_local' => '2037-05-10T16:00' ) ) ), $training );
	$cancelled = vw_event( array( 'sessions' => array( array( 'starts_local' => '2037-04-10T09:00', 'ends_local' => '2037-04-10T16:00' ) ) ), $training );
	update_post_meta( $cancelled[0], 'psz_domain_status', 'cancelled' );
	$draft = vw_event( array( 'sessions' => array( array( 'starts_local' => '2037-03-01T09:00', 'ends_local' => '2037-03-01T16:00' ) ) ), $training, 'draft' );
	$past  = vw_event( array( 'sessions' => array( array( 'starts_local' => '2020-03-01T09:00', 'ends_local' => '2020-03-01T16:00' ) ) ), $training );
	$other = vw_event();

	$ids = EventQuery::upcoming( 100, $training );
	assert_same( array( $sooner[0], $later[0] ), $ids, 'tylko opublikowane, normalne, przyszłe; chronologicznie' );
	assert_true( in_array( $other[0], EventQuery::upcoming( 100 ), true ), 'bez filtra widać też inne szkolenia' );
	assert_true( ! in_array( $other[0], $ids, true ), 'filtr po szkoleniu' );
	assert_same( 1, count( EventQuery::upcoming( 1, $training ) ) );

	$cards = EventViews::cards( array( EventData::load( $sooner[0] ) ) );
	assert_true( false !== strpos( $cards, 'psz-event-card' ) && false !== strpos( $cards, 'Dostępne miejsca' ) && false !== strpos( $cards, 'Online' ) );
	assert_true( false === strpos( $cards, 'Zostało' ), 'na liście nie ma dokładnej liczby miejsc (§8.1)' );
	assert_true( false !== strpos( EventViews::cards( array() ), 'Brak zaplanowanych terminów' ) );
} );

test( 'widoki §21.3: dynamiczne bloki renderują się dla bieżącego wpisu i listy', static function (): void {
	list( $event ) = vw_event();
	$GLOBALS['post'] = get_post( $event );
	setup_postdata( $GLOBALS['post'] );
	$html = do_blocks( '<!-- wp:pracownia/event-summary /--><!-- wp:pracownia/event-sessions /-->' );
	assert_true( false !== strpos( $html, 'psz-event-summary' ) && false !== strpos( $html, 'psz-session-list' ) );
	wp_reset_postdata();

	$list = do_blocks( '<!-- wp:pracownia/event-list {"limit":50} /-->' );
	assert_true( false !== strpos( $list, 'psz-event-list' ) );
	assert_true( false !== strpos( do_blocks( '<!-- wp:pracownia/event-list {"trainingId":999999999} /-->' ), 'Brak zaplanowanych terminów' ) );

	// Nieopublikowany termin nie renderuje się publicznie przez blok.
	list( $draft ) = vw_event( array(), null, 'draft' );
	$GLOBALS['post'] = get_post( $draft );
	setup_postdata( $GLOBALS['post'] );
	assert_same( '', do_blocks( '<!-- wp:pracownia/event-summary /-->' ) );
	wp_reset_postdata();
} );

test( 'widoki §8.1: zakres dat liczony chronologicznie, nie wg kolejności wierszy', static function (): void {
	list( $event ) = vw_event( array( 'sessions' => array(
		array( 'starts_local' => '2037-03-15T09:00', 'ends_local' => '2037-03-15T16:00' ),
		array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-14T16:00' ),
	) ) );
	$e = EventData::load( $event );
	assert_same( '14–15 marca 2037', $e['range'] );
	assert_same( '14', (string) preg_replace( '/\D/', '', strip_tags( EventViews::cards( array( $e ) ) ) ) !== '' ? '14' : '', 'karta ma datę' );
	assert_true( false !== strpos( EventViews::summary( $e ), 'psz-plaque' ) );
} );

test( 'widoki §4: adres generowany także przy pierwszej publikacji (zapis ze statusem publish)', static function (): void {
	ed_tz();
	$training = it_training();
	wp_update_post( array( 'ID' => $training, 'post_title' => 'Terapia schematów' ) );
	$event = it_post( PostTypes::EVENT );
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_status' => 'publish' ), array( 'ID' => $event ) );
	clean_post_cache( $event );
	$errors = EventForm::save( $event, ed_event_input( $training ), false );
	assert_same( array(), $errors );
	assert_same( 'terapia-schematow-online-2037-03-10', get_post_field( 'post_name', $event ) );

	// Już opublikowany termin nie zmienia adresu.
	EventForm::save( $event, ed_event_input( $training, array( 'sessions' => array( array( 'starts_local' => '2037-04-01T09:00', 'ends_local' => '2037-04-01T16:00' ) ) ) ), true );
	assert_same( 'terapia-schematow-online-2037-03-10', get_post_field( 'post_name', $event ) );
} );

test( 'widoki §7–8: wyjątek lokalizacji sesji jest widoczny przy sesji', static function (): void {
	$main  = it_post( PostTypes::LOCATION, 'publish', array( 'city' => 'Gdańsk', 'is_active' => true ), 'Sala główna' );
	$other = it_post( PostTypes::LOCATION, 'publish', array( 'city' => 'Sopot', 'address' => 'ul. Morska 2', 'is_active' => true ), 'Sala wyjazdowa' );
	list( $event ) = vw_event( array( 'location_id' => (string) $main, 'sessions' => array(
		array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-14T16:00' ),
		array( 'starts_local' => '2037-03-15T09:00', 'ends_local' => '2037-03-15T16:00', 'location_id' => (string) $other ),
	) ) );
	$html = vw_html( $event, 'sessions' );
	assert_same( 1, substr_count( $html, 'psz-session__venue' ), 'tylko sesja z wyjątkiem' );
	assert_true( false !== strpos( $html, 'Sala wyjazdowa, ul. Morska 2, Sopot' ) );
} );

test( 'widoki: stronicowanie listy terminów i cena brutto', static function (): void {
	$training = it_training();
	foreach ( array( '2037-06-01', '2037-06-02', '2037-06-03' ) as $d ) {
		vw_event( array( 'sessions' => array( array( 'starts_local' => $d . 'T09:00', 'ends_local' => $d . 'T16:00' ) ) ), $training );
	}
	$all = EventQuery::upcoming( 100, $training );
	assert_same( 3, count( $all ) );
	assert_same( array( $all[1] ), EventQuery::upcoming( 1, $training, 1 ) );

	$_GET['strona'] = '2';
	$html = do_blocks( '<!-- wp:pracownia/event-list {"limit":1,"trainingId":' . $training . ',"paged":true} /-->' );
	unset( $_GET['strona'] );
	assert_true( false !== strpos( $html, 'rel="prev"' ) && false !== strpos( $html, 'rel="next"' ), 'strona środkowa ma oba odnośniki' );

	// Cena brutto przy włączonych podatkach: 100 netto + 23% = 123.
	update_option( 'woocommerce_calc_taxes', 'yes' );
	update_option( 'woocommerce_prices_include_tax', 'no' );
	global $wpdb;
	$wpdb->insert( $wpdb->prefix . 'woocommerce_tax_rates', array( 'tax_rate_country' => '', 'tax_rate_state' => '', 'tax_rate' => '23.0000', 'tax_rate_name' => 'VAT', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 0, 'tax_rate_order' => 1, 'tax_rate_class' => '' ) );
	WC_Cache_Helper::invalidate_cache_group( 'taxes' );
	list( $event, $pid ) = vw_event( array( 'price' => '100' ) );
	$price = EventData::load( $event )['price_html'];
	$rate  = $wpdb->insert_id;
	$wpdb->delete( $wpdb->prefix . 'woocommerce_tax_rates', array( 'tax_rate_id' => $rate ) );
	update_option( 'woocommerce_calc_taxes', 'no' );
	assert_true( false !== strpos( $price, '123' ), 'cena na stronie zgodna z kasą (brutto): ' . $price );
} );

test( 'widoki: sesja trwająca przez północ pokazuje datę zakończenia', static function (): void {
	list( $event ) = vw_event( array( 'sessions' => array( array( 'starts_local' => '2037-03-14T22:00', 'ends_local' => '2037-03-15T06:00' ) ) ) );
	$html = vw_html( $event, 'sessions' );
	assert_true( false !== strpos( $html, '22:00 – ' ) && false !== strpos( $html, '15 marca 2037, 6:00' ), $html );
} );

test( 'widoki §8.1: karta terminu pokazuje prowadzących (także odziedziczonych) i najwcześniejszą datę', static function (): void {
	$trainer  = it_post( PostTypes::TRAINER, 'publish', array(), 'Jan Nowak' );
	$training = it_training();
	TrainerRelations::setForTraining( $training, array( array( 'trainer_id' => $trainer, 'role_label' => '' ) ) );
	list( $event ) = vw_event( array( 'sessions' => array(
		array( 'starts_local' => '2037-03-15T09:00', 'ends_local' => '2037-03-15T16:00' ),
		array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-14T16:00' ),
	) ), $training );
	$cards = EventViews::cards( array( EventData::load( $event ) ) );
	assert_true( false !== strpos( $cards, 'Prowadzi: Jan Nowak' ), 'prowadzący na karcie' );
	assert_true( false !== strpos( $cards, 'psz-event-card__day">14' ), 'data karty = najwcześniejsza sesja' );
} );

test( 'motyw: linki względne uwzględniają podkatalog instalacji', static function (): void {
	$base   = untrailingslashit( (string) get_option( 'home' ) );
	$filter = static function ( $url ) use ( $base ) { return 0 === strpos( (string) $url, $base . '/portal' ) ? $url : $base . '/portal' . substr( (string) $url, strlen( $base ) ); };
	add_filter( 'home_url', $filter, 10, 1 );
	try {
		$out = apply_filters( 'render_block', '<a href="/terminy/">T</a><a href="//cdn.example/x">C</a><a href="/portal/szkolenia/">S</a>', array( 'blockName' => 'core/html', 'attrs' => array() ), new WP_Block( array( 'blockName' => 'core/html' ) ) );
	} finally {
		remove_filter( 'home_url', $filter, 10 );
	}
	assert_true( false !== strpos( $out, 'href="' . $base . '/portal/terminy/"' ), $out );
	assert_true( false !== strpos( $out, 'href="//cdn.example/x"' ) && false !== strpos( $out, 'href="/portal/szkolenia/"' ), 'protokolo-względne i już poprawne bez zmian' );
} );

test( 'widoki: wyjątek lokalizacji z pustym adresem i miastem nie powoduje błędu', static function (): void {
	$other = it_post( PostTypes::LOCATION, 'publish', array(), 'Sala bez adresu' );
	list( $event ) = vw_event( array( 'sessions' => array(
		array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-14T16:00', 'location_id' => (string) $other ),
	) ) );
	$html = vw_html( $event, 'sessions' );
	assert_true( false !== strpos( $html, 'Miejsce: Sala bez adresu' ), $html );
} );

test( 'widoki: limit strony listy jest ograniczony tak, by działało „następne”', static function (): void {
	$src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/View/Blocks.php' );
	assert_true( false !== strpos( $src, 'min( 50,' ), 'limit bloku < maksimum zapytania' );
} );

test( 'widoki: nagłówek i stopka motywu mają logo, nawigację, panel uczestnika i linki prawne', static function (): void {
	$dir    = dirname( __DIR__, 4 ) . '/themes/pracownia-rozwoju/parts';
	$header = (string) file_get_contents( $dir . '/header.html' );
	$footer = (string) file_get_contents( $dir . '/footer.html' );
	// Logo: grupa .psz-logo z blokami Logo witryny i Tytuł witryny (edytowalne, bez Custom HTML).
	assert_true( false !== strpos( $header, 'psz-logo' ) && false !== strpos( $header, 'wp:site-logo' ) && false !== strpos( $header, 'wp:site-title' ), 'logo jako bloki witryny' );
	// Menu główne jest edytowalne z panelu (wp_navigation), więc linki są w jego domyślnej treści, a nie w pliku nagłówka.
	$menu = \Pracownia\Portal\Admin\MainMenu::default_content();
	foreach ( array( '/szkolenia/', '/prowadzacy/', '/terminy/', '/konto/' ) as $path ) {
		assert_true( false !== strpos( $menu, '"url":"' . $path . '"' ), 'menu główne: brak ' . $path );
	}
	assert_true( false !== strpos( $header, 'href="/konto/"' ), 'nagłówek: przycisk Panel uczestnika' );
	foreach ( array( '/polityka-prywatnosci/', '/regulamin/', '/pliki-cookies/', '/dostepnosc/' ) as $path ) {
		assert_true( false !== strpos( $footer, 'href="' . $path . '"' ), 'stopka: brak ' . $path );
	}
	// Obie części muszą się parsować na zarejestrowane bloki i dać niepusty HTML.
	$registry = WP_Block_Type_Registry::get_instance();
	foreach ( array( $header, $footer ) as $src ) {
		$walk = static function ( array $blocks ) use ( &$walk, $registry ): void {
			foreach ( $blocks as $b ) {
				if ( ! empty( $b['blockName'] ) ) {
					assert_true( $registry->is_registered( $b['blockName'] ), 'niezarejestrowany blok ' . $b['blockName'] );
				}
				$walk( $b['innerBlocks'] ?? array() );
			}
		};
		$walk( parse_blocks( $src ) );
		assert_true( '' !== trim( do_blocks( $src ) ), 'część renderuje się niepusto' );
	}
	assert_true( false !== strpos( do_blocks( $footer ), 'psz-site-footer__cols' ), 'stopka ma kolumny' );
	// Skróty są edytowalnym menu stopki (wp_navigation), więc linki są w jego domyślnej treści.
	assert_true( false !== strpos( $footer, 'psz-footer-nav' ) && false === strpos( $footer, 'psz-site-footer__cols">' . "\n<div class=\"psz-site-footer__brand" ), 'stopka: blok menu stopki' );
	foreach ( array( '/szkolenia/', '/terminy/', '/prowadzacy/' ) as $path ) {
		assert_true( false !== strpos( \Pracownia\Portal\Admin\FooterMenu::default_content(), '"url":"' . $path . '"' ), 'stopka: skrót ' . $path . ' (spec §5.2)' );
	}
} );

test( 'widoki: strona główna ma jeden nagłówek h1 (ukryty wizualnie)', static function (): void {
	$tpl = (string) file_get_contents( dirname( __DIR__, 4 ) . '/themes/pracownia-rozwoju/templates/front-page.html' );
	assert_same( 1, preg_match_all( '#<h1[ >]#', do_blocks( $tpl ) ), 'dokładnie jeden h1 w szablonie strony głównej' );
} );

test( 'widoki: strona terminu wg makiety 8 (okruszki, linia rodzaju, ikony, wiersze panelu)', static function (): void {
	list( $event ) = vw_event();
	$html = vw_html( $event, 'summary' );
	foreach ( array( 'psz-breadcrumbs', 'psz-tag--red', 'psz-icon', 'psz-buy-panel__rows', '<dt>Termin</dt>', '<dt>Miejsce</dt>', 'Kup miejsce' ) as $needle ) {
		assert_true( false !== strpos( $html, $needle ), "brak „{$needle}”" );
	}
	assert_true( 1 === preg_match( '/Szkolenie (na żywo|online)</', $html ), 'etykieta panelu zakupu' );
	assert_true( 1 === preg_match( '/(1 dzień|\\d+ dni)</', $html ), 'czas trwania w dniach' );
} );

test( 'widoki: czas trwania liczy wszystkie dni sesji obejmującej kilka dat', static function (): void {
	list( $event ) = vw_event( array( 'sessions' => array(
		array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-16T16:00' ),
	) ) );
	assert_true( false !== strpos( vw_html( $event, 'summary' ), '3 dni<' ), 'sesja 14–16 marca = 3 dni' );
} );

test( 'widoki: linia rodzaju wynika z harmonogramu, nie z rodzaju szkolenia', static function (): void {
	list( $event ) = vw_event( array( 'sessions' => array(
		array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-16T16:00' ),
	) ) );
	assert_true( false !== strpos( vw_html( $event, 'summary' ), 'Szkolenie kilkudniowe' ), 'sesja 14–16 marca nie jest „jednodniowa”' );
} );

test( 'widoki: strona terminu wg makiety 18 (cele ze strzałkami, program w wierszach, karty informacji, wiersz miejsc)', static function (): void {
	$training = it_training( array( 'program' => "9:15 Wejście do spotkania, test połączenia\nDzień 2: studia przypadków\nPytania i podsumowanie", 'goals' => "Pierwszy cel\nDrugi cel", 'requirements' => 'Brak wymagań wstępnych' ) );
	list( $event ) = vw_event( array( 'sessions' => array(
		array( 'starts_local' => '2037-03-14T09:00', 'ends_local' => '2037-03-14T16:00' ),
		array( 'starts_local' => '2037-03-15T09:00', 'ends_local' => '2037-03-15T16:00' ),
	) ), $training );

	$p = vw_html( $event, 'program' );
	assert_true( 2 === substr_count( $p, '<li>' ) && false !== strpos( $p, 'psz-arrows' ), 'cele jako osobne punkty listy' );
	assert_true( false !== strpos( $p, '<strong>9:15</strong><div>Wejście do spotkania, test połączenia</div>' ), 'godzina w osobnej kolumnie' );
	assert_true( false !== strpos( $p, '<strong>Dzień 2</strong><div>studia przypadków</div>' ), 'etykieta w osobnej kolumnie' );
	assert_true( false !== strpos( $p, 'psz-rows__row--plain' ) && false !== strpos( $p, 'Pytania i podsumowanie' ), 'wiersz bez etykiety' );

	$i = vw_html( $event, 'practical' );
	assert_true( false !== strpos( $i, 'alignfull' ) && false !== strpos( $i, 'psz-info-card' ), 'pas z kartami na pełną szerokość' );
	foreach ( array( 'Wymagania wstępne', 'Brak wymagań wstępnych', 'Certyfikat', 'Anulowanie i transfer', '/regulamin/', 'psz-info-card__icon' ) as $needle ) {
		assert_true( false !== strpos( $i, $needle ), "brak „{$needle}” w kartach" );
	}

	$s = vw_html( $event, 'summary' );
	assert_true( false !== strpos( $s, 'psz-seats-badge' ) && false !== strpos( $s, 'psz-seats-bar' ), 'stan miejsc z paskiem w panelu zakupu' );
	assert_true( false !== strpos( $s, 'psz-plaque--range' ), 'plakietka zakresu dni (dwa dni) ma wariant jednoliniowy' );
} );

test( 'widoki: cele i program z istniejącym HTML zachowują bezpieczne znaczniki', static function (): void {
	$training = it_training( array(
		'goals'   => '<p>Cel z <a href="https://example.com/x">linkiem</a></p><script>alert(1)</script>',
		'program' => "Dzień 1: <strong>ważny</strong> blok\n<ul><li>Punkt A</li><li>Punkt B</li></ul>",
	) );
	list( $event ) = vw_event( array(), $training );
	$p = vw_html( $event, 'program' );
	assert_true( false !== strpos( $p, '<a href="https://example.com/x">linkiem</a>' ), 'link w celach pozostaje linkiem' );
	assert_true( false === strpos( $p, '<script' ), 'skrypt jest usuwany' );
	assert_true( false !== strpos( $p, '<li>Punkt A</li>' ), 'lista HTML w programie zachowana' );
	assert_true( false === strpos( $p, '&lt;' ), 'znaczniki nie są pokazywane jako tekst' );
} );

test( 'widoki: dodatkowe sekcje strony terminu (O szkoleniu, Sprawdź przed szkoleniem, karty, FAQ, notka, opis prowadzącego)', static function (): void {
	$trainer = it_post( PostTypes::TRAINER, 'publish', array(), 'Marta Zielińska' );
	wp_update_post( array( 'ID' => $trainer, 'post_excerpt' => 'Doświadczenie w pracy z dziećmi.' ) );
	$training = it_training( array(
		'about'        => "Pierwszy akapit.\n\nDrugi <script>x</script>akapit.",
		'check_before' => "Komputer: laptop lub komputer\nBez etykiety",
		'for_whom'     => 'Psycholodzy i pedagodzy',
		'materials'    => 'Skrypt elektroniczny',
		'method'       => 'Ćwiczenia w grupach',
		'recording'    => 'Brak nagrania',
		'faq'          => "Czy będzie nagranie?\nNie.\n\nCo z łączem?\nPrzygotuj stabilne łącze.\nDruga linia.\n\nPytanie bez odpowiedzi",
		'buy_note'     => 'Link do spotkania wyślemy e-mailem.',
	) );
	TrainerRelations::setForTraining( $training, array( array( 'trainer_id' => $trainer, 'role_label' => 'psychoterapeutka' ) ) );
	list( $event ) = vw_event( array(), $training );

	$p = vw_html( $event, 'program' );
	assert_true( false !== strpos( $p, '<h2>O szkoleniu</h2>' ) && false !== strpos( $p, 'Pierwszy akapit.' ) && false === strpos( $p, '<script' ), 'O szkoleniu, bez skryptu' );
	assert_true( false !== strpos( $p, '<p class="psz-check__label">Sprawdź przed szkoleniem</p>' ) && false !== strpos( $p, '<h3>Komputer</h3><p>laptop lub komputer</p>' ) && false !== strpos( $p, 'psz-check__grid' ), 'Sprawdź przed szkoleniem w kolumnach' );

	$i = vw_html( $event, 'practical' );
	foreach ( array( 'Dla kogo', 'Psycholodzy i pedagodzy', 'Materiały', 'Skrypt elektroniczny', 'Metoda pracy', 'Ćwiczenia w grupach', 'Nagranie', 'Brak nagrania' ) as $needle ) {
		assert_true( false !== strpos( $i, $needle ), "brak „{$needle}” w kartach" );
	}

	$f = EventViews::faq( EventData::load( $event ) );
	assert_true( 2 === substr_count( $f, '<details' ) && false !== strpos( $f, '<summary>Czy będzie nagranie?</summary>' ) && false !== strpos( $f, 'Druga linia.' ), 'FAQ: dwa pytania z odpowiedzią, pytanie bez odpowiedzi pominięte' );

	$s = vw_html( $event, 'summary' );
	assert_true( false !== strpos( $s, 'psz-buy-panel__note' ) && false !== strpos( $s, 'Link do spotkania wyślemy e-mailem.' ), 'notka pod przyciskiem zakupu' );

	$t = vw_html( $event, 'trainers' );
	assert_true( false !== strpos( $t, 'psz-trainer__intro' ) && false !== strpos( $t, 'Doświadczenie w pracy z dziećmi.' ), 'krótki opis prowadzącego' );

	list( $bare ) = vw_event( array(), it_training() );
	assert_true( '' === EventViews::faq( EventData::load( $bare ) ) && false === strpos( vw_html( $bare, 'summary' ), 'psz-buy-panel__note' ) && false === strpos( vw_html( $bare, 'program' ), 'O szkoleniu' ), 'puste pola nie dają pustych sekcji' );
} );
