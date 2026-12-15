<?php
// Dane przykładowe: treści sekcji strony terminu (O szkoleniu, Sprawdź przed szkoleniem, Dla kogo, Materiały,
// Metoda pracy, Nagranie, FAQ, notka pod przyciskiem) i krótkie opisy prowadzących. Teksty wg makiety 18,
// oznaczone jako przykład; nawiasy [..] to miejsca do uzupełnienia. Uzupełnia tylko puste pola (można uruchamiać wielokrotnie).
// Uruchamiane przez: wp eval-file tools/seed-demo-sekcje.php.
use Pracownia\Portal\Content\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Uruchom przez: wp eval-file\n" );
	exit( 1 );
}
if ( ! class_exists( PostTypes::class ) ) {
	fwrite( STDERR, "Wtyczka pracownia-portal musi być aktywna.\n" );
	exit( 1 );
}

$sample = array(
	'about'        => "Szkolenie (przykład) łączy krótkie wprowadzenie teoretyczne z pracą na przypadkach. Uczestnicy poznają kluczowe pojęcia i od razu sprawdzają je w praktyce.\n\nSpotkania prowadzimy w małych grupach, żeby było miejsce na pytania, ćwiczenia i omówienie własnych sytuacji zawodowych.",
	'check_before' => "Komputer: laptop lub komputer. Telefon tylko awaryjnie.\nKamera i mikrofon: prosimy o włączoną kamerę podczas ćwiczeń.\nŁącze: stabilne połączenie i ciche miejsce, bez przerw.\nPlatforma: [Zoom / Teams]. Bez instalacji, wystarczy przeglądarka.",
	'for_whom'     => 'Psychoterapeuci, psycholodzy i pedagodzy pracujący z klientami lub uczniami. [Doprecyzować grupę.]',
	'materials'    => 'Skrypt elektroniczny, karty ćwiczeń do wydruku i lista literatury po szkoleniu.',
	'method'       => 'Krótkie wykłady, ćwiczenia w małych grupach, omawianie przypadków, pytania na żywo.',
	'recording'    => '[Do ustalenia: brak nagrania / dostęp przez [N] dni po szkoleniu.]',
	'faq'          => "Co jeśli nie mogę uczestniczyć w terminie na żywo?\nSkontaktuj się z nami: zasady przeniesienia miejsca opisuje regulamin.\n\nCzy będzie nagranie?\n[Do ustalenia.] Informacja pojawi się w sekcji „Nagranie” oraz w mailu po zakupie.\n\nCo jeśli mam problemy z połączeniem?\nPrzed szkoleniem wyślemy instrukcję i dane kontaktowe, a w dniu zajęć pomożemy rozwiązać problemy techniczne.",
	'buy_note'     => 'Bez zakładania konta. Potwierdzenie i szczegóły przyjdą e-mailem po zakupie.',
);

$filled = 0;
foreach ( get_posts( array( 'post_type' => PostTypes::TRAINING, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
	foreach ( $sample as $key => $value ) {
		if ( '' === trim( (string) get_post_meta( $id, 'psz_' . $key, true ) ) ) {
			update_post_meta( $id, 'psz_' . $key, $value );
			++$filled;
		}
	}
}
// Krótkie opisy prowadzących (zajawki): teksty przykładowe nawiązujące do prowadzonych szkoleń, nie biografie.
$bios  = array(
	'Adam Lipszyc'            => '[Przykład] Prowadzi cykl wspólnej lektury tekstów Freuda i autorów, którzy z nim polemizowali. Tekst do uzupełnienia.',
	'Aleksandra Denst-Sadura' => '[Przykład] Współprowadzi szkolenia z psychoanalitycznej pracy z parami. Tekst do uzupełnienia.',
	'Anna Kowalska'           => '[Przykład] Psychoterapeutka; prowadzi kurs wprowadzający do pracy z osobami po doświadczeniach traumatycznych. Tekst do uzupełnienia.',
	'Julia Jastrzębska'       => '[Przykład] Prowadzi warsztaty pisania psychoanalitycznego dla terapeutów. Tekst do uzupełnienia.',
	'Julia Lewicka'           => '[Przykład] Superwizorka; prowadzi szkolenia o superwizji i profilaktyce wypalenia zawodowego. Tekst do uzupełnienia.',
	'Maja Tuszewska'          => '[Przykład] Współprowadzi szkolenia z psychoanalitycznej pracy z parami. Tekst do uzupełnienia.',
	'Marta Zielińska'         => '[Przykład] Psychoterapeutka; prowadzi seminaria o relacji i dialogu w parze. Tekst do uzupełnienia.',
	'Piotr Nowak'             => '[Przykład] Psycholog; opis do uzupełnienia.',
);
$generic = array( 'Krótki opis przykładowy: doświadczenie i obszary pracy. Tekst do uzupełnienia.', '' );
$intro   = 0;
foreach ( get_posts( array( 'post_type' => PostTypes::TRAINER, 'post_status' => 'any', 'numberposts' => -1 ) ) as $t ) {
	// Nadpisujemy tylko puste i wcześniejsze opisy ogólne; ręcznie wpisane zostają.
	if ( in_array( trim( (string) $t->post_excerpt ), $generic, true ) ) {
		wp_update_post( array( 'ID' => $t->ID, 'post_excerpt' => $bios[ $t->post_title ] ?? 'Krótki opis przykładowy: doświadczenie i obszary pracy. Tekst do uzupełnienia.' ) );
		++$intro;
	}
}
// Zapisana w bazie kopia nagłówka ze starym logo (Custom HTML) przesłania plik motywu — usuń ją, by działał blok Logo witryny.
$stare = get_posts( array( 'post_type' => 'wp_template_part', 'post_status' => 'any', 'name' => 'header', 'numberposts' => -1 ) );
foreach ( $stare as $tp ) {
	echo 'Zapisany nagłówek #' . $tp->ID . ' (' . $tp->post_status . '), logo-html: ' . ( false !== strpos( $tp->post_content, 'psz-logo' ) ? 'tak' : 'nie' ) . ', site-logo: ' . ( false !== strpos( $tp->post_content, 'wp:site-logo' ) ? 'tak' : 'nie' ) . ".\n";
	// Zapisana kopia bez bloku menu rozwijanego przesłania plik motywu, więc nowy nagłówek by się nie pojawił.
	if ( false !== strpos( $tp->post_content, 'psz-logo' ) && false === strpos( $tp->post_content, 'pracownia/megamenu' ) ) {
		wp_delete_post( $tp->ID, true );
		echo "Usunięto zapisaną kopię nagłówka (zastąpi ją nagłówek z motywu).\n";
	}
}
// Zapisany nagłówek z linkami wpisanymi na sztywno przesłania nowy (menu edytowalne z panelu) — usuń go.
$stare = get_posts( array( 'post_type' => 'wp_template_part', 'post_status' => 'any', 'name' => 'header', 'numberposts' => -1 ) );
foreach ( $stare as $tp ) {
	if ( false !== strpos( $tp->post_content, 'wp:navigation-link' ) && false === strpos( $tp->post_content, '"ref"' ) ) {
		wp_delete_post( $tp->ID, true );
		echo "Usunięto zapisaną kopię nagłówka z linkami na sztywno (menu główne edytuje się w Wygląd → Menu strony).\n";
	}
}
echo 'Menu główne: #' . \Pracownia\Portal\Admin\MainMenu::ensure() . ".\n";
$blogname = trim( (string) get_option( 'blogname' ) );
if ( '' === $blogname || 'PP' === $blogname ) {
	update_option( 'blogname', 'Pracownia Rozwoju' );
}
echo "Uzupełniono pól szkoleń: {$filled}, opisów prowadzących: {$intro}.\n";
