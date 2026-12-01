<?php
/**
 * Pole „Hero strony głównej” przy szkoleniu: czy pozycja trafia do przewijanego hero i w jakiej kolejności
 * (Punkt 3, B1). Osobna, mała skrzynka z własnym nonce, niezależna od formularza ustawień szkolenia.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Content\PostTypes;

final class HeroBox {

	public const META_FLAG  = '_psz_hero';
	public const META_ORDER = '_psz_hero_order';
	public const MAX_SLIDES = 6;

	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ) );
		add_action( 'save_post_' . PostTypes::TRAINING, array( self::class, 'save' ), 20, 1 );
	}

	public static function add(): void {
		add_meta_box( 'psz_hero_box', 'Hero strony głównej', array( self::class, 'render' ), PostTypes::TRAINING, 'side', 'default' );
	}

	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'psz_hero_' . $post->ID, 'psz_hero_nonce' );
		$on    = '1' === (string) get_post_meta( $post->ID, self::META_FLAG, true );
		$order = (string) get_post_meta( $post->ID, self::META_ORDER, true );
		echo '<p><label><input type="checkbox" name="psz_hero" value="1"' . checked( $on, true, false ) . '> Pokaż w przewijanym hero</label></p>';
		echo '<p><label>Kolejność (1 = pierwszy) <input type="number" min="1" max="99" step="1" class="small-text" name="psz_hero_order" value="' . esc_attr( $order ) . '"></label></p>';
		echo '<p class="description">Zdjęcie slajdu to obrazek wyróżniający (640 × 470 px, ważny obiekt w środku kadru). Na stronie widać najwyżej ' . (int) self::MAX_SLIDES . ' pozycji. Opis to zajawka szkolenia.</p>';
	}

	public static function save( int $postId ): void {
		if ( ! isset( $_POST['psz_hero_nonce'] ) || wp_is_post_autosave( $postId ) || wp_is_post_revision( $postId ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( (string) $_POST['psz_hero_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'psz_hero_' . $postId ) || ! current_user_can( 'edit_post', $postId ) ) {
			return;
		}
		if ( isset( $_POST['psz_hero'] ) && '1' === (string) wp_unslash( $_POST['psz_hero'] ) ) {
			update_post_meta( $postId, self::META_FLAG, '1' );
		} else {
			delete_post_meta( $postId, self::META_FLAG );
		}
		$order = isset( $_POST['psz_hero_order'] ) ? (int) wp_unslash( $_POST['psz_hero_order'] ) : 0;
		if ( $order >= 1 && $order <= 99 ) {
			update_post_meta( $postId, self::META_ORDER, (string) $order );
		} else {
			delete_post_meta( $postId, self::META_ORDER );
		}
	}
}
