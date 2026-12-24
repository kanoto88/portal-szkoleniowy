<?php
/**
 * Dane konta w panelu uczestnika: karta „Twoje dane” i karta „Zmiana hasła”. Pola, nonce i akcje jak w WooCommerce.
 *
 * @var WP_User $user
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_edit_account_form' );
?>
<form class="woocommerce-EditAccountForm edit-account psz-acc" action="" method="post" <?php do_action( 'woocommerce_edit_account_form_tag' ); ?> >

	<?php do_action( 'woocommerce_edit_account_form_start' ); ?>

	<section class="psz-acc-card psz-acc-form">
		<header class="psz-acc-card__head"><div><h2>Twoje dane</h2><p>Na ten adres e-mail wysyłamy potwierdzenia zapisów i materiały.</p></div></header>
		<div class="psz-acc-grid">
			<p class="woocommerce-form-row form-row form-row-first">
				<label for="account_first_name">Imię&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="text" class="woocommerce-Input input-text" name="account_first_name" id="account_first_name" autocomplete="given-name" value="<?php echo esc_attr( $user->first_name ); ?>" aria-required="true" />
			</p>
			<p class="woocommerce-form-row form-row form-row-last">
				<label for="account_last_name">Nazwisko&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="text" class="woocommerce-Input input-text" name="account_last_name" id="account_last_name" autocomplete="family-name" value="<?php echo esc_attr( $user->last_name ); ?>" aria-required="true" />
			</p>
			<p class="woocommerce-form-row form-row form-row-wide">
				<label for="account_email">Adres e-mail&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="email" class="woocommerce-Input input-text" name="account_email" id="account_email" autocomplete="email" value="<?php echo esc_attr( $user->user_email ); ?>" aria-required="true" />
			</p>
			<?php // Nazwa wyświetlana jest wymagana przez WooCommerce – ustawiamy ją na imię i nazwisko. ?>
			<input type="hidden" name="account_display_name" id="account_display_name" value="<?php echo esc_attr( $user->display_name ); ?>" />
			<?php do_action( 'woocommerce_edit_account_form_fields' ); ?>
		</div>
	</section>

	<section class="psz-acc-card psz-acc-form">
		<header class="psz-acc-card__head"><div><h2>Zmiana hasła</h2><p>Zostaw puste, jeśli nie chcesz zmieniać hasła.</p></div></header>
		<div class="psz-acc-grid">
			<p class="woocommerce-form-row form-row form-row-wide">
				<label for="password_current">Obecne hasło</label>
				<input type="password" class="woocommerce-Input input-text" name="password_current" id="password_current" autocomplete="current-password" />
			</p>
			<p class="woocommerce-form-row form-row form-row-first">
				<label for="password_1">Nowe hasło</label>
				<input type="password" class="woocommerce-Input input-text" name="password_1" id="password_1" autocomplete="new-password" />
			</p>
			<p class="woocommerce-form-row form-row form-row-last">
				<label for="password_2">Powtórz nowe hasło</label>
				<input type="password" class="woocommerce-Input input-text" name="password_2" id="password_2" autocomplete="new-password" />
			</p>
		</div>
	</section>

	<?php do_action( 'woocommerce_edit_account_form' ); ?>

	<p class="psz-acc-actions">
		<?php wp_nonce_field( 'save_account_details', 'save-account-details-nonce' ); ?>
		<button type="submit" class="psz-btn psz-btn--red" name="save_account_details" value="<?php esc_attr_e( 'Save changes', 'woocommerce' ); ?>">Zapisz zmiany</button>
		<input type="hidden" name="action" value="save_account_details" />
	</p>

	<?php do_action( 'woocommerce_edit_account_form_end' ); ?>
</form>
<script>
(function(){var f=document.getElementById('account_first_name'),l=document.getElementById('account_last_name'),d=document.getElementById('account_display_name');if(!f||!l||!d){return;}function s(){var v=(f.value.trim()+' '+l.value.trim()).trim();if(v){d.value=v;}}f.addEventListener('input',s);l.addEventListener('input',s);})();
</script>
<?php do_action( 'woocommerce_after_edit_account_form' ); ?>
