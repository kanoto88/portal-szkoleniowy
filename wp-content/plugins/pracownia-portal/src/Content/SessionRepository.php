<?php
/**
 * Sesje terminu w `psz_sessions`. Punkt 2 §8.
 *
 * Synchronizacja zachowuje id istniejących sesji (docelowo wskazuje je obecność), więc zmienia je
 * w miejscu, a nie kasuje i wstawia od nowa. Całość jest w transakcji; każdy błąd bazy cofa zmiany
 * i kończy się wyjątkiem. Czas UTC jest wyliczany tutaj z czasu lokalnego i strefy sesji.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

use Pracownia\Portal\Domain\StoreTimezone;
use RuntimeException;

final class SessionRepository {

	/** @return list<array<string,mixed>> */
	public static function list( int $eventId ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, starts_local, ends_local, timezone, session_status, is_required, location_id FROM {$wpdb->prefix}psz_sessions WHERE event_id = %d ORDER BY sort_order, id", $eventId ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			throw new RuntimeException( 'Nie udało się odczytać sesji terminu.' );
		}
		return $rows;
	}

	/**
	 * Zastępuje sesje terminu podaną listą. Wiersz z `id` aktualizuje istniejącą sesję tego terminu,
	 * wiersz bez `id` dodaje nową, sesje nieobecne na liście są usuwane.
	 *
	 * @param list<array<string,mixed>> $sessions wiersze zwalidowane przez EventRules::validateSession
	 * @param bool                      $ownTransaction false, gdy wywołujący już otworzył transakcję (i sam ją zatwierdza lub cofa)
	 */
	public static function sync( int $eventId, array $sessions, bool $ownTransaction = true ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'psz_sessions';

		// UTC liczymy przed otwarciem transakcji, żeby błąd danych nie zostawił otwartej transakcji.
		$prepared = array();
		foreach ( $sessions as $i => $s ) {
			$from = StoreTimezone::localToUtc( (string) $s['starts_local'], (string) $s['timezone'] );
			$to   = StoreTimezone::localToUtc( (string) $s['ends_local'], (string) $s['timezone'] );
			if ( null !== $from['error'] || null !== $to['error'] ) {
				throw new RuntimeException( "Sesja {$i} ma niepoprawny czas." );
			}
			$prepared[] = array(
				'id'   => isset( $s['id'] ) ? (int) $s['id'] : 0,
				'data' => array(
					'event_id'       => $eventId,
					'starts_local'   => (string) $s['starts_local'],
					'ends_local'     => (string) $s['ends_local'],
					'timezone'       => (string) $s['timezone'],
					'starts_at_utc'  => $from['utc']->format( 'Y-m-d H:i:s' ),
					'ends_at_utc'    => $to['utc']->format( 'Y-m-d H:i:s' ),
					'session_status' => (string) $s['session_status'],
					'is_required'    => empty( $s['is_required'] ) ? 0 : 1,
					'location_id'    => ! empty( $s['location_id'] ) ? (int) $s['location_id'] : null,
					'sort_order'     => $i,
				),
			);
		}

		if ( $ownTransaction && false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new RuntimeException( 'Nie udało się rozpocząć transakcji sesji.' );
		}
		try {
			$existing = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE event_id = %d", $eventId ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			self::assertOk();

			$keep = array();
			foreach ( $prepared as $row ) {
				if ( $row['id'] > 0 ) {
					if ( ! in_array( $row['id'], $existing, true ) ) {
						throw new RuntimeException( 'Sesja nie należy do tego terminu.' );
					}
					if ( false === $wpdb->update( $table, $row['data'], array( 'id' => $row['id'], 'event_id' => $eventId ) ) ) {
						throw new RuntimeException( 'Nie udało się zaktualizować sesji.' );
					}
					$keep[] = $row['id'];
				} else {
					if ( 1 !== $wpdb->insert( $table, $row['data'] ) ) {
						throw new RuntimeException( 'Nie udało się dodać sesji.' );
					}
					$keep[] = (int) $wpdb->insert_id;
				}
			}
			foreach ( array_diff( $existing, $keep ) as $gone ) {
				if ( false === $wpdb->delete( $table, array( 'id' => $gone, 'event_id' => $eventId ) ) ) {
					throw new RuntimeException( 'Nie udało się usunąć sesji.' );
				}
			}
			if ( $ownTransaction && false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException( 'Nie udało się zatwierdzić sesji.' );
			}
		} catch ( \Throwable $e ) {
			if ( $ownTransaction ) {
				$wpdb->query( 'ROLLBACK' );
			}
			throw $e instanceof RuntimeException ? $e : new RuntimeException( $e->getMessage(), 0, $e );
		}
	}

	private static function assertOk(): void {
		global $wpdb;
		if ( '' !== (string) $wpdb->last_error ) {
			throw new RuntimeException( 'Błąd odczytu sesji.' );
		}
	}
}
