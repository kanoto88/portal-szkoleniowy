<?php
use Pracownia\Portal\Database\Schema;

$sql = Schema::statements( 'wp_', 'DEFAULT CHARSET=utf8mb4' );

test( 'schemat: jest instrukcja dla każdej tabeli i nic ponadto', static function () use ( $sql ): void {
	assert_same( Schema::TABLES, array_keys( $sql ) );
} );

test( 'schemat: format zgodny z dbDelta', static function () use ( $sql ): void {
	foreach ( $sql as $name => $stmt ) {
		assert_true( 0 === strpos( $stmt, "CREATE TABLE wp_{$name} (" ), "{$name}: nagłówek" );
		assert_true( false !== strpos( $stmt, 'PRIMARY KEY  (' ), "{$name}: dwie spacje po PRIMARY KEY" );
		assert_true( false === stripos( $stmt, 'IF NOT EXISTS' ), "{$name}: IF NOT EXISTS niedozwolone w dbDelta" );
		assert_same( substr_count( $stmt, '(' ), substr_count( $stmt, ')' ), "{$name}: nawiasy" );
		assert_true( false === stripos( $stmt, 'FOREIGN KEY' ), "{$name}: dbDelta nie obsługuje kluczy obcych" );
	}
} );

test( 'schemat: psz_registrations zawiera wszystkie pola z §16 specyfikacji', static function () use ( $sql ): void {
	$doc = file_get_contents( dirname( __DIR__, 5 ) . '/docs/specyfikacja/02-model-danych-i-relacji.md' );
	$start = strpos( $doc, '## 16. Zapisy `psz_registrations`' );
	$end   = strpos( $doc, 'Ograniczenia i indeksy:', $start );
	assert_true( false !== $start && false !== $end, 'nie znaleziono tabeli §16' );
	$table = substr( $doc, $start, $end - $start );

	$fields = array();
	foreach ( explode( "\n", $table ) as $line ) {
		if ( 0 === strpos( $line, '| `' ) ) {
			preg_match_all( '/`([a-z_]+)`/', explode( '|', $line )[1], $m );
			$fields = array_merge( $fields, $m[1] );
		}
	}
	assert_true( count( $fields ) >= 24, 'za mało pól sparsowanych: ' . count( $fields ) );
	foreach ( $fields as $f ) {
		assert_true( 1 === preg_match( '/^  ' . $f . ' /m', $sql['psz_registrations'] ), "brak pola {$f}" );
	}
} );

test( 'schemat: klucze unikalne wymagane przez §10, §16, §26', static function () use ( $sql ): void {
	assert_true( false !== strpos( $sql['psz_registrations'], 'UNIQUE KEY order_item_id (order_item_id)' ) );
	assert_true( false !== strpos( $sql['psz_seat_cycles'], 'UNIQUE KEY active_registration_id (active_registration_id)' ), 'jeden aktywny cykl na zapis' );
	assert_true( false !== strpos( $sql['psz_seat_cycles'], 'UNIQUE KEY stock_operation_key (stock_operation_key)' ) );
	assert_true( false !== strpos( $sql['psz_seat_cycles'], 'UNIQUE KEY registration_cycle (registration_id, cycle_no)' ) );
	assert_true( false !== strpos( $sql['psz_events'], 'UNIQUE KEY idempotency_key (idempotency_key)' ) );
} );

test( 'schemat: indeks terminów nie przechowuje stanu sprzedaży ani liczby miejsc (§14)', static function () use ( $sql ): void {
	assert_true( false === stripos( $sql['psz_event_index'], 'sale_state' ) );
	assert_true( false === stripos( $sql['psz_event_index'], 'seats' ) );
} );

test( 'schemat: columnNames zwraca kolumny bez kluczy (używane do weryfikacji po dbDelta)', static function () use ( $sql ): void {
	$cols = Schema::columnNames( $sql['psz_seat_cycles'] );
	assert_true( in_array( 'active_registration_id', $cols, true ) );
	assert_true( in_array( 'id', $cols, true ) );
	assert_true( ! in_array( 'PRIMARY', $cols, true ) );
	assert_same( 11, count( $cols ) );

	foreach ( $sql as $name => $stmt ) {
		assert_true( count( Schema::columnNames( $stmt ) ) >= 4, "{$name}: parser powinien znaleźć kolumny" );
	}
} );
