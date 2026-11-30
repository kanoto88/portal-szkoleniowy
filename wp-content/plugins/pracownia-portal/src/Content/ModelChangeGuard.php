<?php
/**
 * Zmiana modelu realizacji szkolenia nie może unieważnić jego terminów. Punkt 2 §4 (macierz płatności).
 *
 * Macierz „raty tylko dla long_program” i liczba sesji `single_session` dotyczą terminów, więc zmiana
 * `delivery_model` lub `schedule_kind` jest odrzucana, gdy któryś powiązany termin (poza kosza
 * i archiwum) przestałby spełniać reguły. Odrzucenie następuje przed zapisem pola.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

use Pracownia\Portal\Domain\EventRules;

final class ModelChangeGuard {

	private const KEYS = array(
		Fields::PREFIX . 'delivery_model',
		Fields::PREFIX . 'schedule_kind',
	);

	public static function register(): void {
		add_filter( 'add_post_metadata', array( self::class, 'on_add' ), 10, 4 );
		add_filter( 'update_post_metadata', array( self::class, 'on_update' ), 10, 4 );
		add_filter( 'delete_post_metadata', array( self::class, 'on_delete' ), 10, 3 );
	}

	/** @param mixed $check @return mixed */
	public static function on_add( $check, $postId, $key, $value ) {
		return self::decide( $check, (int) $postId, (string) $key, $value );
	}

	/** @param mixed $check @return mixed */
	public static function on_update( $check, $postId, $key, $value ) {
		return self::decide( $check, (int) $postId, (string) $key, $value );
	}

	/** @param mixed $check @return mixed */
	public static function on_delete( $check, $postId, $key ) {
		return self::decide( $check, (int) $postId, (string) $key, null );
	}

	/** @param mixed $check @param mixed $value @return mixed false blokuje zapis */
	private static function decide( $check, int $postId, string $key, $value ) {
		if ( ! in_array( $key, self::KEYS, true ) || PostTypes::TRAINING !== get_post_type( $postId ) ) {
			return $check;
		}
		$proposed                                       = Fields::read( $postId, Fields::TRAINING );
		$proposed[ substr( $key, strlen( Fields::PREFIX ) ) ] = null === $value || '' === $value ? null : (string) $value;

		return array() === self::invalidatedEvents( $postId, $proposed ) ? $check : false;
	}

	/**
	 * @param array<string,mixed> $training pola szkolenia po proponowanej zmianie
	 * @return list<int> id terminów, które przestałyby spełniać reguły
	 */
	public static function invalidatedEvents( int $trainingId, array $training ): array {
		global $wpdb;
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::EVENT,
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_key'       => Fields::PREFIX . 'training_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $trainingId, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		$bad = array();
		foreach ( $ids as $eventId ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT starts_local, ends_local, timezone, session_status FROM {$wpdb->prefix}psz_sessions WHERE event_id = %d ORDER BY sort_order, id", $eventId ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
			$publishing = in_array( get_post_status( $eventId ), array( 'publish', 'future' ), true );
			$errors     = EventRules::validate( $training, Fields::read( (int) $eventId, Fields::EVENT ), is_array( $rows ) ? $rows : array(), $publishing );
			// Tylko błędy zależne od modelu szkolenia; pozostałe zgłasza sam termin.
			if ( isset( $errors['installments_enabled'] ) || isset( $errors['sessions'] ) || isset( $errors['training_id'] ) ) {
				$bad[] = (int) $eventId;
			}
		}
		return $bad;
	}
}
