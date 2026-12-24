<?php
/**
 * Edycja danych do faktury w karcie panelu. Zachowuje pola, nonce i akcje WooCommerce.
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_edit_account_address_form' ); ?>

<?php if ( ! $load_address ) : ?>
	<?php wc_get_template( 'myaccount/my-address.php' ); ?>
<?php else : ?>
	<div class="psz-acc">
		<form method="post" novalidate class="psz-acc-card psz-acc-form">
			<header class="psz-acc-card__head">
				<div>
					<h2><?php echo 'billing' === $load_address ? 'Edytuj dane do faktury' : esc_html__( 'Shipping address', 'woocommerce' ); ?></h2>
					<p>Pola z gwiazdką są wymagane. Nazwę firmy i NIP zmienisz w zakładce <a href="<?php echo esc_url( wc_get_endpoint_url( 'edit-account' ) ); ?>">Dane konta</a>.</p>
				</div>
				<a class="psz-acc-back" href="<?php echo esc_url( wc_get_endpoint_url( 'edit-address' ) ); ?>">← Wróć</a>
			</header>

			<div class="woocommerce-address-fields">
				<?php do_action( "woocommerce_before_edit_address_form_{$load_address}" ); ?>

				<div class="woocommerce-address-fields__field-wrapper psz-acc-grid">
					<?php
					foreach ( $address as $key => $field ) {
						woocommerce_form_field( $key, $field, wc_get_post_data_by_key( $key, $field['value'] ) );
					}
					?>
				</div>

				<?php do_action( "woocommerce_after_edit_address_form_{$load_address}" ); ?>

				<p class="psz-acc-actions">
					<button type="submit" class="psz-btn psz-btn--red" name="save_address" value="<?php esc_attr_e( 'Save address', 'woocommerce' ); ?>">Zapisz dane</button>
					<?php wp_nonce_field( 'woocommerce-edit_address', 'woocommerce-edit-address-nonce' ); ?>
					<input type="hidden" name="action" value="edit_address" />
				</p>
			</div>
		</form>
	</div>
<?php endif; ?>

<?php do_action( 'woocommerce_after_edit_account_address_form' ); ?>
