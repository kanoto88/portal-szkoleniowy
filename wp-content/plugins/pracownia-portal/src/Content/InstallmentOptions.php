<?php
/**
 * Ustawienia globalne rat: rachunek bankowy, święta (dni robocze), liczba dni przed ratą na przypomnienie.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

use Pracownia\Portal\Domain\InstallmentReminders;

final class InstallmentOptions {

	public const BANK      = 'psz_installment_bank_account';
	public const HOLIDAYS  = 'psz_business_holidays';
	public const REMINDER  = 'psz_installment_reminder_days';
	public const FINANCE   = 'psz_finance_email';

	/** 26 cyfr albo '' */
	public static function bank(): string {
		return (string) get_option( self::BANK, '' );
	}

	/** @return list<string> */
	public static function holidays(): array {
		$v = get_option( self::HOLIDAYS, array() );
		return is_array( $v ) ? array_values( array_map( 'strval', $v ) ) : array();
	}

	/** Adres alertów dla Finansów; domyślnie adres administratora witryny. */
	public static function financeEmail(): string {
		$v = (string) get_option( self::FINANCE, '' );
		return '' !== $v && false !== filter_var( $v, FILTER_VALIDATE_EMAIL ) ? $v : (string) get_option( 'admin_email', '' );
	}

	public static function reminderDays(): int {
		$v = (int) get_option( self::REMINDER, InstallmentReminders::DEFAULT_DAYS_BEFORE );
		return $v >= 1 && $v <= 30 ? $v : InstallmentReminders::DEFAULT_DAYS_BEFORE;
	}
}
