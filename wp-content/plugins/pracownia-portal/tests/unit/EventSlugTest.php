<?php
use Pracownia\Portal\Domain\EventSlug;

test( '§4 adres terminu: szkolenie, miejsce lub online, data', static function (): void {
	assert_same( 'praca-z-trauma-warszawa-2027-03-14', EventSlug::build( 'Praca z traumą', 'Warszawa', '2027-03-14' ) );
	assert_same( 'praca-z-trauma-online-2027-05-10', EventSlug::build( 'Praca z traumą', null, '2027-05-10' ) );
	assert_same( 'praca-z-trauma-online-2027-05-10', EventSlug::build( 'Praca z traumą', '  ', '2027-05-10' ) );
	assert_same( 'regulacja-emocji-gdansk-2027-03-13', EventSlug::build( 'Regulacja emocji!', 'Gdańsk', '2027-03-13' ) );
	assert_same( 'zolc-lodz', EventSlug::slugify( 'Żółć Łódź' ) );
	assert_same( '', EventSlug::slugify( '???' ) );
} );
