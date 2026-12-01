<?php
use Pracownia\Portal\Domain\SaleState;

function ss( string $post = 'publish', string $dom = 'normal', int $stock = 10, int $holds = 0, ?string $start = null, ?string $end = null, ?string $first = '2037-03-10 08:00:00', string $now = '2037-01-01 12:00:00', int $threshold = 3 ): string {
	$d = static fn( ?string $s ) => null === $s ? null : new DateTimeImmutable( $s, new DateTimeZone( 'UTC' ) );
	return SaleState::resolve( $post, $dom, $d( $start ), $d( $end ), $d( $first ), $d( $now ), $stock, $holds, $threshold );
}

test( '§10.3: stany sprzedaży według stanu magazynowego i held stock', static function (): void {
	assert_same( 'available', ss() );
	assert_same( 'available', ss( stock: 10, holds: 6 ) );
	assert_same( 'last_seats', ss( stock: 3 ) );
	assert_same( 'last_seats', ss( stock: 10, holds: 7 ) );
	assert_same( 'reserved', ss( stock: 2, holds: 2 ), 'miejsca są, ale chwilowo zarezerwowane' );
	assert_same( 'reserved', ss( stock: 2, holds: 5 ) );
	assert_same( 'sold_out', ss( stock: 0 ) );
	assert_same( 'sold_out', ss( stock: -1 ) );
} );

test( '§10.3: próg ostatnich miejsc jest konfigurowalny', static function (): void {
	assert_same( 'available', ss( stock: 5, threshold: 3 ) );
	assert_same( 'last_seats', ss( stock: 5, threshold: 5 ) );
} );

test( '§6, §10.3: status domenowy i archiwum mają pierwszeństwo przed zapasem', static function (): void {
	assert_same( 'cancelled', ss( dom: 'cancelled' ) );
	assert_same( 'postponed', ss( dom: 'postponed' ) );
	assert_same( 'archived', ss( post: 'psz_archived', dom: 'cancelled' ) );
	assert_same( 'cancelled', ss( dom: 'cancelled', stock: 0 ) );
} );

test( '§10.3: okno sprzedaży i początek pierwszej sesji', static function (): void {
	assert_same( 'not_started', ss( start: '2037-02-01 00:00:00' ) );
	assert_same( 'ended', ss( end: '2037-01-01 12:00:00' ), 'koniec sprzedaży jest wyłączny' );
	assert_same( 'available', ss( end: '2037-01-01 12:00:01' ) );
	assert_same( 'ended', ss( now: '2037-03-10 08:00:00' ), 'po starcie pierwszej sesji sprzedaż się kończy' );
	assert_same( 'ended', ss( end: '2037-01-01 00:00:00', stock: 0 ), 'zakończona ma pierwszeństwo przed brakiem miejsc' );
} );

test( '§10.3: tylko dostępne i ostatnie miejsca pozwalają kupić', static function (): void {
	foreach ( array( 'available', 'last_seats' ) as $s ) {
		assert_same( true, SaleState::canBuy( $s ), $s );
	}
	foreach ( array( 'reserved', 'sold_out', 'ended', 'not_started', 'cancelled', 'postponed', 'archived', 'zly' ) as $s ) {
		assert_same( false, SaleState::canBuy( $s ), $s );
	}
	assert_same( 'Ostatnie miejsca', SaleState::label( 'last_seats' ) );
	assert_same( '', SaleState::label( 'zly' ) );
} );
