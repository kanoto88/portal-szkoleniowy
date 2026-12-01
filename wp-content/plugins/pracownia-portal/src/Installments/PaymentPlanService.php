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
	public const SCHEDULE_CHANGED = 'schedule_changed';

	/** Ile równocześnie oczekujących wniosków może mieć jeden płatnik (znormalizowany e-mail) w terminie. */
	public const PAYER_ACTIVE_LIMIT = 3;

	/** Zapis bez planu starszy niż tyle sekund to porzucona operacja (np. przerwany proces): miejsce wraca do puli. */
	public const ORPHAN_AFTER = 120;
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
	 * Skrót tego, co klient akceptuje: kwoty, terminy, liczba dni na pierwszą wpłatę, cena i rachunek.
	 * Formularz niesie go ukrytym polem; zmiana konfiguracji między otwarciem a wysłaniem wymaga ponownej akceptacji.
	 *
	 * @param array<string,mixed> $e EventData::load
	 */
	public static function digest( array $e ): string {
		$f = $e['fields'];
		return substr( hash_hmac( 'sha256', (string) wp_json_encode( array( $f['installment_schedule_template'] ?? null, (string) $e['price'], (int) ( $f['installment_reservation_business_days'] ?? 0 ), InstallmentOptions::bank() ) ), wp_salt( 'auth' ) ), 0, 24 );
	}

	/**
	 * @param array<string,string> $clean  pola z InstallmentRequestValidator
	 * @param string               $digest skrót harmonogramu pokazanego w formularzu (`digest()`)
	 * @return array{status:string,plan_id:?int,errors:array<string,string>}
	 */
	public static function submit( int $eventId, string $requestKey, array $clean, string $digest, ?DateTimeImmutable $now = null ): array {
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
			$e     = EventData::load( $eventId );
			if ( null === $e ) {
				return $fail( self::CLOSED );
			}
			$productId = (int) $e['product_id'];
			$service   = ServiceFactory::create( static fn( int $id ): int => $productId );
			self::reapOrphans( $eventId, $service, $now );

			// Ponowienie identycznego wysłania zwraca wcześniejszy wynik; po przerwanym procesie (miejsce bez planu)
			// kończy zapis planu zamiast zostawiać zawieszone miejsce.
			$prior = (int) $wpdb->get_var( $wpdb->prepare( "SELECT r.id FROM {$wpdb->prefix}psz_seat_cycles c JOIN {$wpdb->prefix}psz_registrations r ON r.id = c.registration_id WHERE c.stock_operation_key = %s", $opKey ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $prior > 0 ) {
				$planId = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}psz_payment_plans WHERE registration_id = %d", $prior ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $planId > 0 ) {
					return array( 'status' => self::REPLAY, 'plan_id' => $planId, 'errors' => array() );
				}
				$status = (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_registrations WHERE id = %d", $prior ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( RegistrationStatus::INSTALLMENT_REQUESTED !== $status ) {
					return $fail( self::FAILED );
				}
				// Odzyskiwanie tylko, gdy zapis nadal trzyma miejsce; po zwolnieniu (cykl zamknięty) nie wolno tworzyć planu.
				$owned = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_seat_cycles WHERE registration_id = %d AND released_at IS NULL AND active_registration_id IS NOT NULL", $prior ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $owned < 1 ) {
					$wpdb->update( $wpdb->prefix . 'psz_registrations', array( 'status' => RegistrationStatus::CANCELLED, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $prior ) );
					return $fail( self::FAILED );
				}
				$recovered = self::planForRegistration( $prior, $eventId, $e, $clean, $digest, $now );
				return null === $recovered ? $fail( self::FAILED ) : array( 'status' => self::CREATED, 'plan_id' => $recovered, 'errors' => array() );
			}

			if ( null !== self::closedReason( $e, $now ) ) {
				return $fail( self::CLOSED );
			}
			if ( ! hash_equals( self::digest( $e ), $digest ) ) {
				return $fail( self::SCHEDULE_CHANGED ); // klient zaakceptował inny harmonogram niż obowiązujący
			}
			$f = $e['fields'];

			$email  = $clean['email'];
			$active = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_registrations WHERE event_id = %d AND participant_email = %s AND status = %s", $eventId, $email, RegistrationStatus::INSTALLMENT_REQUESTED ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $active > 0 ) {
				return $fail( self::ACTIVE_EXISTS );
			}
			// Limit na płatnika (znormalizowany e-mail): jeden płatnik nie zajmie całej puli.
			$payerActive = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_installment_payers y JOIN {$wpdb->prefix}psz_payment_plans p ON p.id = y.plan_id JOIN {$wpdb->prefix}psz_registrations r ON r.id = p.registration_id WHERE p.event_id = %d AND r.status = %s AND y.email = %s", $eventId, RegistrationStatus::INSTALLMENT_REQUESTED, $clean['payer_email'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $payerActive >= self::PAYER_ACTIVE_LIMIT ) {
				return $fail( self::ACTIVE_EXISTS );
			}
			$pool = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_registrations WHERE event_id = %d AND status = %s", $eventId, RegistrationStatus::INSTALLMENT_REQUESTED ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $pool >= (int) ( $f['installment_reservation_cap_count'] ?? 0 ) ) {
				return $fail( self::POOL_FULL );
			}

			$prep = self::prepare( $e, $now );
			if ( null === $prep ) {
				return $fail( self::CLOSED ); // konfiguracja niekompletna: fail-closed
			}
			$seat = $service->acquire(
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
					'price_snapshot'         => number_format( $prep['total'] / 100, 2, '.', '' ),
					'currency_snapshot'      => $prep['currency'],
				)
			);
			if ( SeatResult::UNAVAILABLE === $seat->status ) {
				return $fail( self::NO_SEAT );
			}
			if ( SeatResult::DONE !== $seat->status || null === $seat->registrationId ) {
				return $fail( self::FAILED );
			}

			try {
				$planId = self::createPlan( (int) $seat->registrationId, $eventId, $prep['total'], $prep['currency'], $prep['first_due'], $prep['schedule'], $clean, $now );
			} catch ( Throwable $ex ) {
				// Plan nie powstał: zwalniamy miejsce i oznaczamy zapis jako anulowany, żeby nic nie wisiało.
				// Gdy proces zostanie przerwany przed tym miejscem, odzyskuje ponowienie z tym samym kluczem
				// albo `reapOrphans` przy kolejnym wniosku.
				self::abandon( (int) $seat->registrationId, $service, $opKey, 'plan_creation_failed' );
				return $fail( self::FAILED );
			}
			return array( 'status' => self::CREATED, 'plan_id' => $planId, 'errors' => array() );
		} finally {
			$lock->release( $eventId );
		}
	}

	/**
	 * Kwota, waluta, termin pierwszej wpłaty i migawka rat z bieżącej konfiguracji; null, gdy konfiguracja niekompletna.
	 *
	 * @param array<string,mixed> $e
	 * @return array{total:int,currency:string,first_due:DateTimeImmutable,schedule:list<array{number:int,amount_minor:int,due_date:string}>}|null
	 */
	private static function prepare( array $e, DateTimeImmutable $now ): ?array {
		$f     = $e['fields'];
		$tz    = wp_timezone();
		$first = self::firstSessionUtc( (int) $e['id'] );
		if ( ! ( $f['installment_request_closes_at'] ?? null ) instanceof DateTimeImmutable || null === $first ) {
			return null;
		}
		$w     = InstallmentWindow::compute( $now, $f['installment_request_closes_at'], $first, (int) ( $f['installment_reservation_business_days'] ?? 0 ), InstallmentOptions::holidays(), $tz );
		$total = InstallmentSchedule::minor( (string) $e['price'] );
		if ( InstallmentWindow::OK !== $w['status'] || null === $total || '' === InstallmentOptions::bank() || array() !== InstallmentSchedule::validate( $f['installment_schedule_template'] ?? null, $total ) ) {
			return null;
		}
		$sched = InstallmentSchedule::snapshot( (array) $f['installment_schedule_template'], $w['first_payment_due_at'], $tz );
		if ( null === $sched ) {
			return null;
		}
		return array(
			'total'     => $total,
			'currency'  => function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'PLN',
			'first_due' => $w['first_payment_due_at'],
			'schedule'  => $sched,
		);
	}

	/** Dokańcza plan dla zapisu, któremu przerwany proces zostawił zajęte miejsce bez planu. @param array<string,mixed> $e @param array<string,string> $clean */
	private static function planForRegistration( int $registrationId, int $eventId, array $e, array $clean, string $digest, DateTimeImmutable $now ): ?int {
		if ( ! hash_equals( self::digest( $e ), $digest ) ) {
			return null;
		}
		$prep = self::prepare( $e, $now );
		if ( null === $prep ) {
			return null;
		}
		try {
			return self::createPlan( $registrationId, $eventId, $prep['total'], $prep['currency'], $prep['first_due'], $prep['schedule'], $clean, $now );
		} catch ( Throwable $ex ) {
			return null;
		}
	}

	/** Zwalnia miejsca zapisów ratalnych bez planu, starszych niż ORPHAN_AFTER (przerwany proces między zajęciem miejsca a planem). */
	private static function reapOrphans( int $eventId, \Pracownia\Portal\Seat\DomainStockService $service, DateTimeImmutable $now ): void {
		global $wpdb;
		$before = $now->setTimezone( new DateTimeZone( 'UTC' ) )->modify( '-' . self::ORPHAN_AFTER . ' seconds' )->format( 'Y-m-d H:i:s' );
		$ids    = $wpdb->get_col( $wpdb->prepare( "SELECT r.id FROM {$wpdb->prefix}psz_registrations r LEFT JOIN {$wpdb->prefix}psz_payment_plans p ON p.registration_id = r.id WHERE r.event_id = %d AND r.status = %s AND r.source = %s AND p.id IS NULL AND r.created_at < %s", $eventId, RegistrationStatus::INSTALLMENT_REQUESTED, RegistrationSource::INSTALLMENT, $before ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $ids as $id ) {
			self::abandon( (int) $id, $service, 'orphan:' . (int) $id, 'plan_missing' );
		}
	}

	/**
	 * Zwalnia miejsce i dopiero po potwierdzonym zwolnieniu anuluje zapis. Przy błędzie zapis zostaje
	 * `installment_requested`, więc kolejne wejście pod blokadą ponowi zwolnienie (ten sam klucz jest idempotentny).
	 */
	private static function abandon( int $registrationId, \Pracownia\Portal\Seat\DomainStockService $service, string $key, string $reason ): bool {
		global $wpdb;
		$res = $service->release( $registrationId, 'release:' . $key, $reason );
		if ( ! in_array( $res->status, array( SeatResult::DONE, SeatResult::REPLAYED, SeatResult::NOT_OWNED ), true ) ) {
			return false;
		}
		$wpdb->update( $wpdb->prefix . 'psz_registrations', array( 'status' => RegistrationStatus::CANCELLED, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $registrationId ) );
		return true;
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
