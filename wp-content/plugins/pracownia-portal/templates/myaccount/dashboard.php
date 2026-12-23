<?php
/**
 * Pulpit panelu uczestnika (wariant A): bilet najbliższego szkolenia i lista „Moje szkolenia”.
 *
 * @var WP_User $current_user
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\View\AccountPanel;

$rows = AccountPanel::trainings( (int) get_current_user_id() );
$next = null;
foreach ( $rows as $r ) {
	if ( ! $r['past'] && '9999' !== $r['starts'] ) {
		$next = $r;
		break;
	}
}
?>
<div class="psz-panel">
<?php if ( null !== $next ) : ?>
	<section class="psz-panel-ticket" aria-label="Najbliższe szkolenie">
		<div class="psz-panel-ticket__date"><b><?php echo esc_html( (string) $next['day'] ); ?></b><small><?php echo esc_html( (string) $next['month_long'] ); ?></small></div>
		<div class="psz-panel-ticket__body">
			<p class="psz-panel-ticket__eyebrow">Najbliższe szkolenie</p>
			<h2><?php echo esc_html( (string) $next['title'] ); ?></h2>
			<p><?php echo esc_html( trim( (string) $next['next'] . ( '' !== $next['where'] ? ' · ' . $next['where'] : '' ), ' ·' ) ); ?><?php if ( '' !== $next['trainers'] ) : ?><br>Prowadzi: <?php echo esc_html( (string) $next['trainers'] ); ?><?php endif; ?></p>
		</div>
		<div class="psz-panel-ticket__actions"><a class="psz-btn psz-btn--red" href="<?php echo esc_url( (string) $next['url'] ); ?>">Szczegóły terminu</a></div>
	</section>
<?php endif; ?>

	<section class="psz-panel-list">
		<h2>Moje szkolenia</h2>
		<?php if ( array() === $rows ) : ?>
			<p class="psz-panel-empty">Nie masz jeszcze zapisów. <a href="<?php echo esc_url( home_url( '/terminy/' ) ); ?>">Zobacz najbliższe terminy →</a></p>
		<?php else : ?>
			<ul>
			<?php foreach ( $rows as $r ) : ?>
				<li class="psz-panel-row<?php echo $r['past'] ? ' is-past' : ''; ?>">
					<span class="psz-panel-row__date"><b><?php echo esc_html( (string) $r['day'] ); ?></b><small><?php echo esc_html( (string) $r['month'] ); ?></small></span>
					<span class="psz-panel-row__body"><a href="<?php echo esc_url( (string) $r['url'] ); ?>"><?php echo esc_html( (string) $r['title'] ); ?></a><small><?php echo esc_html( (string) $r['meta'] ); ?></small></span>
					<span class="psz-panel-chip psz-panel-chip--<?php echo esc_attr( (string) $r['status'][1] ); ?>"><?php echo esc_html( (string) $r['status'][0] ); ?></span>
					<a class="psz-panel-row__order" href="<?php echo esc_url( $r['order']->get_view_order_url() ); ?>">Zamówienie nr <?php echo esc_html( (string) $r['order']->get_order_number() ); ?></a>
				</li>
			<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
</div>
<?php
do_action( 'woocommerce_account_dashboard' );
