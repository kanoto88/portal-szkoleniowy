<?php
use Pracownia\Portal\Domain\Capacity;

test( '§11: saleable_now = max(0, stan - held)', static function (): void {
	assert_same( 5, Capacity::saleableNow( 8, 3 ) );
	assert_same( 0, Capacity::saleableNow( 2, 2 ) );
	assert_same( 0, Capacity::saleableNow( 1, 4 ), 'held ponad stan nie daje ujemnej wartości' );
	assert_same( 0, Capacity::saleableNow( -1, 0 ) );
} );

test( '§13: audyt zgodny, gdy pojemność = stan + miejsca wc + miejsca domain', static function (): void {
	$r = Capacity::audit( 24, 12, 10, 2 );
	assert_same( true, $r['balanced'] );
	assert_same( 0, $r['difference'] );
	assert_same( false, $r['negative_stock'] );
} );

test( '§13: audyt wykrywa rozbieżność i ujemny stan jako osobny błąd', static function (): void {
	$r = Capacity::audit( 24, 12, 10, 1 );
	assert_same( false, $r['balanced'] );
	assert_same( 1, $r['difference'], 'brakuje jednego miejsca w rachunku' );

	$neg = Capacity::audit( 24, -1, 24, 1 );
	assert_same( true, $neg['negative_stock'] );
} );
