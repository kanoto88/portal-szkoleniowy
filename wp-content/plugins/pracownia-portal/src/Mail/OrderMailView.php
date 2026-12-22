<?php
/**
 * Maile zamówień w wariancie „C. Bilet” (makieta Mail-C): pasek z logo, plakietka stanu, czarny „bilet”
 * z datą terminu, kwota i dane przelewu. Style są w atrybutach (klienci poczty nie czytają arkuszy),
 * układ na tabelach, bez obrazków (lepsza dostarczalność).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Mail;

use Pracownia\Portal\Content\ProductService;
use Pracownia\Portal\Domain\PolishDate;
use Pracownia\Portal\View\EventData;

final class OrderMailView {

	public const SERIF = "'Source Serif 4',Georgia,'Times New Roman',serif";
	public const SANS  = 'Inter,Arial,Helvetica,sans-serif';
	public const RED   = '#d6202c';
	public const BLACK = '#141414';
	public const MUTED = '#5a5651';
	public const LINE  = '#e6e1da';
	public const BEIGE = '#f3efe9';

	/** Pierwsza pozycja zamówienia, która jest terminem albo kursem: dane do „biletu”. */
	public static function item( \WC_Order $order ): ?array {
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$productId = (int) $item->get_product_id();
			$eventId   = (int) get_post_meta( $productId, ProductService::EVENT_LINK, true );
			if ( $eventId > 0 ) {
				$e = EventData::load( $eventId );
				if ( null !== $e ) {
					return self::fromEvent( $e );
				}
			}
			$trainingId = (int) get_post_meta( $productId, ProductService::TRAINING_LINK, true );
			if ( $trainingId > 0 ) {
				return array( 'kind' => 'course', 'title' => get_the_title( $trainingId ), 'day' => 'KURS', 'month' => 'ONLINE', 'lines' => array( 'Kurs online do samodzielnej pracy' ), 'url' => (string) get_permalink( $trainingId ), 'sessions' => array(), 'first' => '' );
			}
		}
		return null;
	}

	/** @param array<string,mixed> $e dane z EventData::load() */
	public static function fromEvent( array $e ): array {
		$scheduled = array_values( array_filter( (array) $e['sessions'], static fn( array $s ): bool => 'scheduled' === ( $s['session_status'] ?? '' ) ) );
		$sessions  = array();
		foreach ( $scheduled as $s ) {
			$text = self::sessionText( (string) $s['starts_local'], (string) $s['ends_local'] );
			// Wyjątek lokalizacji sesji (Punkt 2 §8): spotkanie w innym miejscu niż termin ma własny adres.
			$v = is_array( $s['venue'] ?? null ) ? $s['venue'] : null;
			if ( null !== $v ) {
				$text .= ' · ' . implode( ', ', array_filter( array( (string) ( $v['name'] ?? '' ), (string) ( $v['address'] ?? '' ), (string) ( $v['city'] ?? '' ) ) ) );
			}
			$sessions[] = $text;
		}
		$lines = array();
		if ( $e['is_online'] ) {
			// Godziny są lokalne dla strefy sesji; przy wydarzeniu online podajemy ją wprost (Punkt 3 §23).
			$tz      = (string) ( $scheduled[0]['timezone'] ?? '' );
			$lines[] = '' !== $tz ? 'Online (czas: ' . $tz . ')' : 'Online';
		} else {
			$l       = (array) $e['location'];
			$lines[] = 'Na żywo · ' . implode( ', ', array_filter( array( (string) ( $l['name'] ?? '' ), (string) ( $l['address'] ?? '' ), (string) ( $l['city'] ?? '' ) ) ) );
		}
		$names = array_filter( array_map( static fn( array $t ): string => (string) $t['name'], (array) $e['trainers'] ) );
		if ( array() !== $names ) {
			$lines[] = 'Prowadzenie: ' . implode( ', ', $names );
		}
		$plaque = is_array( $e['plaque'] ) ? $e['plaque'] : array( 'day' => '', 'month_year' => '' );
		return array(
			'kind'     => 'event',
			'title'    => (string) $e['title'],
			'day'      => (string) $plaque['day'],
			'month'    => mb_strtoupper( (string) $plaque['month_year'] ),
			'lines'    => $lines,
			'url'      => (string) $e['url'],
			'sessions' => $sessions,
			'first'    => isset( $scheduled[0] ) ? PolishDate::full( (string) $scheduled[0]['starts_local'] ) : '',
		);
	}

	/** „sobota, 13 marca 2027, 9:00–16:00”; sesja przez kilka dni ma też datę końca. */
	public static function sessionText( string $start, string $end ): string {
		if ( substr( $start, 0, 10 ) === substr( $end, 0, 10 ) ) {
			return PolishDate::full( $start ) . ', ' . PolishDate::timeRange( $start, $end );
		}
		$time = static fn( string $l ): string => (int) substr( $l, 11, 2 ) . ':' . substr( $l, 14, 2 );
		return PolishDate::full( $start ) . ', ' . $time( $start ) . ' – ' . PolishDate::full( $end ) . ', ' . $time( $end );
	}

	/**
	 * Standardowe punkty rozszerzeń WooCommerce (tabela zamówienia, metadane, dane klienta, w tym firma i NIP
	 * z pól zamówienia). Dane bankowe bramki „Przelew” pokazujemy sami wyżej, więc jej wpis wyłączamy na czas
	 * renderowania, a jej instrukcje (tekst z ustawień) wypisujemy jako akapit.
	 */
	public static function orderDetails( \WC_Order $order, bool $sentToAdmin, bool $plain, $email ): string {
		$gw       = self::bacsGateway();
		$callback = null !== $gw ? array( $gw, 'email_instructions' ) : null;
		$prio     = null !== $callback ? has_action( 'woocommerce_email_before_order_table', $callback ) : false;
		$h        = '';
		if ( false !== $prio ) {
			remove_action( 'woocommerce_email_before_order_table', $callback, (int) $prio );
			$instr = trim( (string) ( $gw->instructions ?? '' ) );
			if ( '' !== $instr && 'bacs' === $order->get_payment_method() && $order->has_status( 'on-hold' ) ) {
				$h .= self::para( wp_kses_post( wptexturize( $instr ) ), true );
			}
		}
		ob_start();
		do_action( 'woocommerce_email_order_details', $order, $sentToAdmin, $plain, $email );
		do_action( 'woocommerce_email_order_meta', $order, $sentToAdmin, $plain, $email );
		do_action( 'woocommerce_email_customer_details', $order, $sentToAdmin, $plain, $email );
		$h .= '<div style="margin-top:28px">' . (string) ob_get_clean() . '</div>';
		if ( false !== $prio ) {
			add_action( 'woocommerce_email_before_order_table', $callback, (int) $prio, 3 );
		}
		return $h;
	}

	private static function bacsGateway(): ?object {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return null;
		}
		$all = WC()->payment_gateways()->payment_gateways();
		return isset( $all['bacs'] ) && is_object( $all['bacs'] ) ? $all['bacs'] : null;
	}

	/**
	 * Tekst bez automatycznych linków poczty: niewidoczny łącznik w cyfrach, „@” i kropkach przerywa
	 * rozpoznawanie adresu, telefonu i e-maila, a tekst wygląda i kopiuje się tak samo.
	 */
	public static function plainText( string $s ): string {
		$h = esc_html( $s );
		$h = (string) preg_replace( '/(\d)(?=\d)/', '$1&#8204;', $h );
		return str_replace( array( '@', '.' ), array( '&#8204;@&#8204;', '&#8204;.' ), $h );
	}

	/** @return list<string> wiersze adresu: nazwa, firma, ulica, kod i miasto, NIP z pól zamówienia, telefon, e-mail */
	public static function addressLines( \WC_Order $order, string $type ): array {
		$get   = static fn( string $f ): string => trim( (string) $order->{"get_{$type}_{$f}"}() );
		$lines = array( trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ), $get( 'company' ), $get( 'address_1' ), $get( 'address_2' ), trim( $get( 'postcode' ) . ' ' . $get( 'city' ) ) );
		$country = $get( 'country' );
		if ( '' !== $country && $country !== (string) WC()->countries->get_base_country() ) {
			$lines[] = (string) ( WC()->countries->get_countries()[ $country ] ?? $country );
		}
		if ( 'billing' === $type ) {
			$lines[] = $get( 'phone' );
			$lines[] = $get( 'email' );
		}
		return array_values( array_filter( $lines, static fn( string $l ): bool => '' !== $l ) );
	}

	/** @param list<string> $lines */
	public static function addressBlock( string $title, array $lines ): string {
		if ( array() === $lines ) {
			return '';
		}
		return '<div style="margin:24px 0 0"><div style="margin:0 0 8px;font:600 12px ' . self::SANS . ';letter-spacing:.12em;text-transform:uppercase;color:' . self::MUTED . '">' . self::esc( $title ) . '</div>'
			. '<div style="font:14px/1.6 ' . self::SANS . ';color:' . self::BLACK . '">' . implode( '<br>', array_map( array( self::class, 'plainText' ), $lines ) ) . '</div></div>';
	}

	public static function esc( string $s ): string {
		return esc_html( $s );
	}

	public static function preheader( string $text ): string {
		return '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent">' . self::esc( $text ) . '</div>';
	}

	public static function status( string $label, bool $ok ): string {
		$bg = $ok ? '#e7f3ea' : '#fdf1dc';
		$fg = $ok ? '#14532d' : '#7a4a00';
		return '<span style="display:inline-block;background:' . $bg . ';color:' . $fg . ';font:600 13px/1 ' . self::SANS . ';padding:7px 12px">● ' . self::esc( $label ) . '</span>';
	}

	public static function heading( string $text ): string {
		return '<h1 style="margin:16px 0 12px;font:500 26px/1.2 ' . self::SERIF . ';color:' . self::BLACK . '">' . self::esc( $text ) . '</h1>';
	}

	public static function para( string $html, bool $muted = false ): string {
		return '<p style="margin:0 0 14px;font:15px/1.6 ' . self::SANS . ';color:' . ( $muted ? self::MUTED : self::BLACK ) . '">' . $html . '</p>';
	}

	/** Czarny „bilet”: data jak na liście terminów, tytuł, miejsce i prowadzący. */
	public static function ticket( array $t ): string {
		$lines = implode( '<br>', array_map( array( self::class, 'esc' ), (array) $t['lines'] ) );
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . self::BLACK . ';margin:8px 0 24px;border-collapse:collapse"><tr>'
			. '<td width="140" style="width:140px;padding:22px 14px;text-align:center;border-right:2px dashed #555;vertical-align:middle">'
			. '<div style="font:500 40px/1 ' . self::SERIF . ';color:#fff">' . self::esc( (string) $t['day'] ) . '</div>'
			. '<div style="margin-top:8px;font:600 11px/1.3 ' . self::SANS . ';letter-spacing:.12em;color:' . self::RED . '">' . self::esc( (string) $t['month'] ) . '</div></td>'
			. '<td style="padding:20px 22px;vertical-align:middle;border-top:4px solid ' . self::RED . '">'
			. '<div style="font:500 20px/1.25 ' . self::SERIF . ';color:#fff;margin:0 0 10px">' . self::esc( (string) $t['title'] ) . '</div>'
			. '<div style="font:14px/1.6 ' . self::SANS . ';color:#d8d4cf">' . $lines . '</div></td></tr></table>';
	}

	/** @param array<int,array{0:string,1:string}> $rows etykieta, HTML wartości */
	public static function rows( array $rows ): string {
		$h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font:14px/1.5 ' . self::SANS . '">';
		foreach ( $rows as $r ) {
			$h .= '<tr><td style="padding:9px 12px 9px 0;border-bottom:1px solid ' . self::LINE . ';color:#77716b;width:150px;vertical-align:top">' . self::esc( $r[0] ) . '</td><td style="padding:9px 0;border-bottom:1px solid ' . self::LINE . ';color:' . self::BLACK . ';vertical-align:top">' . $r[1] . '</td></tr>';
		}
		return $h . '</table>';
	}

	public static function amount( string $label, string $priceHtml ): string {
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . self::BEIGE . ';margin:0 0 8px"><tr><td style="padding:16px 20px;font:15px ' . self::SANS . ';color:' . self::BLACK . '">' . self::esc( $label ) . '</td><td style="padding:16px 20px;text-align:right;font:500 24px ' . self::SERIF . ';color:' . self::BLACK . '">' . $priceHtml . '</td></tr></table>';
	}

	public static function button( string $label, string $url, bool $ghost = false ): string {
		$style = $ghost
			? 'background:#fff;color:' . self::BLACK . ';border:1px solid ' . self::BLACK . ';padding:13px 22px'
			: 'background:' . self::RED . ';color:#fff;border:1px solid ' . self::RED . ';padding:13px 22px';
		return '<a href="' . esc_url( $url ) . '" style="display:inline-block;' . $style . ';font:600 15px ' . self::SANS . ';text-decoration:none;margin:0 8px 8px 0">' . self::esc( $label ) . '</a>';
	}

	/** Dane do przelewu z ustawień płatności „Przelew bankowy” WooCommerce. */
	public static function bankRows( \WC_Order $order ): array {
		$accounts = get_option( 'woocommerce_bacs_accounts', array() );
		$acc      = is_array( $accounts ) && isset( $accounts[0] ) && is_array( $accounts[0] ) ? $accounts[0] : array();
		$rows     = array();
		$holder   = trim( (string) ( $acc['account_name'] ?? '' ) );
		$number   = trim( (string) ( $acc['iban'] ?? '' ) ) ?: trim( (string) ( $acc['account_number'] ?? '' ) );
		if ( '' !== $holder ) {
			$rows[] = array( 'Odbiorca', self::esc( $holder ) );
		}
		if ( '' !== $number ) {
			$rows[] = array( 'Numer konta', '<span style="letter-spacing:.02em">' . self::esc( $number ) . '</span>' );
		}
		if ( '' !== trim( (string) ( $acc['bank_name'] ?? '' ) ) ) {
			$rows[] = array( 'Bank', self::esc( (string) $acc['bank_name'] ) );
		}
		$rows[] = array( 'Tytuł przelewu', '<b>Zamówienie ' . self::esc( (string) $order->get_order_number() ) . '</b>' );
		return $rows;
	}

	/** Pasek z logo (bez obrazka) i numerem zamówienia. */
	public static function top( string $right = '' ): string {
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-bottom:1px solid ' . self::LINE . '"><tr>'
			. '<td style="padding:24px 32px;font:600 24px ' . self::SERIF . ';color:' . self::BLACK . ';letter-spacing:-.03em">F<span style="color:' . self::RED . '">O</span> <span style="font:400 17px ' . self::SANS . ';letter-spacing:0">Forma Otwarta</span></td>'
			. '<td style="padding:24px 32px;text-align:right;font:13px ' . self::SANS . ';color:#77716b">' . self::esc( $right ) . '</td></tr></table>';
	}

	public static function footer(): string {
		$addr = array_filter( array( (string) get_option( 'woocommerce_store_address' ), trim( get_option( 'woocommerce_store_postcode' ) . ' ' . get_option( 'woocommerce_store_city' ) ) ) );
		// Tekst stopki z ustawień WooCommerce tylko, gdy wnosi coś poza domyślnymi znacznikami (nazwa, adres, „Built with WooCommerce”).
		$text = (string) get_option( 'woocommerce_email_footer_text', '' );
		$rest = trim( wp_strip_all_tags( (string) preg_replace( '/\{[a-z_]+\}/', '', $text ) ), " \t\n\r—–-|·" );
		$text = ( '' === $rest || false !== stripos( $text, 'woocommerce' ) ) ? '' : trim( str_replace( array( '{site_title}', '{site_address}', '{site_url}', '{store_address}', '{store_email}' ), array( 'Forma Otwarta', 'formaotwarta.org', 'formaotwarta.org', implode( ', ', $addr ), (string) get_option( 'woocommerce_email_from_address' ) ), $text ) );
		$links = array();
		$terms = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
		if ( $terms > 0 ) {
			$links[] = '<a href="' . esc_url( (string) get_permalink( $terms ) ) . '" style="color:' . self::BLACK . '">Regulamin</a>';
		}
		if ( '' !== get_privacy_policy_url() ) {
			$links[] = '<a href="' . esc_url( get_privacy_policy_url() ) . '" style="color:' . self::BLACK . '">Polityka prywatności</a>';
		}
		$h = '<p style="margin:28px 0 0;padding-top:18px;border-top:1px solid ' . self::LINE . ';font:12px/1.7 ' . self::SANS . ';color:#77716b">Forma Otwarta' . ( array() !== $addr ? ' · ' . self::esc( implode( ', ', $addr ) ) : '' ) . '<br>Pytania? Odpowiedz na tę wiadomość.';
		if ( '' !== $text ) {
			$h .= '<br>' . wp_kses_post( $text );
		}
		if ( array() !== $links ) {
			$h .= '<br>' . implode( ' · ', $links );
		}
		return $h . '</p>';
	}
}
