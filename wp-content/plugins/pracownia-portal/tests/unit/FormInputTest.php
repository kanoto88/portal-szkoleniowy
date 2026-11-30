<?php
use Pracownia\Portal\Admin\FormInput;

test( 'formularz: data i godzina z datetime-local', static function (): void {
	assert_same( '2027-03-10 09:00:00', FormInput::localDateTime( '2027-03-10T09:00' ) );
	assert_same( '2027-03-10 09:30:15', FormInput::localDateTime( '2027-03-10 09:30:15' ) );
	assert_same( null, FormInput::localDateTime( '' ) );
	assert_same( null, FormInput::localDateTime( '   ' ) );
	assert_same( false, FormInput::localDateTime( 'jutro' ) );
	assert_same( false, FormInput::localDateTime( '2027-03-10' ) );
} );

test( 'formularz: cena przyjmuje przecinek, odrzuca ujemne i śmieci', static function (): void {
	assert_same( '1200.00', FormInput::price( '1200' ) );
	assert_same( '1200.50', FormInput::price( '1200,5' ) );
	assert_same( '99.99', FormInput::price( ' 99.99 ' ) );
	assert_same( null, FormInput::price( '' ) );
	foreach ( array( '-5', '12,345', 'abc', '1 200', '1e3' ) as $bad ) {
		assert_same( false, FormInput::price( $bad ), $bad );
	}
} );

test( 'formularz: liczby całkowite', static function (): void {
	assert_same( 24, FormInput::int( '24' ) );
	assert_same( null, FormInput::int( '' ) );
	assert_same( false, FormInput::int( '2.5' ) );
	assert_same( false, FormInput::int( 'x1' ) );
} );

test( 'formularz: sesje — puste wiersze pomijane, usunięcie po id, niepoprawna data zostaje tekstem', static function (): void {
	$rows = FormInput::sessions(
		array(
			array( 'id' => '5', 'starts_local' => '2027-03-10T09:00', 'ends_local' => '2027-03-10T16:00', 'is_required' => '1' ),
			array( 'id' => '', 'starts_local' => '', 'ends_local' => '' ),
			array( 'id' => '6', 'starts_local' => '2027-03-11T09:00', 'ends_local' => '2027-03-11T16:00', 'delete' => '1' ),
			array( 'starts_local' => 'zła', 'ends_local' => '2027-03-12T10:00', 'is_required' => '0', 'session_status' => 'cancelled', 'location_id' => '9' ),
		),
		'Europe/Warsaw'
	);
	assert_same( 2, count( $rows ) );
	assert_same( 5, $rows[0]['id'] );
	assert_same( '2027-03-10 09:00:00', $rows[0]['starts_local'] );
	assert_same( true, $rows[0]['is_required'] );
	assert_same( null, $rows[1]['id'] );
	assert_same( 'zła', $rows[1]['starts_local'] );
	assert_same( false, $rows[1]['is_required'] );
	assert_same( 'cancelled', $rows[1]['session_status'] );
	assert_same( 9, $rows[1]['location_id'] );
	assert_same( 'Europe/Warsaw', $rows[1]['timezone'] );
} );

test( 'formularz: prowadzący — bez pustych i duplikatów', static function (): void {
	$t = FormInput::trainers( array( array( 'trainer_id' => '3', 'role_label' => 'Główny' ), array( 'trainer_id' => '' ), array( 'trainer_id' => '3', 'role_label' => 'Drugi' ), array( 'trainer_id' => '4' ) ) );
	assert_same( 2, count( $t ) );
	assert_same( 'Główny', $t[0]['role_label'] );
	assert_same( 4, $t[1]['trainer_id'] );
	assert_same( array(), FormInput::trainers( 'x' ) );
} );
