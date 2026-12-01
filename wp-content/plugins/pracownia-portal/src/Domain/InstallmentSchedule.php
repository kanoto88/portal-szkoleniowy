<?php
/**
 * Harmonogram rat kopiowany z szablonu terminu do planu. Punkt 2 §16.2: kwoty w najmniejszych jednostkach
 * waluty (integer), para plan + numer raty unikalna.
 *
 * Szablon: {"version":1,"items":[{"amount_minor":50000},{"amount_minor":50000,"due":"2027-02-15"}, …]}.
 * Termin pierwszej raty wynika z rezerwacji (koniec okresu ochronnego), więc pierwsza pozycja nie ma `due`;
 * pozostałe mają daty rosnące.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class InstallmentSchedule {

	public const MAX_ITEMS = 24;

	/**
	 * @param mixed $template
	 * @return array<string,string> kody błędów; pusta tablica = poprawny
	 */
	public static function validate( $template, int $totalMinor ): array {
		if ( ! is_array( $template ) || 1 !== ( $template['version'] ?? null ) || ! is_array( $template['items'] ?? null ) ) {
			return array( 'installment_schedule_template' => 'invalid_structure' );
		}
		$items = array_values( $template['items'] );
		if ( count( $items ) < 2 || count( $items ) > self::MAX_ITEMS ) {
			return array( 'installment_schedule_template' => 'between_2_and_24_items' );
		}
		$sum  = 0;
		$prev = null;
		foreach ( $items as $i => $item ) {
			$amount = is_array( $item ) ? ( $item['amount_minor'] ?? null ) : null;
			if ( ! is_int( $amount ) || $amount < 1 ) {
				return array( 'installment_schedule_template' => 'amount_must_be_positive_integer' );
			}
			$sum += $amount;
			if ( 0 === $i ) {
				if ( isset( $item['due'] ) ) {
					return array( 'installment_schedule_template' => 'first_installment_has_no_due_date' );
				}
				continue;
			}
			$due = is_string( $item['due'] ?? null ) ? self::date( $item['due'] ) : null;
			if ( null === $due ) {
				return array( 'installment_schedule_template' => 'invalid_due_date' );
			}
			if ( null !== $prev && $due <= $prev ) {
				return array( 'installment_schedule_template' => 'due_dates_must_increase' );
			}
			$prev = $due;
		}
		if ( $sum !== $totalMinor ) {
			return array( 'installment_schedule_template' => 'sum_must_equal_price' );
		}
		return array();
	}

	/**
	 * Migawka planu: numeruje raty i ustawia termin pierwszej na dzień końca okresu ochronnego.
	 * Druga rata musi wypadać po pierwszej; w przeciwnym razie plan byłby zaległy od startu.
	 *
	 * @param array<string,mixed> $template poprawny wg validate()
	 * @return list<array{number:int,amount_minor:int,due_date:string}>|null null, gdy druga rata nie jest po pierwszej
	 */
	public static function snapshot( array $template, DateTimeImmutable $graceExpiresAt, DateTimeZone $tz ): ?array {
		$first = $graceExpiresAt->setTimezone( $tz )->format( 'Y-m-d' );
		$out   = array();
		foreach ( array_values( $template['items'] ) as $i => $item ) {
			$due = 0 === $i ? $first : (string) $item['due'];
			if ( $i > 0 && $due <= $first ) {
				return null;
			}
			$out[] = array( 'number' => $i + 1, 'amount_minor' => (int) $item['amount_minor'], 'due_date' => $due );
		}
		return $out;
	}

	private static function date( string $s ): ?DateTimeImmutable {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $s, new DateTimeZone( 'UTC' ) );
		return false !== $d && $d->format( 'Y-m-d' ) === $s ? $d : null;
	}
}
