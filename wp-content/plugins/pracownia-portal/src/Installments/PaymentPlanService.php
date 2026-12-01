<?php
/**
 * Wniosek ratalny: zapis `installment_requested`, plan `reserved`, raty i płatnik, z miejscem `domain`.
 * Punkt 2 §16.2, Punkt 3 §12.4. Wszystkie sprawdzenia (duplikat, limit puli, dostępność) wykonuje się pod blokadą
 * terminu, a zajęcie miejsca idzie przez DomainStockService (blokada jest zagnieżdżalna w jednym połączeniu).
 *
 * Rezerwacja NIE wygasa (decyzja właściciela, 1 grudnia 2026): termin pierwszej wpłaty tylko alarmuje Finanse.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Installments;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Domain\InstallmentRequestValidator;
use Pracownia\Portal\Domain\InstallmentSchedule;
use Pracownia\Portal\Domain\InstallmentWindow;
use Pracownia\Portal\Domain\RegistrationSource;
use Pracownia\Portal\Domain\RegistrationStatus;
use Pracownia\Portal\Domain\TrainingRules;
use Pracownia\Portal\Seat\SeatResult;
use Pracownia\Portal\Seat\Wp\MysqlEventLock;
use Pracownia\Portal\Seat\Wp\ServiceFactory;
use Pracownia\Portal\View\EventData;
use Throwable;

final class PaymentPlanService {

	public const CREATED      = 'created';
	public const REPLAY       = 'replay';
	public const INVALID      = 'invalid';
	public const CLOSED       = 'closed';
	public const POOL_FULL    = 'pool_full';
	public const ACTIVE_EXISTS = 'active_exists';
	public const NO_SEAT      = 'no_seat';
	public const BUSY         = 'busy';
	public const FAILED       = 'failed';

	public const TERMS_VERSION = '1';

	/**
	 * Warunki, dla których formularz jest dostępny. null = dostępny; inaczej kod powodu.
	 *
	 * @param array<string,mixed> $e EventData::load
	 */
	public static function closedReason( array $e, DateTimeImmutable $now ): ?string {
		$f = $e['fields'];
		if ( empty( $f['installments_enabled'] ) || ! TrainingRules::installmentsAllowed( 'scheduled', (string) get_post_meta( (int) $e['training_id'], Fields::PREFIX . 'schedule_kind', true ) ) ) {
			return 'disabled';
		}
		if ( ! $e['can_buy'] ) {
			return 'unavailable';
		}
		$closes = $f['installment_request_closes_at'] ?? null;
		$first  = self::firstSessionUtc( (int) $e['id'] );
		if ( ! $closes instanceof DateTimeImmutable || null === $first || null === InstallmentSchedule::minor( (string) $e['price'] ) ) {
			return 'unavailable';
		}
		$w = InstallmentWindow::compute( $now, $closes, $first, (int) ( $f['installment_reservation_business_days'] ?? 0 ), InstallmentOptions::holidays(), wp_timezone() );
		return InstallmentWindow::OK === $w['status'] ? null : 'closed';
	}

	/**
	 * @param array<string,string> $clean pola z InstallmentRequestValidator
	 * @return array{status:string,plan_id:?int,errors:array<string,string>}
	 */
	public static function submit( int $eventId, string $requestKey, array $clean, ?DateTimeImmutable $now = null ): array {
		global $wpdb;
		$now ??= new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$fail  = static fn( string $status, array $errors = array() ): array => array( 'status' => $status, 'plan_id' => null, 'errors' => $errors );

		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $requestKey ) ) {
			return $fail( self::INVALID, array( 'request_key' => 'invalid' ) );
		}
		$opKey = 'installment:' . $eventId . ':' . $requestKey;

		$lock = new MysqlEventLock( 5 );
		if ( ! $lock->acquire( $eventId ) ) {
			return $fail( self::BUSY );
		}
		try {
			// Ponowienie identycznego wysłania zwraca wcześniejszy wynik.
			$prior = (int) $wpdb->get_var( $wpdb->prepare( "SELECT r.id FROM {$wpdb->prefix}psz_seat_cycles c JOIN {$wpdb->prefix}psz_registrations r ON r.id = c.registration_id WHERE c.stock_operation_key = %s", $opKey ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $prior > 0 ) {
				$planId = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}psz_payment_plans WHERE registration_id = %d", $prior ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				return array( 'status' => $planId > 0 ? self::REPLAY : self::FAILED, 'plan_id' => $planId > 0 ? $planId : null, 'errors' => array() );
			}

			$e = EventData::load( $eventId );
			if ( null === $e || null !== self::closedReason( $e, $now ) ) {
				return $fail( self::CLOSED );
			}
			$f = $e['fields'];

			$email = $clean['email'];
			$active = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_registrations WHERE event_id = %d AND participant_email = %s AND status = %s", $eventId, $email, RegistrationStatus::INSTALLMENT_REQUESTED ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $active > 0 ) {
				return $fail( self::ACTIVE_EXISTS );
			}
			$pool = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_registrations WHERE event_id = %d AND status = %s", $eventId, RegistrationStatus::INSTALLMENT_REQUESTED ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $pool >= (int) ( $f['installment_reservation_cap_count'] ?? 0 ) ) {
				return $fail( self::POOL_FULL );
			}

			$tz     = wp_timezone();
			$closes = $f['installment_request_closes_at'];
			$first  = self::firstSessionUtc( $eventId );
			$w      = InstallmentWindow::compute( $now, $closes, $first, (int) $f['installment_reservation_business_days'], InstallmentOptions::holidays(), $tz );
			$sched  = InstallmentSchedule::snapshot( (array) $f['installment_schedule_template'], $w['first_payment_due_at'], $tz );
			$total  = InstallmentSchedule::minor( (string) $e['price'] );
			if ( null === $sched || null === $total || '' === InstallmentOptions::bank() || array() !== InstallmentSchedule::validate( $f['installment_schedule_template'], $total ) ) {
				return $fail( self::CLOSED ); // konfiguracja niekompletna: fail-closed
			}

			$productId = (int) $e['product_id'];
			$service   = ServiceFactory::create( static fn( int $id ): int => $productId );
			$currency  = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'PLN';
			$seat      = $service->acquire(
				$eventId,
				$opKey,
				array(
					'training_id'            => (int) $e['training_id'],
					'participant_first_name' => $clean['first_name'],
					'participant_last_name'  => $clean['last_name'],
					'participant_email'      => $email,
					'participant_phone'      => '' === $clean['phone'] ? null : $clean['phone'],
					'status'                 => RegistrationStatus::INSTALLMENT_REQUESTED,
					'source'                 => RegistrationSource::INSTALLMENT,
					'price_snapshot'         => number_format( $total / 100, 2, '.', '' ),
					'currency_snapshot'      => $currency,
				)
			);
			if ( SeatResult::UNAVAILABLE === $seat->status ) {
				return $fail( self::NO_SEAT );
			}
			if ( SeatResult::DONE !== $seat->status || null === $seat->registrationId ) {
				return $fail( self::FAILED );
			}

			try {
				$planId = self::createPlan( (int) $seat->registrationId, $eventId, $total, $currency, $w['first_payment_due_at'], $sched, $clean, $now );
			} catch ( Throwable $ex ) {
				// Plan nie powstał: zwalniamy miejsce i oznaczamy zapis jako anulowany, żeby nic nie wisiało.
				$service->release( (int) $seat->registrationId, 'release:' . $opKey, 'plan_creation_failed' );
				$wpdb->update( $wpdb->prefix . 'psz_registrations', array( 'status' => RegistrationStatus::CANCELLED, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $seat->registrationId ) );
				return $fail( self::FAILED );
			}
			return array( 'status' => self::CREATED, 'plan_id' => $planId, 'errors' => array() );
		} finally {
			$lock->release( $eventId );
		}
	}

	/** @param list<array{number:int,amount_minor:int,due_date:string}> $sched @param array<string,string> $clean */
	private static function createPlan( int $registrationId, int $eventId, int $total, string $currency, DateTimeImmutable $firstDue, array $sched, array $clean, DateTimeImmutable $now ): int {
		global $wpdb;
		$p   = $wpdb->prefix;
		$utc = static fn( DateTimeImmutable $d ): string => $d->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$ts  = $utc( $now );

		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new \RuntimeException( 'transaction' );
		}
		try {
			$ok = $wpdb->insert(
				$p . 'psz_payment_plans',
				array(
					'registration_id'       => $registrationId,
					'event_id'              => $eventId,
					'total_minor'           => $total,
					'currency'              => $currency,
					'status'                => 'reserved',
					'first_payment_due_at'  => $utc( $firstDue ),
					'accepted_at'           => $ts,
					'schedule_snapshot'     => (string) wp_json_encode( $sched ),
					'bank_account_snapshot' => InstallmentOptions::bank(),
					'terms_version'         => self::TERMS_VERSION,
					'created_at'            => $ts,
					'updated_at'            => $ts,
				)
			);
			if ( false === $ok ) {
				throw new \RuntimeException( 'plan: ' . $wpdb->last_error );
			}
			$planId = (int) $wpdb->insert_id;
			foreach ( $sched as $row ) {
				$ok = $wpdb->insert(
					$p . 'psz_payment_installments',
					array( 'plan_id' => $planId, 'installment_number' => $row['number'], 'amount_minor' => $row['amount_minor'], 'due_date' => $row['due_date'], 'status' => 'scheduled', 'created_at' => $ts, 'updated_at' => $ts )
				);
				if ( false === $ok ) {
					throw new \RuntimeException( 'installment: ' . $wpdb->last_error );
				}
			}
			$ok = $wpdb->insert(
				$p . 'psz_installment_payers',
				array(
					'plan_id'         => $planId,
					'payer_type'      => $clean['payer_type'],
					'display_name'    => $clean['payer_name'],
					'billing_address' => $clean['payer_address'],
					'tax_id'          => '' === $clean['payer_tax_id'] ? null : $clean['payer_tax_id'],
					'email'           => $clean['payer_email'],
					'created_at'      => $ts,
				)
			);
			if ( false === $ok ) {
				throw new \RuntimeException( 'payer: ' . $wpdb->last_error );
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new \RuntimeException( 'commit' );
			}
			return $planId;
		} catch ( Throwable $ex ) {
			$wpdb->query( 'ROLLBACK' );
			throw $ex;
		}
	}

	private static function firstSessionUtc( int $eventId ): ?DateTimeImmutable {
		global $wpdb;
		$min = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(starts_at_utc) FROM {$wpdb->prefix}psz_sessions WHERE event_id = %d AND session_status = 'scheduled'", $eventId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $min ? new DateTimeImmutable( (string) $min, new DateTimeZone( 'UTC' ) ) : null;
	}

	/**
	 * Plan z ratami i płatnikiem do widoku wyniku i e-maila.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function load( int $planId ): ?array {
		global $wpdb;
		$plan = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $planId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $plan ) ) {
			return null;
		}
		$plan['installments'] = (array) $wpdb->get_results( $wpdb->prepare( "SELECT installment_number, amount_minor, due_date, status FROM {$wpdb->prefix}psz_payment_installments WHERE plan_id = %d ORDER BY installment_number", $planId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$plan['payer']        = $wpdb->get_row( $wpdb->prepare( "SELECT payer_type, display_name, email FROM {$wpdb->prefix}psz_installment_payers WHERE plan_id = %d", $planId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$plan['registration'] = $wpdb->get_row( $wpdb->prepare( "SELECT participant_first_name, participant_last_name, participant_email, event_id FROM {$wpdb->prefix}psz_registrations WHERE id = %d", (int) $plan['registration_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $plan;
	}

	/** Tytuł przelewu: jednoznaczny identyfikator wpłaty (plan + numer raty). */
	public static function transferTitle( int $planId, int $installmentNumber ): string {
		return sprintf( 'PSZ-%d-R%d', $planId, $installmentNumber );
	}

	/** Klucz dostępu do strony potwierdzenia (bez logowania): HMAC identyfikatora planu. */
	public static function accessKey( int $planId ): string {
		return substr( hash_hmac( 'sha256', 'psz-plan:' . $planId, wp_salt( 'auth' ) ), 0, 24 );
	}
}
