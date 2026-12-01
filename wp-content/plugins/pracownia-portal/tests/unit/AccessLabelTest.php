<?php
declare(strict_types=1);

use Pracownia\Portal\Domain\AccessLabel;

test( 'czas dostępu: liczby i odmiana', static function (): void {
	assert_same( 'bezterminowo', AccessLabel::label( 'indefinite', null, null ) );
	assert_same( '1 miesiąc', AccessLabel::label( 'fixed', 1, 'month' ) );
	assert_same( '2 miesiące', AccessLabel::label( 'fixed', 2, 'month' ) );
	assert_same( '6 miesięcy', AccessLabel::label( 'fixed', 6, 'month' ) );
	assert_same( '12 miesięcy', AccessLabel::label( 'fixed', 12, 'month' ) );
	assert_same( '22 miesiące', AccessLabel::label( 'fixed', 22, 'month' ) );
	assert_same( '1 rok', AccessLabel::label( 'fixed', 1, 'year' ) );
	assert_same( '3 lata', AccessLabel::label( 'fixed', 3, 'year' ) );
	assert_same( '5 lat', AccessLabel::label( 'fixed', 5, 'year' ) );
	assert_same( '30 dni', AccessLabel::label( 'fixed', 30, 'day' ) );
	assert_same( '', AccessLabel::label( 'fixed', null, 'day' ) );
	assert_same( '', AccessLabel::label( 'fixed', 3, 'week' ) );
	assert_same( '', AccessLabel::label( null, null, null ) );
} );
