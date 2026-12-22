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
	public const BUYER      = 'formaotwarta/kupuje-jako-firma';
	public const COMPANY    = 'formaotwarta/firma-nazwa';
	public const NIP        = 'formaotwarta/firma-nip';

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
		add_action( 'woocommerce_blocks_validate_location_contact_fields', array( self::class, 'validate_buyer' ), 10, 2 );
		add_action( 'wp_footer', array( self::class, 'links_script' ) );
	}

	public static function fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		$p = self::products();
		// Nabywca: pole wyboru „firma” (bez zaznaczenia = osoba prywatna); skrypt pokazuje je jako dwa kafelki
		// i ukrywa pola firmy dla osoby prywatnej. Wymagalność nazwy i NIP sprawdza serwer (validate_buyer).
		woocommerce_register_additional_checkout_field( array( 'id' => self::BUYER, 'label' => 'Kupuję jako firma (faktura na firmę)', 'location' => 'contact', 'type' => 'checkbox' ) );
		woocommerce_register_additional_checkout_field( array( 'id' => self::COMPANY, 'label' => 'Nazwa firmy', 'location' => 'contact', 'type' => 'text', 'required' => false ) );
		woocommerce_register_additional_checkout_field( array( 'id' => self::NIP, 'label' => 'NIP', 'location' => 'contact', 'type' => 'text', 'required' => false ) );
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
		if ( ! self::placingOrder() ) {
			return;
		}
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
	 * Firma: nazwa i poprawny NIP (10 cyfr z sumą kontrolną).
	 *
	 * @param array<string,mixed> $fields
	 */
	public static function validate_buyer( WP_Error $errors, array $fields ): void {
		if ( ! self::placingOrder() ) {
			return;
		}
		$v = $fields[ self::BUYER ] ?? false;
		if ( true !== $v && '1' !== $v && 'firma' !== $v ) {
			return;
		}
		if ( '' === trim( (string) ( $fields[ self::COMPANY ] ?? '' ) ) ) {
			$errors->add( 'psz_company', 'Podaj nazwę firmy.' );
		}
		if ( ! self::validNip( (string) ( $fields[ self::NIP ] ?? '' ) ) ) {
			$errors->add( 'psz_nip', 'Podaj poprawny NIP firmy (10 cyfr).' );
		}
	}

	/**
	 * Zgody i dane firmy sprawdzamy dopiero przy składaniu zamówienia (POST), nie przy każdej aktualizacji
	 * formularza (PUT/PATCH po zmianie pola) — inaczej błąd „Zaakceptuj Regulamin” pojawiał się od razu.
	 */
	private static function placingOrder(): bool {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		// Aktualizacje z formularza idą jako POST z nagłówkiem X-HTTP-Method-Override: PUT (apiFetch) albo z ?_method=PUT.
		$override = isset( $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ) ? strtoupper( (string) $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$param    = isset( $_GET['_method'] ) ? strtoupper( (string) $_GET['_method'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
		foreach ( array( $method, $override, $param ) as $m ) {
			if ( in_array( $m, array( 'PUT', 'PATCH' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	public static function validNip( string $nip ): bool {
		$d = (string) preg_replace( '/\D/', '', preg_replace( '/^PL/i', '', trim( $nip ) ) ?? '' );
		if ( 10 !== strlen( $d ) ) {
			return false;
		}
		$w   = array( 6, 5, 7, 2, 3, 4, 5, 6, 7 );
		$sum = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += $w[ $i ] * (int) $d[ $i ];
		}
		return $sum % 11 === (int) $d[9];
	}

	/** Adres Regulaminu: strona regulaminu WooCommerce, inaczej strona /regulamin/. */
	public static function termsUrl(): string {
		$id = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
		if ( $id < 1 ) {
			$page = get_page_by_path( 'regulamin' );
			$id   = $page instanceof \WP_Post ? (int) $page->ID : 0;
		}
		return $id > 0 ? (string) get_permalink( $id ) : home_url( '/regulamin/' );
	}

	/**
	 * Pola wyboru WooCommerce nie przyjmują linków w etykiecie: słowo „Regulaminem” zamieniamy w link po wyrenderowaniu
	 * (obserwator, bo formularz jest budowany w przeglądarce).
	 */
	public static function links_script(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		$url = wp_json_encode( self::termsUrl() );
		echo '<script>(function(){var u=' . $url . ';function run(){var h=document.querySelector("#order-fields .wc-block-components-checkout-step__title");if(h&&h.textContent!=="Zgody"){h.textContent="Zgody";}document.querySelectorAll(".wc-block-checkout label, .wc-block-components-checkbox__label").forEach(function(l){if(l.querySelector("a.psz-terms-link")){return;}var w=document.createTreeWalker(l,NodeFilter.SHOW_TEXT);var n;while((n=w.nextNode())){var i=n.nodeValue.indexOf("Regulaminem serwisu");if(i<0){continue;}var a=document.createElement("a");a.href=u;a.target="_blank";a.rel="noopener";a.className="psz-terms-link";a.textContent="Regulaminem";a.addEventListener("click",function(e){e.stopPropagation();});var rest=n.splitText(i);rest.nodeValue=rest.nodeValue.slice("Regulaminem".length);rest.parentNode.insertBefore(a,rest);break;}});}function byLabel(t){var ls=document.querySelectorAll(".wc-block-checkout label");for(var i=0;i<ls.length;i++){if(ls[i].textContent.trim().indexOf(t)===0){return ls[i];}}return null;}function wrap(l){return l?(l.closest(".wc-block-components-text-input, .wc-block-components-checkbox")||l.parentNode):null;}function buyer(){var l=byLabel("Kupuję jako firma");if(!l){return;}var box=wrap(l);var cb=box.querySelector("input[type=checkbox]");if(!cb){return;}var tiles=document.querySelector(".psz-buyer");if(!tiles||tiles.nextElementSibling!==box){if(tiles){tiles.remove();}tiles=document.createElement("div");tiles.className="psz-buyer";tiles.setAttribute("role","radiogroup");tiles.setAttribute("aria-label","Kupuję jako");[["0","Osoba prywatna"],["1","Firma (faktura na firmę)"]].forEach(function(o){var b=document.createElement("button");b.type="button";b.className="psz-buyer__tile";b.setAttribute("role","radio");b.dataset.v=o[0];b.textContent=o[1];b.addEventListener("click",function(){var want=b.dataset.v==="1";if(cb.checked!==want){cb.click();}setTimeout(sync,0);});tiles.appendChild(b);});box.parentNode.insertBefore(tiles,box);box.classList.add("psz-buyer__native");}sync();}function sync(){var l=byLabel("Kupuję jako firma");if(!l){return;}var cb=wrap(l).querySelector("input[type=checkbox]");var on=!!(cb&&cb.checked);document.querySelectorAll(".psz-buyer__tile").forEach(function(b){b.setAttribute("aria-checked",String((b.dataset.v==="1")===on));});["Nazwa firmy","NIP"].forEach(function(t){var l=byLabel(t);var w=wrap(l);if(!w){return;}w.style.display=on?"":"none";l.childNodes.forEach(function(n){if(n.nodeType===3&&n.nodeValue.indexOf("(opcjonalnie)")>-1){n.nodeValue=n.nodeValue.replace(/\s*\(opcjonalnie\)/,"");}});var i=w.querySelector("input");if(i){i.required=on;i.setAttribute("aria-required",on?"true":"false");}});}var busy=false;new MutationObserver(function(){if(busy){return;}busy=true;run();buyer();busy=false;}).observe(document.body,{childList:true,subtree:true});run();buyer();document.addEventListener("change",function(){setTimeout(sync,0);});function nipOk(v){var d=v.replace(/^PL/i,"").replace(/\D/g,"");if(d.length!==10){return false;}var w=[6,5,7,2,3,4,5,6,7],s=0;for(var i=0;i<9;i++){s+=w[i]*+d[i];}return s%11===+d[9];}function mark(t,msg){var l=byLabel(t);var w=wrap(l);if(!w){return true;}var old=w.querySelector(".psz-field-msg");if(old){old.remove();}w.classList.remove("has-error");if(!msg){return true;}w.classList.add("has-error");var e=document.createElement("div");e.className="wc-block-components-validation-error psz-field-msg";e.setAttribute("role","alert");var p=document.createElement("p");p.textContent=msg;e.appendChild(p);w.appendChild(e);var i=w.querySelector("input");if(i){i.setAttribute("aria-invalid","true");i.addEventListener("input",function(){mark(t,"");i.removeAttribute("aria-invalid");},{once:true});}return false;}document.addEventListener("click",function(ev){var b=ev.target.closest&&ev.target.closest(".wc-block-components-checkout-place-order-button");if(!b){return;}var l=byLabel("Kupuję jako firma");if(!l){return;}var cb=wrap(l).querySelector("input[type=checkbox]");if(!cb||!cb.checked){mark("Nazwa firmy","");mark("NIP","");return;}var nw=wrap(byLabel("Nazwa firmy")),pw=wrap(byLabel("NIP"));var n=nw?nw.querySelector("input").value.trim():"",v=pw?pw.querySelector("input").value.trim():"";var ok1=mark("Nazwa firmy",n?"":"Podaj nazwę firmy");var ok2=mark("NIP",v?(nipOk(v)?"":"Podaj poprawny NIP (10 cyfr)"):"Podaj NIP firmy");if(!ok1||!ok2){ev.preventDefault();ev.stopPropagation();ev.stopImmediatePropagation();var f=(ok1?pw:nw).querySelector("input");if(f){f.focus();}}},true);})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
		$rules   = '';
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
