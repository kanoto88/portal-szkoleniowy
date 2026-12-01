<?php
/**
 * Dokument WooCommerce planu ratalnego (§16.2). Powstaje dopiero po pierwszej prawidłowej wpłacie i odzwierciedla stan
 * planu we własnych statusach `wc-installment-*`. Nie jest właścicielem miejsca: pozycja jest opisowa (bez produktu),
 * dokument ma flagę `psz_no_stock_mutation`, a `InstallmentOrderStockGuard` blokuje każdą mutację stanu.
 * Źródłem prawdy o zapłaconej kwocie pozostaje rejestr wpływów; ceny są wpisane jak w planie (bez przeliczania VAT —
 * mapowanie faktur i VAT zatwierdza księgowy).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Installments;

final class InstallmentOrderService {

	public const FLAG = 'psz_no_stock_mutation';

	/** Plan → status dokumentu (bez prefiksu `wc-`). Plan `reserved` nie ma własnego statusu: dokument zostaje, jak był. */
	private const MAP = array(
		'active'    => 'inst-active',
		'overdue'   => 'inst-overdue',
		'paid'      => 'inst-paid',
		'cancelled' => 'inst-cancelled',
	);

	/**
	 * Slug statusu w WooCommerce (z prefiksem `wc-`) ma limit 20 znaków (kolumna `post_status`/`status`), więc
	 * `wc-installment-active` (21) zostałby obcięty. Dlatego krótki przedrostek `inst-` zamiast `installment-`.
	 */
	public const STATUSES = array(
		'wc-inst-active'    => 'Raty: aktywny',
		'wc-inst-overdue'   => 'Raty: zaległy',
		'wc-inst-paid'      => 'Raty: spłacony',
		'wc-inst-cancelled' => 'Raty: anulowany',
		'wc-inst-refunded'  => 'Raty: zwrócony',
	);

	public static function register(): void {
		add_action( 'init', array( self::class, 'registerStatuses' ), 9 );
		add_filter( 'wc_order_statuses', array( self::class, 'addStatuses' ) );
	}

	public static function registerStatuses(): void {
		foreach ( self::STATUSES as $slug => $label ) {
			register_post_status(
				$slug,
				array(
					'label'                     => $label,
					'public'                    => false,
					'exclude_from_search'       => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: liczba dokumentów. */
					'label_count'               => _n_noop( $label . ' <span class="count">(%s)</span>', $label . ' <span class="count">(%s)</span>' ),
				)
			);
		}
	}

	/**
	 * @param array<string,string> $statuses
	 * @return array<string,string>
	 */
	public static function addStatuses( array $statuses ): array {
		return $statuses + self::STATUSES;
	}

	/**
	 * Synchronizacja po zatwierdzonej operacji: błąd lub wyjątek zostawia sprawę `installment_order_sync`
	 * (otwieraną ponownie przy kolejnym błędzie), którą dokańcza zadanie godzinowe.
	 */
	public static function syncOrRecord( int $planId, int $refId ): void {
		global $wpdb;
		try {
			if ( 'failed' !== self::sync( $planId ) ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_events SET status = 'done', updated_at = %s WHERE idempotency_key = %s AND status = 'needs_reconciliation'", gmdate( 'Y-m-d H:i:s' ), 'installment_order_sync:' . $planId . ':' . $refId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				return;
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		$t = gmdate( 'Y-m-d H:i:s' );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}psz_events (entity_type, entity_id, event_type, actor_type, actor_id, payload, idempotency_key, status, created_at, updated_at) VALUES (%s, %d, %s, %s, NULL, %s, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = VALUES(updated_at)", 'payment_plan', $planId, 'installment_order_sync', 'system', (string) wp_json_encode( array( 'ref_id' => $refId ) ), 'installment_order_sync:' . $planId . ':' . $refId, 'needs_reconciliation', $t, $t ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Tworzy (raz) albo aktualizuje dokument planu.
	 *
	 * @return string created|updated|unchanged|skipped|failed
	 */
	public static function sync( int $planId ): string {
		if ( ! function_exists( 'wc_create_order' ) ) {
			return 'skipped';
		}
		$result = 'failed';
		PaymentReceiptService::locked(
			$planId,
			static function () use ( $planId, &$result ): array {
				$result = self::syncLocked( $planId );
				return array();
			}
		);
		return $result;
	}

	private static function syncLocked( int $planId ): string {
		global $wpdb;
		$plan = PaymentPlanService::load( $planId );
		if ( null === $plan ) {
			return 'skipped';
		}
		$target  = self::MAP[ (string) $plan['status'] ] ?? null;
		$orderId = (int) ( $plan['order_id'] ?? 0 );
		$order   = $orderId > 0 ? wc_get_order( $orderId ) : self::findByPlan( $planId );
		$created = false;

		if ( ! $order instanceof \WC_Order ) {
			if ( null === $target || 'inst-cancelled' === $target ) {
				return 'skipped'; // Bez pierwszej wpłaty dokumentu nie ma.
			}
			$order = self::create( $plan );
			if ( null === $order ) {
				return 'failed';
			}
			$created = true;
		}

		// Oba powiązania naprawiane niezależnie (idempotentnie), więc częściowy błąd z poprzedniej próby nie zostaje na stałe.
		$now = gmdate( 'Y-m-d H:i:s' );
		$oid = (int) $order->get_id();
		$p   = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_payment_plans SET order_id = %d, updated_at = %s WHERE id = %d AND (order_id IS NULL OR order_id <> %d)", $oid, $now, $planId, $oid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$r   = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}psz_registrations SET order_id = %d, updated_at = %s WHERE id = %d AND (order_id IS NULL OR order_id <> %d)", $oid, $now, (int) $plan['registration_id'], $oid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( false === $p || false === $r ) {
			return 'failed';
		}

		if ( null !== $target && $target !== $order->get_status() ) {
			$order->set_status( $target, 'Plan ratalny ' . $planId . ': ' );
			$order->save();
			return $created ? 'created' : 'updated';
		}
		if ( null === $target && ! $created && 'reserved' === $plan['status'] ) {
			$note = 'Pierwsza wpłata planu została odwrócona; sprawa w kontroli Finansów.';
			if ( ! self::hasNote( $order, $note ) ) {
				$order->add_order_note( $note );
			}
		}
		return $created ? 'created' : 'unchanged';
	}

	/** @param array<string,mixed> $plan */
	private static function create( array $plan ): ?\WC_Order {
		$planId = (int) $plan['id'];
		$payer  = is_array( $plan['payer'] ) ? $plan['payer'] : array();
		$reg    = is_array( $plan['registration'] ) ? $plan['registration'] : array();
		$title  = (string) get_the_title( (int) $plan['event_id'] );
		$cur    = (string) $plan['currency'];

		$order = wc_create_order( array( 'status' => 'pending', 'created_via' => 'psz_installments' ) );
		if ( ! $order instanceof \WC_Order ) {
			return null;
		}
		$order->set_currency( $cur );
		$name = (string) ( $payer['display_name'] ?? '' );
		if ( 'company' === ( $payer['payer_type'] ?? '' ) ) {
			$order->set_billing_company( $name );
		} else {
			$parts = explode( ' ', $name, 2 );
			$order->set_billing_first_name( (string) $parts[0] );
			$order->set_billing_last_name( (string) ( $parts[1] ?? '' ) );
		}
		$order->set_billing_email( (string) ( $payer['email'] ?? '' ) );
		$addr = self::payerRow( $planId );
		$order->set_billing_address_1( (string) ( $addr['billing_address'] ?? '' ) );
		$order->update_meta_data( 'psz_payer_tax_id', (string) ( $addr['tax_id'] ?? '' ) );

		// Pozycja opisowa bez produktu terminu: nie ma czego redukować ani przywracać.
		$item = new \WC_Order_Item_Product();
		$item->set_name( 'Szkolenie (raty): ' . $title . ' — ' . trim( (string) ( $reg['participant_first_name'] ?? '' ) . ' ' . (string) ( $reg['participant_last_name'] ?? '' ) ) );
		$item->set_quantity( 1 );
		$amount = number_format( (int) $plan['total_minor'] / 100, 2, '.', '' );
		$item->set_subtotal( $amount );
		$item->set_total( $amount );
		$order->add_item( $item );
		$order->update_meta_data( 'psz_plan_id', $planId );
		$order->update_meta_data( 'psz_registration_id', (int) $plan['registration_id'] );
		$order->update_meta_data( self::FLAG, 'yes' );
		$order->calculate_totals( false );
		$order->save();
		return $order;
	}

	/** @return array<string,mixed> */
	private static function payerRow( int $planId ): array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT billing_address, tax_id FROM {$wpdb->prefix}psz_installment_payers WHERE plan_id = %d", $planId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $row ) ? $row : array();
	}

	private static function findByPlan( int $planId ): ?\WC_Order {
		$ids = wc_get_orders(
			array(
				'limit'      => 1,
				'return'     => 'ids',
				'status'     => array_keys( wc_get_order_statuses() ),
				'meta_query' => array( array( 'key' => 'psz_plan_id', 'value' => (string) $planId ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$order = array() === $ids ? null : wc_get_order( (int) $ids[0] );
		return $order instanceof \WC_Order ? $order : null;
	}

	private static function hasNote( \WC_Order $order, string $note ): bool {
		foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) as $n ) {
			if ( $note === (string) $n->content ) {
				return true;
			}
		}
		return false;
	}
}
