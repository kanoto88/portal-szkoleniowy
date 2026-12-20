<?php
/**
 * Zapis formularza szkolenia: model realizacji, dostęp, ukończenie, prowadzący i produkt kursu.
 * Punkt 2 §4, §5, §9. Waliduje przed zapisem; zmianę modelu odrzucaną przez ModelChangeGuard
 * zgłasza jako błąd zamiast po cichu ją ignorować.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Content\ContentGuard;
use Pracownia\Portal\Content\ModelChangeGuard;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\ProductService;
use Pracownia\Portal\Content\TrainerRelations;
use Pracownia\Portal\Domain\TrainingRules;
use Pracownia\Portal\Seat\Wp\MysqlEventLock;
use RuntimeException;

final class TrainingForm {

	private const STRINGS = array( 'delivery_model', 'schedule_kind', 'access_duration_mode', 'access_duration_unit', 'completion_rule', 'excused_policy' );
	private const INTS    = array( 'access_duration_value', 'completion_threshold', 'min_attended_sessions' );
	private const TEXTS   = array( 'course_invoice_label' => 255, 'certificate_label' => 255, 'buy_note' => 500 );
	private const LONG    = array( 'program', 'classes', 'goals', 'requirements', 'about', 'for_whom', 'materials', 'method', 'recording', 'check_before', 'faq' );

	/**
	 * @param array<string,mixed> $in
	 * @param bool|null           $wasPublished czy szkolenie było opublikowane przed zapisem (null = wg bieżącego statusu);
	 *                                          opublikowane jest walidowane jak do publikacji i odrzucane w całości.
	 * @return array<string,string>
	 */
	public static function save( int $trainingId, array $in, ?bool $wasPublished = null ): array {
		if ( PostTypes::TRAINING !== get_post_type( $trainingId ) ) {
			return array( 'training' => 'not_a_training' );
		}

		$e      = array();
		$values = array();

		foreach ( self::STRINGS as $f ) {
			$v             = FormInput::text( $in[ $f ] ?? '', 32 );
			$values[ $f ] = '' === $v ? null : $v;
		}
		foreach ( self::INTS as $f ) {
			$v = FormInput::int( $in[ $f ] ?? null );
			if ( false === $v ) {
				$e[ $f ] = 'invalid_number';
			}
			$values[ $f ] = is_int( $v ) ? $v : null;
		}
		foreach ( self::TEXTS as $f => $max ) {
			$v             = FormInput::text( $in[ $f ] ?? '', $max );
			$values[ $f ] = '' === $v ? null : $v;
		}
		foreach ( self::LONG as $f ) {
			$raw           = isset( $in[ $f ] ) && is_scalar( $in[ $f ] ) ? trim( (string) $in[ $f ] ) : '';
			$values[ $f ] = '' === $raw ? null : $raw;
		}
		$values['access_starts_on'] = 'payment_confirmed';

		$trainers = FormInput::trainers( $in['trainers'] ?? array() );
		foreach ( $trainers as $t ) {
			if ( PostTypes::TRAINER !== get_post_type( $t['trainer_id'] ) ) {
				$e['trainers'] = 'not_a_trainer';
			}
		}
		$price = FormInput::price( $in['course_price'] ?? null );
		if ( false === $price ) {
			$e['course_price'] = 'invalid_price';
		}

		// Reguły domenowe sprawdzamy na proponowanych wartościach przed zapisem czegokolwiek.
		$wasPublished ??= in_array( get_post_status( $trainingId ), array( 'publish', 'future' ), true );
		// Produkt kursu nie jest polem formularza; do walidacji bierzemy zapisany albo taki, który powstanie z ceny.
		$existing = (int) get_post_meta( $trainingId, Fields::PREFIX . 'course_product_id', true );
		$forRules = $values + array( 'course_product_id' => $existing > 0 ? $existing : ( null !== $price ? 1 : null ) );
		foreach ( TrainingRules::validate( $forRules, $wasPublished ) as $field => $code ) {
			$e[ $field ] = $code;
		}
		if ( array() !== $e ) {
			return $e;
		}

		// Zmianę modelu sprawdzamy w całości, zanim zapiszemy którekolwiek z pól: zapis pole po polu
		// mógłby przepuścić stan pośredni (np. scheduled z pustym schedule_kind), którego nie ma w macierzy §4.
		$current  = Fields::read( $trainingId, Fields::TRAINING );
		$proposed = array_merge( $current, array( 'delivery_model' => $values['delivery_model'], 'schedule_kind' => $values['schedule_kind'] ) );
		if ( array() !== ModelChangeGuard::invalidatedEvents( $trainingId, $proposed ) ) {
			$field = (string) ( $current['delivery_model'] ?? '' ) !== (string) ( $values['delivery_model'] ?? '' ) ? 'delivery_model' : 'schedule_kind';
			return array( $field => 'model_change_rejected_by_events' );
		}

		foreach ( $values as $field => $value ) {
			if ( null === $value ) {
				delete_post_meta( $trainingId, Fields::PREFIX . $field );
			} else {
				update_post_meta( $trainingId, Fields::PREFIX . $field, $value );
			}
		}

		// ModelChangeGuard może odrzucić zmianę po cichu (filtr meta); porównujemy zapis z zamiarem.
		$errors = array();
		foreach ( array( 'delivery_model', 'schedule_kind' ) as $f ) {
			$stored = get_post_meta( $trainingId, Fields::PREFIX . $f, true );
			if ( (string) ( $values[ $f ] ?? '' ) !== (string) $stored ) {
				$errors[ $f ] = 'model_change_rejected_by_events';
			}
		}

		try {
			TrainerRelations::setForTraining( $trainingId, $trainers );
		} catch ( RuntimeException $ex ) {
			$errors['trainers'] = 'save_failed';
		}

		if ( null !== $price && 'self_paced' === ( $values['delivery_model'] ?? null ) && array() === $errors ) {
			try {
				( new ProductService( new MysqlEventLock( 5 ) ) )->ensureForCourse( $trainingId, $price );
			} catch ( RuntimeException $ex ) {
				$errors['course_price'] = 'product_failed';
			}
		}
		return $errors + ContentGuard::enforce( $trainingId );
	}
}
