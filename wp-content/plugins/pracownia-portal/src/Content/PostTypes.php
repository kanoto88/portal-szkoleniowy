<?php
/**
 * Typy treści i taksonomie. Punkt 2 §3.
 *
 * Taksonomie opisują ofertę (temat, format, grupa docelowa, poziom) i nie przechowują
 * reguł finansowych ani dostępowych. Publikacja wynika z `post_status` (§6).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

final class PostTypes {

	public const TRAINING = 'psz_training';
	public const EVENT    = 'psz_event';
	public const TRAINER  = 'psz_trainer';
	public const LOCATION = 'psz_location';

	/** Podnieść przy zmianie adresów (slugów, archiwów); wtyczka odświeża wtedy reguły przepisywania raz. */
	public const REWRITE_VERSION = '4';

	public const OPTION_REWRITE = 'pracownia_portal_rewrite_version';

	public const TAXONOMIES = array(
		'psz_topic'    => 'Temat',
		'psz_format'   => 'Format',
		'psz_audience' => 'Grupa docelowa',
		'psz_level'    => 'Poziom',
	);

	public static function register(): void {
		self::type( self::TRAINING, 'Szkolenia', 'Szkolenie', true, 'szkolenia', array( 'title', 'editor', 'excerpt', 'thumbnail' ), 'dashicons-welcome-learn-more' );
		self::type( self::EVENT, 'Terminy', 'Termin', true, 'terminy', array( 'title' ), 'dashicons-calendar-alt' );
		self::type( self::TRAINER, 'Prowadzący', 'Prowadzący', true, 'prowadzacy', array( 'title', 'editor', 'excerpt', 'thumbnail' ), 'dashicons-id' );
		// Lokalizacja nie ma własnej strony publicznej; jej dane wchodzą do widoku terminu.
		self::type( self::LOCATION, 'Lokalizacje', 'Lokalizacja', false, '', array( 'title' ), 'dashicons-location' );

		// Kalendarz terminów: /terminy/kalendarz/ (Punkt 3 §4), przed regułą pojedynczego terminu.
		add_rewrite_rule( '^raty/([0-9]+)/potwierdzenie/?$', 'index.php?post_type=' . self::EVENT . '&psz_view=installment_result&psz_raty=$matches[1]', 'top' );
		add_rewrite_rule( '^raty/([0-9]+)/?$', 'index.php?post_type=' . self::EVENT . '&psz_view=installments&psz_raty=$matches[1]', 'top' );
		add_rewrite_rule( '^terminy/kalendarz/?$', 'index.php?post_type=' . self::EVENT . '&psz_view=calendar', 'top' );

		foreach ( self::TAXONOMIES as $slug => $label ) {
			register_taxonomy(
				$slug,
				array( self::TRAINING ),
				array(
					'label'             => $label,
					'public'            => true,
					'hierarchical'      => false,
					'show_in_rest'      => true,
					'show_admin_column' => true,
					'rewrite'           => array( 'slug' => str_replace( 'psz_', 'szkolenia-', $slug ), 'with_front' => false ),
				)
			);
		}
	}

	/** Odświeża reguły adresów po zmianie wersji; wywoływane po rejestracji typów (init, późny priorytet). */
	public static function maybe_flush_rewrites(): void {
		if ( get_option( self::OPTION_REWRITE ) !== self::REWRITE_VERSION ) {
			flush_rewrite_rules( false );
			update_option( self::OPTION_REWRITE, self::REWRITE_VERSION, false );
		}
	}

	/** @param list<string> $supports */
	private static function type( string $type, string $plural, string $singular, bool $public, string $slug, array $supports, string $icon ): void {
		// Dopełniacz/biernik do przycisków: „Dodaj szkolenie”, a nie „Dodaj wpis”.
		$acc = array( 'Szkolenie' => 'szkolenie', 'Termin' => 'termin', 'Prowadzący' => 'prowadzącego', 'Lokalizacja' => 'lokalizację' )[ $singular ] ?? strtolower( $singular );
		register_post_type(
			$type,
			array(
				'labels'       => array(
					'name'          => $plural,
					'singular_name' => $singular,
					'add_new'       => 'Dodaj ' . $acc,
					'add_new_item'  => 'Dodaj ' . $acc,
					'edit_item'     => 'Edytuj ' . $acc,
				),
				'public'       => $public,
				'show_ui'      => true,
				'show_in_rest' => true,
				'has_archive'  => $public ? $slug : false,
				'supports'     => array_merge( $supports, array( 'custom-fields' ) ),
				'rewrite'      => $public ? array( 'slug' => $slug, 'with_front' => false ) : false,
				'menu_icon'    => $icon,
				// Własne uprawnienia (§27) wprowadzi osobny krok; do tego czasu domyślne `post`.
				'map_meta_cap' => true,
			)
		);
	}
}
