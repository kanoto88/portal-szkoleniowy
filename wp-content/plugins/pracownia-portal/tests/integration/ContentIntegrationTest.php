<?php
use Pracownia\Portal\Content\LifecycleGuard;
use Pracownia\Portal\Content\ContentGuard;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\ProductService;
use Pracownia\Portal\Seat\Wp\MysqlEventLock;

function it_post( string $type, string $status = 'draft', array $meta = array(), string $title = 'Test' ): int {
	$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => $title ), true );
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, Fields::PREFIX . $k, $v );
	}
	return (int) $id;
}

function it_training( array $meta = array() ): int {
	return it_post( PostTypes::TRAINING, 'draft', array_merge( array( 'delivery_model' => 'scheduled', 'schedule_kind' => 'long_program' ), $meta ) );
}

function it_session( int $eventId, string $status = 'scheduled' ): void {
	global $wpdb;
	$wpdb->insert(
		$wpdb->prefix . 'psz_sessions',
		array(
			'event_id'       => $eventId,
			'starts_local'   => '2037-03-10 09:00:00',
			'ends_local'     => '2037-03-10 16:00:00',
			'timezone'       => 'Europe/Warsaw',
			'starts_at_utc'  => '2037-03-10 08:00:00',
			'ends_at_utc'    => '2037-03-10 15:00:00',
			'session_status' => $status,
			'is_required'    => 1,
			'sort_order'     => 0,
		)
	);
}

function it_products(): ProductService {
	return new ProductService( new MysqlEventLock( 5 ) );
}

test( '§3: zarejestrowane typy treści i taksonomie', static function (): void {
	foreach ( array( PostTypes::TRAINING, PostTypes::EVENT, PostTypes::TRAINER, PostTypes::LOCATION ) as $t ) {
		assert_true( post_type_exists( $t ), "brak typu {$t}" );
	}
	foreach ( array_keys( PostTypes::TAXONOMIES ) as $tax ) {
		assert_true( taxonomy_exists( $tax ), "brak taksonomii {$tax}" );
	}
	assert_true( ! is_post_type_viewable( PostTypes::LOCATION ), 'lokalizacja nie ma strony publicznej' );
} );

test( '§4: pola szkolenia zapisują się i odczytują z właściwymi typami', static function (): void {
	$id = it_training( array( 'access_duration_value' => '6', 'completion_threshold' => 80 ) );
	$f  = Fields::read( $id, Fields::TRAINING );
	assert_same( 'scheduled', $f['delivery_model'] );
	assert_same( 6, $f['access_duration_value'] );
	assert_same( null, $f['course_product_id'] );

	$loc = it_post( PostTypes::LOCATION, 'publish', array( 'is_active' => false, 'city' => 'Kraków' ) );
	$l   = Fields::read( $loc, Fields::LOCATION );
	assert_same( false, $l['is_active'], 'lokalizacja jednorazowa ma is_active = 0' );
	assert_same( 'Kraków', $l['city'] );
} );

test( '§6: niepoprawny opublikowany termin wraca do wersji roboczej z kodami błędów', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'domain_status' => 'normal', 'capacity_total' => 12 ) );
	// Brak sesji scheduled => publikacja jest cofnięta przez hak save_post.
	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	assert_same( 'draft', get_post_status( $event ) );
	$stored = json_decode( (string) get_post_meta( $event, ContentGuard::ERRORS_META, true ), true );
	assert_same( 'at_least_one_scheduled_required', $stored['sessions'] );
} );

test( '§6: poprawny termin zostaje opublikowany i czyści zapisane błędy', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'domain_status' => 'normal', 'capacity_total' => 12 ) );
	it_session( $event );
	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	assert_same( 'draft', get_post_status( $event ), 'bez produktu publikacja jest cofnięta' );
	assert_same( 'product_required', json_decode( (string) get_post_meta( $event, ContentGuard::ERRORS_META, true ), true )['product_id'] );

	it_products()->ensureForEvent( $event, '100' );
	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	assert_same( 'publish', get_post_status( $event ), 'hak save_post nie cofnął poprawnego terminu' );
	assert_same( '', (string) get_post_meta( $event, ContentGuard::ERRORS_META, true ) );
} );

test( '§4: raty włączone na szkoleniu innym niż long_program blokują publikację terminu', static function (): void {
	$training = it_training( array( 'schedule_kind' => 'short_program' ) );
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'domain_status' => 'normal', 'capacity_total' => 12, 'installments_enabled' => true ) );
	it_session( $event );
	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	assert_same( 'draft', get_post_status( $event ) );
	$stored = json_decode( (string) get_post_meta( $event, ContentGuard::ERRORS_META, true ), true );
	assert_same( 'allowed_only_for_long_program', $stored['installments_enabled'] );
} );

test( '§4: kurs self_paced bez produktu nie może zostać opublikowany; z produktem może', static function (): void {
	$course = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'access_duration_mode' => 'indefinite' ) );
	wp_update_post( array( 'ID' => $course, 'post_status' => 'publish' ) );
	assert_same( 'draft', get_post_status( $course ) );

	it_products()->ensureForCourse( $course, '199.00' );
	wp_update_post( array( 'ID' => $course, 'post_status' => 'publish' ) );
	assert_same( 'publish', get_post_status( $course ) );
} );

test( '§9: produkt terminu — ukryty, prosty, stan = pojemność, sprzedaż pojedyncza', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 24, 'invoice_label' => 'Szkolenie testowe FV' ), 'Termin' );
	$pid      = it_products()->ensureForEvent( $event, '1200.00' );

	$p = wc_get_product( $pid );
	assert_true( $p instanceof WC_Product_Simple );
	assert_same( true, $p->get_manage_stock() );
	assert_same( 24, it_stock( $pid ) );
	assert_same( true, $p->is_sold_individually() );
	assert_same( 'hidden', $p->get_catalog_visibility() );
	assert_same( 'Szkolenie testowe FV', $p->get_name(), 'nazwa z invoice_label' );
	assert_same( '1200.00', $p->get_regular_price() );
	assert_same( $pid, (int) get_post_meta( $event, Fields::PREFIX . 'product_id', true ) );
	assert_same( $event, (int) get_post_meta( $pid, ProductService::EVENT_LINK, true ) );
	assert_true( ! $p->is_visible(), 'produkt nie jest widoczny w katalogu' );
	assert_same( array(), wc_get_products( array( 'include' => array( $pid ), 'visibility' => 'catalog', 'return' => 'ids' ) ), 'zapytanie katalogowe go nie zwraca' );
} );

test( '§9: ensureForEvent jest idempotentne i nie dotyka stanu zmienionego przez serwis miejsc', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 10 ) );
	$svc      = it_products();
	$pid      = $svc->ensureForEvent( $event, '100' );

	$seat = it_service()->acquire( $pid, 'ct-1', it_registration() );
	assert_same( 'done', $seat->status, (string) $seat->reason );
	assert_same( 9, it_stock( $pid ) );

	assert_same( $pid, $svc->ensureForEvent( $event, '100' ), 'ten sam produkt' );
	assert_same( 9, it_stock( $pid ), 'stan nie wraca do pojemności' );
} );

test( '§9: przerwana operacja (brak powiązania w terminie) nie tworzy drugiego produktu', static function (): void {
	global $wpdb;
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 10 ) );
	$svc      = it_products();
	$pid      = $svc->ensureForEvent( $event, '100' );

	delete_post_meta( $event, Fields::PREFIX . 'product_id' ); // jak po awarii między zapisem produktu a powiązaniem
	assert_same( $pid, $svc->ensureForEvent( $event, '100' ) );
	assert_same( $pid, (int) get_post_meta( $event, Fields::PREFIX . 'product_id', true ), 'powiązanie przywrócone' );
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d", ProductService::EVENT_LINK, $event ) );
	assert_same( 1, $count );
} );

test( '§9: produkt wymaga poprawnej pojemności i ceny; niepoprawne dane nic nie tworzą', static function (): void {
	$training = it_training();
	$noCap    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training ) );
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 5 ) );
	foreach ( array( array( $noCap, '100' ), array( $event, '12,50' ), array( $event, '-5' ), array( $event, '' ), array( $training, '100' ) ) as $c ) {
		$thrown = false;
		try {
			it_products()->ensureForEvent( $c[0], $c[1] );
		} catch ( RuntimeException $e ) {
			$thrown = true;
		}
		assert_true( $thrown, 'powinien rzucić dla ' . json_encode( $c ) );
	}
	assert_same( 0, (int) get_post_meta( $event, Fields::PREFIX . 'product_id', true ) );
} );

test( '§9: produkt kursu — bez stanu magazynowego, sprzedaż pojedyncza, ukryty; nie jest produktem terminu', static function (): void {
	$course = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'access_duration_mode' => 'indefinite' ), 'Kurs online' );
	$pid    = it_products()->ensureForCourse( $course, '299.00' );
	$p      = wc_get_product( $pid );
	assert_same( false, $p->get_manage_stock() );
	assert_same( true, $p->is_sold_individually() );
	assert_same( 'hidden', $p->get_catalog_visibility() );
	assert_same( $pid, (int) get_post_meta( $course, Fields::PREFIX . 'course_product_id', true ) );
	assert_same( '', (string) get_post_meta( $pid, ProductService::EVENT_LINK, true ), 'to nie jest produkt terminu' );
	assert_same( $pid, it_products()->ensureForCourse( $course, '299.00' ) );

	$sched  = it_training();
	$thrown = false;
	try {
		it_products()->ensureForCourse( $sched, '100' );
	} catch ( RuntimeException $e ) {
		$thrown = true;
	}
	assert_true( $thrown, 'szkolenie terminowe nie ma produktu kursu' );
} );

test( '§9: Store API nie zwraca ukrytego produktu terminu w liście katalogu', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 3 ) );
	$pid      = it_products()->ensureForEvent( $event, '100' );

	$request  = new WP_REST_Request( 'GET', '/wc/store/v1/products' );
	$request->set_param( 'per_page', 100 );
	$response = rest_do_request( $request );
	assert_same( 200, $response->get_status() );
	$ids = array_map( static fn( $row ) => (int) $row['id'], (array) $response->get_data() );
	assert_true( ! in_array( $pid, $ids, true ), 'ukryty produkt terminu pojawił się na liście Store API' );
} );

test( 'P1 Codex §6: termin z produktem nie idzie do kosza ani nie jest usuwany; można go zarchiwizować', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 5 ) );
	$pid      = it_products()->ensureForEvent( $event, '100' );

	assert_true( ! wp_trash_post( $event ), 'kosz zablokowany' );
	assert_true( ! wp_delete_post( $event, true ), 'usunięcie zablokowane' );
	assert_true( get_post( $event ) instanceof WP_Post );
	assert_same( 'draft', get_post_status( $event ) );
	assert_same( $event, (int) get_post_meta( $pid, ProductService::EVENT_LINK, true ), 'produkt nie jest osierocony' );

	wp_update_post( array( 'ID' => $event, 'post_status' => LifecycleGuard::ARCHIVED ) );
	assert_same( LifecycleGuard::ARCHIVED, get_post_status( $event ) );
} );

test( 'P1 Codex §6: termin bez powiązań można usunąć', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 5 ) );
	assert_true( (bool) wp_delete_post( $event, true ), 'usunięcie powiodło się' );
	assert_same( null, get_post( $event ) );
} );

test( 'P1 Codex §5, §7: szkolenie z terminem, prowadzący w relacji i użyta lokalizacja nie są usuwane', static function (): void {
	global $wpdb;
	$training = it_training();
	$loc      = it_post( PostTypes::LOCATION, 'publish', array( 'is_active' => true ) );
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 5, 'location_id' => $loc ) );
	$trainer  = it_post( PostTypes::TRAINER );
	$wpdb->insert( $wpdb->prefix . 'psz_training_trainers', array( 'training_id' => $training, 'trainer_id' => $trainer, 'sort_order' => 0 ) );

	assert_true( ! wp_delete_post( $training, true ), 'szkolenie z terminem' );
	assert_true( ! wp_delete_post( $trainer, true ), 'prowadzący w relacji' );
	assert_true( ! wp_delete_post( $loc, true ), 'lokalizacja użyta w terminie' );

	$free = it_post( PostTypes::LOCATION );
	assert_true( false !== wp_delete_post( $free, true ), 'nieużyta lokalizacja da się usunąć' );
} );

test( 'P2 Codex: zapis przez REST waliduje dopiero po zapisie pól, więc poprawna publikacja zostaje', static function (): void {
	wp_set_current_user( 1 );
	$request = new WP_REST_Request( 'POST', '/wp/v2/psz_training' );
	$request->set_body_params(
		array(
			'title'  => 'REST kurs',
			'status' => 'publish',
			'meta'   => array(
				'psz_delivery_model'       => 'scheduled',
				'psz_schedule_kind'        => 'short_program',
			),
		)
	);
	$response = rest_do_request( $request );
	assert_same( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
	$id = (int) $response->get_data()['id'];
	assert_same( 'publish', get_post_status( $id ), 'poprawny wpis z REST nie może zostać cofnięty do wersji roboczej' );

	$bad = new WP_REST_Request( 'POST', '/wp/v2/psz_training' );
	$bad->set_body_params( array( 'title' => 'REST zły', 'status' => 'publish', 'meta' => array( 'psz_delivery_model' => 'hybrid' ) ) );
	$resp = rest_do_request( $bad );
	$bid  = (int) $resp->get_data()['id'];
	assert_same( 'draft', get_post_status( $bid ), 'niepoprawny wpis z REST wraca do wersji roboczej' );
} );

function it_inst_event( int $training, string $status ): int {
	$event = it_post(
		PostTypes::EVENT,
		'draft',
		array(
			'training_id'                           => $training,
			'domain_status'                         => 'normal',
			'capacity_total'                        => 10,
			'installments_enabled'                  => true,
			'installment_reservation_business_days' => 3,
			'installment_grace_business_days'       => 5,
			'installment_business_calendar_id'      => 1,
			'installment_reservation_cap_count'     => 5,
			'installment_schedule_template'         => '[{"amount":"500.00","due":"2037-03-01"}]',
			'installment_request_closes_at'         => '2037-03-01 00:00:00',
		)
	);
	it_session( $event );
	if ( 'publish' === $status ) {
		it_products()->ensureForEvent( $event, '100' );
		wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	}
	return $event;
}

test( 'P2 Codex §4: zmiana modelu szkolenia nie może unieważnić terminów z ratami', static function (): void {
	$training = it_training();
	$event    = it_inst_event( $training, 'publish' );
	assert_same( 'publish', get_post_status( $event ), 'poprawny termin z ratami jest opublikowany' );

	update_post_meta( $training, 'psz_schedule_kind', 'short_program' );
	assert_same( 'long_program', get_post_meta( $training, 'psz_schedule_kind', true ), 'zmiana odrzucona' );
	assert_same( 'publish', get_post_status( $event ) );

	assert_true( ! delete_post_meta( $training, 'psz_schedule_kind' ), 'usunięcie pola też odrzucone' );
	assert_same( 'long_program', get_post_meta( $training, 'psz_schedule_kind', true ) );

	// Po wyłączeniu rat w terminie zmiana jest dozwolona.
	update_post_meta( $event, 'psz_installments_enabled', false );
	update_post_meta( $training, 'psz_schedule_kind', 'short_program' );
	assert_same( 'short_program', get_post_meta( $training, 'psz_schedule_kind', true ) );
} );

test( 'P2 Codex §4: przejście na single_session jest odrzucone, gdy termin ma kilka sesji scheduled', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'domain_status' => 'normal', 'capacity_total' => 5 ) );
	it_session( $event );
	it_session( $event );
	update_post_meta( $training, 'psz_schedule_kind', 'single_session' );
	assert_same( 'long_program', get_post_meta( $training, 'psz_schedule_kind', true ) );
} );

test( 'zmiana modelu szkolenia bez terminów jest dozwolona', static function (): void {
	$training = it_training();
	update_post_meta( $training, 'psz_schedule_kind', 'single_session' );
	assert_same( 'single_session', get_post_meta( $training, 'psz_schedule_kind', true ) );
} );

test( 'P2 Codex §6: zapisana niepoprawna data blokuje publikację terminu zamiast zdjąć ograniczenie sprzedaży', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'domain_status' => 'normal', 'capacity_total' => 5, 'sale_end_utc' => 'not-a-date' ) );
	it_session( $event );
	it_products()->ensureForEvent( $event, '100' );
	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	assert_same( 'draft', get_post_status( $event ) );
	assert_same( 'invalid_datetime', json_decode( (string) get_post_meta( $event, ContentGuard::ERRORS_META, true ), true )['sale_end_utc'] );

	$f = Fields::read( $event, Fields::EVENT );
	assert_same( 'not-a-date', $f['sale_end_utc'], 'odczyt zachowuje surową wartość, a nie null' );
} );

test( 'P2 Codex §6: produkt przypisany do terminu musi wskazywać z powrotem na ten termin', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'domain_status' => 'normal', 'capacity_total' => 5, 'product_id' => it_make_product( 5 ) ) );
	it_session( $event );
	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	assert_same( 'draft', get_post_status( $event ) );
	assert_same( 'product_not_linked', json_decode( (string) get_post_meta( $event, ContentGuard::ERRORS_META, true ), true )['product_id'] );
} );

test( 'P2 Codex §4, §9: produkt kursu musi należeć do tego szkolenia, nie do innego kursu ani terminu', static function (): void {
	$course = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'access_duration_mode' => 'indefinite' ) );

	foreach ( array( 999999999, it_make_product( 1 ) ) as $bad ) { // nieistniejący i cudzy (niepowiązany) produkt
		update_post_meta( $course, 'psz_course_product_id', $bad );
		wp_update_post( array( 'ID' => $course, 'post_status' => 'publish' ) );
		assert_same( 'draft', get_post_status( $course ), "produkt {$bad}" );
		assert_same( 'product_not_linked', json_decode( (string) get_post_meta( $course, ContentGuard::ERRORS_META, true ), true )['course_product_id'] );
	}

	// Produkt innego kursu.
	$other = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'access_duration_mode' => 'indefinite' ) );
	$otherProduct = it_products()->ensureForCourse( $other, '100' );
	update_post_meta( $course, 'psz_course_product_id', $otherProduct );
	wp_update_post( array( 'ID' => $course, 'post_status' => 'publish' ) );
	assert_same( 'draft', get_post_status( $course ), 'produkt innego kursu' );

	// Produkt terminu.
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 5 ) );
	$eventProduct = it_products()->ensureForEvent( $event, '100' );
	update_post_meta( $course, 'psz_course_product_id', $eventProduct );
	wp_update_post( array( 'ID' => $course, 'post_status' => 'publish' ) );
	assert_same( 'draft', get_post_status( $course ), 'produkt terminu' );

	// Własny produkt.
	delete_post_meta( $course, 'psz_course_product_id' );
	it_products()->ensureForCourse( $course, '100' );
	wp_update_post( array( 'ID' => $course, 'post_status' => 'publish' ) );
	assert_same( 'publish', get_post_status( $course ) );
} );

function it_open_event( array $meta = array() ): array {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array_merge( array( 'training_id' => $training, 'domain_status' => 'normal', 'capacity_total' => 5 ), $meta ) );
	it_session( $event );
	$pid = it_products()->ensureForEvent( $event, '100' );
	return array( $event, $pid );
}

function it_buyable( int $pid ): bool {
	return (bool) wc_get_product( $pid )->is_purchasable();
}

test( 'P1 Codex §6, §9: produkt terminu jest kupowalny tylko dla opublikowanego terminu w oknie sprzedaży', static function (): void {
	list( $event, $pid ) = it_open_event();
	assert_same( false, it_buyable( $pid ), 'termin w wersji roboczej' );

	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	assert_same( 'publish', get_post_status( $event ) );
	assert_same( true, it_buyable( $pid ), 'opublikowany, normal, bez okna' );

	foreach ( array( 'cancelled', 'postponed' ) as $st ) {
		update_post_meta( $event, 'psz_domain_status', $st );
		assert_same( false, it_buyable( $pid ), $st );
	}
	update_post_meta( $event, 'psz_domain_status', 'normal' );

	update_post_meta( $event, 'psz_sale_end_utc', '2000-01-01 00:00:00' );
	assert_same( false, it_buyable( $pid ), 'po końcu sprzedaży' );
	update_post_meta( $event, 'psz_sale_end_utc', '2099-01-01 00:00:00' );
	update_post_meta( $event, 'psz_sale_start_utc', '2098-01-01 00:00:00' );
	assert_same( false, it_buyable( $pid ), 'przed startem sprzedaży' );
	update_post_meta( $event, 'psz_sale_start_utc', '2000-01-01 00:00:00' );
	assert_same( true, it_buyable( $pid ), 'w oknie sprzedaży' );

	update_post_meta( $event, 'psz_sale_end_utc', 'not-a-date' );
	assert_same( false, it_buyable( $pid ), 'niepoprawna data nie otwiera sprzedaży' );
	update_post_meta( $event, 'psz_sale_end_utc', '2099-01-01 00:00:00' );

	wp_update_post( array( 'ID' => $event, 'post_status' => LifecycleGuard::ARCHIVED ) );
	assert_same( false, it_buyable( $pid ), 'zarchiwizowany' );
} );

test( 'P1 Codex §9: dodanie produktu zamkniętego terminu do koszyka jest odrzucone', static function (): void {
	list( $event, $pid ) = it_open_event();
	wc_load_cart();
	WC()->cart->empty_cart();
	assert_same( false, (bool) WC()->cart->add_to_cart( $pid, 1 ), 'termin w wersji roboczej' );

	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	WC()->cart->empty_cart();
	assert_true( (bool) WC()->cart->add_to_cart( $pid, 1 ), 'otwarty termin można dodać' );
	WC()->cart->empty_cart();
	wc_clear_notices();
} );

test( 'P1 Codex §9: produkt kursu jest kupowalny tylko dla opublikowanego szkolenia', static function (): void {
	$course = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'access_duration_mode' => 'indefinite' ) );
	$pid    = it_products()->ensureForCourse( $course, '100' );
	assert_same( false, it_buyable( $pid ) );
	wp_update_post( array( 'ID' => $course, 'post_status' => 'publish' ) );
	assert_same( true, it_buyable( $pid ) );
} );

test( 'P2 Codex: nieudany zapis pól w REST nie zostawia opublikowanego, niepoprawnego szkolenia', static function (): void {
	wp_set_current_user( 1 );
	$training = it_training( array( 'completion_rule' => 'bogus' ) );
	it_inst_event( $training, 'publish' ); // termin z ratami: zmiana na short_program zostanie odrzucona

	$request = new WP_REST_Request( 'POST', '/wp/v2/psz_training/' . $training );
	$request->set_body_params( array( 'status' => 'publish', 'meta' => array( 'psz_schedule_kind' => 'short_program' ) ) );
	rest_do_request( $request );

	assert_same( 'long_program', get_post_meta( $training, 'psz_schedule_kind', true ), 'zmiana modelu odrzucona' );
	assert_same( 'draft', get_post_status( $training ), 'szkolenie z błędną regułą ukończenia nie zostaje opublikowane' );
} );

test( 'P2 Codex §6, §9: zmiana etykiety dokumentowej odświeża nazwę produktu bez ruszania stanu', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training, 'capacity_total' => 6, 'invoice_label' => 'Stara nazwa' ) );
	$svc      = it_products();
	$pid      = $svc->ensureForEvent( $event, '100' );
	assert_same( 'done', it_service()->acquire( $pid, 'lbl-1', it_registration( 'lbl@example.com' ) )->status );
	assert_same( 5, it_stock( $pid ) );

	update_post_meta( $event, 'psz_invoice_label', 'Nowa nazwa' );
	assert_same( $pid, $svc->ensureForEvent( $event, '100' ) );
	assert_same( 'Nowa nazwa', wc_get_product( $pid )->get_name() );
	assert_same( 5, it_stock( $pid ), 'stan bez zmian' );

	$course = it_post( PostTypes::TRAINING, 'draft', array( 'delivery_model' => 'self_paced', 'access_duration_mode' => 'indefinite', 'course_invoice_label' => 'Kurs A' ) );
	$cid    = $svc->ensureForCourse( $course, '50' );
	update_post_meta( $course, 'psz_course_invoice_label', 'Kurs B' );
	$svc->ensureForCourse( $course, '50' );
	assert_same( 'Kurs B', wc_get_product( $cid )->get_name() );
} );
