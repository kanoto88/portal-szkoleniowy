<?php
use Pracownia\Portal\Domain\TrainingRules;

function pz_training( array $over = array() ): array {
	return array_merge(
		array(
			'delivery_model' => 'scheduled',
			'schedule_kind'  => 'long_program',
		),
		$over
	);
}
function pz_course( array $over = array() ): array {
	return array_merge(
		array(
			'delivery_model'        => 'self_paced',
			'schedule_kind'         => null,
			'course_product_id'     => 55,
			'access_duration_mode'  => 'fixed',
			'access_duration_value' => 6,
			'access_duration_unit'  => 'month',
		),
		$over
	);
}

test( '§4 macierz: raty tylko dla scheduled/long_program', static function (): void {
	assert_same( true, TrainingRules::installmentsAllowed( 'scheduled', 'long_program' ) );
	assert_same( false, TrainingRules::installmentsAllowed( 'scheduled', 'short_program' ) );
	assert_same( false, TrainingRules::installmentsAllowed( 'scheduled', 'single_session' ) );
	assert_same( false, TrainingRules::installmentsAllowed( 'self_paced', null ) );
	assert_same( false, TrainingRules::installmentsAllowed( null, null ) );
} );

test( '§4: poprawne szkolenie terminowe i kurs przechodzą walidację', static function (): void {
	assert_same( array(), TrainingRules::validate( pz_training(), true ) );
	assert_same( array(), TrainingRules::validate( pz_course(), true ) );
} );

test( '§4: scheduled wymaga schedule_kind i nie ma produktu kursu', static function (): void {
	assert_same( 'required_for_scheduled', TrainingRules::validate( pz_training( array( 'schedule_kind' => null ) ), false )['schedule_kind'] );
	assert_same( 'required_for_scheduled', TrainingRules::validate( pz_training( array( 'schedule_kind' => 'weekly' ) ), false )['schedule_kind'] );
	assert_same( 'only_for_self_paced', TrainingRules::validate( pz_training( array( 'course_product_id' => 9 ) ), false )['course_product_id'] );
} );

test( '§4: self_paced ma schedule_kind NULL; produkt kursu wymagany przy publikacji', static function (): void {
	assert_same( 'must_be_null_for_self_paced', TrainingRules::validate( pz_course( array( 'schedule_kind' => 'single_session' ) ), false )['schedule_kind'] );
	assert_same( 'required_for_self_paced', TrainingRules::validate( pz_course( array( 'course_product_id' => null ) ), true )['course_product_id'] );
	assert_true( ! isset( TrainingRules::validate( pz_course( array( 'course_product_id' => null ) ), false )['course_product_id'] ), 'w wersji roboczej brak produktu jest dozwolony' );
} );

test( '§4: warunki dostępu kursu', static function (): void {
	assert_same( array(), TrainingRules::validate( pz_course( array( 'access_duration_mode' => 'indefinite', 'access_duration_value' => null, 'access_duration_unit' => null ) ), true ) );
	assert_same( 'positive_integer_required', TrainingRules::validate( pz_course( array( 'access_duration_value' => 0 ) ), true )['access_duration_value'] );
	assert_same( 'invalid', TrainingRules::validate( pz_course( array( 'access_duration_unit' => 'week' ) ), true )['access_duration_unit'] );
	assert_same( 'must_be_null_for_indefinite', TrainingRules::validate( pz_course( array( 'access_duration_mode' => 'indefinite', 'access_duration_unit' => null ) ), true )['access_duration_value'] );
	assert_same( 'invalid', TrainingRules::validate( pz_course( array( 'access_duration_mode' => null ) ), true )['access_duration_mode'] );
	assert_same( 'only_payment_confirmed_in_mvp', TrainingRules::validate( pz_course( array( 'access_starts_on' => 'first_login' ) ), true )['access_starts_on'] );
} );

test( '§4: reguła ukończenia i polityka usprawiedliwień', static function (): void {
	$ok = pz_training( array( 'completion_rule' => 'percentage', 'completion_threshold' => 80, 'excused_policy' => 'exclude' ) );
	assert_same( array(), TrainingRules::validate( $ok, true ) );

	assert_same( 'range_0_100_required', TrainingRules::validate( pz_training( array( 'completion_rule' => 'percentage', 'completion_threshold' => 101 ) ), true )['completion_threshold'] );
	assert_same( 'range_0_100_required', TrainingRules::validate( pz_training( array( 'completion_rule' => 'percentage' ) ), true )['completion_threshold'] );
	assert_same( 'only_for_percentage', TrainingRules::validate( pz_training( array( 'completion_rule' => 'all_required', 'completion_threshold' => 50 ) ), true )['completion_threshold'] );
	assert_same( 'exclude_only_for_percentage', TrainingRules::validate( pz_training( array( 'completion_rule' => 'all_required', 'excused_policy' => 'exclude' ) ), true )['excused_policy'] );
	assert_same( 'invalid', TrainingRules::validate( pz_training( array( 'completion_rule' => 'all_required', 'excused_policy' => 'x' ) ), true )['excused_policy'] );
	assert_same( 'non_negative_integer_required', TrainingRules::validate( pz_training( array( 'completion_rule' => 'all_required', 'min_attended_sessions' => -1 ) ), true )['min_attended_sessions'] );
	assert_same( 'invalid', TrainingRules::validate( pz_training( array( 'completion_rule' => 'sometimes' ) ), true )['completion_rule'] );
} );

test( '§4: niepoprawny delivery_model', static function (): void {
	assert_same( 'invalid', TrainingRules::validate( array( 'delivery_model' => 'hybrid' ), false )['delivery_model'] );
	assert_same( 'invalid', TrainingRules::validate( array(), false )['delivery_model'] );
} );
