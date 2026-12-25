<?php

declare(strict_types=1);

namespace Pracownia\Portal;

use Pracownia\Portal\Admin\HeroBox;
use Pracownia\Portal\Admin\InstallmentSettings;
use Pracownia\Portal\Admin\Metaboxes;
use Pracownia\Portal\Content\CatalogGuard;
use Pracownia\Portal\Content\ContentGuard;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\LifecycleGuard;
use Pracownia\Portal\Content\ModelChangeGuard;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\PurchaseGuard;
use Pracownia\Portal\View\Blocks;
use Pracownia\Portal\Database\Installer;

final class Plugin {

	public static function boot(): void {
		Installer::maybe_upgrade();
		add_action( 'init', array( PostTypes::class, 'register' ) );
		add_action( 'init', array( Fields::class, 'register' ) );
		add_action( 'init', array( PostTypes::class, 'maybe_flush_rewrites' ), 99 );
		Blocks::register();
		\Pracownia\Portal\View\ShopBackLink::register();
		\Pracownia\Portal\View\PageBand::register();
		\Pracownia\Portal\View\CheckoutBand::register();
		\Pracownia\Portal\View\AccountPanel::register();
		\Pracownia\Portal\View\HeaderAccount::register();
		\Pracownia\Portal\View\MobileTabBar::register();
		add_action( 'init', array( \Pracownia\Portal\View\Texts::class, 'register' ) );
		\Pracownia\Portal\Admin\TextAuthorBox::register();
		\Pracownia\Portal\View\ProductLink::register();
		\Pracownia\Portal\Content\CartSingleItem::register();
		\Pracownia\Portal\Installments\Endpoint::register();
		\Pracownia\Portal\Installments\InstallmentJobs::register();
		\Pracownia\Portal\Installments\InstallmentOrderService::register();
		\Pracownia\Portal\Installments\InstallmentOrderStockGuard::register();
		ContentGuard::register();
		CatalogGuard::register();
		LifecycleGuard::register();
		ModelChangeGuard::register();
		PurchaseGuard::register();
		\Pracownia\Portal\Content\CheckoutConsents::register();
		\Pracownia\Portal\Admin\MainMenu::register();
		\Pracownia\Portal\Admin\FooterMenu::register();
		\Pracownia\Portal\Mail\BrevoMailer::register();
		\Pracownia\Portal\Mail\OrderEmails::register();
		\Pracownia\Portal\Admin\MailLog::register();
		\Pracownia\Portal\Finance\FinanceExport::register();
		\Pracownia\Portal\View\FooterBlocks::register();
		if ( is_admin() ) {
			Metaboxes::register();
			\Pracownia\Portal\Admin\CoursesMenu::register();
			\Pracownia\Portal\Admin\ArchiveActions::register();
			\Pracownia\Portal\Admin\EventColumns::register();
			\Pracownia\Portal\Admin\RegistrationList::register();
			HeroBox::register();
			\Pracownia\Portal\Admin\TrainerBox::register();
			InstallmentSettings::register();
			\Pracownia\Portal\Admin\InstallmentPayments::register();
		}
		// Kolejne moduły domenowe rejestrujemy tutaj, każdy w osobnym kroku.
	}
}
