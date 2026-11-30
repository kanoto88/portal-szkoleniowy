<?php
/**
 * Blokada per termin oparta o GET_LOCK() MySQL. Blokada należy do połączenia bazy i znika razem z nim,
 * więc zakończony awarią proces nie zostawia zaległej blokady.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Seat\Wp;

use Pracownia\Portal\Seat\EventLock;

final class MysqlEventLock implements EventLock {

	public function __construct( private readonly int $timeoutSeconds = 5 ) {}

	/** Nazwa blokady ma w MySQL limit 64 znaków, więc używamy skrótu z prefiksem tabel i id terminu. */
	private function name( int $eventId ): string {
		global $wpdb;
		return 'psz_ev_' . substr( md5( $wpdb->prefix . ':' . $eventId ), 0, 24 );
	}

	public function acquire( int $eventId ): bool {
		global $wpdb;

		$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $this->name( $eventId ), $this->timeoutSeconds ) );
		return '1' === (string) $result;
	}

	public function release( int $eventId ): void {
		global $wpdb;

		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $this->name( $eventId ) ) );
	}
}
