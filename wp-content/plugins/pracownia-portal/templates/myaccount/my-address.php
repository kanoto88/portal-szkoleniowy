<?php
/**
 * Dane do faktury w panelu uczestnika: jedna karta z danymi z ostatniego zamówienia (bez adresu wysyłki – szkolenia się nie wysyła).
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\View\AccountPanel;

$d    = AccountPanel::billing( (int) get_current_user_id() );
$edit = wc_get_endpoint_url( 'edit-address', 'billing' );
?>
<div class="psz-acc">
	<section class="psz-acc-card">
		<header class="psz-acc-card__head">
			<div>
				<h2>Dane do faktury</h2>
				<p>Podstawimy je automatycznie przy kolejnym zapisie. Fakturę wystawiamy na te dane.</p>
			</div>
			<a class="psz-btn psz-btn--outline" href="<?php echo esc_url( $edit ); ?>"><?php echo $d['empty'] ? 'Uzupełnij dane' : 'Edytuj dane'; ?></a>
		</header>
		<?php if ( $d['empty'] ) : ?>
			<p class="psz-acc-empty">Nie masz jeszcze zapisanych danych. Uzupełnimy je przy pierwszym zamówieniu albo możesz dodać je teraz.</p>
		<?php else : ?>
			<dl class="psz-acc-dl">
				<?php foreach ( $d['rows'] as $label => $value ) : ?>
					<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo nl2br( esc_html( $value ) ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
		<?php endif; ?>
	</section>
</div>
