<?php
// Dane przykładowe: strona /kontakt/ z danymi kontaktowymi i informacją o współpracy (prowadzenie szkoleń).
// Dane w [nawiasach] są do uzupełnienia. Tworzy stronę /kontakt/ albo uzupełnia pustą; stronie z jakąkolwiek treścią nie zmienia.
// Uruchamiane przez: wp eval-file tools/seed-demo-kontakt.php.

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}

$block = static function ( string $title, string $html ): string {
	return '<!-- wp:group {"className":"psz-contact__card"} --><div class="wp-block-group psz-contact__card"><!-- wp:heading {"level":3} --><h3 class="wp-block-heading">' . esc_html( $title ) . '</h3><!-- /wp:heading -->'
		. '<!-- wp:html -->' . $html . '<!-- /wp:html --></div><!-- /wp:group -->';
};

$cards  = $block( 'Pytania o szkolenia i zapisy', '<p><a href="mailto:[kontakt@twojadomena.pl]">[kontakt@twojadomena.pl]</a><br>Odpowiadamy w dni robocze, zwykle w ciągu [1–2] dni.</p>' );
$cards .= $block( 'Telefon', '<p><a href="tel:[+48 000 000 000]">[+48 000 000 000]</a><br>[pn–pt, 10:00–16:00]</p>' );
$cards .= $block( 'Dane organizatora', '<p>[Pełna nazwa organizatora]<br>[Ulica i numer, kod pocztowy, miasto]<br>NIP [000-000-00-00]</p>' );

$content = '<!-- wp:group {"className":"psz-contact"} --><div class="wp-block-group psz-contact">'
	. '<!-- wp:paragraph --><p>Masz pytanie o szkolenie, płatność albo udział? Napisz lub zadzwoń. Odpowiemy tak szybko, jak to możliwe.</p><!-- /wp:paragraph -->'
	. '<!-- wp:group {"className":"psz-contact__grid"} --><div class="wp-block-group psz-contact__grid">' . $cards . '</div><!-- /wp:group -->'
	. '<!-- wp:group {"className":"psz-contact__collab"} --><div class="wp-block-group psz-contact__collab">'
	. '<!-- wp:heading --><h2 class="wp-block-heading">Poprowadź szkolenie z nami</h2><!-- /wp:heading -->'
	. '<!-- wp:paragraph --><p>Szukamy psychoterapeutów, superwizorów i psychologów z praktyką kliniczną, którzy chcą dzielić się wiedzą. Możesz zaproponować własne szkolenie, warsztat albo cykl spotkań, na żywo lub online. Zajmujemy się organizacją, zapisami, płatnościami i promocją, a Ty skupiasz się na treści.</p><!-- /wp:paragraph -->'
	. '<!-- wp:list --><ul class="wp-block-list"><li>Napisz do nas, o czym chcesz mówić i dla kogo jest szkolenie.</li><li>Dołącz krótkie CV lub opis swojego doświadczenia.</li><li>Odpowiemy i umówimy rozmowę o szczegółach. [Doprecyzować proces i warunki współpracy.]</li></ul><!-- /wp:list -->'
	. '<!-- wp:html --><p><a class="psz-btn psz-btn--red" href="mailto:[wspolpraca@twojadomena.pl]?subject=Propozycja%20szkolenia">Napisz o współpracy →</a></p><!-- /wp:html -->'
	. '</div><!-- /wp:group -->'
	. '</div><!-- /wp:group -->';

$page = get_page_by_path( 'kontakt', OBJECT, 'page' );
if ( $page instanceof WP_Post && '' !== trim( wp_strip_all_tags( $page->post_content ) ) ) {
	echo "Strona /kontakt/ ma już treść, nie zmieniam jej.\n";
	return;
}
$data = array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Kontakt', 'post_name' => 'kontakt', 'post_content' => $content );
$id   = $page instanceof WP_Post ? wp_update_post( $data + array( 'ID' => $page->ID ), true ) : wp_insert_post( $data, true );
if ( is_wp_error( $id ) ) {
	fwrite( STDERR, 'Nie udało się zapisać strony Kontakt: ' . $id->get_error_message() . "\n" );
	exit( 1 );
}
echo 'Strona Kontakt gotowa: ' . get_permalink( (int) $id ) . "\n";
