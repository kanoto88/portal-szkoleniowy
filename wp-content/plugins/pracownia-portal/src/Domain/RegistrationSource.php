<?php
/**
 * Źródło zapisu. Punkt 2 §16.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

final class RegistrationSource {

	public const PURCHASE             = 'purchase';
	public const INSTALLMENT          = 'installment';
	public const INSTALLMENT_RECOVERY = 'installment_recovery';
	public const MANUAL               = 'manual';
	public const TRANSFER             = 'transfer';

	/** @return list<string> */
	public static function all(): array {
		return array( self::PURCHASE, self::INSTALLMENT, self::INSTALLMENT_RECOVERY, self::MANUAL, self::TRANSFER );
	}
}
