<?php
/**
 * Ustawienia → Raty: rachunek bankowy do wpłat, święta do liczenia dni roboczych, dni przed ratą na przypomnienie.
 * Zapis przez `save()` (testowalny); strona tylko sprawdza uprawnienie i nonce.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Domain\Holidays;
use Pracownia\Portal\Domain\Iban;

final class InstallmentSettings {

	private const SLUG   = 'psz-raty';
	private const ACTION = 'psz_save_installment_settings';

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	public static function menu(): void {
		add_options_page( 'Raty', 'Raty', 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * @param array<string,mixed> $in
	 * @return array<string,string> kody błędów; przy błędzie nic nie jest zapisywane
	 */
	public static function save( array $in ): array {
		$e = array();

		$bankIn = trim( (string) ( $in['bank_account'] ?? '' ) );
		$bank   = '' === $bankIn ? '' : Iban::normalizePl( $bankIn );
		if ( null === $bank ) {
			$e['bank_account'] = 'invalid_bank_account';
		}

		$hol = Holidays::parse( (string) ( $in['holidays'] ?? '' ) );
		if ( array() !== $hol['invalid'] ) {
			$e['holidays'] = 'invalid_holiday_date';
		}

		$fin = strtolower( trim( (string) ( $in['finance_email'] ?? '' ) ) );
		if ( '' !== $fin && ( strlen( $fin ) > 190 || false === filter_var( $fin, FILTER_VALIDATE_EMAIL ) ) ) {
			$e['finance_email'] = 'invalid_email';
		}

		$days = FormInput::int( $in['reminder_days'] ?? null );
		if ( ! is_int( $days ) || $days < 1 || $days > 30 ) {
			$e['reminder_days'] = 'range_1_30_required';
		}

		if ( array() !== $e ) {
			return $e;
		}
		update_option( InstallmentOptions::BANK, $bank, false );
		update_option( InstallmentOptions::HOLIDAYS, $hol['dates'], false );
		update_option( InstallmentOptions::REMINDER, $days, false );
		update_option( InstallmentOptions::FINANCE, $fin, false );
		return array();
	}

	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', 403 );
		}
		check_admin_referer( self::ACTION );
		$raw    = isset( $_POST['psz'] ) && is_array( $_POST['psz'] ) ? wp_unslash( $_POST['psz'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$errors = self::save( $raw );
		$args   = array( 'page' => self::SLUG, 'psz_saved' => array() === $errors ? '1' : '0' );
		if ( array() !== $errors ) {
			$args['psz_err'] = rawurlencode( implode( ',', array_keys( $errors ) ) );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bank = InstallmentOptions::bank();
		echo '<div class="wrap"><h1>Raty</h1>';
		if ( isset( $_GET['psz_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '1' === (string) $_GET['psz_saved'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				echo '<div class="notice notice-success"><p>Zapisano.</p></div>';
			} else {
				$fields = isset( $_GET['psz_err'] ) ? explode( ',', sanitize_text_field( rawurldecode( (string) wp_unslash( $_GET['psz_err'] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				echo '<div class="notice notice-error"><p>Nie zapisano. Sprawdź pola: ' . esc_html( implode( ', ', array_map( static fn( $f ) => self::label( (string) $f ), $fields ) ) ) . '.</p></div>';
			}
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<table class="form-table"><tbody>';
		echo '<tr><th><label for="psz-bank">Numer rachunku do wpłat</label></th><td><input id="psz-bank" class="regular-text" name="psz[bank_account]" value="' . esc_attr( '' === $bank ? '' : Iban::format( $bank ) ) . '"><p class="description">Polski rachunek (26 cyfr, z prefiksem PL lub bez). Trafia do e-maili i do migawki każdego planu.</p></td></tr>';
		echo '<tr><th><label for="psz-hol">Święta (dni wolne)</label></th><td><textarea id="psz-hol" class="large-text" rows="6" name="psz[holidays]">' . esc_textarea( implode( "\n", InstallmentOptions::holidays() ) ) . '</textarea><p class="description">Jedna data w wierszu, RRRR-MM-DD. Poza weekendami te dni nie liczą się do dni roboczych na pierwszą wpłatę.</p></td></tr>';
		echo '<tr><th><label for="psz-rem">Przypomnienie o racie</label></th><td><input id="psz-rem" type="number" min="1" max="30" name="psz[reminder_days]" value="' . (int) InstallmentOptions::reminderDays() . '"> dni przed terminem raty</td></tr>';
		echo '<tr><th><label for="psz-fin">E-mail Finansów</label></th><td><input id="psz-fin" type="email" class="regular-text" name="psz[finance_email]" value="' . esc_attr( (string) get_option( InstallmentOptions::FINANCE, '' ) ) . '"><p class="description">Tu trafia alert, gdy klient nie wpłaci pierwszej raty w terminie. Puste = adres administratora witryny.</p></td></tr>';
		echo '</tbody></table>';
		submit_button( 'Zapisz' );
		echo '</form></div>';
	}

	private static function label( string $field ): string {
		return array( 'bank_account' => 'numer rachunku', 'holidays' => 'święta', 'reminder_days' => 'dni przed ratą', 'finance_email' => 'e-mail Finansów' )[ $field ] ?? $field;
	}
}
