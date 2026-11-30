<?php
// Proces roboczy testu współbieżności: wp eval-file worker.php <event_id> <operation_key> <start_at_microtime>
// Czeka do wspólnego momentu startu, wykonuje acquire() i wypisuje "RESULT:<status>".
declare(strict_types=1);

require_once __DIR__ . '/support.php';

[ $eventId, $operationKey, $startAt ] = array( (int) $args[0], (string) $args[1], (float) $args[2] );

$wait = $startAt - microtime( true );
if ( $wait > 0 ) {
	usleep( (int) ( $wait * 1_000_000 ) );
}

$result = it_service( 10 )->acquire( $eventId, $operationKey, it_registration( $operationKey . '@example.com' ) );
echo 'RESULT:' . $result->status . "\n";
