<?php
/**
 * Egzekwowanie reguł domenowych przy zapisie i publikacji szkolenia i terminu. Punkt 2 §4, §6.
 *
 * Meta zapisują się po wstawieniu wpisu (zwłaszcza w REST), dlatego walidacja działa po zapisie
 * pól: niepoprawny wpis nie może pozostać opublikowany, wraca do wersji roboczej, a kody błędów
 * trafiają do meta `_psz_validation_errors`, skąd odczyta je edytor.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

use Pracownia\Portal\Domain\EventRules;
use Pracownia\Portal\Domain\TrainingRules;

final class ContentGuard {

	public const ERRORS_META = '_psz_validation_errors';

	private static bool $busy = false;

	/** True od rest_pre_insert do rest_after_insert: pola z żądania nie są jeszcze zapisane. */
	private static bool $restWrite = false;

	/** @var array<int,true> wpisy zapisane w bieżącym żądaniu REST, które nie dotarły do rest_after_insert */
	private static array $restPending = array();

	public static function register(): void {
		foreach ( array( PostTypes::TRAINING, PostTypes::EVENT ) as $type ) {
			add_action( "save_post_{$type}", array( self::class, 'on_save' ), 99, 1 );
			add_action( "rest_after_insert_{$type}", array( self::class, 'on_rest' ), 99, 1 );
			add_filter( "rest_pre_insert_{$type}", array( self::class, 'mark_rest_write' ), 10, 1 );
		}
		// Także dla żądań, w których zapis pól się nie powiódł i rest_after_insert nie został wywołany.
		add_filter( 'rest_request_after_callbacks', array( self::class, 'finish_rest_write' ), 10, 1 );
	}

	public static function on_save( int $postId ): void {
		// Zapis przez REST: pola trafiają do bazy dopiero po save_post, więc walidujemy w rest_after_insert.
		if ( self::$restWrite ) {
			self::$restPending[ $postId ] = true;
			return;
		}
		self::enforce( $postId );
	}

	/** @param mixed $prepared */
	public static function mark_rest_write( $prepared ) {
		self::$restWrite = true;
		return $prepared;
	}

	/**
	 * Po zakończeniu callbacków żądania: wpisy zapisane, ale niezwalidowane (błąd zapisu pól),
	 * są walidowane teraz, żeby nie zostały opublikowane z błędami.
	 *
	 * @param mixed $response
	 * @return mixed
	 */
	public static function finish_rest_write( $response ) {
		self::$restWrite = false;
		$pending         = array_keys( self::$restPending );
		self::$restPending = array();
		foreach ( $pending as $postId ) {
			self::enforce( (int) $postId );
		}
		return $response;
	}

	public static function on_rest( \WP_Post $post ): void {
		self::$restWrite = false;
		unset( self::$restPending[ $post->ID ] );
		self::enforce( $post->ID );
	}

	/**
	 * Waliduje wpis; opublikowany z błędami wraca do wersji roboczej.
	 *
	 * @return array<string,string> kody błędów (pusta = poprawny)
	 */
	public static function enforce( int $postId ): array {
		if ( self::$busy || wp_is_post_revision( $postId ) ) {
			return array();
		}
		$post = get_post( $postId );
		if ( ! $post instanceof \WP_Post ) {
			return array();
		}

		$published = in_array( $post->post_status, array( 'publish', 'future' ), true );
		$errors    = self::validate( $post, $published );

		if ( array() === $errors ) {
			delete_post_meta( $postId, self::ERRORS_META );
			return array();
		}
		update_post_meta( $postId, self::ERRORS_META, wp_json_encode( $errors ) );

		if ( $published ) {
			self::$busy = true;
			try {
				wp_update_post( array( 'ID' => $postId, 'post_status' => 'draft' ) );
			} finally {
				self::$busy = false;
			}
		}
		return $errors;
	}

	/** @return array<string,string> */
	public static function validate( \WP_Post $post, bool $publishing ): array {
		if ( PostTypes::TRAINING === $post->post_type ) {
			$training = Fields::read( $post->ID, Fields::TRAINING );
			$errors   = TrainingRules::validate( $training, $publishing );
			// §4, §9: produkt kursu musi istnieć, wskazywać z powrotem na to szkolenie i nie być produktem terminu.
			$productId = (int) ( $training['course_product_id'] ?? 0 );
			if ( $publishing && 'self_paced' === ( $training['delivery_model'] ?? null ) && $productId > 0 && ! isset( $errors['course_product_id'] )
				&& ( 'product' !== get_post_type( $productId )
					|| (int) get_post_meta( $productId, ProductService::TRAINING_LINK, true ) !== $post->ID
					|| '' !== (string) get_post_meta( $productId, ProductService::EVENT_LINK, true ) ) ) {
				$errors['course_product_id'] = 'product_not_linked';
			}
			return $errors;
		}
		if ( PostTypes::EVENT !== $post->post_type ) {
			return array();
		}

		$event      = Fields::read( $post->ID, Fields::EVENT );
		$trainingId = (int) ( $event['training_id'] ?? 0 );
		$training   = $trainingId > 0 && PostTypes::TRAINING === get_post_type( $trainingId )
			? Fields::read( $trainingId, Fields::TRAINING )
			: array();
		$errors     = array();
		if ( array() === $training ) {
			$errors['training_id'] = 'training_required';
		}
		$errors += EventRules::validate( $training, $event, self::sessions( $post->ID ), $publishing );
		// Produkt z pola musi istnieć i wskazywać z powrotem na ten termin.
		$productId = (int) ( $event['product_id'] ?? 0 );
		if ( $publishing && $productId > 0 && ! isset( $errors['product_id'] )
			&& ( 'product' !== get_post_type( $productId ) || (int) get_post_meta( $productId, ProductService::EVENT_LINK, true ) !== $post->ID ) ) {
			$errors['product_id'] = 'product_not_linked';
		}
		return $errors;
	}

	/** @return list<array<string,mixed>> */
	private static function sessions( int $eventId ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT starts_local, ends_local, timezone, session_status FROM {$wpdb->prefix}psz_sessions WHERE event_id = %d ORDER BY sort_order, id", $eventId ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}
}
