<?php
use Pracownia\Portal\Database\Installer;
use Pracownia\Portal\Database\Schema;
use Pracownia\Portal\Seat\SeatResult;
use Pracownia\Portal\Seat\Wp\WpdbEventLog;
use Pracownia\Portal\Seat\Wp\WpdbSeatStore;

test( 'schemat: wszystkie tabele istnieją po aktywacji wtyczki', static function (): void {
	global $wpdb;
	foreach ( Schema::TABLES as $t ) {
		$name = $wpdb->prefix . $t;
		assert_same( $name, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ), "brak tabeli {$t}" );
	}
	assert_same( Schema::VERSION, get_option( Schema::OPTION_VERSION ) );
} );

test( 'schemat: Installer::install() naprawia brakującą tabelę i zapisuje wersję dopiero po weryfikacji', static function (): void {
	global $wpdb;
	$wpdb->query( "DROP TABLE {$wpdb->prefix}psz_event_index" );
	delete_option( Schema::OPTION_VERSION );

	assert_same( true, Installer::install() );
	assert_same( "{$wpdb->prefix}psz_event_index", $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}psz_event_index'" ) );
	assert_same( Schema::VERSION, get_option( Schema::OPTION_VERSION ) );
} );

test( 'zajęcie i zwolnienie zmieniają prawdziwy stan WooCommerce, tworzą zapis i cykl', static function (): void {
	$pid = it_make_product( 5 );
	$svc = it_service();

	$r = $svc->acquire( $pid, 'it-acq-1', it_registration() );
	assert_same( SeatResult::DONE, $r->status, (string) $r->reason );
	assert_same( 4, it_stock( $pid ) );
	assert_same( 1, it_count( 'psz_seat_cycles', "event_id = {$pid} AND active_registration_id IS NOT NULL" ) );

	$rel = $svc->release( $r->registrationId, 'it-rel-1', 'cancelled' );
	assert_same( SeatResult::DONE, $rel->status, (string) $rel->reason );
	assert_same( 5, it_stock( $pid ) );
	assert_same( 0, it_count( 'psz_seat_cycles', "event_id = {$pid} AND active_registration_id IS NOT NULL" ) );
} );

test( 'idempotencja: ten sam klucz nie zmienia stanu drugi raz', static function (): void {
	$pid = it_make_product( 5 );
	$svc = it_service();

	$first  = $svc->acquire( $pid, 'it-idem-1', it_registration() );
	$second = $svc->acquire( $pid, 'it-idem-1', it_registration() );
	assert_same( SeatResult::REPLAYED, $second->status );
	assert_same( $first->registrationId, $second->registrationId );
	assert_same( 4, it_stock( $pid ) );

	$svc->release( $first->registrationId, 'it-idem-rel', 'x' );
	assert_same( SeatResult::REPLAYED, $svc->release( $first->registrationId, 'it-idem-rel', 'x' )->status );
	assert_same( 5, it_stock( $pid ) );
} );

test( 'ostatnie miejsce: drugi zapis dostaje UNAVAILABLE, stan nie jest ujemny', static function (): void {
	$pid = it_make_product( 1 );
	$svc = it_service();
	assert_same( SeatResult::DONE, $svc->acquire( $pid, 'it-last-a', it_registration( 'a@example.com' ) )->status );
	assert_same( SeatResult::UNAVAILABLE, $svc->acquire( $pid, 'it-last-b', it_registration( 'b@example.com' ) )->status );
	assert_same( 0, it_stock( $pid ) );
} );

test( 'held stock WooCommerce zmniejsza dostępność (test 7)', static function (): void {
	$pid     = it_make_product( 2 );
	$product = wc_get_product( $pid );

	$order = wc_create_order();
	$order->add_product( $product, 1 );
	$order->set_status( 'pending' );
	$order->save();
	( new Automattic\WooCommerce\Checkout\Helpers\ReserveStock() )->reserve_stock_for_order( $order, 10 );

	$svc = it_service();
	assert_same( SeatResult::DONE, $svc->acquire( $pid, 'it-hold-a', it_registration( 'a@example.com' ) )->status );
	$second = $svc->acquire( $pid, 'it-hold-b', it_registration( 'b@example.com' ) );
	assert_same( SeatResult::UNAVAILABLE, $second->status, 'stan 1 minus held 1 = 0' );
	assert_same( 1, it_stock( $pid ) );
} );

test( 'transakcja zapisu: błąd cyklu wycofuje także zapis', static function (): void {
	$pid   = it_make_product( 5 );
	$store = new WpdbSeatStore();

	$store->createDomainSeat( $pid, it_registration( 'a@example.com' ), 'it-tx-key' );
	$before = it_count( 'psz_registrations', "event_id = {$pid}" );

	$threw = false;
	try {
		$store->createDomainSeat( $pid, it_registration( 'b@example.com' ), 'it-tx-key' ); // ten sam stock_operation_key
	} catch ( Throwable $e ) {
		$threw = true;
	}
	assert_true( $threw, 'powinien rzucić wyjątek na unikalnym kluczu' );
	assert_same( $before, it_count( 'psz_registrations', "event_id = {$pid}" ), 'zapis z nieudanego cyklu został wycofany' );
} );

test( 'zapis bez wymaganego pola nie zostawia śladów', static function (): void {
	$pid  = it_make_product( 5 );
	$data = it_registration();
	unset( $data['participant_email'] );

	$threw = false;
	try {
		( new WpdbSeatStore() )->createDomainSeat( $pid, $data, 'it-missing-field' );
	} catch ( InvalidArgumentException $e ) {
		$threw = true;
	}
	assert_true( $threw );
	assert_same( 0, it_count( 'psz_registrations', "event_id = {$pid}" ) );
} );

test( 'dziennik zdarzeń: klucz idempotencji jest unikalny, hasUnresolved widzi started', static function (): void {
	$log = new WpdbEventLog();
	$key = 'it-log-' . wp_generate_password( 8, false );

	assert_same( null, $log->begin( $key, 'registration', 424242, 'seat_release' ) );
	assert_same( 'started', $log->begin( $key, 'registration', 424242, 'seat_release' ) );
	assert_same( true, $log->hasUnresolved( 'registration', 424242, 'seat_release' ) );

	$log->finish( $key, 'done' );
	assert_same( 'done', $log->begin( $key, 'registration', 424242, 'seat_release' ) );
	assert_same( false, $log->hasUnresolved( 'registration', 424242, 'seat_release' ) );
} );

test( 'współbieżność: 3 rundy po 6 procesów walczą o ostatnie miejsce, w każdej dokładnie jedno wygrywa (test 1)', static function (): void {
	$n      = 6;
	$worker = __DIR__ . '/worker.php';

	for ( $round = 1; $round <= 3; $round++ ) {
		$pid     = it_make_product( 1 );
		$startAt = microtime( true ) + 4.0; // czas na uruchomienie procesów WP-CLI
		$procs   = array();

		for ( $i = 0; $i < $n; $i++ ) {
			$cmd = sprintf(
				'wp eval-file %s %d %s %F --path=%s 2>&1',
				escapeshellarg( $worker ),
				$pid,
				escapeshellarg( "it-race-{$pid}-{$i}" ),
				$startAt,
				escapeshellarg( ABSPATH )
			);
			$proc = proc_open( $cmd, array( 1 => array( 'pipe', 'w' ) ), $pipes );
			assert_true( is_resource( $proc ), 'nie udało się uruchomić procesu' );
			$procs[] = array( $proc, $pipes[1] );
		}

		$results = array();
		foreach ( $procs as [ $proc, $pipe ] ) {
			$out = stream_get_contents( $pipe );
			fclose( $pipe );
			proc_close( $proc );
			assert_true( 1 === preg_match( '/RESULT:(\w+)/', $out, $m ), "brak wyniku procesu: {$out}" );
			$results[] = $m[1];
		}

		$counts = array_count_values( $results );
		$label  = "runda {$round}, wyniki: " . implode( ',', $results );
		assert_same( 1, $counts[ SeatResult::DONE ] ?? 0, $label );
		assert_same( 0, it_stock( $pid ), $label );
		assert_same( 1, it_count( 'psz_seat_cycles', "event_id = {$pid} AND active_registration_id IS NOT NULL" ), $label );
		assert_same( 1, it_count( 'psz_registrations', "event_id = {$pid}" ), $label );
	}
} );

test( 'dziennik zdarzeń: za długi klucz jest odrzucany zamiast po cichu obcinany (P2 Codexa)', static function (): void {
	$log   = new WpdbEventLog();
	$threw = false;
	try {
		$log->begin( str_repeat( 'k', WpdbEventLog::MAX_KEY_LENGTH + 1 ), 'registration', 1, 'seat_release' );
	} catch ( InvalidArgumentException $e ) {
		$threw = true;
	}
	assert_true( $threw );

	// Klucz domenowy o maksymalnej długości zmieści się w dzienniku razem z prefiksem.
	$svc = it_service();
	$pid = it_make_product( 2 );
	$key = str_repeat( 'k', Pracownia\Portal\Seat\DomainStockService::MAX_KEY_LENGTH );
	$r   = $svc->acquire( $pid, $key, it_registration() );
	assert_same( SeatResult::DONE, $r->status, (string) $r->reason );
	assert_same( SeatResult::REPLAYED, $svc->acquire( $pid, $key, it_registration() )->status );
	assert_same( 1, it_stock( $pid ), 'stan 2 minus jedno zajęcie' );
} );

test( 'dziennik zdarzeń: finish() na nieistniejącym zdarzeniu rzuca wyjątek zamiast kończyć po cichu (P2 Codexa)', static function (): void {
	$threw = false;
	try {
		( new WpdbEventLog() )->finish( 'it-nie-istnieje-' . wp_generate_password( 8, false ), 'done' );
	} catch ( RuntimeException $e ) {
		$threw = true;
	}
	assert_true( $threw );
} );

/** Połączenie, w którym COMMIT zawodzi: symulacja awarii bazy przy zatwierdzaniu transakcji. */
final class FailCommitWpdb extends wpdb {
	public function query( $query ) {
		if ( 'COMMIT' === $query ) {
			$this->last_error = 'symulowana awaria COMMIT';
			return false;
		}
		return parent::query( $query );
	}
}

test( 'transakcja: nieudany COMMIT rzuca wyjątek i niczego nie zapisuje (P2 Codexa)', static function (): void {
	global $wpdb;
	$pid     = it_make_product( 5 );
	$real    = $wpdb;
	$failing = new FailCommitWpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$failing->set_prefix( $real->base_prefix );

	$GLOBALS['wpdb'] = $failing;
	$threw           = false;
	try {
		( new WpdbSeatStore() )->createDomainSeat( $pid, it_registration(), 'it-commit-fail' );
	} catch ( RuntimeException $e ) {
		$threw = true;
	} finally {
		$GLOBALS['wpdb'] = $real;
	}

	assert_true( $threw, 'nieudany COMMIT musi zakończyć się wyjątkiem' );
	assert_same( 0, it_count( 'psz_registrations', "event_id = {$pid}" ), 'zapis nie został zatwierdzony' );
	assert_same( 0, it_count( 'psz_seat_cycles', "event_id = {$pid}" ), 'cykl nie został zatwierdzony' );
} );

/** Połączenie, w którym UPDATE stanu (`_stock`) zawodzi po cichu: symulacja awarii zapisu stanu. */
final class FailStockUpdateWpdb extends wpdb {
	public int $blocked = 0;

	public function query( $query ) {
		if ( is_string( $query ) && false !== stripos( $query, 'UPDATE' ) && false !== strpos( $query, '_stock' ) && false === strpos( $query, '_stock_status' ) ) {
			++$this->blocked;
			$this->last_error = 'symulowana awaria UPDATE stanu';
			return false;
		}
		return parent::query( $query );
	}
}

test( 'stan WooCommerce: nieutrwalona zmiana stanu rzuca wyjątek, serwis zostawia zdarzenie started (P2 Codexa)', static function (): void {
	global $wpdb;
	$pid     = it_make_product( 5 );
	$real    = $wpdb;
	$failing = new FailStockUpdateWpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$failing->set_prefix( $real->base_prefix );

	$GLOBALS['wpdb'] = $failing;
	try {
		$result = it_service()->acquire( $pid, 'it-stock-fail', it_registration() );
	} finally {
		$GLOBALS['wpdb'] = $real;
	}

	assert_true( $failing->blocked > 0, 'test nie zablokował żadnego UPDATE-u stanu: zły wzorzec zapytania' );
	assert_same( SeatResult::NEEDS_RECONCILIATION, $result->status, 'stan nieutrwalony, więc brak sukcesu' );
	assert_same( 5, it_stock( $pid ), 'stan w bazie bez zmiany' );
	assert_same( 0, it_count( 'psz_registrations', "event_id = {$pid}" ), 'zapis nie powstał' );
	assert_same( 'started', $real->get_var( $real->prepare( "SELECT status FROM {$real->prefix}psz_events WHERE idempotency_key = %s", 'seat.acquire:it-stock-fail' ) ) );
} );

/** Połączenie, w którym odczyt held stock (`wc_reserved_stock`) zawodzi. */
final class FailHeldStockWpdb extends wpdb {
	public int $blocked = 0;

	public function query( $query ) {
		if ( is_string( $query ) && false !== strpos( $query, 'wc_reserved_stock' ) ) {
			++$this->blocked;
			$this->last_error = 'symulowana awaria odczytu held stock';
			return false;
		}
		return parent::query( $query );
	}
}

test( 'held stock: błąd odczytu kończy zajęcie jako read_error bez zmiany stanu (P2 Codexa)', static function (): void {
	global $wpdb;
	$pid     = it_make_product( 1 );
	$real    = $wpdb;
	$failing = new FailHeldStockWpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$failing->set_prefix( $real->base_prefix );

	$GLOBALS['wpdb'] = $failing;
	try {
		$result = it_service()->acquire( $pid, 'it-held-fail', it_registration() );
	} finally {
		$GLOBALS['wpdb'] = $real;
	}

	assert_true( $failing->blocked > 0, 'test nie zablokował odczytu held stock: zły wzorzec zapytania' );
	assert_same( SeatResult::FAILED, $result->status );
	assert_same( 'read_error', $result->reason );
	assert_same( 1, it_stock( $pid ), 'stan nie został zmieniony' );
	assert_same( 0, it_count( 'psz_registrations', "event_id = {$pid}" ) );
} );
