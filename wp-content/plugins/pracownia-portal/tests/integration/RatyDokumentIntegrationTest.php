<?php
use Pracownia\Portal\Installments\InstallmentJobs;
use Pracownia\Portal\Installments\InstallmentOrderService;
use Pracownia\Portal\Installments\PaymentReceiptService as S;

function rd_order_of( int $plan ): ?WC_Order {
	global $wpdb;
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $plan ) );
	$o  = $id > 0 ? wc_get_order( $id ) : null;
	return $o instanceof WC_Order ? $o : null;
}

/** Stan produktu terminu wprost z bazy (bez pamięci podręcznej obiektów). */
function rd_stock( int $event ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock'", (int) get_post_meta( $event, 'psz_product_id', true ) ) );
}

function rd_event( int $plan ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $plan ) );
}

test( 'dokument rat: statusy własne, niepłacone i niezwiązane z „w realizacji”', static function (): void {
	$all = wc_get_order_statuses();
	foreach ( array( 'active', 'overdue', 'paid', 'cancelled', 'refunded' ) as $s ) {
		assert_true( isset( $all[ 'wc-inst-' . $s ] ), $s );
		assert_true( ! in_array( 'inst-' . $s, wc_get_is_paid_statuses(), true ), 'nie jest statusem opłaconym: ' . $s );
		assert_true( ! in_array( 'inst-' . $s, array( 'processing', 'completed' ), true ) );
	}
	assert_true( null !== get_post_status_object( 'wc-inst-active' ) );
} );

test( 'dokument rat: powstaje po pierwszej wpłacie, raz, bez ruszania stanu magazynu', static function (): void {
	global $wpdb;
	$plan  = rp_plan( 'doc1@example.com' );
	$event = rd_event( $plan );
	$stock = rd_stock( $event );
	$inst  = rv_inst( $plan );
	assert_same( null, rd_order_of( $plan ), 'przed wpłatą brak dokumentu' );

	S::record( rv_in( $plan, 'op-doc-part-' . $plan, (int) $inst[0]['amount_minor'] - 100 ) );
	assert_same( null, rd_order_of( $plan ), 'częściowa pierwsza wpłata nie tworzy dokumentu' );

	S::record( rv_in( $plan, 'op-doc-rest-' . $plan, 100 ) );
	$order = rd_order_of( $plan );
	assert_true( $order instanceof WC_Order, 'dokument po pierwszej wpłacie' );
	assert_same( 'inst-active', $order->get_status() );
	assert_same( 'yes', $order->get_meta( 'psz_no_stock_mutation' ) );
	assert_same( (string) $plan, (string) $order->get_meta( 'psz_plan_id' ) );
	assert_same( 120000.0, (float) $order->get_total() * 100 );
	assert_true( '' !== $order->get_billing_email(), 'dane płatnika w dokumencie' );
	foreach ( $order->get_items() as $item ) {
		assert_same( 0, (int) $item->get_product_id(), 'pozycja opisowa, bez produktu terminu' );
	}
	assert_same( $order->get_id(), (int) $wpdb->get_var( $wpdb->prepare( "SELECT r.order_id FROM {$wpdb->prefix}psz_registrations r JOIN {$wpdb->prefix}psz_payment_plans p ON p.registration_id = r.id WHERE p.id = %d", $plan ) ) );
	assert_same( $stock, rd_stock( $event ), 'stan magazynu bez zmian' );
	assert_true( ! $order->get_data_store()->get_stock_reduced( $order->get_id() ), '_order_stock_reduced fałszywe' );

	// Kolejna wpłata nie tworzy drugiego dokumentu i nie zmienia statusu, dopóki plan jest aktywny.
	S::record( rv_in( $plan, 'op-doc-next-' . $plan, (int) $inst[1]['amount_minor'] ) );
	assert_same( $order->get_id(), rd_order_of( $plan )->get_id() );
	assert_same( 'inst-active', wc_get_order( $order->get_id() )->get_status() );

	// Spłata całości.
	S::record( rv_in( $plan, 'op-doc-last-' . $plan, (int) $inst[2]['amount_minor'] ) );
	assert_same( 'inst-paid', wc_get_order( $order->get_id() )->get_status() );
	assert_same( 1, count( wc_get_orders( array( 'limit' => 5, 'return' => 'ids', 'status' => array_keys( wc_get_order_statuses() ), 'meta_query' => array( array( 'key' => 'psz_plan_id', 'value' => (string) $plan ) ) ) ) ), 'jeden dokument na plan' );
	assert_same( $stock, rd_stock( $event ) );

	// Odwrócenie ostatniej wpłaty cofa status z „spłacony” do „aktywny”.
	$last = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}psz_payment_receipts WHERE bank_operation_id = %s", 'op-doc-last-' . $plan ) );
	S::reverse( $last, 'Zwrot przez bank', 1 );
	assert_same( 'inst-active', wc_get_order( $order->get_id() )->get_status() );
} );

test( 'dokument rat: odwrócenie pierwszej wpłaty zostawia dokument i dodaje notatkę', static function (): void {
	$plan = rp_plan( 'doc2@example.com' );
	$rec  = S::record( rv_in( $plan, 'op-doc2-' . $plan, (int) rv_inst( $plan )[0]['amount_minor'] ) );
	$id   = rd_order_of( $plan )->get_id();
	S::reverse( (int) $rec['receipt_id'], 'Zwrot przez bank', 1 );
	$order = wc_get_order( $id );
	assert_same( 'inst-active', $order->get_status(), 'status bez zmiany' );
	$notes = array_map( static fn( $n ) => (string) $n->content, wc_get_order_notes( array( 'order_id' => $id ) ) );
	assert_true( in_array( 'Pierwsza wpłata planu została odwrócona; sprawa w kontroli Finansów.', $notes, true ), implode( ' | ', $notes ) );
} );

test( 'dokument rat: blokada mutacji stanu (redukcja, przywrócenie, korekta pozycji)', static function (): void {
	global $wpdb;
	$plan    = rp_plan( 'doc3@example.com' );
	$event   = rd_event( $plan );
	$product = (int) get_post_meta( $event, 'psz_product_id', true );
	assert_true( $product > 0, 'termin ma produkt' );
	$stock = rd_stock( $event );

	// Dokument z pozycją produktową (najgorszy przypadek) i flagą: żadna ścieżka nie rusza stanu.
	$order = wc_create_order( array( 'status' => 'pending' ) );
	$order->add_product( wc_get_product( $product ), 1 );
	$order->update_meta_data( 'psz_no_stock_mutation', 'yes' );
	$order->save();
	wc_reduce_stock_levels( $order->get_id() );
	assert_same( $stock, rd_stock( $event ), 'redukcja zablokowana' );
	assert_true( ! wc_get_order( $order->get_id() )->get_data_store()->get_stock_reduced( $order->get_id() ), '_order_stock_reduced fałszywe' );
	$order->update_status( 'processing' );
	assert_same( $stock, rd_stock( $event ), 'przejście w „w realizacji” nie redukuje' );
	$order->update_status( 'cancelled' );
	assert_same( $stock, rd_stock( $event ), 'anulowanie nie przywraca' );
	wc_increase_stock_levels( $order->get_id() );
	assert_same( $stock, rd_stock( $event ), 'przywrócenie zablokowane' );

	// Kontrola: zwykłe zamówienie bez flagi jest redukowane (guard nie psuje WooCommerce).
	$plain = wc_create_order( array( 'status' => 'pending' ) );
	$plain->add_product( wc_get_product( $product ), 1 );
	$plain->save();
	wc_reduce_stock_levels( $plain->get_id() );
	assert_same( $stock - 1, rd_stock( $event ), 'zwykłe zamówienie nadal redukuje' );
	wc_increase_stock_levels( $plain->get_id() );
	assert_same( $stock, rd_stock( $event ) );
} );

test( 'dokument rat: zadanie godzinowe dosyła brakujący dokument', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'doc4@example.com' );
	S::record( rv_in( $plan, 'op-doc4-' . $plan, (int) rv_inst( $plan )[0]['amount_minor'] ) );
	$order = rd_order_of( $plan );
	// Symulacja błędu po zatwierdzeniu wpłaty: plan bez order_id i bez dokumentu.
	$wpdb->update( $wpdb->prefix . 'psz_payment_plans', array( 'order_id' => null ), array( 'id' => $plan ) );
	$order->delete( true );
	assert_same( null, rd_order_of( $plan ) );
	$res = InstallmentJobs::run( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
	assert_true( $res['documents'] >= 1, 'dosłano dokument' );
	assert_same( 'inst-active', rd_order_of( $plan )->get_status() );
	assert_same( 'unchanged', InstallmentOrderService::sync( $plan ), 'ponowna synchronizacja bez zmian' );
} );

test( 'dokument rat: zadanie naprawia istniejący dokument z nierozwiązaną sprawą synchronizacji', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'doc5@example.com' );
	S::record( rv_in( $plan, 'op-doc5-' . $plan, (int) rv_inst( $plan )[0]['amount_minor'] ) );
	$order = rd_order_of( $plan );
	// Symulacja nieudanego zapisu statusu: dokument został w starym stanie, plan jest już spłacony.
	$wpdb->update( $wpdb->prefix . 'psz_payment_plans', array( 'status' => 'paid' ), array( 'id' => $plan ) );
	$t = gmdate( 'Y-m-d H:i:s' );
	$wpdb->insert( $wpdb->prefix . 'psz_events', array( 'entity_type' => 'payment_plan', 'entity_id' => $plan, 'event_type' => 'installment_order_sync', 'actor_type' => 'system', 'payload' => '{}', 'idempotency_key' => 'installment_order_sync:' . $plan . ':test', 'status' => 'needs_reconciliation', 'created_at' => $t, 'updated_at' => $t ) );
	assert_same( 'inst-active', wc_get_order( $order->get_id() )->get_status() );
	InstallmentJobs::run( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
	assert_same( 'inst-paid', wc_get_order( $order->get_id() )->get_status(), 'status naprawiony' );
	assert_same( 'done', (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_order_sync:' . $plan . ':test' ) ) );
} );

test( 'dokument rat: synchronizacja naprawia brakujące powiązanie zapisu z dokumentem', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'doc6@example.com' );
	S::record( rv_in( $plan, 'op-doc6-' . $plan, (int) rv_inst( $plan )[0]['amount_minor'] ) );
	$order = rd_order_of( $plan );
	$reg   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT registration_id FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $plan ) );
	$wpdb->update( $wpdb->prefix . 'psz_registrations', array( 'order_id' => null ), array( 'id' => $reg ) );
	InstallmentOrderService::sync( $plan );
	assert_same( $order->get_id(), (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$wpdb->prefix}psz_registrations WHERE id = %d", $reg ) ) );
} );

