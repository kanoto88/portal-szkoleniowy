<?php
use Pracownia\Portal\Domain\PolishDate;

test( 'daty: zakres dni w jednym miesiącu, przez miesiące i lata', static function (): void {
	assert_same( '13 marca 2027', PolishDate::range( '2027-03-13 09:00:00', '2027-03-13 16:00:00' ) );
	assert_same( '13–14 marca 2027', PolishDate::range( '2027-03-13 09:00:00', '2027-03-14 16:00:00' ) );
	assert_same( '30 marca – 2 kwietnia 2027', PolishDate::range( '2027-03-30 09:00:00', '2027-04-02 16:00:00' ) );
	assert_same( '30 grudnia 2027 – 2 stycznia 2028', PolishDate::range( '2027-12-30 09:00:00', '2028-01-02 16:00:00' ) );
} );

test( 'daty: plakieta — jeden dzień, dwa dni, wiele miesięcy', static function (): void {
	// 13 marca 2027 to sobota
	assert_same( array( 'weekday' => 'sob.', 'day' => '13', 'month_year' => 'marca 2027' ), PolishDate::plaque( '2027-03-13 09:00:00', '2027-03-13 16:00:00' ) );
	assert_same( array( 'weekday' => 'sob.–niedz.', 'day' => '13–14', 'month_year' => 'marca 2027' ), PolishDate::plaque( '2027-03-13 09:00:00', '2027-03-14 16:00:00' ) );
	assert_same( array( 'weekday' => 'sob.', 'day' => '13', 'month_year' => 'marca 2027' ), PolishDate::plaque( '2027-03-13 09:00:00', '2027-09-12 16:00:00' ), 'program wielomiesięczny: pierwszy dzień' );
} );

test( 'daty: pełna data i godziny', static function (): void {
	assert_same( 'sobota, 13 marca 2027', PolishDate::full( '2027-03-13 09:00:00' ) );
	assert_same( 'niedziela, 14 marca 2027', PolishDate::full( '2027-03-14 09:00:00' ) );
	assert_same( '9:00–16:30', PolishDate::timeRange( '2027-03-13 09:00:00', '2027-03-13 16:30:00' ) );
	assert_same( '13 mar', PolishDate::dayMonthShort( '2027-03-13 09:00:00' ) );
} );

test( 'daty: niepoprawny czas rzuca wyjątek', static function (): void {
	$thrown = false;
	try {
		PolishDate::range( 'x', 'y' );
	} catch ( InvalidArgumentException $e ) {
		$thrown = true;
	}
	assert_true( $thrown );
} );

test( 'monthTitle: miesiąc w mianowniku i walidacja', static function (): void {
	assert_same( 'marzec 2027', \Pracownia\Portal\Domain\PolishDate::monthTitle( 2027, 3 ) );
	$threw = false;
	try {
		\Pracownia\Portal\Domain\PolishDate::monthTitle( 2027, 13 );
	} catch ( \InvalidArgumentException $e ) {
		$threw = true;
	}
	assert_true( $threw );
} );
