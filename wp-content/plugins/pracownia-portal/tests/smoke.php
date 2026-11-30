<?php
// Test dymny bez WordPressa: autoloader i klasy wtyczki.
// Uruchomienie: php wp-content/plugins/pracownia-portal/tests/smoke.php
declare(strict_types=1);

define( 'ABSPATH', __DIR__ );
function add_action( string $hook, $cb ): void {}
function register_activation_hook( string $file, $cb ): void {}

require dirname( __DIR__ ) . '/pracownia-portal.php';

foreach ( array( \Pracownia\Portal\Plugin::class, \Pracownia\Portal\Database\Installer::class, \Pracownia\Portal\Domain\Capacity::class ) as $class ) {
	if ( ! class_exists( $class ) ) {
		fwrite( STDERR, "Brak klasy {$class}\n" );
		exit( 1 );
	}
}
echo "OK\n";
