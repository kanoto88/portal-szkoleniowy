<?php
use Pracownia\Portal\Domain\RegistrationStatus as S;

// Tabela przejść spisana niezależnie z Punktu 2 §17 (nie z kodu).
$allowed = array(
	array( S::NONE, S::PENDING_PAYMENT ),
	array( S::NONE, S::INSTALLMENT_REQUESTED ),
	array( S::INSTALLMENT_REQUESTED, S::CONFIRMED ),
	array( S::INSTALLMENT_REQUESTED, S::EXPIRED ),
	array( S::INSTALLMENT_REQUESTED, S::CANCELLED ),
	array( S::INSTALLMENT_REQUESTED, S::PAYMENT_REVIEW ),
	array( S::PENDING_PAYMENT, S::CONFIRMED ),
	array( S::PENDING_PAYMENT, S::PAYMENT_REVIEW ),
	array( S::PENDING_PAYMENT, S::EXPIRED ),
	array( S::PAYMENT_REVIEW, S::CONFIRMED ),
	array( S::PAYMENT_REVIEW, S::CANCELLED ),
	array( S::CONFIRMED, S::CANCELLED ),
	array( S::CONFIRMED, S::PAYMENT_REVIEW ),
	array( S::CONFIRMED, S::TRANSFERRED ),
);

test( '§17: dozwolone są dokładnie przejścia z tabeli', static function () use ( $allowed ): void {
	$states = array_merge( array( S::NONE ), S::all() );
	foreach ( $states as $from ) {
		foreach ( S::all() as $to ) {
			$expected = in_array( array( $from, $to ), $allowed, true );
			assert_same( $expected, S::canTransition( $from, $to ), "{$from}→{$to}" );
		}
	}
} );

test( '§17: stany końcowe nie mają przejść, w tym do confirmed', static function (): void {
	foreach ( array( S::EXPIRED, S::CANCELLED, S::TRANSFERRED ) as $terminal ) {
		assert_true( S::isTerminal( $terminal ), "{$terminal} powinien być końcowy" );
		foreach ( S::all() as $to ) {
			assert_true( ! S::canTransition( $terminal, $to ), "{$terminal}→{$to} zabronione" );
		}
	}
	assert_true( ! S::isTerminal( S::CONFIRMED ) );
	assert_true( ! S::isTerminal( S::NONE ) );
} );

test( '§17: late_payment nie otwiera wygasłego zapisu', static function (): void {
	assert_true( ! S::canTransition( S::EXPIRED, S::CONFIRMED ) );
	assert_true( ! S::canTransition( S::EXPIRED, S::PENDING_PAYMENT ) );
} );

test( '§17: completed nie jest stanem zapisu', static function (): void {
	assert_true( ! S::isValid( 'completed' ) );
	assert_same( 7, count( S::all() ) );
} );
