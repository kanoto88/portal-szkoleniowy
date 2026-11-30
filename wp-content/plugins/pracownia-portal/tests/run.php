<?php
// Minimalny runner testów jednostkowych bez zależności (czysta logika, bez WordPressa i bazy).
// Uruchomienie: php wp-content/plugins/pracownia-portal/tests/run.php
declare(strict_types=1);

define( 'ABSPATH', __DIR__ );
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'Pracownia\\Portal\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) === 0 ) {
			require dirname( __DIR__ ) . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		}
	}
);
require __DIR__ . '/helpers.php';

foreach ( glob( __DIR__ . '/unit/*Test.php' ) as $file ) {
	require $file;
}

exit( run_registered_tests() );
