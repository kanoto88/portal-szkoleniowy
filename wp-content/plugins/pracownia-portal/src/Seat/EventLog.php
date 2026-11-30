<?php
/**
 * Port dziennika zdarzeń `psz_events` (Punkt 2 §26) dla operacji na miejscach.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat;

interface EventLog {

	public const STARTED              = 'started';
	public const DONE                 = 'done';
	public const FAILED               = 'failed';
	public const NEEDS_RECONCILIATION = 'needs_reconciliation';

	/**
	 * Próbuje utworzyć zdarzenie w stanie `started` z unikalnym kluczem idempotencji.
	 *
	 * @return string|null null, gdy zdarzenie utworzono (operacja jest nowa); w przeciwnym razie
	 *                     bieżący stan istniejącego zdarzenia z tym kluczem.
	 */
	public function begin( string $idempotencyKey, string $entityType, int $entityId, string $eventType ): ?string;

	/** Ustawia stan końcowy zdarzenia: `done` albo `failed`. */
	public function finish( string $idempotencyKey, string $status, ?string $reason = null ): void;
}
