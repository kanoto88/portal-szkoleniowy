<?php
/**
 * Ekran „Raty – wpłaty” dla Finansów: ręczne księgowanie wpływu (tytuł PSZ-{plan}-R{n} lub numer planu), lista planów
 * z ratami i rejestr wpływów z odwróceniem (uzasadnienie obowiązkowe). Logika w `PaymentReceiptService`; tu tylko
 * uprawnienia, nonce i formularze. Uprawnienie: `manage_woocommerce` (kierownik sklepu) lub `manage_options`.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Domain\InstallmentSchedule;
use Pracownia\Portal\Installments\PaymentPlanService;
use Pracownia\Portal\Installments\PlanCancellation;
use Pracownia\Portal\Installments\PaymentReceiptService;
use Pracownia\Portal\Installments\PlanMailer;

final class InstallmentPayments {

	private const SLUG     = 'psz-raty-wplaty';
	private const REC      = 'psz_record_receipt';
	private const REV      = 'psz_reverse_receipt';
	private const CAN      = 'psz_cancel_plan';
	private const REF      = 'psz_refund_done';
	private const STATUSES = array( 'reserved' => 'zarezerwowany', 'active' => 'aktywny', 'overdue' => 'zaległy', 'paid' => 'spłacony', 'cancelled' => 'anulowany', 'cancelling' => 'anulowanie w toku' );

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_' . self::REC, array( self::class, 'handleRecord' ) );
		add_action( 'admin_post_' . self::REV, array( self::class, 'handleReverse' ) );
		add_action( 'admin_post_' . self::CAN, array( self::class, 'handleCancel' ) );
		add_action( 'admin_post_' . self::REF, array( self::class, 'handleRefundDone' ) );
	}

	public static function menu(): void {
		add_menu_page( 'Raty – wpłaty', 'Raty – wpłaty', self::cap(), self::SLUG, array( self::class, 'render' ), 'dashicons-money-alt', 58 );
	}

	private static function cap(): string {
		return current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
	}

	/** „PSZ-12-R2”, „psz-12” albo „12” → 12. */
	public static function parsePlan( string $text ): ?int {
		if ( 1 === preg_match( '/^\s*(?:PSZ-)?([0-9]{1,10})(?:-R[0-9]{1,3})?\s*$/i', $text, $m ) && (int) $m[1] > 0 ) {
			return (int) $m[1];
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $in pola formularza
	 * @return array{status:string,receipt_id?:int,allocated_minor?:int,unallocated_minor?:int,plan_status?:string,fields?:list<string>}
	 */
	public static function record( array $in, int $operatorId ): array {
		$plan   = self::parsePlan( (string) ( $in['plan'] ?? '' ) );
		$amount = InstallmentSchedule::minor( (string) ( $in['amount'] ?? '' ) );
		$bad    = array();
		if ( null === $plan ) {
			$bad[] = 'plan';
		}
		if ( null === $amount || $amount < 1 ) {
			$bad[] = 'amount';
		}
		if ( array() !== $bad ) {
			return array( 'status' => PaymentReceiptService::INVALID, 'fields' => $bad );
		}
		return PaymentReceiptService::record(
			array(
				'plan_id'           => (int) $plan,
				'bank_operation_id' => (string) ( $in['bank_operation_id'] ?? '' ),
				'amount_minor'      => (int) $amount,
				'booked_on'         => (string) ( $in['booked_on'] ?? '' ),
				'reference'         => (string) ( $in['reference'] ?? '' ),
				'operator_id'       => $operatorId,
			)
		);
	}

	public static function handleRecord(): void {
		self::guard( self::REC );
		$raw = isset( $_POST['psz'] ) && is_array( $_POST['psz'] ) ? wp_unslash( $_POST['psz'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$res = self::record( $raw, get_current_user_id() );
		self::back( $res['status'], isset( $res['fields'] ) ? implode( ',', $res['fields'] ) : '' );
	}

	public static function handleReverse(): void {
		self::guard( self::REV );
		$id     = isset( $_POST['receipt_id'] ) ? (int) $_POST['receipt_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$reason = isset( $_POST['reason'] ) ? (string) wp_unslash( $_POST['reason'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$res    = PaymentReceiptService::reverse( $id, $reason, get_current_user_id() );
		self::back( $res['status'], isset( $res['fields'] ) ? implode( ',', $res['fields'] ) : '' );
	}

	public static function handleCancel(): void {
		self::guard( self::CAN );
		$id     = isset( $_POST['plan_id'] ) ? (int) $_POST['plan_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$reason = isset( $_POST['reason'] ) ? (string) wp_unslash( $_POST['reason'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$res    = PlanCancellation::cancel( $id, $reason, get_current_user_id() );
		self::back( 'cancel_' . $res['status'], 'reason' );
	}

	public static function handleRefundDone(): void {
		self::guard( self::REF );
		$id = isset( $_POST['plan_id'] ) ? (int) $_POST['plan_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::back( PlanCancellation::markRefundDone( $id ) ? 'refund_done' : 'refund_none', '' );
	}

	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', 403 );
		}
		check_admin_referer( $action );
	}

	private static function back( string $status, string $fields ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'psz_res' => $status, 'psz_f' => rawurlencode( $fields ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function message( string $status, string $fields ): array {
		$ok = array(
			'refund_done' => 'Zwrot oznaczony jako rozliczony.',
			'cancel_' . PlanCancellation::CANCELLED => 'Plan anulowany, miejsce zwolnione.',
			'cancel_' . PlanCancellation::REPLAY    => 'Ten plan jest już anulowany (bez zmian).',
			PaymentReceiptService::RECORDED => 'Wpłata zaksięgowana.',
			PaymentReceiptService::REPLAY   => 'Ta operacja jest już zaksięgowana (bez zmian).',
			PaymentReceiptService::REVERSED => 'Wpływ odwrócony.',
		);
		if ( isset( $ok[ $status ] ) ) {
			return array( 'success', $ok[ $status ] );
		}
		$err = array(
			'refund_none' => 'Brak otwartego zadania zwrotu dla tego planu.',
			'cancel_' . PlanCancellation::INVALID           => 'Podaj uzasadnienie anulowania (min. 5 znaków).',
			'cancel_' . PlanCancellation::NO_PLAN           => 'Nie ma takiego planu.',
			'cancel_' . PlanCancellation::NOT_CANCELLABLE   => 'Plan w pełni spłacony nie jest anulowany tą ścieżką.',
			'cancel_' . PlanCancellation::SEAT_NOT_RELEASED => 'Nie udało się zwolnić miejsca; nic nie zmieniono. Spróbuj ponownie.',
			'cancel_' . PlanCancellation::BUSY              => 'Plan jest właśnie przetwarzany. Spróbuj ponownie.',
			'cancel_' . PlanCancellation::FAILED            => 'Nie udało się anulować planu. Spróbuj ponownie.',
			PaymentReceiptService::INVALID            => 'Sprawdź pola: ' . $fields . '.',
			PaymentReceiptService::NO_PLAN            => 'Nie ma takiego planu.',
			PaymentReceiptService::PLAN_CANCELLED     => 'Plan jest anulowany — wpłaty nie księgujemy (sprawa zwrotu poza tym ekranem).',
			PaymentReceiptService::DUPLICATE_CONFLICT => 'Ten identyfikator operacji bankowej jest już użyty z inną kwotą lub planem.',
			PaymentReceiptService::NOT_FOUND          => 'Nie ma takiego wpływu.',
			PaymentReceiptService::BUSY               => 'Plan jest właśnie przetwarzany. Spróbuj ponownie.',
			PaymentReceiptService::FAILED             => 'Nie udało się zapisać. Spróbuj ponownie.',
		);
		return array( 'error', $err[ $status ] ?? 'Nieznany wynik.' );
	}

	public static function render(): void {
		global $wpdb;
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>Raty – wpłaty</h1>';
		if ( isset( $_GET['psz_res'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			[ $cls, $txt ] = self::message( sanitize_key( (string) $_GET['psz_res'] ), isset( $_GET['psz_f'] ) ? sanitize_text_field( rawurldecode( (string) wp_unslash( $_GET['psz_f'] ) ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-' . esc_attr( $cls ) . '"><p>' . esc_html( $txt ) . '</p></div>';
		}

		echo '<h2>Zaksięguj wpłatę</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::REC ) . '">';
		wp_nonce_field( self::REC );
		echo '<table class="form-table"><tbody>';
		echo '<tr><th><label for="psz-plan">Plan lub tytuł przelewu</label></th><td><input id="psz-plan" name="psz[plan]" class="regular-text" placeholder="PSZ-12-R1" required></td></tr>';
		echo '<tr><th><label for="psz-amount">Kwota</label></th><td><input id="psz-amount" name="psz[amount]" placeholder="400,00" required></td></tr>';
		echo '<tr><th><label for="psz-date">Data księgowania</label></th><td><input id="psz-date" type="date" name="psz[booked_on]" required></td></tr>';
		echo '<tr><th><label for="psz-op">Identyfikator operacji bankowej</label></th><td><input id="psz-op" name="psz[bank_operation_id]" class="regular-text" required><p class="description">Unikalny numer operacji z wyciągu. Drugie wprowadzenie tej samej operacji niczego nie zmienia.</p></td></tr>';
		echo '<tr><th><label for="psz-ref">Tytuł z wyciągu</label></th><td><input id="psz-ref" name="psz[reference]" class="regular-text"></td></tr>';
		echo '</tbody></table>';
		submit_button( 'Zaksięguj' );
		echo '</form>';

		$plans = (array) $wpdb->get_results( "SELECT p.id, p.status, p.total_minor, p.currency, p.first_payment_due_at, r.participant_first_name AS fn, r.participant_last_name AS ln, r.participant_email AS em, r.status AS rstatus FROM {$wpdb->prefix}psz_payment_plans p JOIN {$wpdb->prefix}psz_registrations r ON r.id = p.registration_id WHERE p.status IN ('reserved','active','overdue','cancelling') ORDER BY p.first_payment_due_at ASC LIMIT 200", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$refunds = (array) $wpdb->get_results( "SELECT e.entity_id AS plan_id, e.payload, r.participant_first_name AS fn, r.participant_last_name AS ln, p.currency, (SELECT COALESCE(SUM(c.amount_minor), 0) FROM {$wpdb->prefix}psz_payment_receipts c WHERE c.plan_id = p.id AND c.status <> 'reversed') AS balance FROM {$wpdb->prefix}psz_events e JOIN {$wpdb->prefix}psz_payment_plans p ON p.id = e.entity_id JOIN {$wpdb->prefix}psz_registrations r ON r.id = p.registration_id WHERE e.entity_type = 'payment_plan' AND e.event_type = 'installment_refund_due' AND e.status = 'needs_reconciliation' ORDER BY e.id LIMIT 100", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( array() !== $refunds ) {
			echo '<h2>Do zwrotu po anulowaniu</h2><table class="widefat striped" style="max-width:760px"><thead><tr><th>Plan</th><th>Uczestnik</th><th>Saldo wpłat (bieżące)</th><th></th></tr></thead><tbody>';
			foreach ( $refunds as $f ) {
				echo '<tr><td>' . (int) $f['plan_id'] . '</td><td>' . esc_html( $f['fn'] . ' ' . $f['ln'] ) . '</td><td>' . esc_html( PlanMailer::money( (int) $f['balance'], (string) $f['currency'] ) ) . '</td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::REF ) . '"><input type="hidden" name="plan_id" value="' . (int) $f['plan_id'] . '">';
				wp_nonce_field( self::REF, '_wpnonce', false );
				echo '<button class="button">Zwrot wykonany</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h2>Otwarte plany</h2>';
		if ( array() === $plans ) {
			echo '<p>Brak otwartych planów.</p>';
		}
		foreach ( $plans as $p ) {
			$pid  = (int) $p['id'];
			$cur  = (string) $p['currency'];
			$inst = (array) $wpdb->get_results( $wpdb->prepare( "SELECT i.installment_number AS n, i.amount_minor, i.due_date, i.status, COALESCE(SUM(CASE WHEN a.status = 'active' THEN a.amount_minor END), 0) AS paid FROM {$wpdb->prefix}psz_payment_installments i LEFT JOIN {$wpdb->prefix}psz_payment_allocations a ON a.installment_id = i.id WHERE i.plan_id = %d GROUP BY i.id, i.installment_number, i.amount_minor, i.due_date, i.status ORDER BY i.installment_number", $pid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			echo '<h3>' . esc_html( 'Plan ' . $pid . ' — ' . $p['fn'] . ' ' . $p['ln'] . ' (' . $p['em'] . ')' ) . '</h3>';
			echo '<p>Stan planu: <strong>' . esc_html( self::STATUSES[ $p['status'] ] ?? (string) $p['status'] ) . '</strong>, zapis: ' . esc_html( (string) $p['rstatus'] ) . ', suma ' . esc_html( PlanMailer::money( (int) $p['total_minor'], $cur ) ) . ( 'reserved' === $p['status'] ? ', pierwsza wpłata do ' . esc_html( (string) $p['first_payment_due_at'] ) . ' UTC' : '' ) . '.</p>';
			echo '<table class="widefat striped" style="max-width:760px"><thead><tr><th>Rata</th><th>Tytuł</th><th>Termin</th><th>Należne</th><th>Wpłacone</th><th>Stan</th></tr></thead><tbody>';
			foreach ( $inst as $i ) {
				echo '<tr><td>' . (int) $i['n'] . '</td><td>' . esc_html( PaymentPlanService::transferTitle( $pid, (int) $i['n'] ) ) . '</td><td>' . esc_html( 1 === (int) $i['n'] ? 'do ' . wp_date( 'Y-m-d', (int) strtotime( (string) $p['first_payment_due_at'] . ' UTC' ) ) : (string) $i['due_date'] ) . '</td><td>' . esc_html( PlanMailer::money( (int) $i['amount_minor'], $cur ) ) . '</td><td>' . esc_html( PlanMailer::money( (int) $i['paid'], $cur ) ) . '</td><td>' . esc_html( (string) $i['status'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:8px 0 16px"><input type="hidden" name="action" value="' . esc_attr( self::CAN ) . '"><input type="hidden" name="plan_id" value="' . $pid . '">';
			wp_nonce_field( self::CAN, '_wpnonce', false );
			echo '<input name="reason" placeholder="Powód anulowania (min. 5 znaków)" required minlength="5" maxlength="500" class="regular-text"> <button class="button" onclick="return confirm(\'Anulować plan i zwolnić miejsce?\');">Anuluj plan</button></form>';
		}

		$per    = 50;
		$page   = isset( $_GET['psz_page'] ) ? max( 1, (int) $_GET['psz_page'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$q      = isset( $_GET['psz_q'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['psz_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$planQ  = self::parsePlan( $q );
		$where  = '';
		if ( '' !== $q ) {
			$where = $wpdb->prepare( 'WHERE bank_operation_id LIKE %s OR payment_reference LIKE %s OR plan_id = %d', '%' . $wpdb->esc_like( $q ) . '%', '%' . $wpdb->esc_like( $q ) . '%', (int) $planQ );
		}
		$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_payment_receipts {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$receipts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, plan_id, bank_operation_id, payment_reference, amount_minor, currency, booked_on, status, reverse_reason FROM {$wpdb->prefix}psz_payment_receipts {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $per, ( $page - 1 ) * $per ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		echo '<h2>Wpływy</h2><form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input name="psz_q" value="' . esc_attr( $q ) . '" placeholder="Plan, operacja lub tytuł"> <button class="button">Szukaj</button></form>';
		if ( array() === $receipts ) {
			echo '<p>Brak wpływów.</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>Data</th><th>Plan</th><th>Operacja</th><th>Kwota</th><th>Stan</th><th>Korekta</th></tr></thead><tbody>';
			foreach ( $receipts as $r ) {
				echo '<tr><td>' . esc_html( (string) $r['booked_on'] ) . '</td><td>' . (int) $r['plan_id'] . '</td><td>' . esc_html( (string) $r['bank_operation_id'] ) . '</td><td>' . esc_html( PlanMailer::money( (int) $r['amount_minor'], (string) $r['currency'] ) ) . '</td><td>' . esc_html( (string) $r['status'] ) . '</td><td>';
				if ( 'reversed' === $r['status'] ) {
					echo esc_html( (string) $r['reverse_reason'] );
				} else {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::REV ) . '"><input type="hidden" name="receipt_id" value="' . (int) $r['id'] . '">';
					wp_nonce_field( self::REV, '_wpnonce', false );
					echo '<input name="reason" placeholder="Uzasadnienie (min. 5 znaków)" required minlength="5" maxlength="500"> <button class="button">Odwróć</button></form>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			$links = paginate_links( array( 'base' => add_query_arg( array( 'page' => self::SLUG, 'psz_q' => $q, 'psz_page' => '%#%' ), admin_url( 'admin.php' ) ), 'format' => '', 'current' => $page, 'total' => max( 1, (int) ceil( $total / $per ) ) ) );
			if ( is_string( $links ) && '' !== $links ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
			}
		}
		echo '</div>';
	}
}
