<?php
/**
 * Walidacja szkolenia `psz_training`. Punkt 2 §4.
 *
 * Zwraca mapę pole => kod błędu (pusta = poprawne). Reguły są domenowe: te same
 * wywołuje zapis w panelu, publikacja i obsługa formularza.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

final class TrainingRules {

	public const DELIVERY_MODELS  = array( 'scheduled', 'self_paced' );
	public const SCHEDULE_KINDS   = array( 'single_session', 'short_program', 'long_program' );
	public const COMPLETION_RULES = array( 'all_required', 'percentage' );
	public const EXCUSED_POLICIES = array( 'count_as_absent', 'count_as_present', 'exclude' );

	/**
	 * Macierz płatności z §4: czy szkolenie może mieć raty.
	 */
	public static function installmentsAllowed( ?string $deliveryModel, ?string $scheduleKind ): bool {
		return 'scheduled' === $deliveryModel && 'long_program' === $scheduleKind;
	}

	/**
	 * @param array<string,mixed> $t pola szkolenia (klucze jak w specyfikacji)
	 * @param bool                $publishing true przy publikacji: wymagane są pola potrzebne do sprzedaży
	 * @return array<string,string>
	 */
	public static function validate( array $t, bool $publishing ): array {
		$e     = array();
		$model = $t['delivery_model'] ?? null;
		$kind  = $t['schedule_kind'] ?? null;

		if ( ! is_string( $model ) || ! in_array( $model, self::DELIVERY_MODELS, true ) ) {
			$e['delivery_model'] = 'invalid';
		} elseif ( 'scheduled' === $model ) {
			if ( ! is_string( $kind ) || ! in_array( $kind, self::SCHEDULE_KINDS, true ) ) {
				$e['schedule_kind'] = 'required_for_scheduled';
			}
			if ( ! empty( $t['course_product_id'] ) ) {
				$e['course_product_id'] = 'only_for_self_paced';
			}
		} else {
			if ( null !== $kind ) {
				$e['schedule_kind'] = 'must_be_null_for_self_paced';
			}
			if ( $publishing && ( ! is_int( $t['course_product_id'] ?? null ) || $t['course_product_id'] < 1 ) ) {
				$e['course_product_id'] = 'required_for_self_paced';
			}
			$e += self::validateAccess( $t );
		}

		$e += self::validateCompletion( $t );
		return $e;
	}

	/** @param array<string,mixed> $t @return array<string,string> */
	private static function validateAccess( array $t ): array {
		$e    = array();
		$mode = $t['access_duration_mode'] ?? null;
		$val  = $t['access_duration_value'] ?? null;
		$unit = $t['access_duration_unit'] ?? null;

		if ( AccessDuration::MODE_FIXED === $mode ) {
			if ( ! is_int( $val ) || $val < 1 ) {
				$e['access_duration_value'] = 'positive_integer_required';
			}
			if ( ! is_string( $unit ) || ! in_array( $unit, AccessDuration::UNITS, true ) ) {
				$e['access_duration_unit'] = 'invalid';
			}
		} elseif ( AccessDuration::MODE_INDEFINITE === $mode ) {
			if ( null !== $val ) {
				$e['access_duration_value'] = 'must_be_null_for_indefinite';
			}
			if ( null !== $unit ) {
				$e['access_duration_unit'] = 'must_be_null_for_indefinite';
			}
		} else {
			$e['access_duration_mode'] = 'invalid';
		}

		if ( 'payment_confirmed' !== ( $t['access_starts_on'] ?? 'payment_confirmed' ) ) {
			$e['access_starts_on'] = 'only_payment_confirmed_in_mvp';
		}
		return $e;
	}

	/** @param array<string,mixed> $t @return array<string,string> */
	private static function validateCompletion( array $t ): array {
		$e    = array();
		$rule = $t['completion_rule'] ?? null;
		if ( null === $rule ) {
			return $e; // reguła ukończenia jest opcjonalna do czasu ustawienia
		}
		if ( ! is_string( $rule ) || ! in_array( $rule, self::COMPLETION_RULES, true ) ) {
			return array( 'completion_rule' => 'invalid' );
		}

		$threshold = $t['completion_threshold'] ?? null;
		if ( 'percentage' === $rule ) {
			if ( ! is_int( $threshold ) || $threshold < 0 || $threshold > 100 ) {
				$e['completion_threshold'] = 'range_0_100_required';
			}
		} elseif ( null !== $threshold ) {
			$e['completion_threshold'] = 'only_for_percentage';
		}

		$min = $t['min_attended_sessions'] ?? null;
		if ( null !== $min && ( ! is_int( $min ) || $min < 0 ) ) {
			$e['min_attended_sessions'] = 'non_negative_integer_required';
		}

		$policy = $t['excused_policy'] ?? 'count_as_absent';
		if ( ! is_string( $policy ) || ! in_array( $policy, self::EXCUSED_POLICIES, true ) ) {
			$e['excused_policy'] = 'invalid';
		} elseif ( 'exclude' === $policy && 'percentage' !== $rule ) {
			$e['excused_policy'] = 'exclude_only_for_percentage';
		}
		return $e;
	}
}
