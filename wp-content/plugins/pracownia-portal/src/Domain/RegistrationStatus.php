<?php
/**
 * Stany zapisu i dozwolone przejścia. Punkt 2 §17.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

final class RegistrationStatus {

	public const PENDING_PAYMENT       = 'pending_payment';
	public const INSTALLMENT_REQUESTED = 'installment_requested';
	public const PAYMENT_REVIEW        = 'payment_review';
	public const CONFIRMED             = 'confirmed';
	public const EXPIRED               = 'expired';
	public const CANCELLED             = 'cancelled';
	public const TRANSFERRED           = 'transferred';

	/** Znacznik „brak zapisu” dla pierwszego przejścia. */
	public const NONE = '';

	/**
	 * Dozwolone przejścia: z => [do, ...].
	 * `completed` nie jest stanem zapisu (§17), więc go tu nie ma.
	 *
	 * @var array<string, list<string>>
	 */
	private const TRANSITIONS = array(
		self::NONE                  => array( self::PENDING_PAYMENT, self::INSTALLMENT_REQUESTED ),
		self::INSTALLMENT_REQUESTED => array( self::CONFIRMED, self::EXPIRED, self::CANCELLED, self::PAYMENT_REVIEW ),
		self::PENDING_PAYMENT       => array( self::CONFIRMED, self::PAYMENT_REVIEW, self::EXPIRED ),
		self::PAYMENT_REVIEW        => array( self::CONFIRMED, self::CANCELLED ),
		self::CONFIRMED             => array( self::CANCELLED, self::PAYMENT_REVIEW, self::TRANSFERRED ),
		self::EXPIRED               => array(),
		self::CANCELLED             => array(),
		self::TRANSFERRED           => array(),
	);

	/** @return list<string> */
	public static function all(): array {
		return array(
			self::PENDING_PAYMENT,
			self::INSTALLMENT_REQUESTED,
			self::PAYMENT_REVIEW,
			self::CONFIRMED,
			self::EXPIRED,
			self::CANCELLED,
			self::TRANSFERRED,
		);
	}

	public static function isValid( string $status ): bool {
		return in_array( $status, self::all(), true );
	}

	/** Stan końcowy: nie ma z niego żadnego przejścia, w tym z powrotem do `confirmed`. */
	public static function isTerminal( string $status ): bool {
		return isset( self::TRANSITIONS[ $status ] ) && array() === self::TRANSITIONS[ $status ] && self::NONE !== $status;
	}

	/**
	 * @param string $from Stan bieżący albo RegistrationStatus::NONE dla nowego zapisu.
	 */
	public static function canTransition( string $from, string $to ): bool {
		return isset( self::TRANSITIONS[ $from ] ) && in_array( $to, self::TRANSITIONS[ $from ], true );
	}
}
