<?php
/**
 * Publiczny stan sprzedaży terminu. Punkt 3 §8.1, §10.3.
 *
 * Czysta logika: wejściem są stan magazynowy i held stock z WooCommerce oraz daty terminu.
 * Stan tekstowy jest źródłem prawdy dla interfejsu; liczba wolnych miejsc to `Capacity::saleableNow`.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;

final class SaleState {

	public const ARCHIVED    = 'archived';
	public const CANCELLED   = 'cancelled';
	public const POSTPONED   = 'postponed';
	public const NOT_STARTED = 'not_started';
	public const ENDED       = 'ended';
	public const SOLD_OUT    = 'sold_out';
	public const RESERVED    = 'reserved';
	public const LAST_SEATS  = 'last_seats';
	public const AVAILABLE   = 'available';

	/** Próg „ostatnich miejsc”: konfigurowalny, domyślnie 3 (do potwierdzenia przed wdrożeniem, Punkt 3 §8.1). */
	public const DEFAULT_LAST_SEATS_THRESHOLD = 3;

	private const LABELS = array(
		self::ARCHIVED    => 'Termin archiwalny',
		self::CANCELLED   => 'Termin odwołany',
		self::POSTPONED   => 'Termin przełożony',
		self::NOT_STARTED => 'Sprzedaż wkrótce',
		self::ENDED       => 'Sprzedaż zakończona',
		self::SOLD_OUT    => 'Brak miejsc',
		self::RESERVED    => 'Ostatnie miejsca chwilowo zarezerwowane',
		self::LAST_SEATS  => 'Ostatnie miejsca',
		self::AVAILABLE   => 'Dostępne miejsca',
	);

	/**
	 * @param string             $postStatus  `post_status` terminu
	 * @param string             $domainStatus `normal|postponed|cancelled`
	 * @param int                $productStock stan magazynowy produktu
	 * @param int                $activeHolds  held stock WooCommerce
	 */
	public static function resolve(
		string $postStatus,
		string $domainStatus,
		?DateTimeImmutable $saleStart,
		?DateTimeImmutable $saleEnd,
		?DateTimeImmutable $firstSession,
		DateTimeImmutable $now,
		int $productStock,
		int $activeHolds,
		int $lastSeatsThreshold = self::DEFAULT_LAST_SEATS_THRESHOLD
	): string {
		if ( 'psz_archived' === $postStatus ) {
			return self::ARCHIVED;
		}
		if ( 'cancelled' === $domainStatus ) {
			return self::CANCELLED;
		}
		if ( 'postponed' === $domainStatus ) {
			return self::POSTPONED;
		}
		if ( null !== $saleStart && $now < $saleStart ) {
			return self::NOT_STARTED;
		}
		if ( ( null !== $saleEnd && $now >= $saleEnd ) || ( null !== $firstSession && $now >= $firstSession ) ) {
			return self::ENDED;
		}
		if ( $productStock <= 0 ) {
			return self::SOLD_OUT;
		}
		$saleable = Capacity::saleableNow( $productStock, $activeHolds );
		if ( 0 === $saleable ) {
			return self::RESERVED;
		}
		return $saleable <= $lastSeatsThreshold ? self::LAST_SEATS : self::AVAILABLE;
	}

	public static function label( string $state ): string {
		return self::LABELS[ $state ] ?? '';
	}

	/** Przycisk zakupu jest aktywny tylko dla dostępnych i ostatnich miejsc (§10.3). */
	public static function canBuy( string $state ): bool {
		return self::AVAILABLE === $state || self::LAST_SEATS === $state;
	}
}
