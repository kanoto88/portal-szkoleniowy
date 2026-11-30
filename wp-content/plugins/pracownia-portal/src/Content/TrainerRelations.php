<?php
/**
 * Relacje prowadzących. Punkt 2 §5.
 *
 * Termin bez własnych relacji dziedziczy pełną listę szkolenia (`forEvent`). Zapis jest transakcyjny
 * i sprawdza, że każdy wskazany wpis jest prowadzącym.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

use RuntimeException;

final class TrainerRelations {

	/** @return list<array{trainer_id:int, sort_order:int, role_label:?string}> */
	public static function forTraining( int $trainingId ): array {
		return self::read( 'psz_training_trainers', 'training_id', $trainingId );
	}

	/** Wyłącznie własne relacje terminu (bez dziedziczenia); do edycji. */
	public static function ownForEvent( int $eventId ): array {
		return self::read( 'psz_event_trainers', 'event_id', $eventId );
	}

	/** Własna lista terminu, a gdy jej brak: lista szkolenia (§5). */
	public static function forEvent( int $eventId ): array {
		$own = self::read( 'psz_event_trainers', 'event_id', $eventId );
		if ( array() !== $own ) {
			return $own;
		}
		return self::forTraining( (int) get_post_meta( $eventId, Fields::PREFIX . 'training_id', true ) );
	}

	/** @param list<array{trainer_id:int, role_label:string}> $list */
	public static function setForTraining( int $trainingId, array $list ): void {
		self::write( 'psz_training_trainers', 'training_id', $trainingId, $list );
	}

	/** @param list<array{trainer_id:int, role_label:string}> $list pusta lista = termin dziedziczy ze szkolenia */
	public static function setForEvent( int $eventId, array $list, bool $ownTransaction = true ): void {
		self::write( 'psz_event_trainers', 'event_id', $eventId, $list, $ownTransaction );
	}

	private static function read( string $table, string $column, int $id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT trainer_id, sort_order, role_label FROM {$wpdb->prefix}{$table} WHERE {$column} = %d ORDER BY sort_order, trainer_id", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			throw new RuntimeException( 'Nie udało się odczytać prowadzących.' );
		}
		return array_map(
			static fn( array $r ): array => array(
				'trainer_id' => (int) $r['trainer_id'],
				'sort_order' => (int) $r['sort_order'],
				'role_label' => null === $r['role_label'] ? null : (string) $r['role_label'],
			),
			$rows
		);
	}

	private static function write( string $table, string $column, int $id, array $list, bool $ownTransaction = true ): void {
		global $wpdb;
		foreach ( $list as $row ) {
			if ( PostTypes::TRAINER !== get_post_type( (int) $row['trainer_id'] ) ) {
				throw new RuntimeException( 'Wskazany wpis nie jest prowadzącym.' );
			}
		}
		$full = $wpdb->prefix . $table;
		if ( $ownTransaction && false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new RuntimeException( 'Nie udało się rozpocząć transakcji prowadzących.' );
		}
		try {
			if ( false === $wpdb->delete( $full, array( $column => $id ) ) ) {
				throw new RuntimeException( 'Nie udało się zapisać prowadzących.' );
			}
			foreach ( array_values( $list ) as $i => $row ) {
				$ok = $wpdb->insert(
					$full,
					array(
						$column      => $id,
						'trainer_id' => (int) $row['trainer_id'],
						'sort_order' => $i,
						'role_label' => '' === (string) $row['role_label'] ? null : (string) $row['role_label'],
					)
				);
				if ( 1 !== $ok ) {
					throw new RuntimeException( 'Nie udało się zapisać prowadzącego.' );
				}
			}
			if ( $ownTransaction && false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException( 'Nie udało się zatwierdzić prowadzących.' );
			}
		} catch ( \Throwable $e ) {
			if ( $ownTransaction ) {
				$wpdb->query( 'ROLLBACK' );
			}
			throw $e instanceof RuntimeException ? $e : new RuntimeException( $e->getMessage(), 0, $e );
		}
	}
}
