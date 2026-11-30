<?php
/**
 * Zapisy i cykle miejsca domenowego w tabelach `psz_registrations` i `psz_seat_cycles` (Punkt 2 §10, §16).
 *
 * Zapis i cykl powstają w jednej transakcji InnoDB. Jeden aktywny cykl na zapis gwarantuje unikalna kolumna
 * `active_registration_id` (NULL po zwolnieniu).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat\Wp;

use Pracownia\Portal\Domain\SeatOwner;
use Pracownia\Portal\Seat\SeatStore;

final class WpdbSeatStore implements SeatStore {

	private const REQUIRED = array(
		'training_id',
		'participant_first_name',
		'participant_last_name',
		'participant_email',
		'status',
		'source',
		'price_snapshot',
		'currency_snapshot',
	);

	private function reg(): string {
		global $wpdb;
		return $wpdb->prefix . 'psz_registrations';
	}

	private function cycles(): string {
		global $wpdb;
		return $wpdb->prefix . 'psz_seat_cycles';
	}

	/** Instrukcje sterujące transakcją: `wpdb::query()` zwraca false zamiast rzucać wyjątek. */
	private function transaction( string $statement ): void {
		global $wpdb;

		if ( false === $wpdb->query( $statement ) ) {
			throw new \RuntimeException( "{$statement}: " . $wpdb->last_error );
		}
	}

	/** Odczyt, który zawiódł, nie może wyglądać jak „brak wyniku” (get_var/get_row zwracają wtedy null). */
	private function assertReadOk(): void {
		global $wpdb;

		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'Błąd odczytu: ' . $wpdb->last_error );
		}
	}

	public function findRegistrationByAcquireKey( string $stockOperationKey ): ?int {
		global $wpdb;

		$id = $wpdb->get_var( $wpdb->prepare( "SELECT registration_id FROM {$this->cycles()} WHERE stock_operation_key = %s", $stockOperationKey ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertReadOk();
		return null === $id ? null : (int) $id;
	}

	public function findRegistrationByReleaseKey( string $stockReleaseKey ): ?int {
		global $wpdb;

		$id = $wpdb->get_var( $wpdb->prepare( "SELECT registration_id FROM {$this->cycles()} WHERE stock_release_key = %s", $stockReleaseKey ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertReadOk();
		return null === $id ? null : (int) $id;
	}

	public function createDomainSeat( int $eventId, array $registration, string $stockOperationKey ): int {
		global $wpdb;

		foreach ( self::REQUIRED as $field ) {
			if ( ! array_key_exists( $field, $registration ) || '' === (string) $registration[ $field ] ) {
				throw new \InvalidArgumentException( "Brak wymaganego pola zapisu: {$field}" );
			}
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		$row = array(
			'event_id'               => $eventId,
			'training_id'            => (int) $registration['training_id'],
			'user_id'                => isset( $registration['user_id'] ) ? (int) $registration['user_id'] : null,
			'participant_first_name' => (string) $registration['participant_first_name'],
			'participant_last_name'  => (string) $registration['participant_last_name'],
			'participant_email'      => strtolower( trim( (string) $registration['participant_email'] ) ),
			'participant_phone'      => isset( $registration['participant_phone'] ) ? (string) $registration['participant_phone'] : null,
			'status'                 => (string) $registration['status'],
			'source'                 => (string) $registration['source'],
			'seat_owner'             => SeatOwner::DOMAIN,
			'seat_acquired_at'       => $now,
			'price_snapshot'         => (string) $registration['price_snapshot'],
			'currency_snapshot'      => (string) $registration['currency_snapshot'],
			'created_at'             => $now,
			'updated_at'             => $now,
		);

		$this->transaction( 'START TRANSACTION' );
		try {
			if ( false === $wpdb->insert( $this->reg(), $row ) ) {
				throw new \RuntimeException( 'psz_registrations: ' . $wpdb->last_error );
			}
			$registrationId = (int) $wpdb->insert_id;

			$inserted = $wpdb->insert(
				$this->cycles(),
				array(
					'registration_id'        => $registrationId,
					'cycle_no'               => 1,
					'event_id'               => $eventId,
					'seat_owner'             => SeatOwner::DOMAIN,
					'stock_operation_key'    => $stockOperationKey,
					'acquired_at'            => $now,
					'reason'                 => (string) $registration['source'],
					'active_registration_id' => $registrationId,
				)
			);
			if ( false === $inserted ) {
				throw new \RuntimeException( 'psz_seat_cycles: ' . $wpdb->last_error );
			}

			$updated = $wpdb->update( $this->reg(), array( 'active_seat_cycle_id' => (int) $wpdb->insert_id ), array( 'id' => $registrationId ) );
			if ( false === $updated ) {
				throw new \RuntimeException( 'psz_registrations: ' . $wpdb->last_error );
			}

			$this->transaction( 'COMMIT' );
			return $registrationId;
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			throw $e;
		}
	}

	public function activeCycle( int $registrationId ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, event_id FROM {$this->cycles()} WHERE registration_id = %d AND active_registration_id = %d", $registrationId, $registrationId ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$this->assertReadOk();
		return $row ? array(
			'cycle_id' => (int) $row['id'],
			'event_id' => (int) $row['event_id'],
		) : null;
	}

	public function closeCycle( int $registrationId, string $stockReleaseKey, string $reason ): void {
		global $wpdb;

		$now = gmdate( 'Y-m-d H:i:s' );

		$this->transaction( 'START TRANSACTION' );
		try {
			$closed = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$this->cycles()} SET released_at = %s, stock_release_key = %s, reason = %s, active_registration_id = NULL WHERE registration_id = %d AND active_registration_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$now,
					$stockReleaseKey,
					$reason,
					$registrationId,
					$registrationId
				)
			);
			if ( 1 !== $closed ) {
				throw new \RuntimeException( 'psz_seat_cycles: brak aktywnego cyklu do zamknięcia.' );
			}

			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$this->reg()} SET seat_released_at = %s, active_seat_cycle_id = NULL, updated_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$now,
					$now,
					$registrationId
				)
			);
			if ( false === $updated ) {
				throw new \RuntimeException( 'psz_registrations: ' . $wpdb->last_error );
			}

			$this->transaction( 'COMMIT' );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			throw $e;
		}
	}
}
