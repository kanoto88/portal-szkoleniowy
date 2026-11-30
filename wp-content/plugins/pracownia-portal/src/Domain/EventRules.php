<?php
/**
 * Walidacja terminu `psz_event` i jego sesji. Punkt 2 §6, §8.
 *
 * Czysta logika: dane wejściowe to tablice, zwrot to mapa pole => kod błędu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;

final class EventRules {

	public const DOMAIN_STATUSES  = array( 'normal', 'postponed', 'cancelled' );
	public const SESSION_STATUSES = array( 'scheduled', 'cancelled' );

	/**
	 * @param array<string,mixed>            $training pola szkolenia terminu (delivery_model, schedule_kind)
	 * @param array<string,mixed>            $event    pola terminu; daty jako DateTimeImmutable lub null
	 * @param list<array<string,mixed>>      $sessions sesje: starts_local, ends_local, timezone, session_status
	 * @param bool                           $publishing true przy publikacji
	 * @return array<string,string>
	 */
	public static function validate( array $training, array $event, array $sessions, bool $publishing ): array {
		$e = array();

		if ( 'scheduled' !== ( $training['delivery_model'] ?? null ) ) {
			$e['training_id'] = 'training_must_be_scheduled';
		}

		$status = $event['domain_status'] ?? null;
		if ( ! is_string( $status ) || ! in_array( $status, self::DOMAIN_STATUSES, true ) ) {
			$e['domain_status'] = 'invalid';
		}

		$cap = $event['capacity_total'] ?? null;
		if ( ! is_int( $cap ) || $cap < 1 ) {
			$e['capacity_total'] = 'positive_integer_required';
		}

		// §6, §9: opublikowany termin ma dokładnie jeden produkt; w wersji roboczej można go jeszcze nie mieć.
		if ( $publishing && ( ! is_int( $event['product_id'] ?? null ) || $event['product_id'] < 1 ) ) {
			$e['product_id'] = 'product_required';
		}

		$start = $event['sale_start_utc'] ?? null;
		$end   = $event['sale_end_utc'] ?? null;
		foreach ( array( 'sale_start_utc', 'sale_end_utc', 'installment_request_closes_at' ) as $f ) {
			if ( null !== ( $event[ $f ] ?? null ) && ! $event[ $f ] instanceof DateTimeImmutable ) {
				$e[ $f ] = 'invalid_datetime';
			}
		}
		if ( $start instanceof DateTimeImmutable && $end instanceof DateTimeImmutable && $start >= $end ) {
			$e['sale_end_utc'] = 'must_be_after_sale_start';
		}

		$firstStart = null;
		$scheduled  = 0;
		foreach ( $sessions as $i => $s ) {
			$err = self::validateSession( $s );
			foreach ( $err as $field => $code ) {
				$e[ "sessions.$i.$field" ] = $code;
			}
			if ( ! $err && 'scheduled' === $s['session_status'] ) {
				++$scheduled;
				$utc = StoreTimezone::localToUtc( $s['starts_local'], $s['timezone'] )['utc'];
				if ( null === $firstStart || $utc < $firstStart ) {
					$firstStart = $utc;
				}
			}
		}

		// §6: zwykły termin w sprzedaży ma co najmniej jedną sesję scheduled.
		if ( $publishing && 'normal' === $status && 0 === $scheduled ) {
			$e['sessions'] = 'at_least_one_scheduled_required';
		}

		$kind = $training['schedule_kind'] ?? null;
		if ( 'single_session' === $kind && $scheduled > 1 ) {
			$e['sessions'] = 'single_session_allows_one';
		}

		$e += self::validateInstallments( $training, $event, $firstStart );
		return $e;
	}

	/** Sprzedaż jest otwarta tylko dla zwykłego terminu w oknie sprzedaży (§6). */
	public static function isSaleOpen( string $domainStatus, ?DateTimeImmutable $saleStart, ?DateTimeImmutable $saleEnd, DateTimeImmutable $now ): bool {
		if ( 'normal' !== $domainStatus ) {
			return false;
		}
		if ( null !== $saleStart && $now < $saleStart ) {
			return false;
		}
		if ( null !== $saleEnd && $now >= $saleEnd ) {
			return false;
		}
		return true;
	}

	/** @param array<string,mixed> $s @return array<string,string> */
	public static function validateSession( array $s ): array {
		$e  = array();
		$tz = $s['timezone'] ?? '';
		if ( ! is_string( $tz ) || ! StoreTimezone::isIana( $tz ) ) {
			return array( 'timezone' => 'invalid_timezone' );
		}
		$st = $s['session_status'] ?? null;
		if ( ! is_string( $st ) || ! in_array( $st, self::SESSION_STATUSES, true ) ) {
			$e['session_status'] = 'invalid';
		}
		$from = StoreTimezone::localToUtc( (string) ( $s['starts_local'] ?? '' ), $tz );
		$to   = StoreTimezone::localToUtc( (string) ( $s['ends_local'] ?? '' ), $tz );
		if ( null !== $from['error'] ) {
			$e['starts_local'] = $from['error'];
		}
		if ( null !== $to['error'] ) {
			$e['ends_local'] = $to['error'];
		}
		if ( ! $e && $from['utc'] >= $to['utc'] ) {
			$e['ends_local'] = 'must_be_after_start';
		}
		return $e;
	}

	/**
	 * Raty (§4 macierz, §6): tylko long_program; pola konfiguracji wymagane, gdy włączone.
	 *
	 * @param array<string,mixed> $training
	 * @param array<string,mixed> $event
	 * @return array<string,string>
	 */
	private static function validateInstallments( array $training, array $event, ?DateTimeImmutable $firstSession ): array {
		if ( empty( $event['installments_enabled'] ) ) {
			return array();
		}
		$e = array();
		if ( ! TrainingRules::installmentsAllowed( $training['delivery_model'] ?? null, $training['schedule_kind'] ?? null ) ) {
			return array( 'installments_enabled' => 'allowed_only_for_long_program' );
		}
		foreach ( array( 'installment_reservation_business_days', 'installment_grace_business_days' ) as $f ) {
			if ( ! is_int( $event[ $f ] ?? null ) || $event[ $f ] < 1 ) {
				$e[ $f ] = 'positive_integer_required';
			}
		}
		if ( ! is_int( $event['installment_business_calendar_id'] ?? null ) || $event['installment_business_calendar_id'] < 1 ) {
			$e['installment_business_calendar_id'] = 'required';
		}
		if ( ! is_int( $event['installment_reservation_cap_count'] ?? null ) || $event['installment_reservation_cap_count'] < 1 ) {
			$e['installment_reservation_cap_count'] = 'positive_integer_required';
		}
		if ( empty( $event['installment_schedule_template'] ) ) {
			$e['installment_schedule_template'] = 'required';
		}
		$closes = $event['installment_request_closes_at'] ?? null;
		if ( null === $closes ) {
			$e['installment_request_closes_at'] = 'required';
		} elseif ( ! $closes instanceof DateTimeImmutable ) {
			$e['installment_request_closes_at'] = 'invalid_datetime';
		} elseif ( null !== $firstSession && $closes >= $firstSession ) {
			$e['installment_request_closes_at'] = 'must_be_before_first_session';
		}
		return $e;
	}
}
