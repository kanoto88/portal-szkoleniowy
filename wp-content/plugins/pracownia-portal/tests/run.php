<?php
// Minimalny runner testów jednostkowych bez zależności (PHPUnit dojdzie, gdy będzie WordPress w CI).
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

$GLOBALS['__tests']  = array();
$GLOBALS['__failed'] = 0;

function test( string $name, callable $fn ): void {
	$GLOBALS['__tests'][] = array( $name, $fn );
}
function assert_true( bool $cond, string $msg = '' ): void {
	if ( ! $cond ) {
		throw new RuntimeException( $msg ?: 'Oczekiwano true' );
	}
}
function assert_same( $expected, $actual, string $msg = '' ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException( ( $msg ? $msg . ': ' : '' ) . 'oczekiwano ' . var_export( $expected, true ) . ', jest ' . var_export( $actual, true ) );
	}
}

foreach ( glob( __DIR__ . '/unit/*Test.php' ) as $file ) {
	require $file;
}

foreach ( $GLOBALS['__tests'] as $t ) {
	try {
		$t[1]();
		echo "  ok   {$t[0]}\n";
	} catch ( Throwable $e ) {
		++$GLOBALS['__failed'];
		echo "  FAIL {$t[0]}\n       {$e->getMessage()}\n";
	}
}
$n = count( $GLOBALS['__tests'] );
echo "\n{$n} testów, {$GLOBALS['__failed']} niepowodzeń\n";
exit( $GLOBALS['__failed'] > 0 ? 1 : 0 );
