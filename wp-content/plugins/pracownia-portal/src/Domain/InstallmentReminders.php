<?php
/**
 * Które raty wymagają dziś przypomnienia: na `$daysBefore` dni przed terminem raty (domyślnie tydzień),
 * raz na ratę. Pierwsza rata nie dostaje przypomnienia — jest objęta e-mailem o wniosku.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class InstallmentReminders {

	public const DEFAULT_DAYS_BEFORE = 7;

	/**
	 * @param list<array{number:int,due_date:string,status:string,reminder_sent_at:?string}> $installments
	 * @return list<int> numery rat do przypomnienia
	 */
	public static function due( array $installments, DateTimeImmutable $now, DateTimeZone $tz, int $daysBefore = self::DEFAULT_DAYS_BEFORE ): array {
		$today = $now->setTimezone( $tz )->format( 'Y-m-d' );
		$out   = array();
		foreach ( $installments as $i ) {
			if ( $i['number'] < 2 || null !== $i['reminder_sent_at'] || ! in_array( $i['status'], array( 'scheduled', 'partially_paid' ), true ) ) {
				continue;
			}
			$from = ( new DateTimeImmutable( $i['due_date'], $tz ) )->modify( '-' . max( 0, $daysBefore ) . ' days' )->format( 'Y-m-d' );
			if ( $today >= $from && $today <= $i['due_date'] ) {
				$out[] = $i['number'];
			}
		}
		return $out;
	}
}
