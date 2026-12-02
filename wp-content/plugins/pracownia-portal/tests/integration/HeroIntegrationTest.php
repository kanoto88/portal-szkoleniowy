<?php
use Pracownia\Portal\Admin\HeroBox;
use Pracownia\Portal\View\HeroViews;
use Pracownia\Portal\View\TrainingData;
use Pracownia\Portal\View\TrainingQuery;

function hero_flag( int $id, int $order = 0 ): void {
	update_post_meta( $id, HeroBox::META_FLAG, '1' );
	if ( $order > 0 ) {
		update_post_meta( $id, HeroBox::META_ORDER, (string) $order );
	}
}

test( 'hero B1: kolejność z pola, limit, pominięte szkice i niezaznaczone', static function (): void {
	$b     = ct_training( 'Hero beta' );
	$a     = ct_training( 'Hero alfa' );
	$c     = ct_training( 'Hero gamma bez kolejności' );
	$plain = ct_training( 'Hero bez flagi' );
	$draft = ct_training( 'Hero szkic' );
	hero_flag( $b, 1 );
	hero_flag( $a, 2 );
	hero_flag( $c );
	hero_flag( $draft, 1 );
	wp_update_post( array( 'ID' => $draft, 'post_status' => 'draft' ) );

	$ids = array_values( array_intersect( TrainingQuery::hero( 6 ), array( $a, $b, $c, $plain, $draft ) ) );
	assert_same( array( $b, $a, $c ), $ids );
	assert_same( 2, count( TrainingQuery::hero( 2 ) ) );
	assert_true( count( TrainingQuery::hero( 99 ) ) <= HeroBox::MAX_SLIDES );

	foreach ( array( $a, $b, $c, $plain, $draft ) as $id ) {
		wp_delete_post( $id, true );
	}
} );

test( 'hero B1: slajdy, przyciski i działanie; jeden slajd bez skryptu', static function (): void {
	$one = ct_training( 'Hero jedyny' );
	$two = ct_course( 'Hero kurs', '99', array( 'access_duration_mode' => 'indefinite' ) );
	hero_flag( $one, 1 );
	$html = HeroViews::slider( array( TrainingData::load( $one ) ) );
	assert_true( false !== strpos( $html, 'data-psz-hero' ) && false !== strpos( $html, 'Hero jedyny' ), $html );
	assert_true( false !== strpos( $html, 'Zobacz szkolenie' ) && false !== strpos( $html, 'Krótkie streszczenie' ), 'działanie i opis' );
	assert_true( false !== strpos( $html, 'psz-hero-slide__art' ), 'ilustracja zastępcza bez zdjęcia' );
	assert_true( false === strpos( $html, 'alt="Hero' ), 'zdjęcie dekoracyjne ma pusty alt' );

	$both = HeroViews::slider( array( TrainingData::load( $one ), TrainingData::load( $two ) ) );
	foreach ( array( 'psz-slide-2', 'Kurs online', 'aria-roledescription="karuzela"', 'aria-current="true"' ) as $needle ) {
		assert_true( false !== strpos( $both, $needle ), "brak „{$needle}”" );
	}
	foreach ( array( 'psz-kind--online', 'psz-btn--black', 'psz-hero-slide__facts', 'psz-icon', 'Dostęp bezterminowo', 'psz-hero-slider__no', 'psz-kind--live', 'psz-btn--red' ) as $needle ) {
		assert_true( false !== strpos( $both, $needle ), "makieta 21: brak „{$needle}”" );
	}
	assert_true( false === strpos( $both, 'data-psz-pause' ) && false === strpos( $both, 'Wstrzymaj' ), 'bez przycisku wstrzymania' );
	assert_same( '', HeroViews::slider( array() ) );
	wp_delete_post( $one, true );
	wp_delete_post( $two, true );
} );

test( 'hero B1: zapis pola — nonce, uprawnienia, flaga i kolejność', static function (): void {
	$id    = ct_training( 'Hero zapis' );
	$prev  = get_current_user_id();
	$kses  = false !== has_filter( 'title_save_pre', 'wp_filter_kses' );
	$admin = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
	wp_set_current_user( $admin );

	$_POST = array( 'psz_hero' => '1', 'psz_hero_order' => '3', 'psz_hero_nonce' => 'zly' );
	HeroBox::save( $id );
	assert_same( '', (string) get_post_meta( $id, HeroBox::META_FLAG, true ) );

	$_POST['psz_hero_nonce'] = wp_create_nonce( 'psz_hero_' . $id );
	HeroBox::save( $id );
	assert_same( '1', (string) get_post_meta( $id, HeroBox::META_FLAG, true ) );
	assert_same( '3', (string) get_post_meta( $id, HeroBox::META_ORDER, true ) );

	$_POST = array( 'psz_hero_order' => '500', 'psz_hero_nonce' => wp_create_nonce( 'psz_hero_' . $id ) );
	HeroBox::save( $id );
	assert_same( '', (string) get_post_meta( $id, HeroBox::META_FLAG, true ), 'odznaczone usuwa flagę' );
	assert_same( '', (string) get_post_meta( $id, HeroBox::META_ORDER, true ), 'kolejność poza zakresem odrzucona' );

	wp_set_current_user( 0 );
	$_POST = array( 'psz_hero' => '1', 'psz_hero_nonce' => wp_create_nonce( 'psz_hero_' . $id ) );
	HeroBox::save( $id );
	assert_same( '', (string) get_post_meta( $id, HeroBox::META_FLAG, true ), 'bez uprawnień nic się nie zapisuje' );
	$_POST = array();
	wp_delete_post( $id, true );

	// Przywróć stan wejściowy (zmiana użytkownika przełącza filtry kses, na których polegają inne testy).
	wp_set_current_user( $prev );
	if ( $kses ) {
		kses_init_filters();
	} else {
		kses_remove_filters();
	}
} );
