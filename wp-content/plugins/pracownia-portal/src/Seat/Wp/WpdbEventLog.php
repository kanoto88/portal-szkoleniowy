<?php
/**
 * Dziennik zdarzeń w tabeli `psz_events` (Punkt 2 §26). Klucz idempotencji jest unikalny w bazie.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat\Wp;

use Pracownia\Portal\Seat\EventLog;

final class WpdbEventLog implements EventLog {

	/** Długość kolumny `psz_events.idempotency_key` (VARCHAR(190)); bajty, więc konserwatywnie dla UTF-8. */
	public const MAX_KEY_LENGTH = 190;

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'psz_events';
	}

	public function begin( string $idempotencyKey, string $entityType, int $entityId, string $eventType ): ?string {
		global $wpdb;

		// INSERT IGNORE obcinałby za długi klucz po cichu, a finish() nie znalazłby wtedy wiersza.
		if ( '' === $idempotencyKey || strlen( $idempotencyKey ) > self::MAX_KEY_LENGTH ) {
			throw new \InvalidArgumentException( 'Klucz idempotencji musi mieć od 1 do ' . self::MAX_KEY_LENGTH . ' bajtów.' );
		}

		$now  = gmdate( 'Y-m-d H:i:s' );
		$rows = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$this->table()} (entity_type, entity_id, event_type, actor_type, idempotency_key, status, created_at, updated_at) VALUES (%s, %d, %s, %s, %s, %s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$entityType,
				$entityId,
				$eventType,
				'system',
				$idempotencyKey,
				self::STARTED,
				$now,
				$now
			)
		);

		if ( false === $rows ) {
			throw new \RuntimeException( 'psz_events: błąd zapisu: ' . $wpdb->last_error );
		}
		if ( 1 === $rows ) {
			return null;
		}

		$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$this->table()} WHERE idempotency_key = %s", $idempotencyKey ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( null === $status ) {
			throw new \RuntimeException( 'psz_events: nie znaleziono istniejącego zdarzenia dla klucza.' );
		}
		return (string) $status;
	}

	public function finish( string $idempotencyKey, string $status, ?string $reason = null ): void {
		global $wpdb;

		$payload = null === $reason ? null : wp_json_encode( array( 'reason' => $reason ) );
		$updated = $wpdb->update(
			$this->table(),
			array(
				'status'     => $status,
				'payload'    => $payload,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'idempotency_key' => $idempotencyKey )
		);
		if ( false === $updated ) {
			throw new \RuntimeException( 'psz_events: błąd aktualizacji: ' . $wpdb->last_error );
		}
		// 0 zmienionych wierszy oznacza albo brak zdarzenia, albo ten sam stan: rozróżniamy je.
		if ( 0 === (int) $updated ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE idempotency_key = %s", $idempotencyKey ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( 1 !== (int) $exists ) {
				throw new \RuntimeException( 'psz_events: nie znaleziono zdarzenia do zakończenia.' );
			}
		}
	}

	public function hasUnresolved( string $entityType, int $entityId, string $eventType ): bool {
		global $wpdb;

		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table()} WHERE entity_type = %s AND entity_id = %d AND event_type = %s AND status IN (%s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$entityType,
				$entityId,
				$eventType,
				self::STARTED,
				self::NEEDS_RECONCILIATION
			)
		);
		// Błąd zapytania nie może wyglądać jak „brak niezakończonych zdarzeń”: zabezpieczenie przed
		// podwójnym zwolnieniem miejsca musi zawieść zamknięte.
		if ( null === $count || '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'psz_events: błąd odczytu niezakończonych zdarzeń: ' . $wpdb->last_error );
		}
		return (int) $count > 0;
	}
}
