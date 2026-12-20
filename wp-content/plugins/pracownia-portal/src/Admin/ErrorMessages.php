<?php
/**
 * Polskie komunikaty dla kodów błędów walidacji (kody są częścią kontraktu z testami i specyfikacją).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

final class ErrorMessages {

	private const FIELDS = array(
		'delivery_model'                         => 'Model realizacji',
		'schedule_kind'                          => 'Rodzaj harmonogramu',
		'course_product_id'                      => 'Produkt kursu',
		'access_duration_mode'                   => 'Tryb czasu dostępu',
		'access_duration_value'                  => 'Czas dostępu',
		'access_duration_unit'                   => 'Jednostka czasu dostępu',
		'completion_rule'                        => 'Reguła ukończenia',
		'completion_threshold'                   => 'Próg ukończenia',
		'min_attended_sessions'                  => 'Minimalna liczba sesji',
		'excused_policy'                         => 'Polityka usprawiedliwień',
		'training_id'                            => 'Szkolenie',
		'location_id'                            => 'Lokalizacja',
		'domain_status'                          => 'Status terminu',
		'capacity_total'                         => 'Liczba miejsc',
		'sale_start_utc'                         => 'Początek sprzedaży',
		'sale_end_utc'                           => 'Koniec sprzedaży',
		'sessions'                               => 'Sesje',
		'product_id'                             => 'Produkt terminu',
		'installments_enabled'                   => 'Raty',
		'price'                                  => 'Cena',
		'installment_reservation_business_days'  => 'Dni robocze na pierwszą wpłatę',
		'installment_reservation_cap_count'      => 'Limit wniosków ratalnych',
		'installment_request_closes_at'          => 'Przyjmowanie wniosków do',
		'installment_schedule_template'           => 'Harmonogram rat',
		'course_price'                           => 'Cena kursu',
		'trainers'                               => 'Prowadzący',
		'product'                                => 'Produkt',
	);

	private const CODES = array(
		'invalid'                         => 'wartość jest niepoprawna',
		'invalid_number'                  => 'to nie jest liczba całkowita',
		'invalid_price'                   => 'cena musi mieć postać 1200 lub 1200,50',
		'invalid_local_time'              => 'niepoprawna data lub godzina',
		'nonexistent_local_time'          => 'ta godzina nie istnieje (zmiana czasu)',
		'ambiguous_local_time'            => 'ta godzina występuje dwa razy (zmiana czasu), wybierz inną',
		'must_be_after_start'             => 'koniec musi być po początku',
		'must_be_after_sale_start'        => 'koniec sprzedaży musi być po jej początku',
		'positive_integer_required'       => 'wymagana liczba całkowita większa od zera',
		'range_0_100_required'            => 'wymagana liczba od 0 do 100',
		'training_required'               => 'wybierz szkolenie',
		'training_must_be_scheduled'      => 'termin może należeć tylko do szkolenia terminowego',
		'at_least_one_scheduled_required' => 'opublikowany termin wymaga co najmniej jednej sesji',
		'single_session_allows_one'       => 'szkolenie jednosesyjne dopuszcza jedną sesję',
		'product_required'                => 'opublikowany termin wymaga produktu (podaj cenę i zapisz)',
		'product_not_linked'              => 'produkt nie jest powiązany z tym wpisem',
		'product_failed'                  => 'nie udało się utworzyć lub zaktualizować produktu',
		'capacity_locked_after_product'   => 'liczby miejsc nie zmienia się po utworzeniu produktu (stan zmienia serwis miejsc)',
		'allowed_only_for_long_program'   => 'raty są dozwolone tylko dla programu długiego',
		'model_change_rejected_by_events' => 'zmiana odrzucona: unieważniłaby istniejące terminy',
		'required_for_scheduled'          => 'wybierz rodzaj harmonogramu',
		'must_be_null_for_self_paced'     => 'kurs samodzielny nie ma rodzaju harmonogramu',
		'required_for_self_paced'         => 'opublikowany kurs wymaga produktu (podaj cenę i zapisz)',
		'only_for_percentage'             => 'tylko dla reguły procentowej',
		'exclude_only_for_percentage'     => 'opcja dostępna tylko dla reguły procentowej',
		'invalid_datetime'                => 'zapisana data jest niepoprawna',
		'store_timezone_must_be_iana'     => 'ustaw w WordPressie strefę czasową jako miasto (np. Europe/Warsaw), a nie przesunięcie UTC',
		'not_a_trainer'                   => 'wskazany wpis nie jest prowadzącym',
		'stale_session'                   => 'ta sesja została usunięta w międzyczasie (odśwież stronę i zapisz ponownie)',
		'invalid_installment_line'        => 'wiersz rat ma postać „kwota” (pierwsza) albo „kwota RRRR-MM-DD” (kolejne)',
		'price_required_for_installments' => 'raty wymagają podanej ceny terminu',
		'invalid_structure'               => 'niepoprawny harmonogram rat',
		'between_2_and_24_items'          => 'harmonogram ma od 2 do 24 rat',
		'amount_must_be_positive_integer' => 'kwota raty musi być dodatnia',
		'first_installment_has_no_due_date' => 'pierwsza rata nie ma daty (jej termin to termin pierwszej wpłaty)',
		'invalid_due_date'                => 'kolejne raty wymagają daty RRRR-MM-DD',
		'due_dates_must_increase'         => 'terminy rat muszą rosnąć',
		'sum_must_equal_price'            => 'suma rat musi być równa cenie terminu',
		'save_failed'                     => 'zapis do bazy się nie powiódł, spróbuj ponownie',
		'must_be_before_first_session'    => 'musi być przed początkiem pierwszej sesji',
	);

	public static function label( string $field, string $code ): string {
		$name = self::FIELDS[ $field ] ?? $field;
		if ( 1 === preg_match( '/^sessions\.(\d+)\.(.+)$/', $field, $m ) ) {
			$name = 'Sesja ' . ( (int) $m[1] + 1 );
		}
		return $name . ': ' . ( self::CODES[ $code ] ?? $code );
	}
}
