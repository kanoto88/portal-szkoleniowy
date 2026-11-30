<?php
// Wspólne pomocniki testów: unit (tests/run.php) i integracyjne (tests/integration/run.php).
declare(strict_types=1);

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

/** Uruchamia zarejestrowane testy. @return int kod wyjścia */
function run_registered_tests(): int {
	foreach ( $GLOBALS['__tests'] as $t ) {
		try {
			$t[1]();
			echo "  ok   {$t[0]}\n";
		} catch ( Throwable $e ) {
			++$GLOBALS['__failed'];
			echo "  FAIL {$t[0]}\n       " . get_class( $e ) . ': ' . $e->getMessage() . "\n";
		}
	}
	$n = count( $GLOBALS['__tests'] );
	echo "\n{$n} testów, {$GLOBALS['__failed']} niepowodzeń\n";
	return $GLOBALS['__failed'] > 0 ? 1 : 0;
}
