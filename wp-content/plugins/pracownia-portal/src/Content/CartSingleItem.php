<?php
/**
 * Jedno zamówienie = jeden termin i jeden uczestnik (Punkt 1 §1; Punkt 3 §5.1). Dodanie innego szkolenia
 * zastępuje poprzednią pozycję koszyka, z komunikatem, co zamieniliśmy. Koszyk z kilkoma pozycjami
 * (sprzed tej zmiany) przy wejściu na zamówienie zostaje przycięty do ostatnio dodanej.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

final class CartSingleItem {

	public static function register(): void {
		add_action( 'woocommerce_add_to_cart', array( self::class, 'keep_only' ), 20, 1 );
		add_action( 'template_redirect', array( self::class, 'trim_on_checkout' ), 5 );
		add_action( 'template_redirect', array( self::class, 'drop_added_notices' ), 20 );
	}

	/**
	 * „X został dodany do koszyka”: przycisk zakupu prowadzi prosto do zamówienia (blokowe, nie pokazuje tych
	 * komunikatów), więc zostawały w sesji i wyskakiwały później, np. w Moim koncie. Na stronie zamówienia
	 * i koszyka usuwamy z sesji komunikaty o powodzeniu; błędy zostają.
	 */
	public static function drop_added_notices(): void {
		if ( ! function_exists( 'is_checkout' ) || ! ( is_checkout() || is_cart() ) || ! WC()->session ) {
			return;
		}
		$notices = WC()->session->get( 'wc_notices', array() );
		if ( is_array( $notices ) && isset( $notices['success'] ) ) {
			unset( $notices['success'] );
			WC()->session->set( 'wc_notices', $notices );
		}
	}

	/** Po udanym dodaniu zostawia w koszyku tylko nową pozycję. */
	public static function keep_only( string $key ): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$removed = self::removeAllBut( $key );
		if ( array() !== $removed ) {
			$item = WC()->cart->get_cart_item( $key );
			$new  = isset( $item['data'] ) && $item['data'] instanceof \WC_Product ? $item['data']->get_name() : '';
			self::notice( $removed, $new );
		}
	}

	public static function trim_on_checkout(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! WC()->cart || WC()->cart->get_cart_contents_count() < 2 ) {
			return;
		}
		$keys = array_keys( WC()->cart->get_cart() );
		$last = (string) end( $keys );
		// Ta sama pozycja z ilością > 1 (sprzedaż pojedyncza nie powinna do tego dopuścić): zostawiamy jedną sztukę.
		if ( 1 === count( $keys ) ) {
			WC()->cart->set_quantity( $last, 1 );
			return;
		}
		$item    = WC()->cart->get_cart_item( $last );
		$removed = self::removeAllBut( $last );
		self::notice( $removed, isset( $item['data'] ) && $item['data'] instanceof \WC_Product ? $item['data']->get_name() : '' );
	}

	/** @return list<string> nazwy usuniętych pozycji */
	private static function removeAllBut( string $key ): array {
		$removed = array();
		foreach ( WC()->cart->get_cart() as $k => $item ) {
			if ( (string) $k === $key ) {
				continue;
			}
			$removed[] = isset( $item['data'] ) && $item['data'] instanceof \WC_Product ? $item['data']->get_name() : '';
			WC()->cart->remove_cart_item( $k );
		}
		return array_values( array_filter( $removed ) );
	}

	public const SESSION_KEY = 'psz_cart_replaced';

	/** Komunikat do pokazania raz na stronie zamówienia (w pasie), bo blokowy checkout nie pokazuje komunikatów typu „notice”. */
	public static function pull_message(): string {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return '';
		}
		$msg = (string) WC()->session->get( self::SESSION_KEY, '' );
		if ( '' !== $msg ) {
			WC()->session->set( self::SESSION_KEY, null );
		}
		return $msg;
	}

	/** @param list<string> $removed */
	private static function notice( array $removed, string $new ): void {
		if ( array() === $removed || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$old = '„' . implode( '”, „', $removed ) . '”';
		$msg = '' !== $new
			? sprintf( 'Zamieniliśmy %s na „%s”. Jedno zamówienie obejmuje jeden termin.', $old, $new )
			: sprintf( 'Usunęliśmy z koszyka %s. Jedno zamówienie obejmuje jeden termin.', $old );
		WC()->session->set( self::SESSION_KEY, $msg );
	}
}
