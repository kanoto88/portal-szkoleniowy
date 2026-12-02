<?php
/**
 * Zadanie cykliczne rat (co godzinę, Action Scheduler; awaryjnie WP-Cron):
 *  1. przypomnienie e-mail na `reminderDays` (domyślnie 7) dni przed terminem raty nr 2+, raz na ratę, tylko dla planów
 *     po pierwszej wpłacie (`active`, `overdue`);
 *  2. alert dla Finansów, gdy minął termin pierwszej wpłaty planu `reserved` (raz na plan). Rezerwacja NIE wygasa
 *     (decyzja właściciela, 1 grudnia 2026): miejsce zostaje zajęte, a decyzję podejmują Finanse.
 * Każdy wiersz jest „zajmowany” warunkowym UPDATE-em przed wysyłką, więc równoległe uruchomienia nie wyślą dwa razy;
 * nieudana wysyłka cofa znacznik, żeby kolejna godzina spróbowała ponownie.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Installments;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Domain\InstallmentReminders;
use Pracownia\Portal\View\EventData;

final class InstallmentJobs {

	public const HOOK  = 'psz_installments_hourly';
	public const GROUP = 'pracownia-portal';

	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'init', array( self::class, 'schedule' ), 30 );
	}

	public static function schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) ) {
			if ( ! as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
				as_schedule_recurring_action( time() + 60, HOUR_IN_SECONDS, self::HOOK, array(), self::GROUP );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'hourly', self::HOOK );
		}
	}

	/** @return array{reminders:int,alerts:int,documents:int} liczba wysłanych przypomnień i alertów oraz dokumentów dosłanych do WooCommerce */
	public static function run( ?DateTimeImmutable $now = null ): array {
		$now ??= new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		return array( 'reminders' => self::reminders( $now ), 'alerts' => self::alerts( $now ), 'documents' => self::documents() + PlanCancellation::resumePending( $now ) + PlanCancellation::resumeNotifications() );
	}

	private static function reminders( DateTimeImmutable $now ): int {
		global $wpdb;
		$tz    = wp_timezone();
		$days  = InstallmentOptions::reminderDays();
		$today = $now->setTimezone( $tz );
		$until = $today->modify( '+' . $days . ' days' )->format( 'Y-m-d' );

		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT i.id, i.plan_id, i.installment_number AS number, i.due_date, i.status, i.reminder_sent_at, p.event_id FROM {$wpdb->prefix}psz_payment_installments i JOIN {$wpdb->prefix}psz_payment_plans p ON p.id = i.plan_id WHERE i.installment_number >= 2 AND i.reminder_sent_at IS NULL AND i.status IN ('scheduled','partially_paid') AND p.status IN ('active','overdue') AND i.due_date >= %s AND i.due_date <= %s ORDER BY i.plan_id, i.installment_number", $today->format( 'Y-m-d' ), $until ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$byPlan = array();
		foreach ( $rows as $r ) {
			$byPlan[ (int) $r['plan_id'] ][] = $r;
		}
		$sent = 0;
		foreach ( $byPlan as $planId => $list ) {
			$due = InstallmentReminders::due(
				array_map( static fn( array $r ): array => array( 'number' => (int) $r['number'], 'due_date' => (string) $r['due_date'], 'status' => (string) $r['status'], 'reminder_sent_at' => null ), $list ),
				$now,
				$tz,
				$days
			);
			foreach ( $list as $r ) {
				if ( ! in_array( (int) $r['number'], $due, true ) ) {
					continue;
				}
				// Zajęcie wiersza: tylko jedno uruchomienie wygra warunkowy UPDATE.
				$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_installments SET reminder_sent_at = %s WHERE id = %d AND reminder_sent_at IS NULL", $now->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ), (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( 1 !== $claimed ) {
					continue;
				}
				$e = EventData::load( (int) $r['event_id'] );
				if ( array() !== PlanMailer::sendReminder( (int) $planId, (int) $r['number'], null === $e ? '' : (string) $e['title'] ) ) {
					++$sent;
				} else {
					$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_installments SET reminder_sent_at = NULL WHERE id = %d", (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				}
			}
		}
		return $sent;
	}

	/**
	 * Dosyła i naprawia dokumenty WooCommerce planów po pierwszej wpłacie: plany bez dokumentu oraz plany z nierozwiązaną
	 * sprawą `installment_order_sync` (np. nieudany zapis statusu istniejącego dokumentu).
	 */
	private static function documents(): int {
		global $wpdb;
		if ( ! function_exists( 'wc_create_order' ) ) {
			return 0;
		}
		$missing = (array) $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}psz_payment_plans WHERE order_id IS NULL AND status IN ('active','overdue','paid') ORDER BY id LIMIT 50" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$failed  = (array) $wpdb->get_col( "SELECT DISTINCT entity_id FROM {$wpdb->prefix}psz_events WHERE entity_type = 'payment_plan' AND event_type = 'installment_order_sync' AND status = 'needs_reconciliation' ORDER BY entity_id LIMIT 50" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$done    = 0;
		foreach ( array_unique( array_map( 'intval', array_merge( $missing, $failed ) ) ) as $id ) {
			// Synchronizacja i zamknięcie sprawy w jednej blokadzie planu: równoległa wpłata nie wstawi nowej sprawy między nimi.
			try {
				PaymentReceiptService::locked(
					$id,
					static function () use ( $id, &$done ): array {
						global $wpdb;
						$res = InstallmentOrderService::sync( $id );
						if ( 'failed' === $res ) {
							return array();
						}
						if ( in_array( $res, array( 'created', 'updated' ), true ) ) {
							++$done;
						}
						$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_events SET status = 'done', updated_at = %s WHERE entity_type = 'payment_plan' AND entity_id = %d AND event_type = 'installment_order_sync' AND status = 'needs_reconciliation'", gmdate( 'Y-m-d H:i:s' ), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						return array();
					}
				);
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return $done;
	}

	private static function alerts( DateTimeImmutable $now ): int {
		global $wpdb;
		$utc = $now->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$ids = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, event_id FROM {$wpdb->prefix}psz_payment_plans WHERE status = 'reserved' AND first_payment_due_at < %s AND first_payment_overdue_notified_at IS NULL ORDER BY id LIMIT 200", $utc ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sent = 0;
		foreach ( $ids as $r ) {
			$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_plans SET first_payment_overdue_notified_at = %s WHERE id = %d AND first_payment_overdue_notified_at IS NULL", $utc, (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( 1 !== $claimed ) {
				continue;
			}
			$e = EventData::load( (int) $r['event_id'] );
			if ( PlanMailer::sendFirstPaymentAlert( (int) $r['id'], null === $e ? '' : (string) $e['title'], InstallmentOptions::financeEmail() ) ) {
				++$sent;
			} else {
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_plans SET first_payment_overdue_notified_at = NULL WHERE id = %d", (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
		return $sent;
	}
}
