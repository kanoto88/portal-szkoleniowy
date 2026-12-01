<?php
/**
 * Anulowanie planu ratalnego przez Finanse (§16.2): zwolnienie miejsca `domain`, zapis → `cancelled`, plan i
 * niezapłacone raty → `cancelled`, dokument WooCommerce → `wc-inst-cancelled`, wiadomość do klienta.
 *
 * Kolejność chroni spójność: najpierw zwolnienie miejsca (idempotentny klucz, więc ponowienie jest bezpieczne), dopiero po
 * jego potwierdzeniu jedna transakcja zmienia zapis, plan i raty. Wpłaty zaksięgowane przed anulowaniem zostają w rejestrze;
 * ich zwrot to zadanie dla Finansów (e-mail i sprawa `installment_refund_due`), a nie automat.
 * Plan w pełni spłacony (`paid`) nie jest anulowany tą ścieżką — to rozliczenie zwrotu poza zakresem.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Installments;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Domain\RegistrationStatus;
use Pracownia\Portal\Seat\SeatResult;
use Pracownia\Portal\Seat\Wp\ServiceFactory;
use Pracownia\Portal\View\EventData;
use Throwable;

final class PlanCancellation {

	public const CANCELLED          = 'cancelled';
	public const REPLAY             = 'replay';
	public const INVALID            = 'invalid';
	public const NO_PLAN            = 'no_plan';
	public const NOT_CANCELLABLE    = 'not_cancellable';
	public const SEAT_NOT_RELEASED  = 'seat_not_released';
	public const BUSY               = 'busy';
	public const FAILED             = 'failed';

	/** @return array{status:string,paid_minor?:int} */
	public static function cancel( int $planId, string $reason, int $operatorId, ?DateTimeImmutable $now = null ): array {
		$reason = trim( $reason );
		if ( mb_strlen( $reason ) < 5 || mb_strlen( $reason ) > 500 || $operatorId < 1 ) {
			return array( 'status' => self::INVALID );
		}
		$utc = ( $now ?? new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->setTimezone( new DateTimeZone( 'UTC' ) );

		$out = PaymentReceiptService::locked(
			$planId,
			static function () use ( $planId, $reason, $operatorId, $utc ): array {
				global $wpdb;
				$plan = $wpdb->get_row( $wpdb->prepare( "SELECT id, registration_id, event_id, status FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $planId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( ! is_array( $plan ) ) {
					return array( 'status' => self::NO_PLAN );
				}
				if ( 'cancelled' === $plan['status'] ) {
					return array( 'status' => self::REPLAY );
				}
				if ( 'paid' === $plan['status'] ) {
					return array( 'status' => self::NOT_CANCELLABLE );
				}
				$regId   = (int) $plan['registration_id'];
				$eventId = (int) $plan['event_id'];
				$e       = EventData::load( $eventId );
				if ( null === $e ) {
					return array( 'status' => self::FAILED );
				}

				// 1. Zwolnienie miejsca (idempotentne). Przy błędzie nic się nie zmienia.
				$productId = (int) $e['product_id'];
				$service   = ServiceFactory::create( static fn( int $id ): int => $productId );
				$res       = $service->release( $regId, 'release:plan-cancel:' . $planId, 'plan_cancelled' );
				if ( ! in_array( $res->status, array( SeatResult::DONE, SeatResult::REPLAYED, SeatResult::NOT_OWNED ), true ) ) {
					return array( 'status' => self::SEAT_NOT_RELEASED );
				}

				// 2. Jedna transakcja: zapis, plan, raty, dziennik.
				$t    = $utc->format( 'Y-m-d H:i:s' );
				$paid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(a.amount_minor), 0) FROM {$wpdb->prefix}psz_payment_allocations a JOIN {$wpdb->prefix}psz_payment_installments i ON i.id = a.installment_id WHERE i.plan_id = %d AND a.status = 'active'", $planId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( 'START TRANSACTION' );
				try {
					self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_registrations SET status = %s, review_due_at = NULL, updated_at = %s WHERE id = %d AND status IN (%s, %s, %s)", RegistrationStatus::CANCELLED, $t, $regId, RegistrationStatus::INSTALLMENT_REQUESTED, RegistrationStatus::PAYMENT_REVIEW, RegistrationStatus::CONFIRMED ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_installments SET status = 'cancelled', updated_at = %s WHERE plan_id = %d AND status IN ('scheduled','overdue')", $t, $planId ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_plans SET status = 'cancelled', updated_at = %s WHERE id = %d", $t, $planId ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					self::event( 'installment_plan_cancelled', $planId, 'done', array( 'reason' => $reason, 'operator_id' => $operatorId, 'paid_minor' => $paid ), $t );
					if ( $paid > 0 ) {
						self::event( 'installment_refund_due', $planId, 'needs_reconciliation', array( 'paid_minor' => $paid ), $t );
					}
					self::must( $wpdb->query( 'COMMIT' ) );
				} catch ( Throwable $ex ) {
					$wpdb->query( 'ROLLBACK' );
					return array( 'status' => self::FAILED );
				}
				return array( 'status' => self::CANCELLED, 'paid_minor' => $paid );
			}
		);

		if ( self::CANCELLED === ( $out['status'] ?? '' ) ) {
			self::afterCommit( $planId, (int) $out['paid_minor'] );
		}
		return $out;
	}

	/** Dokument WooCommerce i wiadomości po zatwierdzeniu: ich błąd nie cofa anulowania. */
	private static function afterCommit( int $planId, int $paid ): void {
		global $wpdb;
		try {
			InstallmentOrderService::sync( $planId );
		} catch ( Throwable $e ) {
			unset( $e );
		}
		$eventId = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $planId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$e       = EventData::load( $eventId );
		$title   = null === $e ? '' : (string) $e['title'];
		PlanMailer::sendCancellation( $planId, $title, $paid );
		if ( $paid > 0 ) {
			PlanMailer::sendRefundDue( $planId, $title, $paid, InstallmentOptions::financeEmail() );
		}
	}

	/** @param array<string,mixed> $payload */
	private static function event( string $type, int $planId, string $status, array $payload, string $t ): void {
		global $wpdb;
		self::must( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}psz_events (entity_type, entity_id, event_type, actor_type, actor_id, payload, idempotency_key, status, created_at, updated_at) VALUES (%s, %d, %s, %s, NULL, %s, %s, %s, %s, %s)", 'payment_plan', $planId, $type, 'user', (string) wp_json_encode( $payload ), $type . ':' . $planId, $status, $t, $t ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private static function must( int|bool $result ): void {
		if ( false === $result ) {
			throw new \RuntimeException( 'db write failed' );
		}
	}
}
