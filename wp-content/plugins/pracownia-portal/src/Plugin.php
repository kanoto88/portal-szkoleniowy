<?php

declare(strict_types=1);

namespace Pracownia\Portal;

use Pracownia\Portal\Database\Installer;

final class Plugin {

	public static function boot(): void {
		Installer::maybe_upgrade();
		// Kolejne moduły domenowe rejestrujemy tutaj, każdy w osobnym kroku.
	}
}
