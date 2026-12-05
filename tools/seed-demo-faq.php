<?php
// Dane przykładowe: strona /faq/ z przykładowymi pytaniami i odpowiedziami (§ „FAQ: odpowiedzi przed zakupem”).
// Teksty są przykładowe, [..] oznacza miejsce do uzupełnienia. Tworzy stronę o adresie /faq/ albo uzupełnia istniejącą pustą;
// strony z jakąkolwiek treścią nie rusza (także po edycji przykładu). Uruchamiane przez: wp eval-file tools/seed-demo-faq.php.

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}

$sections = array(
	'Zapisy i płatności'       => array(
		array( 'Jak zapisać się na szkolenie?', 'Wybierz szkolenie i termin, kliknij „Kup miejsce” i opłać zamówienie. Konta nie trzeba zakładać; potwierdzenie przyjdzie e-mailem.' ),
		array( 'Czy mogę zapłacić w ratach?', 'Przy wybranych terminach dostępna jest opcja „Wybierz raty”. Warunki i harmonogram zobaczysz w formularzu przed potwierdzeniem.' ),
		array( 'Czy dostanę fakturę?', 'Tak. Dane do faktury podajesz w trakcie składania zamówienia. [Doprecyzować zasady wystawiania faktur.]' ),
		array( 'Czy cena zawiera VAT?', 'Ceny podajemy w kwotach brutto. [Doprecyzować, jeśli usługa jest zwolniona z VAT.]' ),
	),
	'Szkolenia na żywo i online' => array(
		array( 'Jak wygląda szkolenie online?', 'Spotykamy się na platformie [Zoom / Teams]. Link do spotkania wyślemy e-mailem przed terminem. Wystarczy przeglądarka, kamera i mikrofon.' ),
		array( 'Czy szkolenie będzie nagrywane?', '[Do ustalenia.] Informacja o nagraniu jest na stronie każdego terminu w sekcji „Nagranie”.' ),
		array( 'Gdzie odbywają się szkolenia na żywo?', 'Adres i wskazówki dojazdu są na stronie terminu oraz w wiadomości po zakupie.' ),
		array( 'Co jeśli mam problemy z połączeniem?', 'Przed szkoleniem wyślemy instrukcję i dane kontaktowe, a w dniu zajęć pomożemy rozwiązać problemy techniczne.' ),
	),
	'Certyfikaty i materiały'  => array(
		array( 'Czy dostanę certyfikat?', 'Szkolenia z terminami kończą się certyfikatem uczestnictwa po spełnieniu warunków ukończenia opisanych na stronie terminu. Kursy online certyfikatu nie wystawiają.' ),
		array( 'Jakie materiały otrzymam?', 'Zakres materiałów jest opisany na stronie każdego szkolenia w sekcji „Materiały”.' ),
	),
	'Rezygnacja i zmiany'      => array(
		array( 'Czy mogę zrezygnować ze szkolenia?', 'Tak. Zasady rezygnacji i zwrotu opisuje regulamin oraz sekcja „Zasady anulowania” na stronie terminu. [Wpisać terminy i warunki.]' ),
		array( 'Czy mogę przenieść miejsce na inny termin lub na inną osobę?', 'Napisz do nas jak najwcześniej; zasady przeniesienia są w regulaminie. [Doprecyzować.]' ),
		array( 'Co jeśli szkolenie się nie odbędzie?', 'Poinformujemy Cię e-mailem i zaproponujemy inny termin lub zwrot wpłaty.' ),
	),
);

$content = '<!-- wp:paragraph --><p>Odpowiedzi na najczęstsze pytania przed zakupem. Nie znalazłeś odpowiedzi? <a href="/kontakt/">Napisz do nas</a>.</p><!-- /wp:paragraph -->';
foreach ( $sections as $heading => $items ) {
	$content .= '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html( $heading ) . '</h2><!-- /wp:heading -->';
	foreach ( $items as $qa ) {
		$content .= '<!-- wp:details --><details class="wp-block-details"><summary>' . esc_html( $qa[0] ) . '</summary><!-- wp:paragraph --><p>' . esc_html( $qa[1] ) . '</p><!-- /wp:paragraph --></details><!-- /wp:details -->';
	}
}
$content = '<!-- wp:group {"className":"psz-faq-page"} --><div class="wp-block-group psz-faq-page">' . $content . '</div><!-- /wp:group -->';

$page = get_page_by_path( 'faq', OBJECT, 'page' );
if ( $page instanceof WP_Post && '' !== trim( wp_strip_all_tags( $page->post_content ) ) ) {
	echo "Strona /faq/ ma już treść (przykładową lub własną), nie zmieniam jej.\n";
	return;
}
$data = array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Najczęstsze pytania', 'post_name' => 'faq', 'post_content' => $content );
$id   = $page instanceof WP_Post ? wp_update_post( $data + array( 'ID' => $page->ID ), true ) : wp_insert_post( $data, true );
if ( is_wp_error( $id ) ) {
	fwrite( STDERR, 'Nie udało się zapisać strony FAQ: ' . $id->get_error_message() . "\n" );
	exit( 1 );
}
echo "Strona FAQ gotowa: " . get_permalink( (int) $id ) . "\n";
