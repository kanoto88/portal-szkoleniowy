<?php
/**
 * Plugin Name: Pracownia Portal
 * Description: Warstwa domenowa portalu szkoleniowego: terminy, kursy, raty, statusy zamówień.
 * Version: 0.1.0
 * Requires at least: 6.7
 * Requires Plugins: woocommerce
 * WC requires at least: 9.9
 * Requires PHP: 8.1
 * Text Domain: pracownia-portal
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PRACOWNIA_PORTAL_VERSION', '0.1.0' );
define( 'PRACOWNIA_PORTAL_FILE', __FILE__ );

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'Pracownia\\Portal\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$path = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

register_activation_hook( __FILE__, array( \Pracownia\Portal\Database\Installer::class, 'install' ) );
add_action( 'plugins_loaded', array( \Pracownia\Portal\Plugin::class, 'boot' ) );
