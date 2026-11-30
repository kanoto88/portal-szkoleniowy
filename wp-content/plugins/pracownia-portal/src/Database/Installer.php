<?php
/**
 * Instalacja i aktualizacja schematu. Wywoływana przy aktywacji i przy zmianie wersji schematu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Database;

final class Installer {

	private const RETRY_TRANSIENT = 'pracownia_portal_db_retry';

	/** Po nieudanej instalacji kolejna próba z `maybe_upgrade()` nie wcześniej niż po tylu sekundach. */
	private const RETRY_AFTER = 300;

	/**
	 * Tworzy lub aktualizuje tabele i zapisuje wersję schematu tylko wtedy, gdy wszystkie
	 * tabele i kolumny istnieją. dbDelta() nie rzuca wyjątków przy błędzie bazy, więc
	 * wynik trzeba zweryfikować; przy niepowodzeniu poprzednia wersja zostaje, co pozwala ponowić próbę.
	 *
	 * @return bool true, gdy schemat jest kompletny.
	 */
	public static function install(): bool {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$statements = Schema::statements( $wpdb->prefix, $wpdb->get_charset_collate() );

		foreach ( $statements as $sql ) {
			dbDelta( $sql );
		}

		$missing = self::missing( $statements );
		if ( array() !== $missing ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'Pracownia Portal: niekompletny schemat bazy, brakuje: ' . implode( ', ', $missing ) );
			set_transient( self::RETRY_TRANSIENT, 1, self::RETRY_AFTER );
			return false;
		}

		delete_transient( self::RETRY_TRANSIENT );
		update_option( Schema::OPTION_VERSION, Schema::VERSION, false );
		return true;
	}

	/** Dla aktualizacji wtyczki bez ponownej aktywacji. */
	public static function maybe_upgrade(): void {
		if ( get_option( Schema::OPTION_VERSION ) === Schema::VERSION ) {
			return;
		}
		if ( false !== get_transient( self::RETRY_TRANSIENT ) ) {
			return;
		}
		self::install();
	}

	/**
	 * @param array<string, string> $statements
	 * @return list<string> brakujące tabele lub kolumny w formie `tabela` albo `tabela.kolumna`
	 */
	private static function missing( array $statements ): array {
		global $wpdb;

		$missing = array();
		foreach ( $statements as $name => $sql ) {
			$table  = $wpdb->prefix . $name;
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $exists !== $table ) {
				$missing[] = $table;
				continue;
			}
			// Nazwa tabeli pochodzi ze stałej Schema::TABLES, nie z danych wejściowych.
			$present = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`", 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( Schema::columnNames( $sql ) as $column ) {
				if ( ! in_array( $column, (array) $present, true ) ) {
					$missing[] = "{$table}.{$column}";
				}
			}
		}
		return $missing;
	}
}
