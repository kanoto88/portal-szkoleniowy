<?php
// Pomocniki testów integracyjnych.
declare(strict_types=1);

use Pracownia\Portal\Seat\Wp\ServiceFactory;

/** Tworzy ukryty produkt prosty z zarządzaniem stanem. @return int id produktu */
function it_make_product( int $stock ): int {
	$p = new WC_Product_Simple();
	$p->set_name( 'Termin testowy ' . wp_generate_password( 6, false ) );
	$p->set_regular_price( '100' );
	$p->set_manage_stock( true );
	$p->set_stock_quantity( $stock );
	$p->set_sold_individually( true );
	$p->set_catalog_visibility( 'hidden' );
	return $p->save();
}

function it_stock( int $productId ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock'", $productId ) );
}

function it_count( string $table, string $where = '1=1' ): int {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}{$table} WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/** Usługa, w której event_id jest jednocześnie id produktu. */
function it_service( int $lockTimeout = 5 ) {
	return ServiceFactory::create( static fn( int $eventId ): int => $eventId, $lockTimeout );
}

function it_registration( string $email = 'it@example.com' ): array {
	return array(
		'training_id'            => 1,
		'participant_first_name' => 'Test',
		'participant_last_name'  => 'Uczestnik',
		'participant_email'      => $email,
		'status'                 => 'installment_requested',
		'source'                 => 'manual',
		'price_snapshot'         => '100.00',
		'currency_snapshot'      => 'PLN',
	);
}
