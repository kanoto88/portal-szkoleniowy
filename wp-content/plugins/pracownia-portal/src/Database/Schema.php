<?php
/**
 * Definicje tabel własnych. Punkt 2 §8, §14, §16, §10, §26.
 *
 * Zwraca SQL w formacie wymaganym przez dbDelta(): każde pole w osobnej linii,
 * dwie spacje po PRIMARY KEY, indeksy jako KEY / UNIQUE KEY.
 * MySQL nie ma indeksów częściowych, więc „unikalne tylko gdy aktywne” realizują
 * kolumny `active_*`: wartość klucza, gdy rekord jest aktywny, i NULL po zwolnieniu
 * (wiele NULL-i nie narusza UNIQUE).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Database;

final class Schema {

	/** Podnieść przy każdej zmianie struktury. Installer porównuje z zapisaną wersją. */
	public const VERSION = '4';

	public const OPTION_VERSION = 'pracownia_portal_db_version';

	/** Nazwy tabel bez prefiksu WordPressa. */
	public const TABLES = array(
		'psz_sessions',
		'psz_training_trainers',
		'psz_event_trainers',
		'psz_event_index',
		'psz_registrations',
		'psz_seat_cycles',
		'psz_events',
		'psz_payment_plans',
		'psz_payment_installments',
		'psz_installment_payers',
		'psz_payment_receipts',
		'psz_payment_allocations',
	);

	/**
	 * @return array<string, string> nazwa tabeli bez prefiksu => zapytanie CREATE TABLE
	 */
	public static function statements( string $prefix, string $charsetCollate ): array {
		$p = $prefix;
		$c = $charsetCollate;

		return array(
			// §8 Sesje. Lokalne daty to intencja redakcyjna, UTC służy wyszukiwaniu i zadaniom.
			'psz_sessions'      => "CREATE TABLE {$p}psz_sessions (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id BIGINT(20) UNSIGNED NOT NULL,
  starts_local DATETIME NOT NULL,
  ends_local DATETIME NOT NULL,
  timezone VARCHAR(64) NOT NULL,
  starts_at_utc DATETIME NOT NULL,
  ends_at_utc DATETIME NOT NULL,
  session_status VARCHAR(16) NOT NULL DEFAULT 'scheduled',
  is_required TINYINT(1) NOT NULL DEFAULT 1,
  location_id BIGINT(20) UNSIGNED NULL,
  sort_order INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY event_sort (event_id, sort_order),
  KEY starts_at_utc (starts_at_utc)
) {$c};",

			// §5 Prowadzący: relacje wielu-do-wielu. Termin bez własnych relacji dziedziczy listę szkolenia.
			'psz_training_trainers' => "CREATE TABLE {$p}psz_training_trainers (
  training_id BIGINT(20) UNSIGNED NOT NULL,
  trainer_id BIGINT(20) UNSIGNED NOT NULL,
  sort_order INT(11) NOT NULL DEFAULT 0,
  role_label VARCHAR(128) NULL,
  PRIMARY KEY  (training_id, trainer_id),
  KEY trainer_id (trainer_id)
) {$c};",

			'psz_event_trainers' => "CREATE TABLE {$p}psz_event_trainers (
  event_id BIGINT(20) UNSIGNED NOT NULL,
  trainer_id BIGINT(20) UNSIGNED NOT NULL,
  sort_order INT(11) NOT NULL DEFAULT 0,
  role_label VARCHAR(128) NULL,
  PRIMARY KEY  (event_id, trainer_id),
  KEY trainer_id (trainer_id)
) {$c};",

			// §14 Odbudowywalny model odczytu. Bez trwałego sale_state i bez liczby miejsc.
			'psz_event_index'   => "CREATE TABLE {$p}psz_event_index (
  event_id BIGINT(20) UNSIGNED NOT NULL,
  training_id BIGINT(20) UNSIGNED NOT NULL,
  product_id BIGINT(20) UNSIGNED NOT NULL,
  first_session_utc DATETIME NULL,
  last_session_utc DATETIME NULL,
  sale_start_utc DATETIME NULL,
  sale_end_utc DATETIME NULL,
  price DECIMAL(12,2) NULL,
  currency CHAR(3) NULL,
  format VARCHAR(32) NULL,
  city VARCHAR(128) NULL,
  taxonomy_ids LONGTEXT NULL,
  rebuilt_at DATETIME NOT NULL,
  PRIMARY KEY  (event_id),
  KEY training_id (training_id),
  KEY product_id (product_id),
  KEY first_session_utc (first_session_utc)
) {$c};",

			// §16 Zapisy.
			'psz_registrations' => "CREATE TABLE {$p}psz_registrations (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id BIGINT(20) UNSIGNED NULL,
  training_id BIGINT(20) UNSIGNED NOT NULL,
  user_id BIGINT(20) UNSIGNED NULL,
  order_id BIGINT(20) UNSIGNED NULL,
  order_item_id BIGINT(20) UNSIGNED NULL,
  payment_root_registration_id BIGINT(20) UNSIGNED NULL,
  transferred_from_id BIGINT(20) UNSIGNED NULL,
  reopened_from_registration_id BIGINT(20) UNSIGNED NULL,
  participant_first_name VARCHAR(100) NOT NULL,
  participant_last_name VARCHAR(100) NOT NULL,
  participant_email VARCHAR(190) NOT NULL,
  participant_phone VARCHAR(40) NULL,
  status VARCHAR(32) NOT NULL,
  source VARCHAR(32) NOT NULL,
  seat_owner VARCHAR(16) NULL,
  seat_acquired_at DATETIME NULL,
  seat_released_at DATETIME NULL,
  active_seat_cycle_id BIGINT(20) UNSIGNED NULL,
  review_due_at DATETIME NULL,
  price_snapshot DECIMAL(12,2) NOT NULL,
  currency_snapshot CHAR(3) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY order_item_id (order_item_id),
  KEY event_status (event_id, status),
  KEY training_status (training_id, status),
  KEY user_id (user_id),
  KEY participant_email (participant_email),
  KEY transferred_from_id (transferred_from_id),
  KEY payment_root_registration_id (payment_root_registration_id),
  KEY reopened_from_registration_id (reopened_from_registration_id),
  KEY review_due_at (review_due_at)
) {$c};",

			// §10 Historia domenowych zajęć miejsca. Jeden aktywny cykl na zapis.
			'psz_seat_cycles'   => "CREATE TABLE {$p}psz_seat_cycles (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  registration_id BIGINT(20) UNSIGNED NOT NULL,
  cycle_no INT(11) UNSIGNED NOT NULL,
  event_id BIGINT(20) UNSIGNED NOT NULL,
  seat_owner VARCHAR(16) NOT NULL,
  stock_operation_key VARCHAR(190) NOT NULL,
  stock_release_key VARCHAR(190) NULL,
  acquired_at DATETIME NOT NULL,
  released_at DATETIME NULL,
  reason VARCHAR(64) NULL,
  active_registration_id BIGINT(20) UNSIGNED NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY registration_cycle (registration_id, cycle_no),
  UNIQUE KEY active_registration_id (active_registration_id),
  UNIQUE KEY stock_operation_key (stock_operation_key),
  UNIQUE KEY stock_release_key (stock_release_key),
  KEY event_id (event_id)
) {$c};",

			// §26 Dziennik zdarzeń. Klucz idempotencji chroni webhooki, transfery i certyfikaty.
			'psz_events'        => "CREATE TABLE {$p}psz_events (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  entity_type VARCHAR(32) NOT NULL,
  entity_id BIGINT(20) UNSIGNED NOT NULL,
  event_type VARCHAR(64) NOT NULL,
  actor_type VARCHAR(16) NOT NULL,
  actor_id BIGINT(20) UNSIGNED NULL,
  payload LONGTEXT NULL,
  idempotency_key VARCHAR(190) NOT NULL,
  correlation_id VARCHAR(64) NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'started',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY idempotency_key (idempotency_key),
  KEY entity (entity_type, entity_id),
  KEY status_created (status, created_at),
  KEY correlation_id (correlation_id)
) {$c};",

			// §16.2 Plan ratalny (rezerwacja nie wygasa; termin pierwszej wpłaty tylko alarmuje Finanse): jeden na zapis; kwoty w najmniejszych jednostkach waluty, daty planu w UTC.
			'psz_payment_plans' => "CREATE TABLE {$p}psz_payment_plans (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  registration_id BIGINT(20) UNSIGNED NOT NULL,
  event_id BIGINT(20) UNSIGNED NOT NULL,
  order_id BIGINT(20) UNSIGNED NULL,
  total_minor BIGINT(20) UNSIGNED NOT NULL,
  currency CHAR(3) NOT NULL,
  status VARCHAR(16) NOT NULL,
  first_payment_due_at DATETIME NOT NULL,
  first_payment_overdue_notified_at DATETIME NULL,
  retention_until DATETIME NULL,
  accepted_at DATETIME NOT NULL,
  schedule_snapshot LONGTEXT NOT NULL,
  bank_account_snapshot VARCHAR(64) NOT NULL,
  terms_version VARCHAR(32) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY registration_id (registration_id),
  KEY event_status (event_id, status),
  KEY status_first_due (status, first_payment_due_at),
  KEY retention_until (retention_until)
) {$c};",

			// §16.2 Raty planu; stan wynika z alokacji wpłat (kolejny krok), `reminder_sent_at` chroni przed podwójnym przypomnieniem.
			'psz_payment_installments' => "CREATE TABLE {$p}psz_payment_installments (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_id BIGINT(20) UNSIGNED NOT NULL,
  installment_number SMALLINT(5) UNSIGNED NOT NULL,
  amount_minor BIGINT(20) UNSIGNED NOT NULL,
  due_date DATE NOT NULL,
  status VARCHAR(16) NOT NULL,
  reminder_sent_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY plan_installment (plan_id, installment_number),
  KEY status_due (status, due_date)
) {$c};",

			// §16.3 Płatnik wniosku ratalnego (dane chronione, usuwane po `retention_until`).
			'psz_installment_payers' => "CREATE TABLE {$p}psz_installment_payers (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_id BIGINT(20) UNSIGNED NOT NULL,
  payer_type VARCHAR(16) NOT NULL,
  display_name VARCHAR(190) NOT NULL,
  billing_address TEXT NOT NULL,
  tax_id VARCHAR(32) NULL,
  email VARCHAR(190) NOT NULL,
  fields_snapshot LONGTEXT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY plan_id (plan_id),
  KEY email (email)
) {$c};",

			// §16.2 Niezmienny rejestr wpływów. Klucz idempotencji: rachunek + identyfikator operacji bankowej. Odwrócenie to zmiana statusu z uzasadnieniem, kwot nie nadpisujemy.
			'psz_payment_receipts' => "CREATE TABLE {$p}psz_payment_receipts (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_id BIGINT(20) UNSIGNED NOT NULL,
  bank_account_id VARCHAR(64) NOT NULL,
  bank_operation_id VARCHAR(190) NOT NULL,
  payment_reference VARCHAR(190) NULL,
  import_id VARCHAR(64) NULL,
  amount_minor BIGINT(20) UNSIGNED NOT NULL,
  currency CHAR(3) NOT NULL,
  booked_on DATE NOT NULL,
  entered_at DATETIME NOT NULL,
  operator_id BIGINT(20) UNSIGNED NOT NULL,
  status VARCHAR(24) NOT NULL,
  reversed_at DATETIME NULL,
  reversed_by BIGINT(20) UNSIGNED NULL,
  reverse_reason VARCHAR(500) NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY bank_operation (bank_account_id, bank_operation_id),
  KEY plan_id (plan_id),
  KEY status_booked (status, booked_on)
) {$c};",

			// §16.2 Alokacje wpływu na raty (jedna wpłata może pokryć kilka rat, rata może mieć kilka wpłat).
			'psz_payment_allocations' => "CREATE TABLE {$p}psz_payment_allocations (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  receipt_id BIGINT(20) UNSIGNED NOT NULL,
  installment_id BIGINT(20) UNSIGNED NOT NULL,
  amount_minor BIGINT(20) UNSIGNED NOT NULL,
  status VARCHAR(12) NOT NULL,
  created_at DATETIME NOT NULL,
  reversed_at DATETIME NULL,
  PRIMARY KEY  (id),
  KEY receipt_id (receipt_id),
  KEY installment_status (installment_id, status)
) {$c};",
		);
	}

	/**
	 * Nazwy kolumn z instrukcji CREATE TABLE (do weryfikacji po dbDelta).
	 *
	 * @return list<string>
	 */
	public static function columnNames( string $createSql ): array {
		$columns = array();
		foreach ( explode( "\n", $createSql ) as $line ) {
			if ( 1 === preg_match( '/^  ([a-z_]+) [A-Z]+/', $line, $m ) && ! in_array( $m[1], array( 'PRIMARY', 'UNIQUE', 'KEY' ), true ) ) {
				$columns[] = $m[1];
			}
		}
		return $columns;
	}
}
