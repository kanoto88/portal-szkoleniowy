<?php
/**
 * Eksport wpłat dla osobnego panelu finansów (tylko odczyt, bez danych osobowych).
 *
 * GET /wp-json/psz-finance/v1/payments?from=RRRR-MM-DD&to=RRRR-MM-DD
 * Nagłówek: Authorization: Bearer <token>. Token: stała PSZ_FINANCE_TOKEN albo plik psz-finance-token.php
 * w katalogu WordPressa (zapisywany przez workflow wdrożenia z sekretu). Bez tokenu punkt jest wyłączony.
 *
 * Zwraca wpłaty według daty wpłaty: opłacone zamówienia jednorazowe, zwroty (ujemne), faktyczne wpłaty rat
 * (rejestr wpływów, bez odwróconych) i wykonane zwroty po anulowaniu planu ratalnego (ujemne), z kwotą brutto, VAT i netto oraz przypisaniem do terminu / szkolenia.
 * Zamówień ratalnych nie liczymy jako przychodu w dniu zamówienia: ich przychodem są wpłaty rat.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Finance;

use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\ProductService;

final class FinanceExport {

	public const NS        = 'psz-finance/v1';
	public const TOKEN_FILE = 'psz-finance-token.php';
	public const MAX_DAYS  = 1100;

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/payments',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'payments' ),
				'permission_callback' => array( self::class, 'authorized' ),
				'args'                => array(
					'from' => array( 'required' => true, 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$' ),
					'to'   => array( 'required' => true, 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'all_events' ),
				'permission_callback' => array( self::class, 'authorized' ),
			)
		);
	}

	/** Wszystkie terminy (bez kosza), żeby panel mógł przypisać koszt także do terminu bez wpłat. */
	public static function all_events(): \WP_REST_Response {
		$ids  = get_posts( array( 'post_type' => PostTypes::EVENT, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', \Pracownia\Portal\Content\LifecycleGuard::ARCHIVED ), 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
		$resp = new \WP_REST_Response( array( 'generated_at' => gmdate( 'c' ), 'events' => self::events( array_map( 'intval', $ids ) ) ) );
		$resp->header( 'Cache-Control', 'no-store' );
		return $resp;
	}

	public static function token(): string {
		$t = defined( 'PSZ_FINANCE_TOKEN' ) ? (string) constant( 'PSZ_FINANCE_TOKEN' ) : '';
		$f = ABSPATH . self::TOKEN_FILE;
		if ( '' === $t && is_readable( $f ) ) {
			$v = include $f;
			$t = is_string( $v ) ? $v : '';
		}
		return trim( $t );
	}

	/** @return bool|\WP_Error */
	public static function authorized( \WP_REST_Request $request ) {
		$token = self::token();
		if ( strlen( $token ) < 32 ) {
			return new \WP_Error( 'psz_finance_off', 'Eksport finansów nie jest skonfigurowany.', array( 'status' => 503 ) );
		}
		$header = (string) $request->get_header( 'authorization' );
		$given  = 0 === stripos( $header, 'Bearer ' ) ? trim( substr( $header, 7 ) ) : '';
		if ( '' === $given || ! hash_equals( $token, $given ) ) {
			return new \WP_Error( 'psz_finance_denied', 'Brak dostępu.', array( 'status' => 401 ) );
		}
		return true;
	}

	public static function payments( \WP_REST_Request $request ): \WP_REST_Response {
		$from = (string) $request->get_param( 'from' );
		$to   = (string) $request->get_param( 'to' );
		if ( $to < $from || ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS > self::MAX_DAYS ) {
			return new \WP_REST_Response( array( 'code' => 'psz_finance_range', 'message' => 'Zły zakres dat (najwyżej ' . self::MAX_DAYS . ' dni).' ), 400 );
		}
		$rows   = array_merge( self::orders( $from, $to ), self::refunds( $from, $to ), self::receipts( $from, $to ), self::planRefunds( $from, $to ) );
		$events = array();
		foreach ( $rows as $r ) {
			if ( $r['event_id'] > 0 ) {
				$events[ $r['event_id'] ] = true;
			}
		}
		$resp = new \WP_REST_Response(
			array(
				'generated_at' => gmdate( 'c' ),
				'from'         => $from,
				'to'           => $to,
				'payments'     => $rows,
				'events'       => self::events( array_keys( $events ) ),
			)
		);
		$resp->header( 'Cache-Control', 'no-store' );
		return $resp;
	}

	/** Zamówienia powiązane z planem ratalnym (ich przychód to wpłaty rat). @return array<int,true> */
	private static function planOrders(): array {
		global $wpdb;
		$ids = $wpdb->get_col( "SELECT order_id FROM {$wpdb->prefix}psz_payment_plans WHERE order_id IS NOT NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_fill_keys( array_map( 'intval', (array) $ids ), true );
	}

	/** @return array{event_id:int,training_id:int,title:string} */
	private static function target( \WC_Order $order ): array {
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$pid   = (int) $item->get_product_id();
			$event = (int) get_post_meta( $pid, ProductService::EVENT_LINK, true );
			$train = (int) get_post_meta( $pid, ProductService::TRAINING_LINK, true );
			if ( $event > 0 && $train <= 0 ) {
				$train = (int) get_post_meta( $event, \Pracownia\Portal\Content\Fields::PREFIX . 'training_id', true );
			}
			return array( 'event_id' => $event, 'training_id' => $train, 'title' => (string) $item->get_name() );
		}
		return array( 'event_id' => 0, 'training_id' => 0, 'title' => '' );
	}

	private static function money( float $v ): string {
		return number_format( $v, 2, '.', '' );
	}

	/** @return list<array<string,mixed>> */
	private static function orders( string $from, string $to ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$plan = self::planOrders();
		$out  = array();
		$page = 1;
		do {
			$orders = wc_get_orders( array( 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ), 'date_paid' => $from . '...' . $to . ' 23:59:59', 'limit' => 200, 'paged' => $page, 'orderby' => 'ID', 'order' => 'ASC' ) );
			foreach ( $orders as $o ) {
				if ( ! $o instanceof \WC_Order || isset( $plan[ $o->get_id() ] ) || 0 === strpos( $o->get_status(), 'inst-' ) || null === $o->get_date_paid() ) {
					continue;
				}
				$gross = (float) $o->get_total();
				$tax   = (float) $o->get_total_tax();
				$t     = self::target( $o );
				$out[] = array(
					'source_id'   => 'order-' . $o->get_id(),
					'kind'        => 'order',
					'currency'    => (string) $o->get_currency(),
					'date'        => $o->get_date_paid()->date( 'Y-m-d' ),
					'gross'       => self::money( $gross ),
					'vat'         => self::money( $tax ),
					'net'         => self::money( $gross - $tax ),
					'order_id'    => $o->get_id(),
					'order_number'=> (string) $o->get_order_number(),
					'event_id'    => $t['event_id'],
					'training_id' => $t['training_id'],
					'title'       => $t['title'],
				);
			}
			++$page;
		} while ( count( $orders ) === 200 );
		return $out;
	}

	/** @return list<array<string,mixed>> */
	private static function refunds( string $from, string $to ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$plan = self::planOrders();
		$out  = array();
		foreach ( wc_get_orders( array( 'type' => 'shop_order_refund', 'date_created' => $from . '...' . $to . ' 23:59:59', 'limit' => -1 ) ) as $r ) {
			if ( ! $r instanceof \WC_Order_Refund ) {
				continue;
			}
			$parent = wc_get_order( $r->get_parent_id() );
			if ( ! $parent instanceof \WC_Order || isset( $plan[ $parent->get_id() ] ) ) {
				continue;
			}
			$gross = -abs( (float) $r->get_amount() );
			$tax   = -abs( (float) $r->get_total_tax() );
			$t     = self::target( $parent );
			$out[] = array(
				'source_id'    => 'refund-' . $r->get_id(),
				'kind'         => 'refund',
				'currency'     => (string) $parent->get_currency(),
				'date'         => $r->get_date_created() ? $r->get_date_created()->date( 'Y-m-d' ) : $from,
				'gross'        => self::money( $gross ),
				'vat'          => self::money( $tax ),
				'net'          => self::money( $gross - $tax ),
				'order_id'     => $parent->get_id(),
				'order_number' => (string) $parent->get_order_number(),
				'event_id'     => $t['event_id'],
				'training_id'  => $t['training_id'],
				'title'        => $t['title'],
			);
		}
		return $out;
	}

	/** Wpłaty rat (rejestr wpływów); VAT w proporcji z zamówienia planu, gdy jest. @return list<array<string,mixed>> */
	private static function receipts( string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.id, r.amount_minor, r.currency, r.booked_on, p.event_id, p.order_id FROM {$wpdb->prefix}psz_payment_receipts r INNER JOIN {$wpdb->prefix}psz_payment_plans p ON p.id = r.plan_id WHERE r.status <> 'reversed' AND r.booked_on BETWEEN %s AND %s ORDER BY r.id", $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$gross = (int) $r['amount_minor'] / 100;
			$order = (int) $r['order_id'] > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( (int) $r['order_id'] ) : null;
			$ratio = $order instanceof \WC_Order && (float) $order->get_total() > 0 ? (float) $order->get_total_tax() / (float) $order->get_total() : 0.0;
			$tax   = round( $gross * $ratio, 2 );
			$event = (int) $r['event_id'];
			$out[] = array(
				'source_id'    => 'receipt-' . (int) $r['id'],
				'kind'         => 'installment',
				'currency'     => (string) $r['currency'],
				'date'         => (string) $r['booked_on'],
				'gross'        => self::money( $gross ),
				'vat'          => self::money( $tax ),
				'net'          => self::money( $gross - $tax ),
				'order_id'     => (int) $r['order_id'],
				'order_number' => $order instanceof \WC_Order ? (string) $order->get_order_number() : '',
				'event_id'     => $event,
				'training_id'  => (int) get_post_meta( $event, \Pracownia\Portal\Content\Fields::PREFIX . 'training_id', true ),
				'title'        => get_the_title( $event ),
			);
		}
		return $out;
	}

	/**
	 * Zwroty po anulowaniu planu ratalnego: wpłaty zostają w rejestrze, a zwrot pieniędzy to osobne zdarzenie
	 * `installment_refund_due`, oznaczane w Finansach jako wykonane. Eksportujemy je jako ujemną pozycję
	 * z dniem oznaczenia „zwrot wykonany” (czas lokalny strony). @return list<array<string,mixed>>
	 */
	private static function planRefunds( string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT e.entity_id AS plan_id, e.payload, e.updated_at, p.event_id, p.order_id, p.currency FROM {$wpdb->prefix}psz_events e INNER JOIN {$wpdb->prefix}psz_payment_plans p ON p.id = e.entity_id WHERE e.event_type = 'installment_refund_due' AND e.entity_type = 'payment_plan' AND e.status = 'done'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$date = get_date_from_gmt( (string) $r['updated_at'], 'Y-m-d' );
			if ( $date < $from || $date > $to ) {
				continue;
			}
			$payload = json_decode( (string) $r['payload'], true );
			// Kwota zapisana przy oznaczeniu zwrotu jako wykonanego; starsze zdarzenia bez niej: migawka z anulowania.
			$paid    = (int) ( is_array( $payload ) ? ( $payload['refunded_minor'] ?? $payload['paid_minor'] ?? 0 ) : 0 );
			if ( $paid <= 0 ) {
				continue;
			}
			$gross = -$paid / 100;
			$order = (int) $r['order_id'] > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( (int) $r['order_id'] ) : null;
			$ratio = $order instanceof \WC_Order && (float) $order->get_total() > 0 ? (float) $order->get_total_tax() / (float) $order->get_total() : 0.0;
			$tax   = round( $gross * $ratio, 2 );
			$event = (int) $r['event_id'];
			$out[] = array(
				'source_id'    => 'plan-refund-' . (int) $r['plan_id'],
				'kind'         => 'installment_refund',
				'currency'     => (string) $r['currency'],
				'date'         => $date,
				'gross'        => self::money( $gross ),
				'vat'          => self::money( $tax ),
				'net'          => self::money( $gross - $tax ),
				'order_id'     => (int) $r['order_id'],
				'order_number' => $order instanceof \WC_Order ? (string) $order->get_order_number() : '',
				'event_id'     => $event,
				'training_id'  => (int) get_post_meta( $event, \Pracownia\Portal\Content\Fields::PREFIX . 'training_id', true ),
				'title'        => get_the_title( $event ),
			);
		}
		return $out;
	}

	/**
	 * @param list<int> $ids
	 * @return list<array<string,mixed>>
	 */
	private static function events( array $ids ): array {
		global $wpdb;
		$out = array();
		foreach ( $ids as $id ) {
			if ( PostTypes::EVENT !== get_post_type( $id ) ) {
				continue;
			}
			$first = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(starts_local) FROM {$wpdb->prefix}psz_sessions WHERE event_id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$tid   = (int) get_post_meta( $id, \Pracownia\Portal\Content\Fields::PREFIX . 'training_id', true );
			$out[] = array(
				'id'             => $id,
				'title'          => get_the_title( $id ),
				'starts'         => null !== $first ? substr( (string) $first, 0, 10 ) : '',
				'training_id'    => $tid,
				'training_title' => $tid > 0 ? get_the_title( $tid ) : '',
				'status'         => (string) get_post_status( $id ),
			);
		}
		return $out;
	}
}
