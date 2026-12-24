<?php
/**
 * Anulowanie planu ratalnego przez Finanse (§16.2): zwolnienie miejsca `domain`, zapis → `cancelled`, plan i
 * niezapłacone raty → `cancelled`, dokument WooCommerce → `wc-inst-cancelled`, wiadomość do klienta.
 *
 * Kolejność chroni spójność: najpierw trwały zamiar anulowania (plan `cancelling` blokuje księgowanie wpłat), potem zwolnienie
 * miejsca (idempotentny klucz), dopiero po jego potwierdzeniu jedna transakcja zmienia zapis, plan i raty. Przerwane anulowanie
 * dokańcza zadanie godzinowe (`resumePending`) z powodem i operatorem zapisanymi w dzienniku. Wpłaty zaksięgowane przed anulowaniem zostają w rejestrze;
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
				// 0. Trwały zamiar anulowania (stan planu i sprawa z powodem w jednej transakcji): od teraz wpłaty nie są
				// księgowane, a przerwany proces dokończy zadanie.
				if ( 'cancelling' !== $plan['status'] ) {
					$t0 = $utc->format( 'Y-m-d H:i:s' );
					$wpdb->query( 'START TRANSACTION' );
					try {
						self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_plans SET status = 'cancelling', updated_at = %s WHERE id = %d AND status NOT IN ('cancelled','paid')", $t0, $planId ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						self::event( 'installment_plan_cancelling', $planId, 'needs_reconciliation', array( 'reason' => $reason, 'operator_id' => $operatorId ), $t0 );
						self::must( $wpdb->query( 'COMMIT' ) );
					} catch ( Throwable $ex ) {
						$wpdb->query( 'ROLLBACK' );
						return array( 'status' => self::FAILED );
					}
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
				// Zaksięgowane pieniądze = wpływy nieodwrócone (także nadpłata i kwoty bez alokacji), a nie same alokacje.
				$paidRaw = $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount_minor), 0) FROM {$wpdb->prefix}psz_payment_receipts WHERE plan_id = %d AND status <> 'reversed'", $planId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( null === $paidRaw ) {
					return array( 'status' => self::FAILED ); // Nieczytelnej sumy nie traktujemy jak zera; plan zostaje `cancelling` do ponowienia.
				}
				$paid = (int) $paidRaw;
				$wpdb->query( 'START TRANSACTION' );
				try {
					self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_registrations SET status = %s, review_due_at = NULL, updated_at = %s WHERE id = %d AND status IN (%s, %s, %s)", RegistrationStatus::CANCELLED, $t, $regId, RegistrationStatus::INSTALLMENT_REQUESTED, RegistrationStatus::PAYMENT_REVIEW, RegistrationStatus::CONFIRMED ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_installments SET status = 'cancelled', updated_at = %s WHERE plan_id = %d AND status IN ('scheduled','overdue','partially_paid')", $t, $planId ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					// Retencja danych płatnika startuje przy anulowaniu (14 dni), ale tylko bez wpłat: przy zaksięgowanych wpłatach
					// zostaje podstawa przetwarzania (rozliczenie), więc termin usunięcia nie jest ustawiany automatycznie.
					$retention = 0 === $paid ? $wpdb->prepare( '%s', $utc->modify( '+14 days' )->format( 'Y-m-d H:i:s' ) ) : 'NULL';
					self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_plans SET status = 'cancelled', retention_until = {$retention}, updated_at = %s WHERE id = %d", $t, $planId ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					self::must( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_events SET status = 'done', updated_at = %s WHERE idempotency_key = %s", $t, 'installment_plan_cancelling:' . $planId ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					self::event( 'installment_plan_cancelled', $planId, 'done', array( 'reason' => $reason, 'operator_id' => $operatorId, 'paid_minor' => $paid ), $t );
					// Wiadomości zapisane razem z anulowaniem: nawet po przerwaniu zaraz po zatwierdzeniu zadanie je wyśle.
					self::event( 'installment_cancel_mail', $planId, 'needs_reconciliation', array(), $t );
					// Synchronizacja dokumentu WooCommerce także zapisana razem z anulowaniem (zamyka ją `syncOrRecord`).
					self::event( 'installment_order_sync', $planId, 'needs_reconciliation', array( 'ref_id' => 0 ), $t, 'installment_order_sync:' . $planId . ':0' );
					if ( $paid > 0 ) {
						self::event( 'installment_refund_due', $planId, 'needs_reconciliation', array( 'paid_minor' => $paid ), $t );
						self::event( 'installment_refund_mail', $planId, 'needs_reconciliation', array(), $t );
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

	/**
	 * Dokańcza przerwane anulowania (plan `cancelling`), używając powodu i operatora z dziennika.
	 *
	 * @return int liczba dokończonych anulowań
	 */
	public static function resumePending( ?DateTimeImmutable $now = null ): int {
		global $wpdb;
		$ids  = (array) $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}psz_payment_plans WHERE status = 'cancelling' ORDER BY id LIMIT 50" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$done = 0;
		foreach ( $ids as $id ) {
			$payload = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT payload FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_plan_cancelling:' . (int) $id ) ), true ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$reason  = is_array( $payload ) ? (string) ( $payload['reason'] ?? '' ) : '';
			$op      = is_array( $payload ) ? (int) ( $payload['operator_id'] ?? 0 ) : 0;
			if ( self::CANCELLED === self::cancel( (int) $id, $reason, $op, $now )['status'] ) {
				++$done;
			}
		}
		return $done;
	}

	/** Dokument WooCommerce i wiadomości po zatwierdzeniu: ich błąd nie cofa anulowania, a wiadomości są ponawiane przez zadanie. */
	private static function afterCommit( int $planId, int $paid ): void {
		InstallmentOrderService::syncOrRecord( $planId, 0 );
		self::notify( $planId, 'installment_cancel_mail' );
		if ( $paid > 0 ) {
			self::notify( $planId, 'installment_refund_mail' );
		}
	}

	/** Wysyła wiadomość i zapisuje wynik w dzienniku: nieudana zostaje `needs_reconciliation` do ponowienia. */
	private static function notify( int $planId, string $type ): void {
		global $wpdb;
		$t = gmdate( 'Y-m-d H:i:s' );
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}psz_events (entity_type, entity_id, event_type, actor_type, actor_id, payload, idempotency_key, status, created_at, updated_at) VALUES (%s, %d, %s, %s, NULL, %s, %s, %s, %s, %s)", 'payment_plan', $planId, $type, 'system', '{}', $type . ':' . $planId, 'needs_reconciliation', $t, $t ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$eventId = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $planId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$e       = EventData::load( $eventId );
		$title   = null === $e ? '' : (string) $e['title'];
		$paid    = self::paidMinor( $planId );
		if ( null === $paid ) {
			return; // Nieczytelnego salda nie traktujemy jak zera: sprawa zostaje otwarta do ponowienia.
		}
		try {
			$ok = 'installment_refund_mail' === $type
				? PlanMailer::sendRefundDue( $planId, $title, $paid, InstallmentOptions::financeEmail() )
				: PlanMailer::sendCancellation( $planId, $title, $paid );
		} catch ( Throwable $ex ) {
			$ok = false;
		}
		if ( $ok ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_events SET status = 'done', updated_at = %s WHERE idempotency_key = %s", gmdate( 'Y-m-d H:i:s' ), $type . ':' . $planId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Ponawia nieudane wiadomości o anulowaniu (klient, zadanie zwrotu dla Finansów).
	 *
	 * @return int liczba wiadomości, które ponowiono
	 */
	public static function resumeNotifications(): int {
		global $wpdb;
		$rows = (array) $wpdb->get_results( "SELECT entity_id, event_type FROM {$wpdb->prefix}psz_events WHERE entity_type = 'payment_plan' AND event_type IN ('installment_cancel_mail','installment_refund_mail') AND status = 'needs_reconciliation' ORDER BY id LIMIT 50", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as $r ) {
			self::notify( (int) $r['entity_id'], (string) $r['event_type'] );
		}
		return count( $rows );
	}

	/** Nieodwrócone wpływy planu (także nadpłata); null przy błędzie odczytu. */
	private static function paidMinor( int $planId ): ?int {
		global $wpdb;
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount_minor), 0) FROM {$wpdb->prefix}psz_payment_receipts WHERE plan_id = %d AND status <> 'reversed'", $planId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return null === $v ? null : (int) $v;
	}

	/**
	 * Oznacza zadanie zwrotu jako rozliczone (zwrot wykonano poza systemem).
	 */
	public static function markRefundDone( int $planId ): bool {
		global $wpdb;
		$key  = 'installment_refund_due:' . $planId;
		$raw  = $wpdb->get_var( $wpdb->prepare( "SELECT payload FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s AND status = 'needs_reconciliation'", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$paid = self::paidMinor( $planId );
		if ( null === $raw || null === $paid ) {
			return false;
		}
		// Zapisujemy kwotę faktycznie zwróconą: saldo niewycofanych wpłat w chwili oznaczenia (po ewentualnych korektach),
		// a nie migawkę z anulowania. Z niej korzysta eksport do panelu finansów.
		$payload                   = json_decode( (string) $raw, true );
		$payload                   = is_array( $payload ) ? $payload : array();
		$payload['refunded_minor'] = $paid;
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_events SET status = 'done', payload = %s, updated_at = %s WHERE idempotency_key = %s AND status = 'needs_reconciliation'", (string) wp_json_encode( $payload ), gmdate( 'Y-m-d H:i:s' ), $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** @param array<string,mixed> $payload */
	private static function event( string $type, int $planId, string $status, array $payload, string $t, ?string $key = null ): void {
		global $wpdb;
		self::must( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}psz_events (entity_type, entity_id, event_type, actor_type, actor_id, payload, idempotency_key, status, created_at, updated_at) VALUES (%s, %d, %s, %s, NULL, %s, %s, %s, %s, %s)", 'payment_plan', $planId, $type, 'user', (string) wp_json_encode( $payload ), $key ?? $type . ':' . $planId, $status, $t, $t ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private static function must( int|bool $result ): void {
		if ( false === $result ) {
			throw new \RuntimeException( 'db write failed' );
		}
	}
}
