<?php
/**
 * Zgody i informacje w checkoucie blokowym (dokument 3 „Checkboxy i zgody w WooCommerce”).
 *
 * - regulamin: wymagany zawsze;
 * - kurs VOD: wymagany i widoczny tylko, gdy w koszyku jest kurs z natychmiastowym dostępem;
 * - szkolenie przed upływem 14 dni: wymagany i widoczny tylko dla terminów zaczynających się w ciągu 14 dni (lub trwających);
 * - newsletter: dobrowolny;
 * - informacja o przetwarzaniu danych: tekst w miejscu „Warunki i zasady” bloku zamówienia, bez zgody.
 *
 * Wartości zapisuje WooCommerce w meta zamówienia (`_wc_other/<id>`). Pola zaczynają się puste.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

use WP_Error;

final class CheckoutConsents {

	public const TERMS      = 'formaotwarta/regulamin';
	public const VOD        = 'formaotwarta/dostep-vod';
	public const EARLY      = 'formaotwarta/szkolenie-przed-14-dniami';
	public const NEWSLETTER = 'formaotwarta/newsletter';

	public const TEXT_TERMS      = 'Zapoznałem/am się z Regulaminem serwisu Forma Otwarta i akceptuję jego postanowienia.';
	public const TEXT_VOD        = 'Wyrażam wyraźną zgodę na rozpoczęcie dostarczania zakupionych treści cyfrowych przed upływem 14-dniowego terminu odstąpienia od umowy. Przyjmuję do wiadomości, że z chwilą rozpoczęcia dostarczania treści, po spełnieniu ustawowych warunków, utracę prawo odstąpienia od umowy.';
	public const TEXT_EARLY      = 'Wyraźnie żądam rozpoczęcia świadczenia usługi szkoleniowej przed upływem terminu odstąpienia od umowy. Przyjmuję do wiadomości, że po pełnym wykonaniu usługi utracę prawo odstąpienia od umowy, a w przypadku wcześniejszego odstąpienia mogę być zobowiązany/a do zapłaty proporcjonalnej części ceny za zrealizowaną usługę.';
	public const TEXT_NEWSLETTER = 'Wyrażam zgodę na otrzymywanie od C10 Paweł Dymek, działającego pod marką Forma Otwarta, informacji handlowych i marketingowych, w tym newslettera, za pośrednictwem poczty elektronicznej. Zgodę mogę wycofać w dowolnym momencie.';

	private const EARLY_DAYS = 14;

	/** @var array{courses:list<int>,early:list<int>}|null */
	private static ?array $products = null;

	public static function register(): void {
		add_action( 'woocommerce_init', array( self::class, 'fields' ) );
		add_action( 'woocommerce_blocks_validate_location_order_fields', array( self::class, 'validate' ), 10, 2 );
		add_filter( 'render_block', array( self::class, 'info_text' ), 10, 2 );
	}

	public static function fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		$p = self::products();
		woocommerce_register_additional_checkout_field( array( 'id' => self::TERMS, 'label' => self::TEXT_TERMS, 'location' => 'order', 'type' => 'checkbox', 'required' => true, 'error_message' => 'Zaakceptuj Regulamin, aby złożyć zamówienie.' ) );
		if ( array() !== $p['courses'] ) {
			woocommerce_register_additional_checkout_field( array( 'id' => self::VOD, 'label' => self::TEXT_VOD, 'location' => 'order', 'type' => 'checkbox', 'required' => array( self::contains( $p['courses'] ) ), 'hidden' => array( self::lacks( $p['courses'] ) ), 'error_message' => 'Zakup kursu wymaga zgody na natychmiastowy dostęp.' ) );
		}
		if ( array() !== $p['early'] ) {
			woocommerce_register_additional_checkout_field( array( 'id' => self::EARLY, 'label' => self::TEXT_EARLY, 'location' => 'order', 'type' => 'checkbox', 'required' => array( self::contains( $p['early'] ) ), 'hidden' => array( self::lacks( $p['early'] ) ), 'error_message' => 'Szkolenie zaczyna się przed upływem 14 dni: zaznacz żądanie rozpoczęcia usługi.' ) );
		}
		woocommerce_register_additional_checkout_field( array( 'id' => self::NEWSLETTER, 'label' => self::TEXT_NEWSLETTER, 'location' => 'order', 'type' => 'checkbox' ) );
	}

	/**
	 * Kontrola po stronie serwera, niezależna od reguł w przeglądarce.
	 *
	 * @param array<string,mixed> $fields
	 */
	public static function validate( WP_Error $errors, array $fields ): void {
		if ( empty( $fields[ self::TERMS ] ) ) {
			$errors->add( 'psz_terms', 'Zaakceptuj Regulamin, aby złożyć zamówienie.' );
		}
		$cart = self::cartProducts();
		$p    = self::products();
		if ( array() !== array_intersect( $cart, $p['courses'] ) && empty( $fields[ self::VOD ] ) ) {
			$errors->add( 'psz_vod', 'Zakup kursu wymaga zgody na natychmiastowy dostęp.' );
		}
		if ( array() !== array_intersect( $cart, $p['early'] ) && empty( $fields[ self::EARLY ] ) ) {
			$errors->add( 'psz_early', 'Szkolenie zaczyna się przed upływem 14 dni: zaznacz żądanie rozpoczęcia usługi.' );
		}
	}

	/**
	 * Tekst bloku „Warunki i zasady” zamieniamy na informację o przetwarzaniu danych (bez pola wyboru).
	 *
	 * @param array<string,mixed> $block
	 */
	public static function info_text( string $html, array $block ): string {
		if ( 'woocommerce/checkout-terms-block' !== ( $block['blockName'] ?? '' ) ) {
			return $html;
		}
		$text = esc_attr( self::infoHtml() );
		$html = (string) preg_replace( '/\sdata-(text|checkbox)="[^"]*"/', '', $html );
		return (string) preg_replace( '/<div\b/', '<div data-text="' . $text . '"', $html, 1 );
	}

	public static function infoHtml(): string {
		$privacy = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
		$termsId = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
		$terms   = $termsId > 0 ? (string) get_permalink( $termsId ) : '';
		$policy  = '' !== $privacy ? '<a href="' . esc_url( $privacy ) . '">Polityce prywatności</a>' : 'Polityce prywatności';
		$rules   = '' !== $terms ? ' Regulamin serwisu: <a href="' . esc_url( $terms ) . '">Regulamin</a>.' : '';
		return 'Twoje dane osobowe zostaną wykorzystane w celu realizacji zamówienia i obsługi zakupionych szkoleń. Szczegółowe informacje dotyczące przetwarzania danych znajdują się w ' . $policy . '.' . $rules;
	}

	/** @return array{courses:list<int>,early:list<int>} */
	public static function products(): array {
		if ( null !== self::$products ) {
			return self::$products;
		}
		global $wpdb;
		$courses = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT CAST( meta_value AS UNSIGNED ) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' AND meta_value <> '0'", Fields::PREFIX . 'course_product_id' ) ) );
		$limit   = gmdate( 'Y-m-d H:i:s', time() + self::EARLY_DAYS * DAY_IN_SECONDS );
		$early   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT product_id FROM {$wpdb->prefix}psz_event_index WHERE product_id > 0 AND first_session_utc IS NOT NULL AND first_session_utc < %s", $limit ) ) );
		self::$products = array( 'courses' => array_values( array_filter( $courses ) ), 'early' => array_values( array_filter( $early ) ) );
		return self::$products;
	}

	public static function reset(): void {
		self::$products = null;
	}

	/** @return list<int> */
	private static function cartProducts(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return array();
		}
		$ids = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$ids[] = (int) ( $item['product_id'] ?? 0 );
		}
		return $ids;
	}

	/** @param list<int> $ids @return array<string,mixed> */
	private static function contains( array $ids ): array {
		return array( 'type' => 'object', 'properties' => array( 'cart' => array( 'properties' => array( 'items' => array( 'contains' => array( 'enum' => $ids ) ) ) ) ) );
	}

	/** @param list<int> $ids @return array<string,mixed> */
	private static function lacks( array $ids ): array {
		return array( 'type' => 'object', 'properties' => array( 'cart' => array( 'properties' => array( 'items' => array( 'not' => array( 'contains' => array( 'enum' => $ids ) ) ) ) ) ) );
	}
}
