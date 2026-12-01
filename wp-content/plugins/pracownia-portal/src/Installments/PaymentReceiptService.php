<?php
/**
 * Ręczne księgowanie wpłat rat przez Finanse (§16.2): niezmienny rejestr wpływów + alokacje na raty.
 *
 * - Idempotencja: rachunek + identyfikator operacji bankowej (ponowienie = neutralny wynik).
 * - Alokacja od najstarszej niezapłaconej raty; nadwyżka zostaje nieprzypisana (nadpłata).
 * - Stan rat i planu wynika wyłącznie z sumy aktywnych alokacji (`refresh`), więc odwrócenie jest zwykłym przeliczeniem.
 * - Pierwsza w pełni opłacona rata: plan `reserved` → `active`, zapis → `confirmed`. Odwrócenie jej wpływu cofa plan do
 *   `reserved`, a zapis przenosi do `payment_review` (sprawa dla Finansów); miejsce zostaje zajęte.
 * - Całość pod blokadą planu (GET_LOCK) i w transakcji.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Installments;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Domain\BusinessDays;
use Pracownia\Portal\Domain\RegistrationStatus;
use Throwable;

final class PaymentReceiptService {

	public const RECORDED         = 'recorded';
	public const REPLAY           = 'replay';
	public const REVERSED         = 'reversed';
	public const INVALID          = 'invalid';
	public const NO_PLAN          = 'no_plan';
	public const PLAN_CANCELLED   = 'plan_cancelled';
	public const DUPLICATE_CONFLICT = 'duplicate_conflict';
	public const NOT_FOUND        = 'not_found';
	public const BUSY             = 'busy';
	public const FAILED           = 'failed';

	/** Domyślny okres rozstrzygnięcia `payment_review` (dni robocze). */
	private const REVIEW_BUSINESS_DAYS = 5;

	/**
	 * @param array{plan_id:int,bank_operation_id:string,amount_minor:int,booked_on:string,reference?:string,operator_id:int} $in
	 * @return array{status:string,receipt_id?:int,allocated_minor?:int,unallocated_minor?:int,plan_status?:string,fields?:list<string>}
	 */
	public static function record( array $in, ?DateTimeImmutable $now = null ): array {
		global $wpdb;
		$now ??= new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$utc   = $now->setTimezone( new DateTimeZone( 'UTC' ) );

		$op     = trim( (string) $in['bank_operation_id'] );
		$amount = (int) $in['amount_minor'];
		$booked = (string) $in['booked_on'];
		$ref    = mb_substr( trim( (string) ( $in['reference'] ?? '' ) ), 0, 190 );
		$bad    = array();
		if ( '' === $op || mb_strlen( $op ) > 190 ) {
			$bad[] = 'bank_operation_id';
		}
		if ( $amount < 1 ) {
			$bad[] = 'amount';
		}
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $booked );
		if ( false === $d || $d->format( 'Y-m-d' ) !== $booked || $d > $utc->modify( '+1 day' ) ) {
			$bad[] = 'booked_on';
		}
		if ( (int) $in['operator_id'] < 1 ) {
			$bad[] = 'operator';
		}
		if ( array() !== $bad ) {
			return array( 'status' => self::INVALID, 'fields' => $bad );
		}

		$planId = (int) $in['plan_id'];
		$plan   = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, currency, bank_account_snapshot FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $planId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $plan ) ) {
			return array( 'status' => self::NO_PLAN );
		}

		return self::locked( $planId, static function () use ( $wpdb, $planId, $op, $amount, $booked, $ref, $in, $utc ): array {
			$plan = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, currency, bank_account_snapshot FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $planId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! is_array( $plan ) ) {
				return array( 'status' => self::NO_PLAN );
			}
			$account  = (string) $plan['bank_account_snapshot'];
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, plan_id, amount_minor FROM {$wpdb->prefix}psz_payment_receipts WHERE bank_account_id = %s AND bank_operation_id = %s", $account, $op ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $existing ) ) {
				return ( (int) $existing['plan_id'] === $planId && (int) $existing['amount_minor'] === $amount )
					? array( 'status' => self::REPLAY, 'receipt_id' => (int) $existing['id'] )
					: array( 'status' => self::DUPLICATE_CONFLICT, 'receipt_id' => (int) $existing['id'] );
			}
			if ( 'cancelled' === $plan['status'] ) {
				return array( 'status' => self::PLAN_CANCELLED );
			}

			$wpdb->query( 'START TRANSACTION' );
			try {
				$ok = $wpdb->insert(
					$wpdb->prefix . 'psz_payment_receipts',
					array(
						'plan_id'           => $planId,
						'bank_account_id'   => $account,
						'bank_operation_id' => $op,
						'payment_reference' => '' === $ref ? null : $ref,
						'amount_minor'      => $amount,
						'currency'          => (string) $plan['currency'],
						'booked_on'         => $booked,
						'entered_at'        => $utc->format( 'Y-m-d H:i:s' ),
						'operator_id'       => (int) $in['operator_id'],
						'status'            => 'unmatched',
					)
				);
				if ( 1 !== $ok ) {
					throw new \RuntimeException( 'receipt insert' );
				}
				$receiptId = (int) $wpdb->insert_id;
				$left      = $amount;
				$rows      = self::rows( $wpdb->get_results( $wpdb->prepare( "SELECT i.id, i.amount_minor, COALESCE(SUM(CASE WHEN a.status = 'active' THEN a.amount_minor END), 0) AS paid FROM {$wpdb->prefix}psz_payment_installments i LEFT JOIN {$wpdb->prefix}psz_payment_allocations a ON a.installment_id = i.id WHERE i.plan_id = %d AND i.status <> 'cancelled' GROUP BY i.id, i.amount_minor, i.installment_number ORDER BY i.installment_number", $planId ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				foreach ( $rows as $r ) {
					$room = (int) $r['amount_minor'] - (int) $r['paid'];
					if ( $left < 1 ) {
						break;
					}
					if ( $room < 1 ) {
						continue;
					}
					$take = min( $left, $room );
					if ( 1 !== $wpdb->insert( $wpdb->prefix . 'psz_payment_allocations', array( 'receipt_id' => $receiptId, 'installment_id' => (int) $r['id'], 'amount_minor' => $take, 'status' => 'active', 'created_at' => $utc->format( 'Y-m-d H:i:s' ) ) ) ) {
						throw new \RuntimeException( 'allocation insert' );
					}
					$left -= $take;
				}
				$allocated = $amount - $left;
				$status    = 0 === $allocated ? 'unmatched' : ( 0 === $left ? 'allocated' : 'partially_allocated' );
				self::must( $wpdb->update( $wpdb->prefix . 'psz_payment_receipts', array( 'status' => $status ), array( 'id' => $receiptId ) ) );
				$planStatus = self::refresh( $planId, $utc );
				self::must( $wpdb->query( 'COMMIT' ) );
			} catch ( Throwable $e ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'status' => self::FAILED );
			}
			self::syncDocument( $planId, $receiptId );
			return array( 'status' => self::RECORDED, 'receipt_id' => $receiptId, 'allocated_minor' => $allocated, 'unallocated_minor' => $left, 'plan_status' => $planStatus );
		} );
	}

	/**
	 * Odwrócenie wpływu (korekta): osobne zdarzenie z obowiązkowym uzasadnieniem, historia zostaje.
	 *
	 * @return array{status:string,plan_status?:string,fields?:list<string>}
	 */
	public static function reverse( int $receiptId, string $reason, int $operatorId, ?DateTimeImmutable $now = null ): array {
		global $wpdb;
		$utc    = ( $now ?? new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->setTimezone( new DateTimeZone( 'UTC' ) );
		$reason = trim( $reason );
		if ( mb_strlen( $reason ) < 5 || mb_strlen( $reason ) > 500 || $operatorId < 1 ) {
			return array( 'status' => self::INVALID, 'fields' => array( 'reason' ) );
		}
		$planId = (int) $wpdb->get_var( $wpdb->prepare( "SELECT plan_id FROM {$wpdb->prefix}psz_payment_receipts WHERE id = %d", $receiptId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $planId < 1 ) {
			return array( 'status' => self::NOT_FOUND );
		}
		return self::locked( $planId, static function () use ( $wpdb, $receiptId, $planId, $reason, $operatorId, $utc ): array {
			$status = (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_payment_receipts WHERE id = %d", $receiptId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( 'reversed' === $status ) {
				return array( 'status' => self::REPLAY );
			}
			$wpdb->query( 'START TRANSACTION' );
			try {
				$t = $utc->format( 'Y-m-d H:i:s' );
				self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_allocations SET status = 'reversed', reversed_at = %s WHERE receipt_id = %d AND status = 'active'", $t, $receiptId ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$n = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_receipts SET status = 'reversed', reversed_at = %s, reversed_by = %d, reverse_reason = %s WHERE id = %d AND status <> 'reversed'", $t, $operatorId, $reason, $receiptId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( 1 !== $n ) {
					throw new \RuntimeException( 'receipt update' );
				}
				$planStatus = self::refresh( $planId, $utc, $receiptId );
				self::must( $wpdb->query( 'COMMIT' ) );
			} catch ( Throwable $e ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'status' => self::FAILED );
			}
			self::syncDocument( $planId, $receiptId );
			return array( 'status' => self::REVERSED, 'plan_status' => $planStatus );
		} );
	}

	/**
	 * Przelicza raty i plan z aktywnych alokacji (wywoływane pod blokadą i w transakcji).
	 *
	 * @return string stan planu po przeliczeniu
	 */
	private static function refresh( int $planId, DateTimeImmutable $utc, int $reversedReceiptId = 0 ): string {
		global $wpdb;
		$t     = $utc->format( 'Y-m-d H:i:s' );
		$rows  = self::rows( $wpdb->get_results( $wpdb->prepare( "SELECT i.id, i.installment_number AS number, i.amount_minor, i.status, COALESCE(SUM(CASE WHEN a.status = 'active' THEN a.amount_minor END), 0) AS paid FROM {$wpdb->prefix}psz_payment_installments i LEFT JOIN {$wpdb->prefix}psz_payment_allocations a ON a.installment_id = i.id WHERE i.plan_id = %d GROUP BY i.id, i.installment_number, i.amount_minor, i.status ORDER BY i.installment_number", $planId ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$all   = true;
		$first = false;
		foreach ( $rows as $r ) {
			$paid = (int) $r['paid'];
			$due  = (int) $r['amount_minor'];
			if ( 'cancelled' === $r['status'] ) {
				continue;
			}
			$new = $paid >= $due ? 'paid' : ( $paid > 0 ? 'partially_paid' : ( 'overdue' === $r['status'] ? 'overdue' : 'scheduled' ) );
			if ( 'paid' !== $new ) {
				$all = false;
			}
			if ( 1 === (int) $r['number'] && 'paid' === $new ) {
				$first = true;
			}
			if ( $new !== $r['status'] ) {
				self::must( $wpdb->update( $wpdb->prefix . 'psz_payment_installments', array( 'status' => $new, 'updated_at' => $t ), array( 'id' => (int) $r['id'] ) ) );
			}
		}
		$plan = $wpdb->get_row( $wpdb->prepare( "SELECT registration_id, status FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $planId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $plan ) ) {
			throw new \RuntimeException( 'plan read failed' );
		}
		$old  = (string) $plan['status'];
		if ( 'cancelled' === $old ) {
			return $old;
		}
		$regTable = $wpdb->prefix . 'psz_registrations';
		if ( $first ) {
			$new = $all ? 'paid' : ( 'overdue' === $old ? 'overdue' : 'active' );
			self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$regTable} SET status = %s, review_due_at = NULL, updated_at = %s WHERE id = %d AND status IN (%s, %s)", RegistrationStatus::CONFIRMED, $t, (int) $plan['registration_id'], RegistrationStatus::INSTALLMENT_REQUESTED, RegistrationStatus::PAYMENT_REVIEW ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$new = 'reserved';
			if ( in_array( $old, array( 'active', 'paid', 'overdue' ), true ) ) {
				// Pierwsza wpłata odwrócona: zapis do kontroli (§17) z terminem decyzji i sprawą `installment_mismatch`
				// w dzienniku zdarzeń; miejsce zostaje zajęte, alert o braku wpłaty może zadziałać ponownie.
				$moved = $wpdb->query( $wpdb->prepare( "UPDATE {$regTable} SET status = %s, updated_at = %s WHERE id = %d AND status = %s", RegistrationStatus::PAYMENT_REVIEW, $t, (int) $plan['registration_id'], RegistrationStatus::CONFIRMED ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::must( $moved );
				if ( 1 === $moved ) {
					// Domyślny termin decyzji: 5 dni roboczych od odwrócenia (rejestr zmian §6), w strefie sklepu, bez świąt.
					$tz  = wp_timezone();
					$due = BusinessDays::endOfNth( $utc, self::REVIEW_BUSINESS_DAYS, InstallmentOptions::holidays(), $tz )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
					self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$regTable} SET review_due_at = %s WHERE id = %d", $due, (int) $plan['registration_id'] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					self::must( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}psz_events (entity_type, entity_id, event_type, actor_type, actor_id, payload, idempotency_key, status, created_at, updated_at) VALUES (%s, %d, %s, %s, NULL, %s, %s, %s, %s, %s)", 'registration', (int) $plan['registration_id'], 'installment_mismatch', 'system', (string) wp_json_encode( array( 'plan_id' => $planId, 'reversed_receipt_id' => $reversedReceiptId, 'review_due_at' => $due ) ), 'installment_mismatch:' . $planId . ':' . $reversedReceiptId, 'needs_reconciliation', $t, $t ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				}
				self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_plans SET first_payment_overdue_notified_at = NULL WHERE id = %d", $planId ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
		if ( $new !== $old ) {
			self::must( $wpdb->update( $wpdb->prefix . 'psz_payment_plans', array( 'status' => $new, 'updated_at' => $t ), array( 'id' => $planId ) ) );
		}
		return $new;
	}

	/**
	 * Dokument WooCommerce po zatwierdzonej transakcji. Jego błąd nie cofa już zaksięgowanej wpłaty:
	 * zostaje sprawa w dzienniku zdarzeń, a zadanie godzinowe ponawia tworzenie dokumentu.
	 */
	private static function syncDocument( int $planId, int $receiptId ): void {
		global $wpdb;
		try {
			if ( 'failed' !== InstallmentOrderService::sync( $planId ) ) {
				return;
			}
		} catch ( Throwable $e ) {
			unset( $e );
		}
		$t = gmdate( 'Y-m-d H:i:s' );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}psz_events (entity_type, entity_id, event_type, actor_type, actor_id, payload, idempotency_key, status, created_at, updated_at) VALUES (%s, %d, %s, %s, NULL, %s, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = VALUES(updated_at)", 'payment_plan', $planId, 'installment_order_sync', 'system', (string) wp_json_encode( array( 'receipt_id' => $receiptId ) ), 'installment_order_sync:' . $planId . ':' . $receiptId, 'needs_reconciliation', $t, $t ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Błąd odczytu ($wpdb zwraca null) przerywa transakcję, zamiast być potraktowany jak pusty wynik.
	 *
	 * @param array<int,array<string,mixed>>|null $rows
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows( ?array $rows ): array {
		if ( null === $rows ) {
			throw new \RuntimeException( 'db read failed' );
		}
		return $rows;
	}

	/** Błąd bazy ($wpdb zwraca false) przerywa transakcję zamiast cicho ją zatwierdzić. */
	private static function must( int|bool $result ): void {
		if ( false === $result ) {
			throw new \RuntimeException( 'db write failed' );
		}
	}

	/**
	 * Blokada planu (GET_LOCK; zagnieżdżone wywołania w tym samym połączeniu są dozwolone).
	 *
	 * @param callable():array<string,mixed> $fn
	 * @return array<string,mixed>
	 */
	public static function locked( int $planId, callable $fn ): array {
		global $wpdb;
		$name = 'psz_plan_' . $planId;
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ) ) {
			return array( 'status' => self::BUSY );
		}
		try {
			return $fn();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}
}
