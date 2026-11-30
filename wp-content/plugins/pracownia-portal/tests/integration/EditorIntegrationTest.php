<?php
use Pracownia\Portal\Admin\EventForm;
use Pracownia\Portal\Admin\Metaboxes;
use Pracownia\Portal\Admin\TrainingForm;
use Pracownia\Portal\Content\ContentGuard;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\SessionRepository;
use Pracownia\Portal\Content\TrainerRelations;

function ed_tz( string $tz = 'Europe/Warsaw' ): void {
	update_option( 'timezone_string', $tz );
	update_option( 'gmt_offset', '' === $tz ? 1 : 0 );
}

function ed_event_input( int $training, array $over = array() ): array {
	return array_merge(
		array(
			'training_id'    => (string) $training,
			'domain_status'  => 'normal',
			'capacity_total' => '12',
			'price'          => '1200,50',
			'invoice_label'  => 'Szkolenie FV',
			'sessions'       => array( array( 'starts_local' => '2037-03-10T09:00', 'ends_local' => '2037-03-10T16:00' ) ),
		),
		$over
	);
}

test( 'edytor §8: synchronizacja sesji liczy UTC, zachowuje id, usuwa brakujące', static function (): void {
	global $wpdb;
	$event = it_post( PostTypes::EVENT );
	SessionRepository::sync(
		$event,
		array(
			array( 'starts_local' => '2037-03-10 09:00:00', 'ends_local' => '2037-03-10 16:00:00', 'timezone' => 'Europe/Warsaw', 'session_status' => 'scheduled', 'is_required' => true, 'location_id' => null ),
			array( 'starts_local' => '2037-07-10 09:00:00', 'ends_local' => '2037-07-10 16:00:00', 'timezone' => 'Europe/Warsaw', 'session_status' => 'scheduled', 'is_required' => false, 'location_id' => null ),
		)
	);
	$rows = SessionRepository::list( $event );
	assert_same( 2, count( $rows ) );
	assert_same( '2037-03-10 08:00:00', $wpdb->get_var( "SELECT starts_at_utc FROM {$wpdb->prefix}psz_sessions WHERE id = {$rows[0]['id']}" ), 'zima UTC+1' );
	assert_same( '2037-07-10 07:00:00', $wpdb->get_var( "SELECT starts_at_utc FROM {$wpdb->prefix}psz_sessions WHERE id = {$rows[1]['id']}" ), 'lato UTC+2' );
	assert_same( '0', (string) $rows[1]['is_required'] );

	$firstId = (int) $rows[0]['id'];
	SessionRepository::sync( $event, array( array( 'id' => $firstId, 'starts_local' => '2037-03-11 09:00:00', 'ends_local' => '2037-03-11 16:00:00', 'timezone' => 'Europe/Warsaw', 'session_status' => 'scheduled', 'is_required' => true, 'location_id' => null ) ) );
	$after = SessionRepository::list( $event );
	assert_same( 1, count( $after ) );
	assert_same( $firstId, (int) $after[0]['id'], 'id zachowane' );
	assert_same( '2037-03-11 09:00:00', $after[0]['starts_local'] );
} );

test( 'edytor §8: cudze id sesji cofa całą synchronizację', static function (): void {
	$a = it_post( PostTypes::EVENT );
	$b = it_post( PostTypes::EVENT );
	$row = array( 'starts_local' => '2037-03-10 09:00:00', 'ends_local' => '2037-03-10 16:00:00', 'timezone' => 'Europe/Warsaw', 'session_status' => 'scheduled', 'is_required' => true, 'location_id' => null );
	SessionRepository::sync( $a, array( $row ) );
	SessionRepository::sync( $b, array( $row ) );
	$foreign = (int) SessionRepository::list( $b )[0]['id'];

	$thrown = false;
	try {
		SessionRepository::sync( $a, array( $row, array_merge( $row, array( 'id' => $foreign ) ) ) );
	} catch ( RuntimeException $e ) {
		$thrown = true;
	}
	assert_true( $thrown );
	assert_same( 1, count( SessionRepository::list( $a ) ), 'nowa sesja z tej samej synchronizacji cofnięta' );
	assert_same( 1, count( SessionRepository::list( $b ) ) );
} );

test( 'edytor §5: prowadzący — termin dziedziczy ze szkolenia, własna lista nadpisuje, nie-prowadzący odrzucony', static function (): void {
	$training = it_training();
	$event    = it_post( PostTypes::EVENT, 'draft', array( 'training_id' => $training ) );
	$t1       = it_post( PostTypes::TRAINER );
	$t2       = it_post( PostTypes::TRAINER );

	TrainerRelations::setForTraining( $training, array( array( 'trainer_id' => $t1, 'role_label' => 'Główny' ), array( 'trainer_id' => $t2, 'role_label' => '' ) ) );
	$inherited = TrainerRelations::forEvent( $event );
	assert_same( array( $t1, $t2 ), array_column( $inherited, 'trainer_id' ) );
	assert_same( 'Główny', $inherited[0]['role_label'] );
	assert_same( null, $inherited[1]['role_label'] );

	TrainerRelations::setForEvent( $event, array( array( 'trainer_id' => $t2, 'role_label' => 'Gość' ) ) );
	assert_same( array( $t2 ), array_column( TrainerRelations::forEvent( $event ), 'trainer_id' ) );
	TrainerRelations::setForEvent( $event, array() );
	assert_same( array( $t1, $t2 ), array_column( TrainerRelations::forEvent( $event ), 'trainer_id' ), 'pusta lista = dziedziczenie' );

	$thrown = false;
	try {
		TrainerRelations::setForTraining( $training, array( array( 'trainer_id' => $event, 'role_label' => '' ) ) );
	} catch ( RuntimeException $e ) {
		$thrown = true;
	}
	assert_true( $thrown );
	assert_same( array( $t1, $t2 ), array_column( TrainerRelations::forTraining( $training ), 'trainer_id' ), 'poprzednia lista nietknięta' );
} );

test( 'edytor §6, §9: zapis terminu zapisuje pola, sesje, prowadzących i tworzy produkt z ceną', static function (): void {
	ed_tz();
	$training = it_training();
	$trainer  = it_post( PostTypes::TRAINER );
	$event    = it_post( PostTypes::EVENT );

	$errors = EventForm::save( $event, ed_event_input( $training, array( 'sale_end_local' => '2037-03-01T12:00', 'trainers' => array( array( 'trainer_id' => (string) $trainer, 'role_label' => 'Główny' ) ) ) ) );
	assert_same( array(), $errors );

	$f = Fields::read( $event, Fields::EVENT );
	assert_same( 12, $f['capacity_total'] );
	assert_same( $training, $f['training_id'] );
	assert_same( '2037-03-01 11:00:00', $f['sale_end_utc']->format( 'Y-m-d H:i:s' ), 'koniec sprzedaży zapisany w UTC' );
	assert_same( 1, count( SessionRepository::list( $event ) ) );
	assert_same( array( $trainer ), array_column( TrainerRelations::forEvent( $event ), 'trainer_id' ) );

	$pid = (int) $f['product_id'];
	assert_true( $pid > 0, 'produkt utworzony' );
	assert_same( '1200.50', wc_get_product( $pid )->get_regular_price() );
	assert_same( 12, it_stock( $pid ) );
	assert_same( 'Szkolenie FV', wc_get_product( $pid )->get_name() );

	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	assert_same( 'publish', get_post_status( $event ), 'kompletny termin da się opublikować' );
} );

test( 'edytor: niepoprawne dane nie zapisują nic (ani pól, ani sesji, ani produktu)', static function (): void {
	ed_tz();
	$training = it_training();
	$event    = it_post( PostTypes::EVENT );
	$in       = ed_event_input(
		$training,
		array(
			'capacity_total' => '0',
			'price'          => 'dużo',
			'sessions'       => array( array( 'starts_local' => '2037-03-10T16:00', 'ends_local' => '2037-03-10T09:00' ) ),
		)
	);
	$errors = EventForm::save( $event, $in );
	assert_same( 'positive_integer_required', $errors['capacity_total'] );
	assert_same( 'invalid_price', $errors['price'] );
	assert_same( 'must_be_after_start', $errors['sessions.0.ends_local'] );
	assert_same( '', (string) get_post_meta( $event, 'psz_capacity_total', true ) );
	assert_same( 0, count( SessionRepository::list( $event ) ) );
	assert_same( '', (string) get_post_meta( $event, 'psz_product_id', true ) );
} );

test( 'edytor §8: godzina z luki zmiany czasu jest odrzucona, a dubel wskazany', static function (): void {
	ed_tz();
	$training = it_training();
	$event    = it_post( PostTypes::EVENT );
	$e1       = EventForm::save( $event, ed_event_input( $training, array( 'sessions' => array( array( 'starts_local' => '2037-03-29T02:30', 'ends_local' => '2037-03-29T05:00' ) ) ) ) );
	assert_same( 'nonexistent_local_time', $e1['sessions.0.starts_local'] );
	$e2 = EventForm::save( $event, ed_event_input( $training, array( 'sessions' => array( array( 'starts_local' => '2037-10-25T02:30', 'ends_local' => '2037-10-25T05:00' ) ) ) ) );
	assert_same( 'ambiguous_local_time', $e2['sessions.0.starts_local'] );
} );

test( 'edytor §4: strefa jako przesunięcie UTC jest błędem konfiguracji', static function (): void {
	ed_tz( '' );
	$training = it_training();
	$event    = it_post( PostTypes::EVENT );
	$errors   = EventForm::save( $event, ed_event_input( $training ) );
	assert_same( 'store_timezone_must_be_iana', $errors['timezone'] );
	ed_tz();
} );

test( 'edytor §12: liczba miejsc po utworzeniu produktu jest zablokowana; cena i nazwa można zmienić', static function (): void {
	ed_tz();
	$training = it_training();
	$event    = it_post( PostTypes::EVENT );
	assert_same( array(), EventForm::save( $event, ed_event_input( $training ) ) );
	$pid = (int) get_post_meta( $event, 'psz_product_id', true );
	assert_same( 'done', it_service()->acquire( $pid, 'ed-1', it_registration( 'ed@example.com' ) )->status );

	$errors = EventForm::save( $event, ed_event_input( $training, array( 'capacity_total' => '20' ) ) );
	assert_same( 'capacity_locked_after_product', $errors['capacity_total'] );
	assert_same( 11, it_stock( $pid ) );

	assert_same( array(), EventForm::save( $event, ed_event_input( $training, array( 'price' => '1500', 'invoice_label' => 'Nowa etykieta' ) ) ) );
	assert_same( '1500.00', wc_get_product( $pid )->get_regular_price() );
	assert_same( 'Nowa etykieta', wc_get_product( $pid )->get_name() );
	assert_same( 11, it_stock( $pid ), 'stan nietknięty' );
} );

test( 'edytor §4, §9: zapis szkolenia — kurs z ceną dostaje produkt, niepoprawne dane są odrzucone', static function (): void {
	$course = it_post( PostTypes::TRAINING );
	$in     = array( 'delivery_model' => 'self_paced', 'access_duration_mode' => 'fixed', 'access_duration_value' => '6', 'access_duration_unit' => 'month', 'course_price' => '299', 'completion_rule' => 'all_required' );
	assert_same( array(), TrainingForm::save( $course, $in ) );
	$f = Fields::read( $course, Fields::TRAINING );
	assert_same( 6, $f['access_duration_value'] );
	assert_same( 'payment_confirmed', $f['access_starts_on'] );
	assert_true( (int) $f['course_product_id'] > 0 );
	assert_same( '299.00', wc_get_product( (int) $f['course_product_id'] )->get_regular_price() );

	$bad = TrainingForm::save( $course, array_merge( $in, array( 'access_duration_value' => '0', 'completion_rule' => 'percentage', 'completion_threshold' => '150' ) ) );
	assert_same( 'positive_integer_required', $bad['access_duration_value'] );
	assert_same( 'range_0_100_required', $bad['completion_threshold'] );
	assert_same( 6, Fields::read( $course, Fields::TRAINING )['access_duration_value'], 'poprzednie wartości nietknięte' );
} );

test( 'edytor §4: zmiana modelu szkolenia odrzucona przez terminy jest zgłoszona jako błąd', static function (): void {
	$training = it_training();
	it_inst_event( $training, 'publish' );
	$errors = TrainingForm::save( $training, array( 'delivery_model' => 'scheduled', 'schedule_kind' => 'short_program' ) );
	assert_same( 'model_change_rejected_by_events', $errors['schedule_kind'] );
	assert_same( 'long_program', get_post_meta( $training, 'psz_schedule_kind', true ) );
} );

test( 'edytor: metabox zapisuje po poprawnym nonce, ignoruje zły i zapisuje błędy dla powiadomienia', static function (): void {
	ed_tz();
	wp_set_current_user( 1 );
	$training = it_training();
	$event    = it_post( PostTypes::EVENT );

	$_POST = array( 'psz_nonce' => 'zly', 'psz' => ed_event_input( $training ) );
	Metaboxes::save_event( $event );
	assert_same( '', (string) get_post_meta( $event, 'psz_capacity_total', true ), 'zły nonce' );

	$_POST['psz_nonce'] = wp_create_nonce( 'psz_save_' . PostTypes::EVENT );
	Metaboxes::save_event( $event );
	assert_same( '12', (string) get_post_meta( $event, 'psz_capacity_total', true ) );
	assert_same( '', (string) get_post_meta( $event, Metaboxes::FORM_ERRORS_META, true ) );

	$_POST['psz'] = ed_event_input( $training, array( 'price' => 'x', 'capacity_total' => '12' ) );
	Metaboxes::save_event( $event );
	$stored = json_decode( (string) get_post_meta( $event, Metaboxes::FORM_ERRORS_META, true ), true );
	assert_same( 'invalid_price', $stored['price'] );

	wp_set_current_user( 0 );
	$_POST['psz'] = ed_event_input( $training, array( 'capacity_total' => '99' ) );
	Metaboxes::save_event( $event );
	assert_same( '12', (string) get_post_meta( $event, 'psz_capacity_total', true ), 'bez uprawnień nic się nie zapisuje' );
	$_POST = array();
} );

test( 'edytor: metaboxy renderują pola formularza', static function (): void {
	ed_tz();
	wp_set_current_user( 1 );
	$training = it_training();
	$event    = it_post( PostTypes::EVENT );
	EventForm::save( $event, ed_event_input( $training ) );

	ob_start();
	Metaboxes::render_event( get_post( $event ) );
	$html = ob_get_clean();
	foreach ( array( 'name="psz[training_id]"', 'name="psz[capacity_total]"', 'name="psz[price]"', 'name="psz[sessions][0][starts_local]"', 'name="psz[sessions][0][id]"', 'name="psz[trainers][0][trainer_id]"', 'psz_nonce' ) as $needle ) {
		assert_true( false !== strpos( $html, $needle ), "brak {$needle}" );
	}
	assert_true( false !== strpos( $html, 'value="2037-03-10T09:00"' ), 'sesja wypełniona z bazy' );
	assert_true( false !== strpos( $html, 'readonly' ), 'pojemność zablokowana po utworzeniu produktu' );

	ob_start();
	Metaboxes::render_training( get_post( $training ) );
	$t = ob_get_clean();
	foreach ( array( 'name="psz[delivery_model]"', 'name="psz[schedule_kind]"', 'name="psz[access_duration_unit]"', 'name="psz[completion_rule]"' ) as $needle ) {
		assert_true( false !== strpos( $t, $needle ), "brak {$needle}" );
	}
} );
