<?php
/**
 * Panel uczestnika i logowanie w wariancie A (makieta Panel-A): wąski czarny pas, menu sekcji z boku,
 * pulpit z najbliższym szkoleniem i listą „Moje szkolenia” z zamówień. Materiały, certyfikaty i raty
 * dojdą jako osobne sekcje (Punkt 1 §11, Punkt 3 §15).
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\ProductService;
use Pracownia\Portal\Domain\PolishDate;

final class AccountPanel {

	private static bool $done = false;

	public static function register(): void {
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu' ), 20 );
		add_filter( 'render_block_core/post-title', array( self::class, 'title' ), 10, 1 );
		add_filter( 'woocommerce_locate_template', array( self::class, 'locate' ), 20, 2 );
		add_filter( 'woocommerce_address_to_edit', array( self::class, 'address_fields' ), 20, 2 );
		add_action( 'woocommerce_before_customer_login_form', array( self::class, 'login_open' ), 1 );
		add_action( 'woocommerce_after_customer_login_form', array( self::class, 'login_close' ), 99 );
	}

	/**
	 * @param array<string,string> $items
	 * @return array<string,string>
	 */
	public static function menu( array $items ): array {
		$labels = array( 'dashboard' => 'Pulpit', 'orders' => 'Zamówienia', 'edit-address' => 'Dane do faktury', 'edit-account' => 'Dane konta', 'customer-logout' => 'Wyloguj się' );
		unset( $items['downloads'] );
		foreach ( $labels as $key => $label ) {
			if ( isset( $items[ $key ] ) ) {
				$items[ $key ] = $label;
			}
		}
		return $items;
	}

	public const TEMPLATES = array( 'myaccount/dashboard.php', 'myaccount/my-address.php', 'myaccount/form-edit-address.php', 'myaccount/form-edit-account.php', 'myaccount/orders.php' );

	public static function locate( string $template, string $name ): string {
		$own = dirname( __DIR__, 2 ) . '/templates/' . $name;
		return in_array( $name, self::TEMPLATES, true ) && is_readable( $own ) ? $own : $template;
	}

	/**
	 * Pola edycji danych do faktury: bez drugiej linii adresu, województwa i nazwy firmy WooCommerce
	 * (firmę i NIP podaje się w polach zamówienia, widocznych w „Dane konta”); kod i miasto obok siebie.
	 *
	 * @param array<string,array<string,mixed>> $fields
	 * @return array<string,array<string,mixed>>
	 */
	public static function address_fields( array $fields, string $type ): array {
		if ( 'billing' !== $type ) {
			return $fields;
		}
		unset( $fields['billing_address_2'], $fields['billing_state'], $fields['billing_company'] );
		$half = array( 'billing_first_name' => 'form-row-first', 'billing_last_name' => 'form-row-last', 'billing_postcode' => 'form-row-first', 'billing_city' => 'form-row-last', 'billing_phone' => 'form-row-first', 'billing_email' => 'form-row-last' );
		foreach ( $fields as $key => $f ) {
			$fields[ $key ]['class'] = array( $half[ $key ] ?? 'form-row-wide' );
		}
		if ( isset( $fields['billing_address_1'] ) ) {
			$fields['billing_address_1']['placeholder'] = 'Ulica i numer';
		}
		return $fields;
	}

	/** Wartość dodatkowego pola zamówienia (blokowy checkout) zapisana przy kliencie. */
	private static function extra( \WC_Customer $c, string $key ): string {
		try {
			if ( class_exists( '\\Automattic\\WooCommerce\\Blocks\\Package' ) && class_exists( '\\Automattic\\WooCommerce\\Blocks\\Domain\\Services\\CheckoutFields' ) ) {
				$svc = \Automattic\WooCommerce\Blocks\Package::container()->get( \Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class );
				if ( method_exists( $svc, 'get_field_from_object' ) ) {
					$v = $svc->get_field_from_object( $key, $c, 'other' );
					if ( '' !== (string) $v ) {
						return (string) $v;
					}
				}
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		return (string) get_user_meta( $c->get_id(), '_wc_other/' . $key, true );
	}

	/**
	 * Dane do faktury do karty w panelu.
	 *
	 * @return array{empty:bool,rows:array<string,string>}
	 */
	public static function billing( int $userId ): array {
		if ( $userId <= 0 || ! class_exists( '\\WC_Customer' ) ) {
			return array( 'empty' => true, 'rows' => array() );
		}
		$c       = new \WC_Customer( $userId );
		$name    = trim( $c->get_billing_first_name() . ' ' . $c->get_billing_last_name() );
		$company = trim( self::extra( $c, \Pracownia\Portal\Content\CheckoutConsents::COMPANY ) );
		$firm    = in_array( strtolower( self::extra( $c, \Pracownia\Portal\Content\CheckoutConsents::BUYER ) ), array( '1', 'true', 'yes' ), true );
		$nip     = trim( self::extra( $c, \Pracownia\Portal\Content\CheckoutConsents::NIP ) );
		$street  = trim( $c->get_billing_address_1() . ' ' . $c->get_billing_address_2() );
		$city    = trim( $c->get_billing_postcode() . ' ' . $c->get_billing_city() );
		$country = $c->get_billing_country();
		$cname   = function_exists( 'WC' ) && '' !== $country && 'PL' !== $country ? (string) ( WC()->countries->get_countries()[ $country ] ?? $country ) : '';
		$rows    = array_filter(
			array(
				'Imię i nazwisko' => $name,
				'Firma'           => $firm || '' !== $nip ? $company : '',
				'NIP'             => $firm || '' !== $company ? $nip : '',
				'Adres'           => trim( $street . "\n" . $city . ( '' !== $cname ? "\n" . $cname : '' ) ),
				'E-mail'          => $c->get_billing_email(),
				'Telefon'         => $c->get_billing_phone(),
			),
			static fn( $v ) => '' !== trim( (string) $v )
		);
		return array( 'empty' => '' === $name && '' === $street, 'rows' => $rows );
	}

	/** Tytuł strony konta zamieniony na wąski czarny pas (jak Terminy, FAQ, Kontakt). */
	public static function title( string $html ): string {
		if ( self::$done || is_admin() || ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return $html;
		}
		self::$done = true;
		if ( ! is_user_logged_in() ) {
			$lost = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'lost-password' );
			return PageBand::band( 'Panel uczestnika', $lost ? 'Nowe hasło' : 'Zaloguj się', $lost ? 'Podaj adres e-mail z zamówienia, a wyślemy link do ustawienia hasła.' : 'Twoje szkolenia, zamówienia i dane w jednym miejscu.', null );
		}
		$user  = wp_get_current_user();
		$name  = trim( (string) $user->first_name );
		$count = count( self::trainings( (int) $user->ID ) );
		$endpoint = function_exists( 'WC' ) ? (string) WC()->query->get_current_endpoint() : '';
		$titles   = array( 'orders' => 'Zamówienia', 'view-order' => 'Szczegóły zamówienia', 'edit-address' => 'Dane do faktury', 'edit-account' => 'Dane konta', 'payment-methods' => 'Metody płatności' );
		if ( '' !== $endpoint && isset( $titles[ $endpoint ] ) ) {
			return PageBand::band( 'Panel uczestnika', $titles[ $endpoint ], '', null );
		}
		$lead = 0 === $count ? 'Tu zobaczysz szkolenia, na które się zapiszesz.' : 'Twoje szkolenia i zamówienia w jednym miejscu.';
		return PageBand::band( 'Panel uczestnika', self::greeting() . ( '' !== $name ? ', ' . $name : '' ), $lead, $count > 0 ? array( (string) $count, self::plural( $count ) ) : null );
	}

	/** „Dzień dobry” od 5:00 do 18:59, „Dobry wieczór” od 19:00 do 4:59 (czas strony). */
	public static function greeting( ?int $hour = null ): string {
		$h = $hour ?? (int) wp_date( 'G' );
		return $h >= 5 && $h < 19 ? 'Dzień dobry' : 'Dobry wieczór';
	}

	public static function login_open(): void {
		echo '<div class="psz-login"><div class="psz-login__form">';
	}

	public static function login_close(): void {
		echo '</div><aside class="psz-login__aside"><h2>Pierwszy raz tutaj?</h2>'
			. '<p>Konto i hasło ustawisz przy zapisie na szkolenie. Jeśli nie pamiętasz hasła, wyślemy link do ustawienia nowego na adres e-mail z zamówienia.</p>'
			. '<ul><li>harmonogram i miejsce każdego spotkania</li><li>Twoje zamówienia i dane do faktury</li><li>materiały i certyfikaty (wkrótce)</li><li>raty: terminy i kwoty (wkrótce)</li></ul></aside></div>';
	}

	/**
	 * Szkolenia z zamówień użytkownika (bez anulowanych, nieudanych i zwróconych), od najbliższego.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function trainings( int $userId ): array {
		static $cache = array();
		if ( isset( $cache[ $userId ] ) ) {
			return $cache[ $userId ];
		}
		if ( $userId <= 0 || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'customer_id' => $userId,
				'status'      => array( 'pending', 'on-hold', 'processing', 'completed', 'inst-active', 'inst-overdue', 'inst-paid' ),
				'limit'       => 100,
			)
		);
		$now = current_time( 'Y-m-d H:i:s' );
		$out = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			foreach ( $order->get_items() as $item ) {
				if ( ! $item instanceof \WC_Order_Item_Product ) {
					continue;
				}
				$row = self::row( (int) $item->get_product_id(), $order, $now );
				if ( null !== $row ) {
					$out[] = $row;
				}
			}
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				if ( $a['past'] !== $b['past'] ) {
					return $a['past'] ? 1 : -1;
				}
				return $a['past'] ? strcmp( (string) $b['starts'], (string) $a['starts'] ) : strcmp( (string) $a['starts'], (string) $b['starts'] );
			}
		);
		return $cache[ $userId ] = $out;
	}

	/** @return array<string,mixed>|null */
	private static function row( int $productId, \WC_Order $order, string $now ): ?array {
		$status = self::status( $order );
		$event  = (int) get_post_meta( $productId, ProductService::EVENT_LINK, true );
		if ( $event > 0 ) {
			$e = EventData::load( $event );
			if ( null === $e ) {
				return null;
			}
			$sessions = array_values( array_filter( (array) $e['sessions'], static fn( array $s ): bool => 'scheduled' === ( $s['session_status'] ?? '' ) ) );
			$first    = $sessions[0] ?? null;
			$last     = array() !== $sessions ? $sessions[ count( $sessions ) - 1 ] : null;
			$past     = null !== $last && (string) $last['ends_local'] < $now;
			$next     = null;
			foreach ( $sessions as $s ) {
				if ( (string) $s['ends_local'] >= $now ) {
					$next = $s;
					break;
				}
			}
			$plaque = is_array( $e['plaque'] ) ? $e['plaque'] : array( 'day' => '', 'month_year' => '' );
			$where  = $e['is_online'] ? 'Online' : implode( ', ', array_filter( array( (string) ( $e['location']['name'] ?? '' ), (string) ( $e['location']['address'] ?? '' ), (string) ( $e['location']['city'] ?? '' ) ) ) );
			$names  = array_filter( array_map( static fn( array $t ): string => (string) $t['name'], (array) $e['trainers'] ) );
			return array(
				'title'    => (string) $e['title'],
				'url'      => (string) $e['url'],
				'day'      => (string) $plaque['day'],
				'month'    => mb_strtoupper( mb_substr( (string) $plaque['month_year'], 0, 3 ) ),
				'month_long' => mb_strtoupper( (string) $plaque['month_year'] ),
				'meta'     => implode( ' · ', array_filter( array( $e['is_online'] ? 'Online' : 'Na żywo · ' . (string) ( $e['location']['city'] ?? '' ), count( $sessions ) > 1 ? count( $sessions ) . ' spotkania' : '', (string) $e['range'] ) ) ),
				'where'    => $where,
				'trainers' => implode( ', ', $names ),
				'next'     => null !== $next ? \Pracownia\Portal\Mail\OrderMailView::sessionText( (string) $next['starts_local'], (string) $next['ends_local'] ) : '',
				'starts'   => null !== $first ? (string) $first['starts_local'] : '',
				'past'     => $past,
				'status'   => $past ? array( 'Zakończone', 'past' ) : $status,
				'order'    => $order,
			);
		}
		$training = (int) get_post_meta( $productId, ProductService::TRAINING_LINK, true );
		if ( $training > 0 && 'publish' === get_post_status( $training ) ) {
			return array( 'title' => get_the_title( $training ), 'url' => (string) get_permalink( $training ), 'day' => '∞', 'month' => 'KURS', 'month_long' => 'KURS ONLINE', 'meta' => 'Kurs online do samodzielnej pracy', 'where' => 'Online', 'trainers' => '', 'next' => '', 'starts' => '9999', 'past' => false, 'status' => $status, 'order' => $order );
		}
		return null;
	}

	/** @return array{0:string,1:string} etykieta stanu i klasa (ok / wait / past) */
	private static function status( \WC_Order $order ): array {
		switch ( $order->get_status() ) {
			case 'processing':
			case 'completed':
				return array( 'Opłacone', 'ok' );
			case 'inst-paid':
				return array( 'Raty spłacone', 'ok' );
			case 'inst-active':
				return array( 'Płatność w ratach', 'ok' );
			case 'inst-overdue':
				return array( 'Zaległa rata', 'wait' );
			default:
				return array( 'Czeka na wpłatę', 'wait' );
		}
	}

	private static function plural( int $n ): string {
		if ( 1 === $n ) {
			return 'szkolenie';
		}
		return ( $n % 10 >= 2 && $n % 10 <= 4 && ( $n % 100 < 12 || $n % 100 > 14 ) ) ? 'szkolenia' : 'szkoleń';
	}
}
