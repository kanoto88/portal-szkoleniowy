<?php
/**
 * Lista zapisanych przy terminie i kursie (tylko odczyt) oraz licznik na liście terminów.
 * Źródło: psz_registrations (+ plan ratalny), bez zależności od widoku zamówień WooCommerce.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Domain\RegistrationStatus;

final class RegistrationList {

	public const EXPORT_ACTION = 'psz_export_registrations';
	private const SHOW_LIMIT   = 200;
	private const BATCH        = 500;
	private const EVENT_LIMIT  = 25;
	private const ORDER_PAGES  = 40;

	/** @var array<string,list<array<string,mixed>>> pamięć podręczna na czas żądania */
	private static array $order_cache = array();

	/** Statusy zajmujące miejsce (zapis jest „żywy”). */
	private const ACTIVE = array( 'confirmed', 'pending_payment', 'installment_requested', 'payment_review' );

	private const STATUS_LABELS = array(
		'confirmed'             => 'Potwierdzony',
		'pending_payment'       => 'Oczekuje na płatność',
		'installment_requested' => 'Wniosek o raty',
		'payment_review'        => 'Do weryfikacji',
		'expired'               => 'Wygasł',
		'cancelled'             => 'Anulowany',
		'transferred'           => 'Przeniesiony',
	);

	private const PLAN_LABELS = array(
		'reserved'  => 'Rezerwacja (raty)',
		'active'    => 'Raty aktywne',
		'paid'      => 'Opłacone',
		'overdue'   => 'Zaległość',
		'cancelled' => 'Plan anulowany',
	);

	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( self::class, 'export' ) );
		add_action( 'admin_head-post.php', array( self::class, 'styles' ) );
	}

	public static function add(): void {
		add_meta_box( 'psz_registrations_box', 'Zapisani', array( self::class, 'render' ), array( PostTypes::EVENT, PostTypes::TRAINING ), 'normal', 'default' );
	}

	/** Warunek WHERE (r.*) dla terminu albo kursu bez terminu. */
	private static function scope( int $eventId, int $trainingId ): string {
		global $wpdb;
		return $eventId > 0 ? $wpdb->prepare( 'r.event_id = %d', $eventId ) : $wpdb->prepare( 'r.training_id = %d AND r.event_id IS NULL', $trainingId );
	}

	/**
	 * Zapisy terminu (`$eventId`) albo kursu samodzielnego (`$trainingId`, zapisy bez terminu), stronicowane po id.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function rows( int $eventId, int $trainingId = 0, int $limit = self::SHOW_LIMIT, int $afterId = 0 ): array {
		global $wpdb;
		$r     = $wpdb->prefix . 'psz_registrations';
		$p     = $wpdb->prefix . 'psz_payment_plans';
		$where = self::scope( $eventId, $trainingId ) . $wpdb->prepare( ' AND r.id > %d', $afterId );
		$sql   = "SELECT r.id, r.event_id, r.order_id, r.participant_first_name AS first_name, r.participant_last_name AS last_name, r.participant_email AS email, r.participant_phone AS phone, r.status, r.created_at, r.price_snapshot, r.currency_snapshot AS currency, p.status AS plan_status
			FROM {$r} r LEFT JOIN {$p} p ON p.registration_id = r.id WHERE {$where} ORDER BY r.id ASC LIMIT " . max( 1, $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows  = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/** Produkt WooCommerce powiązany z terminem albo kursem. */
	private static function product_id( int $eventId, int $trainingId ): int {
		return $eventId > 0
			? (int) get_post_meta( $eventId, Fields::PREFIX . 'product_id', true )
			: (int) get_post_meta( $trainingId, Fields::PREFIX . 'course_product_id', true );
	}

	/** Status zamówienia WooCommerce → status zapisu (tylko do wyświetlania). */
	private static function order_status( string $wc ): string {
		if ( in_array( $wc, array( 'processing', 'completed' ), true ) ) {
			return 'confirmed';
		}
		if ( in_array( $wc, array( 'on-hold', 'pending', 'failed' ), true ) ) { // nieudana płatność nie kończy zapisu (spec. §18): można ponowić
			return 'pending_payment';
		}
		return 'cancelled';
	}

	/**
	 * Wiersze z zamówień z danymi płatników. Dane rozliczeniowe są finansowe: tylko dla osób z dostępem do zamówień
	 * sklepu (liczniki zajętych miejsc nie zależą od tego uprawnienia — patrz order_statuses()).
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function order_rows( int $eventId, int $trainingId = 0 ): array {
		return current_user_can( 'manage_woocommerce' ) ? self::load_orders( $eventId, $trainingId ) : array();
	}

	/** Statusy zamówień bez danych osobowych — do liczników zajętych miejsc. @return list<string> */
	public static function order_statuses( int $eventId, int $trainingId = 0 ): array {
		return array_map( static fn( array $r ): string => (string) $r['status'], self::load_orders( $eventId, $trainingId ) );
	}

	/**
	 * Zamówienia sklepu na produkt terminu/kursu, które nie mają jeszcze rekordu zapisu (zwykła kasa nie tworzy
	 * wpisów w psz_registrations). Dane uczestnika pochodzą z danych rozliczeniowych zamówienia. Tylko odczyt.
	 *
	 * @return list<array<string,mixed>> te same klucze co rows(), `from_order` = true
	 */
	private static function load_orders( int $eventId, int $trainingId = 0 ): array {
		global $wpdb;
		$product = self::product_id( $eventId, $trainingId );
		if ( $product <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return array();
		}
		$key = $product . ':' . $eventId . ':' . $trainingId;
		if ( isset( self::$order_cache[ $key ] ) ) {
			return self::$order_cache[ $key ];
		}
		$linked = array_flip( array_map( 'intval', (array) $wpdb->get_col( "SELECT order_id FROM {$wpdb->prefix}psz_registrations WHERE order_id IS NOT NULL AND " . ( $eventId > 0 ? $wpdb->prepare( 'event_id = %d', $eventId ) : $wpdb->prepare( 'training_id = %d', $trainingId ) ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		// Identyfikatory zamówień pobieramy stronami po id aż do wyczerpania (limit dotyczy strony, nie wyniku).
		$ids   = array();
		$after = 0;
		for ( $page = 0; $page < self::ORDER_PAGES; $page++ ) {
			$chunk = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT oi.order_id FROM {$wpdb->prefix}woocommerce_order_items oi INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id = oi.order_item_id AND m.meta_key = '_product_id' AND m.meta_value = %d WHERE oi.order_item_type = 'line_item' AND oi.order_id > %d ORDER BY oi.order_id ASC LIMIT %d", $product, $after, self::BATCH ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			foreach ( $chunk as $cid ) {
				if ( ! isset( $linked[ $cid ] ) ) {
					$ids[] = $cid;
				}
			}
			if ( count( $chunk ) < self::BATCH ) {
				break;
			}
			$after = (int) end( $chunk );
		}
		$out    = array();
		foreach ( (array) $ids as $oid ) {
			$oid = (int) $oid;
			$o   = wc_get_order( $oid );
			if ( ! $o instanceof \WC_Order || $o instanceof \WC_Order_Refund || in_array( $o->get_status(), array( 'trash', 'checkout-draft', 'auto-draft' ), true ) ) {
				continue;
			}
			$out[] = array(
				'id'          => 0,
				'event_id'    => $eventId,
				'order_id'    => $oid,
				'first_name'  => (string) $o->get_billing_first_name(),
				'last_name'   => (string) $o->get_billing_last_name(),
				'email'       => (string) $o->get_billing_email(),
				'phone'       => (string) $o->get_billing_phone(),
				'status'      => self::order_status( (string) $o->get_status() ),
				'created_at'  => $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
				'plan_status' => '',
				'from_order'  => true,
			);
		}
		self::$order_cache[ $key ] = $out;
		return $out;
	}

	/** Czyści pamięć podręczną zamówień (np. po zmianie danych w tym samym żądaniu). */
	public static function reset_cache(): void {
		self::$order_cache = array();
	}

	/** Sumy liczone osobno od wyświetlanych wierszy (nie zależą od limitu). @return array{total:int,active:int} */
	public static function totals( int $eventId, int $trainingId = 0 ): array {
		global $wpdb;
		$act = "'" . implode( "','", self::ACTIVE ) . "'";
		$row = $wpdb->get_row( "SELECT COUNT(*) AS total, SUM(r.status IN ({$act})) AS active FROM {$wpdb->prefix}psz_registrations r WHERE " . self::scope( $eventId, $trainingId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total  = (int) ( $row['total'] ?? 0 );
		$active = (int) ( $row['active'] ?? 0 );
		foreach ( self::order_statuses( $eventId, $trainingId ) as $st ) {
			++$total;
			$active += in_array( $st, self::ACTIVE, true ) ? 1 : 0;
		}
		return array( 'total' => $total, 'active' => $active );
	}

	/**
	 * Zajęte miejsca i liczba zaległości dla listy terminów (jedno zapytanie).
	 *
	 * @param list<int> $eventIds
	 * @return array<int,array{active:int,confirmed:int,overdue:int}>
	 */
	public static function counts( array $eventIds ): array {
		global $wpdb;
		$eventIds = array_values( array_filter( array_map( 'intval', $eventIds ) ) );
		if ( array() === $eventIds ) {
			return array();
		}
		$in  = implode( ',', $eventIds );
		$act = "'" . implode( "','", self::ACTIVE ) . "'";
		$sql = "SELECT r.event_id, SUM(r.status IN ({$act})) AS active, SUM(r.status = 'confirmed') AS confirmed, SUM(p.status = 'overdue' AND r.status IN ({$act})) AS overdue
			FROM {$wpdb->prefix}psz_registrations r LEFT JOIN {$wpdb->prefix}psz_payment_plans p ON p.registration_id = r.id
			WHERE r.event_id IN ({$in}) GROUP BY r.event_id"; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out = array();
		foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$out[ (int) $row['event_id'] ] = array( 'active' => (int) $row['active'], 'confirmed' => (int) $row['confirmed'], 'overdue' => (int) $row['overdue'] );
		}
		foreach ( $eventIds as $id ) {
			foreach ( self::order_statuses( $id ) as $st ) {
				$c = $out[ $id ] ?? array( 'active' => 0, 'confirmed' => 0, 'overdue' => 0 );
				if ( in_array( $st, self::ACTIVE, true ) ) {
					++$c['active'];
				}
				if ( 'confirmed' === $st ) {
					++$c['confirmed'];
				}
				$out[ $id ] = $c;
			}
		}
		return $out;
	}

	public static function status_label( string $status ): string {
		return self::STATUS_LABELS[ $status ] ?? $status;
	}

	/** Etykieta płatności: z planu ratalnego albo z samego statusu zapisu. @param array<string,mixed> $row */
	public static function payment_label( array $row ): string {
		$plan = (string) ( $row['plan_status'] ?? '' );
		if ( '' !== $plan ) {
			return self::PLAN_LABELS[ $plan ] ?? $plan;
		}
		switch ( (string) $row['status'] ) {
			case RegistrationStatus::CONFIRMED:
				return 'Opłacone';
			case RegistrationStatus::PENDING_PAYMENT:
				return 'Oczekuje';
			case RegistrationStatus::PAYMENT_REVIEW:
				return 'Do weryfikacji';
			default:
				return '—';
		}
	}

	private static function order_link( int $orderId ): string {
		if ( $orderId <= 0 ) {
			return '—';
		}
		$url = function_exists( 'wc_get_order' ) && ( $o = wc_get_order( $orderId ) ) ? $o->get_edit_order_url() : ''; // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.Found
		return '' !== (string) $url ? '<a href="' . esc_url( (string) $url ) . '">#' . $orderId . '</a>' : '#' . $orderId;
	}

	public static function render( \WP_Post $post ): void {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p class="description">Lista zapisanych pojawi się po zapisaniu wpisu.</p>';
			return;
		}
		if ( PostTypes::EVENT === $post->post_type ) {
			self::table( self::rows( $post->ID ), $post->ID, 0, (int) get_post_meta( $post->ID, Fields::PREFIX . 'capacity_total', true ) );
			return;
		}
		// Szkolenie: kurs samodzielny ma zapisy bez terminu; szkolenie terminowe — zapisy pogrupowane po terminach.
		if ( 'self_paced' === (string) get_post_meta( $post->ID, Fields::PREFIX . 'delivery_model', true ) ) {
			self::table( self::rows( 0, $post->ID ), 0, $post->ID, 0 );
			return;
		}
		$q = new \WP_Query( array( 'post_type' => PostTypes::EVENT, 'post_status' => array( 'publish', 'draft', 'private', 'future', 'pending', 'psz_archived' ), 'posts_per_page' => self::EVENT_LIMIT, 'meta_key' => Fields::PREFIX . 'training_id', 'meta_value' => $post->ID, 'orderby' => 'ID', 'order' => 'DESC', 'no_found_rows' => false ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( array() === $q->posts ) {
			echo '<p class="description">Brak terminów tego szkolenia.</p>';
			return;
		}
		if ( $q->found_posts > self::EVENT_LIMIT ) {
			echo '<p class="description">Pokazano najnowsze ' . esc_html( (string) self::EVENT_LIMIT ) . ' z ' . esc_html( (string) $q->found_posts ) . ' terminów. Zapisy starszych znajdziesz przy ich terminach (lista Terminów).</p>';
		}
		$hidden = 0;
		foreach ( $q->posts as $e ) {
			// Dane uczestników pokazujemy tylko tym, którzy mogą edytować dany termin (tak samo jak w eksporcie).
			if ( ! current_user_can( 'edit_post', $e->ID ) ) {
				++$hidden;
				continue;
			}
			echo '<h4 class="psz-reg__event">' . wp_kses_post( EventColumns::dates( $e->ID ) ) . ' <a href="' . esc_url( (string) get_edit_post_link( $e->ID ) ) . '">Edytuj termin</a></h4>';
			self::table( self::rows( $e->ID ), $e->ID, 0, (int) get_post_meta( $e->ID, Fields::PREFIX . 'capacity_total', true ) );
		}
		if ( $hidden > 0 ) {
			echo '<p class="description">Pominięto ' . esc_html( (string) $hidden ) . ' terminów, do których nie masz uprawnień.</p>';
		}
	}

	/** @param list<array<string,mixed>> $rows */
	private static function table( array $rows, int $eventId, int $trainingId, int $capacity ): void {
		$t      = self::totals( $eventId, $trainingId );
		$active = $t['active'];
		$rows   = array_merge( $rows, self::order_rows( $eventId, $trainingId ) );
		if ( $eventId > 0 && Fields::isUnlimited( $eventId ) ) {
			$capacity = 0; // bez limitu miejsc: pokazujemy samą liczbę zapisów
		}
		echo '<p class="psz-reg__sum"><strong>' . esc_html( (string) $active ) . ( $capacity > 0 ? ' / ' . esc_html( (string) $capacity ) : '' ) . '</strong> ' . ( $capacity > 0 ? 'zajętych miejsc' : 'aktywnych zapisów' ) . '</p>';
		if ( array() === $rows ) {
			echo '<p class="description">Brak zapisów.</p>';
			return;
		}
		if ( $t['total'] > count( $rows ) ) {
			echo '<p class="description">Pokazano ' . esc_html( (string) count( $rows ) ) . ' z ' . esc_html( (string) $t['total'] ) . ' zapisów. Pełną listę zawiera plik CSV.</p>';
		}
		$has_order_rows = (bool) array_filter( $rows, static fn( array $r ): bool => ! empty( $r['from_order'] ) );
		if ( $has_order_rows ) {
			echo '<p class="description">Wiersze oznaczone „płatnik” pochodzą z zamówień sklepu i pokazują dane z zamówienia. Uczestnik może być inną osobą niż płatnik.</p>';
		}
		echo '<table class="widefat striped psz-reg"><thead><tr><th>Uczestnik</th><th>E-mail</th><th>Telefon</th><th>Status zapisu</th><th>Płatność</th><th>Zamówienie</th><th>Zapisany</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$muted = in_array( (string) $r['status'], self::ACTIVE, true ) ? '' : ' class="psz-reg--off"';
			echo '<tr' . $muted . '><td>' . esc_html( trim( $r['first_name'] . ' ' . $r['last_name'] ) ) . ( ! empty( $r['from_order'] ) ? ' <span class="psz-term__meta">(płatnik)</span>' : '' ) . '</td>'
				. '<td><a href="mailto:' . esc_attr( (string) $r['email'] ) . '">' . esc_html( (string) $r['email'] ) . '</a></td>'
				. '<td>' . ( '' !== (string) $r['phone'] ? '<a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', (string) $r['phone'] ) ) . '">' . esc_html( (string) $r['phone'] ) . '</a>' : '—' ) . '</td>'
				. '<td>' . esc_html( self::status_label( (string) $r['status'] ) ) . '</td>'
				. '<td><span class="psz-reg__pay psz-reg__pay--' . esc_attr( (string) ( $r['plan_status'] ?: $r['status'] ) ) . '">' . esc_html( self::payment_label( $r ) ) . '</span></td>'
				. '<td>' . self::order_link( (int) $r['order_id'] ) . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				. '<td>' . esc_html( mysql2date( 'j.m.Y H:i', (string) $r['created_at'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::EXPORT_ACTION . '&event=' . $eventId . '&training=' . $trainingId ), self::EXPORT_ACTION . '_' . $eventId . '_' . $trainingId );
		echo '<p><a class="button" href="' . esc_url( $url ) . '">Pobierz CSV</a></p>';
	}

	/** Zapobiega interpretowaniu komórki jako formuły w arkuszu (CSV injection). */
	public static function csv_cell( string $v ): string {
		return '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $v : $v;
	}

	public static function export(): void {
		$event    = isset( $_GET['event'] ) ? (int) $_GET['event'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$training = isset( $_GET['training'] ) ? (int) $_GET['training'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( self::EXPORT_ACTION . '_' . $event . '_' . $training );
		$post_id = $event > 0 ? $event : $training;
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Brak uprawnień.', 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="zapisani-' . $post_id . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'Imię', 'Nazwisko', 'E-mail', 'Telefon', 'Status zapisu', 'Płatność', 'Zamówienie', 'Zapisany', 'Dane z' ), ';' );
		$after = 0;
		do {
			$batch = self::rows( $event, $training, self::BATCH, $after );
			foreach ( $batch as $r ) {
				fputcsv( $out, array_map( array( self::class, 'csv_cell' ), array( (string) $r['first_name'], (string) $r['last_name'], (string) $r['email'], (string) $r['phone'], self::status_label( (string) $r['status'] ), self::payment_label( $r ), (string) ( $r['order_id'] ?? '' ), (string) $r['created_at'], 'uczestnik' ) ), ';' );
				$after = (int) $r['id'];
			}
		} while ( count( $batch ) === self::BATCH );
		foreach ( self::order_rows( $event, $training ) as $r ) {
			fputcsv( $out, array_map( array( self::class, 'csv_cell' ), array( (string) $r['first_name'], (string) $r['last_name'], (string) $r['email'], (string) $r['phone'], self::status_label( (string) $r['status'] ), self::payment_label( $r ), (string) $r['order_id'], (string) $r['created_at'], 'płatnik (zamówienie)' ) ), ';' );
		}
		fclose( $out );
		exit;
	}

	public static function styles(): void {
		echo '<style>.psz-reg th,.psz-reg td{vertical-align:top}.psz-reg--off td{color:#8c8f94}.psz-reg__event{margin:18px 0 6px}.psz-reg__sum{font-size:14px}.psz-reg__pay--overdue{color:#b32d2e;font-weight:600}.psz-reg__pay--confirmed,.psz-reg__pay--paid{color:#1a7f37}</style>';
	}
}
