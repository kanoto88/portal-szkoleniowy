<?php
// Test dymny bez WordPressa: autoloader i klasa Plugin.
// Uruchomienie: php wp-content/plugins/pracownia-portal/tests/smoke.php
declare(strict_types=1);

define( 'ABSPATH', __DIR__ );
function add_action( string $hook, $cb ): void {}

require dirname( __DIR__ ) . '/pracownia-portal.php';

if ( ! class_exists( \Pracownia\Portal\Plugin::class ) ) {
	fwrite( STDERR, "Brak klasy Plugin\n" );
	exit( 1 );
}
echo "OK\n";
