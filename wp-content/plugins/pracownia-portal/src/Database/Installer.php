<?php
/**
 * Instalacja i aktualizacja schematu. Wywoływana przy aktywacji i przy zmianie wersji schematu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Database;

final class Installer {

	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( Schema::statements( $wpdb->prefix, $wpdb->get_charset_collate() ) as $sql ) {
			dbDelta( $sql );
		}

		update_option( Schema::OPTION_VERSION, Schema::VERSION, false );
	}

	/** Dla aktualizacji wtyczki bez ponownej aktywacji. */
	public static function maybe_upgrade(): void {
		if ( get_option( Schema::OPTION_VERSION ) !== Schema::VERSION ) {
			self::install();
		}
	}
}
