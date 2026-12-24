<?php
/**
 * Metaboxy edytora szkolenia i terminu. Cienka warstwa: renderuje pola, sprawdza nonce i uprawnienia,
 * a zapis oddaje do TrainingForm / EventForm, które mają testy.
 *
 * Sesje i prowadzących edytuje się w stałej liczbie wierszy (istniejące + puste); kolejne puste
 * wiersze pojawiają się po zapisie. Raty (§16.2) mają osobny krok.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Content\ContentGuard;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\SessionRepository;
use Pracownia\Portal\Content\TrainerRelations;
use Pracownia\Portal\Domain\InstallmentSchedule;
use Throwable;

final class Metaboxes {

	public const FORM_ERRORS_META = '_psz_form_errors';
	/** Dane wpisane przy nieudanym zapisie: odtwarzane raz w formularzu, żeby nic nie przepadło. */
	public const FORM_DRAFT_META = '_psz_form_draft';
	private const EXTRA_ROWS      = 3;

	private static bool $saving = false;

	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ) );
		add_action( 'save_post_' . PostTypes::TRAINING, array( self::class, 'save_training' ), 10, 1 );
		add_action( 'save_post_' . PostTypes::EVENT, array( self::class, 'save_event' ), 10, 1 );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
	}

	public static function add(): void {
		add_meta_box( 'psz_training_box', 'Ustawienia szkolenia', array( self::class, 'render_training' ), PostTypes::TRAINING, 'normal', 'high' );
		add_meta_box( 'psz_event_box', 'Ustawienia terminu', array( self::class, 'render_event' ), PostTypes::EVENT, 'normal', 'high' );
	}

	// ---------------------------------------------------------------- zapis

	public static function save_training( int $postId ): void {
		self::handle( $postId, PostTypes::TRAINING, static fn( array $in, bool $was ): array => TrainingForm::save( $postId, $in, $was ) );
	}

	public static function save_event( int $postId ): void {
		self::handle( $postId, PostTypes::EVENT, static fn( array $in, bool $was ): array => EventForm::save( $postId, $in, $was ) );
	}

	/** @param callable(array<string,mixed>, bool): array<string,string> $save */
	private static function handle( int $postId, string $type, callable $save ): void {
		if ( self::$saving || ! isset( $_POST['psz_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( (string) $_POST['psz_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'psz_save_' . $type ) || wp_is_post_autosave( $postId ) || wp_is_post_revision( $postId ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $postId ) ) {
			return;
		}
		$raw   = isset( $_POST['psz'] ) && is_array( $_POST['psz'] ) ? wp_unslash( $_POST['psz'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalizuje FormInput
		// Status sprzed tego zapisu: opublikowany wpis jest walidowany jak do publikacji i zostaje w ostatniej poprawnej wersji.
		$was          = in_array( sanitize_key( wp_unslash( (string) ( $_POST['original_post_status'] ?? '' ) ) ), array( 'publish', 'future' ), true );
		self::$saving = true;
		try {
			$errors = $save( $raw, $was );
		} catch ( Throwable $e ) {
			$errors = array( 'save' => 'save_failed' );
		} finally {
			self::$saving = false;
		}
		if ( array() === $errors ) {
			delete_post_meta( $postId, self::FORM_ERRORS_META );
			delete_post_meta( $postId, self::FORM_DRAFT_META );
		} else {
			update_post_meta( $postId, self::FORM_ERRORS_META, wp_json_encode( $errors ) );
			update_post_meta( $postId, self::FORM_DRAFT_META, wp_slash( (string) wp_json_encode( $raw ) ) );
		}
	}

	public static function notices(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->post_type, array( PostTypes::TRAINING, PostTypes::EVENT ), true ) ) {
			return;
		}
		$postId = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $postId < 1 ) {
			return;
		}
		$errors = array();
		foreach ( array( self::FORM_ERRORS_META, ContentGuard::ERRORS_META ) as $key ) {
			$decoded = json_decode( (string) get_post_meta( $postId, $key, true ), true );
			if ( is_array( $decoded ) ) {
				$errors += $decoded;
			}
		}
		if ( array() === $errors ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>Zapis wymaga poprawek:</strong></p><ul style="list-style:disc;margin-left:20px">';
		foreach ( $errors as $field => $code ) {
			echo '<li>' . esc_html( ErrorMessages::label( (string) $field, (string) $code ) ) . '</li>';
		}
		echo '</ul></div>';
	}

	// ------------------------------------------------------------- render

	public static function render_training( \WP_Post $post ): void {
		$f = Fields::read( $post->ID, Fields::TRAINING );
		wp_nonce_field( 'psz_save_' . PostTypes::TRAINING, 'psz_nonce' );

		$model = (string) $f['delivery_model'];
		if ( '' === $model && CoursesMenu::VALUE === ( isset( $_GET[ CoursesMenu::PARAM ] ) && is_scalar( $_GET[ CoursesMenu::PARAM ] ) ? (string) $_GET[ CoursesMenu::PARAM ] : '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$model = CoursesMenu::VALUE; // nowy wpis z zakładki Kursy zaczyna jako kurs samodzielny
		}
		echo '<div id="psz-training-fields" data-psz-current="' . esc_attr( $model ) . '"><h4>Model realizacji</h4><table class="form-table"><tbody>';
		self::row( 'Model realizacji', self::select( 'delivery_model', array( '' => '—', 'scheduled' => 'Terminowe', 'self_paced' => 'Kurs samodzielny' ), $model ) );
		self::row( 'Rodzaj harmonogramu (terminowe)', self::select( 'schedule_kind', array( '' => '—', 'single_session' => 'Jedna sesja', 'short_program' => 'Program krótki (2 dni)', 'long_program' => 'Program długi (raty możliwe)' ), (string) $f['schedule_kind'] ), 'scheduled', 'scheduled' );
		self::row( 'Cena kursu (kurs samodzielny)', self::input( 'course_price', self::productPrice( (int) $f['course_product_id'] ), 'text' ) . ( $f['course_product_id'] ? ' <em>produkt #' . (int) $f['course_product_id'] . '</em>' : '' ), 'self_paced' );
		self::row( 'Etykieta dokumentowa kursu', self::input( 'course_invoice_label', (string) $f['course_invoice_label'], 'text' ), 'self_paced' );
		echo '</tbody></table><div data-psz-model="self_paced"><h4>Dostęp do kursu</h4><table class="form-table"><tbody>';
		self::row( 'Czas dostępu', self::select( 'access_duration_mode', array( '' => '—', 'fixed' => 'Określony', 'indefinite' => 'Bezterminowo' ), (string) $f['access_duration_mode'] ), 'self_paced' );
		self::row( 'Wartość i jednostka', self::input( 'access_duration_value', (string) $f['access_duration_value'], 'number' ) . ' ' . self::select( 'access_duration_unit', array( '' => '—', 'day' => 'dni', 'month' => 'miesiące', 'year' => 'lata' ), (string) $f['access_duration_unit'] ), 'self_paced' );
		echo '</tbody></table></div><h4>Ukończenie</h4><table class="form-table"><tbody>';
		self::row( 'Reguła ukończenia', self::select( 'completion_rule', array( '' => '—', 'all_required' => 'Wszystkie wymagane', 'percentage' => 'Procent obecności' ), (string) $f['completion_rule'] ), 'scheduled' );
		self::row( 'Próg (%)', self::input( 'completion_threshold', (string) $f['completion_threshold'], 'number' ), 'scheduled' );
		self::row( 'Minimalna liczba sesji', self::input( 'min_attended_sessions', (string) $f['min_attended_sessions'], 'number' ), 'scheduled' );
		self::row( 'Usprawiedliwione', self::select( 'excused_policy', array( 'count_as_absent' => 'Liczy się jako nieobecność', 'count_as_present' => 'Liczy się jako obecność', 'exclude' => 'Wyłącz z liczenia (tylko procent)' ), (string) ( $f['excused_policy'] ?? 'count_as_absent' ) ), 'scheduled' );
		self::row( 'Tytuł dokumentu ukończenia', self::input( 'certificate_label', (string) $f['certificate_label'], 'text' ) );
		echo '</tbody></table><h4>Treść</h4><table class="form-table"><tbody>';
		$long = array(
			'about'        => array( 'O szkoleniu', 'Kilka akapitów wprowadzenia, pokazywanych nad sekcją „Dla kogo”.' ),
			'goals'        => array( 'Dla kogo', 'Jedna pozycja w wierszu; na stronie lista ze strzałkami.' ),
			'classes'      => array( 'Zajęcia', 'Jak i kiedy odbywają się zajęcia, kilka akapitów (np. częstotliwość, godziny, forma, wielkość grupy).' ),
			'program'      => array( 'Program', 'Jeden punkt w wierszu, np. „9:30 Blok 1: …” albo „Dzień 1: …”.' ),
			'check_before' => array( 'Sprawdź przed szkoleniem', 'Jedna pozycja w wierszu: „Tytuł: opis”, np. „Kamera i mikrofon: prosimy o włączoną kamerę”.' ),
			'for_whom'     => array( 'Dla kogo – skrót', 'Krótko, do karty „Dla kogo” w Praktycznych informacjach na stronie terminu.' ),
			'requirements' => array( 'Wymagania', 'Wymagania wstępne.' ),
			'materials'    => array( 'Materiały', 'Co uczestnik otrzymuje.' ),
			'method'       => array( 'Metoda pracy', 'Sposób prowadzenia zajęć.' ),
			'recording'    => array( 'Nagranie', 'Czy jest nagranie i na jakich zasadach.' ),
			'faq'          => array( 'Najczęstsze pytania', 'Pytanie w pierwszym wierszu, odpowiedź w kolejnych; pytania oddziel pustym wierszem.' ),
		);
		foreach ( $long as $k => $meta ) {
			self::row( $meta[0], '<textarea class="large-text" rows="4" name="psz[' . esc_attr( $k ) . ']">' . esc_textarea( (string) $f[ $k ] ) . '</textarea><p class="description">' . esc_html( $meta[1] ) . '</p>', 'check_before' === $k ? 'scheduled' : '' );
		}
		self::row( 'Notka pod przyciskiem zakupu', self::input( 'buy_note', (string) $f['buy_note'], 'text' ) . '<p class="description">Krótka informacja pod przyciskiem „Kup miejsce”, np. o linku do spotkania.</p>' );
		echo '</tbody></table>';
		self::render_trainers( TrainerRelations::forTraining( $post->ID ), 'Domyślni prowadzący', self::draftCount( $post->ID, 'trainers' ) );
		echo '</div>';
		self::restoreScript( $post->ID );
		self::model_script();
	}

	/** Pola zależne od modelu realizacji (data-psz-model) są pokazywane od razu po zmianie wyboru; przy pustym modelu widać wszystkie. Ukryte pola są wyłączone, więc nie trafiają do formularza (np. harmonogram po zmianie na kurs samodzielny zostaje wyczyszczony). */
	private static function model_script(): void {
		echo '<script>(function(){var box=document.getElementById("psz-training-fields");if(!box){return;}'
			. 'var sel=box.querySelector("select[name=\'psz[delivery_model]\']");'
			. 'function apply(){var m=sel?sel.value:"";box.querySelectorAll("[data-psz-model]").forEach(function(e){var off=(""!==m&&e.getAttribute("data-psz-model")!==m);e.hidden=off;e.querySelectorAll("input,select,textarea").forEach(function(c){c.disabled=off;});});}'
			. 'if(sel){sel.addEventListener("change",apply);}apply();})();</script>';
	}

	public static function render_event( \WP_Post $post ): void {
		$f  = Fields::read( $post->ID, Fields::EVENT );
		$tz = wp_timezone_string();
		wp_nonce_field( 'psz_save_' . PostTypes::EVENT, 'psz_nonce' );

		$trainings = array( '' => '—' );
		foreach ( self::posts( PostTypes::TRAINING ) as $t ) {
			$archived = \Pracownia\Portal\Content\LifecycleGuard::ARCHIVED === $t->post_status;
			// Zarchiwizowane szkolenie znika z listy; zostaje tylko, gdy ten termin już je wskazuje.
			if ( $archived && (int) $f['training_id'] !== (int) $t->ID ) {
				continue;
			}
			if ( 'scheduled' === get_post_meta( $t->ID, Fields::PREFIX . 'delivery_model', true ) ) {
				$trainings[ (string) $t->ID ] = $t->post_title . ( $archived ? ' (zarchiwizowane)' : '' );
			}
		}
		$locations = array( '' => '—' );
		foreach ( self::posts( PostTypes::LOCATION ) as $l ) {
			$archived = \Pracownia\Portal\Content\LifecycleGuard::ARCHIVED === $l->post_status;
			if ( $archived && (int) $f['location_id'] !== (int) $l->ID ) {
				continue;
			}
			$locations[ (string) $l->ID ] = $l->post_title . ( $archived ? ' (zarchiwizowana)' : '' );
		}
		$locked = (int) $f['product_id'] > 0;

		echo '<p>Czas wpisujesz w strefie sklepu: <strong>' . esc_html( $tz ) . '</strong>.</p><table class="form-table"><tbody>';
		self::row( 'Szkolenie', self::select( 'training_id', $trainings, (string) $f['training_id'] ) );
		self::row( 'Lokalizacja', self::select( 'location_id', $locations, (string) $f['location_id'] ) );
		self::row( 'Status terminu', self::select( 'domain_status', array( 'normal' => 'Normalny', 'postponed' => 'Przełożony', 'cancelled' => 'Odwołany' ), (string) ( $f['domain_status'] ?? 'normal' ) ) );
		$unl = ! empty( $f['capacity_unlimited'] );
		self::row( 'Liczba miejsc', '<label style="display:block;margin-bottom:6px"><input type="checkbox" name="psz[capacity_unlimited]" value="1" id="psz-capacity-unlimited"' . checked( $unl, true, false ) . ( $locked ? ' disabled' : '' ) . '> Bez limitu miejsc</label><span id="psz-capacity-box"' . ( $unl ? ' hidden' : '' ) . '>' . self::input( 'capacity_total', $unl ? '' : (string) $f['capacity_total'], 'number', $locked ? 'readonly' : '' ) . '</span>' . ( $locked ? ' <em>zablokowana po utworzeniu produktu</em>' : '' ) . '<script>(function(){var c=document.getElementById("psz-capacity-unlimited"),b=document.getElementById("psz-capacity-box");if(c&&b){c.addEventListener("change",function(){b.hidden=c.checked;});}})();</script>' );
		self::row( 'Cena (PLN)', self::input( 'price', self::productPrice( (int) $f['product_id'] ), 'text' ) . ( $locked ? ' <em>produkt #' . (int) $f['product_id'] . '</em>' : ' <em>zapis z ceną tworzy ukryty produkt</em>' ) );
		self::row( 'Etykieta dokumentowa', self::input( 'invoice_label', (string) $f['invoice_label'], 'text' ) );
		self::row( 'Początek sprzedaży', self::input( 'sale_start_local', self::toLocal( $f['sale_start_utc'], $tz ), 'datetime-local' ) );
		self::row( 'Koniec sprzedaży', self::input( 'sale_end_local', self::toLocal( $f['sale_end_utc'], $tz ), 'datetime-local' ) );
		echo '</tbody></table><h4>Raty (tylko program wielomiesięczny)</h4><table class="form-table"><tbody>';
		self::row( 'Raty włączone', '<label><input type="checkbox" name="psz[installments_enabled]" value="1"' . checked( ! empty( $f['installments_enabled'] ), true, false ) . '> Klient może wybrać raty zamiast pełnej płatności</label>' );
		self::row( 'Dni robocze na pierwszą wpłatę', self::input( 'installment_reservation_business_days', (string) $f['installment_reservation_business_days'], 'number' ) . ' <em>po tym terminie Finanse dostają alert; miejsce zostaje zajęte</em>' );
		self::row( 'Limit wniosków ratalnych', self::input( 'installment_reservation_cap_count', (string) $f['installment_reservation_cap_count'], 'number' ) . ' <em>ile miejsc może jednocześnie czekać na pierwszą wpłatę</em>' );
		self::row( 'Przyjmowanie wniosków do', self::input( 'installment_request_closes_local', self::toLocal( $f['installment_request_closes_at'], $tz ), 'datetime-local' ) );
		self::row( 'Harmonogram rat', '<textarea class="large-text code" rows="6" name="psz[installment_schedule_text]">' . esc_textarea( InstallmentSchedule::toLines( $f['installment_schedule_template'] ) ) . '</textarea><p class="description">Jedna rata w wierszu: pierwsza sama kwota (np. <code>1000,00</code>), kolejne kwota i termin (np. <code>1000,00 2027-02-15</code>). Suma musi być równa cenie terminu. Przypomnienie wychodzi tydzień przed terminem każdej raty od drugiej.</p>' );
		echo '</tbody></table><h4>Sesje</h4>';

		$sessions = SessionRepository::list( $post->ID );
		for ( $i = 0; $i < self::EXTRA_ROWS; $i++ ) {
			$sessions[] = array();
		}
		while ( count( $sessions ) < self::draftCount( $post->ID, 'sessions' ) ) {
			$sessions[] = array(); // wiersze dodane przed nieudanym zapisem
		}
		echo '<table class="widefat" id="psz-sessions"><thead><tr><th>Początek</th><th>Koniec</th><th>Status</th><th>Wymagana</th><th>Lokalizacja (wyjątek)</th><th>Kopiuj do następnego wiersza</th><th>Usuń przy zapisie</th></tr></thead><tbody>';
		foreach ( $sessions as $i => $s ) {
			$n = 'sessions][' . $i . '][';
			echo '<tr>';
			echo '<td>' . self::rawInput( 'psz[' . $n . 'starts_local]', self::dbLocal( $s['starts_local'] ?? '' ), 'datetime-local' ) . self::hiddenId( $n, $s ) . '</td>';
			echo '<td>' . self::rawInput( 'psz[' . $n . 'ends_local]', self::dbLocal( $s['ends_local'] ?? '' ), 'datetime-local' ) . '</td>';
			echo '<td>' . self::rawSelect( 'psz[' . $n . 'session_status]', array( 'scheduled' => 'Zaplanowana', 'cancelled' => 'Odwołana' ), (string) ( $s['session_status'] ?? 'scheduled' ) ) . '</td>';
			echo '<td>' . self::rawSelect( 'psz[' . $n . 'is_required]', array( '1' => 'tak', '0' => 'nie' ), isset( $s['is_required'] ) ? (string) (int) $s['is_required'] : '1' ) . '</td>';
			echo '<td>' . self::rawSelect( 'psz[' . $n . 'location_id]', $locations, (string) ( $s['location_id'] ?? '' ) ) . '</td>';
			echo '<td class="psz-copy"><button type="button" class="button button-small" data-psz-shift="7">+7 dni</button> <button type="button" class="button button-small" data-psz-shift="m">+1 mies.</button></td>';
			echo '<td>' . ( isset( $s['id'] ) ? '<input type="checkbox" name="psz[' . esc_attr( $n ) . 'delete]" value="1">' : '' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table><p class="description">Koniec uzupełnia się sam po wpisaniu początku (ta sama data). „+7 dni” i „+1 mies.” kopiują sesję do następnego pustego wiersza; gdy brak pustego, dodają nowy. Sesje zaznaczone w „Usuń przy zapisie” znikną po kliknięciu „Zaktualizuj”.</p>';
		echo '<script>(function(){var t=document.getElementById("psz-sessions");if(!t){return;}
function p2(n){return(n<10?"0":"")+n;}
function parse(v){var m=/^(\\d{4})-(\\d{2})-(\\d{2})T(\\d{2}):(\\d{2})/.exec(v||"");return m?new Date(+m[1],m[2]-1,+m[3],+m[4],+m[5]):null;}
function fmt(d){return d.getFullYear()+"-"+p2(d.getMonth()+1)+"-"+p2(d.getDate())+"T"+p2(d.getHours())+":"+p2(d.getMinutes());}
function shift(d,how){var x=new Date(d.getTime());if(how==="m"){var day=x.getDate();x.setDate(1);x.setMonth(x.getMonth()+1);var last=new Date(x.getFullYear(),x.getMonth()+1,0).getDate();x.setDate(Math.min(day,last));}else{x.setDate(x.getDate()+(+how));}return x;}
function f(row,key){return row.querySelector("[name$=\\"["+key+"]\\"]");}
function rows(){return Array.prototype.slice.call(t.tBodies[0].rows);}
function duration(row){var i=rows().indexOf(row);for(var k=i-1;k>=0;k--){var a=parse(f(rows()[k],"starts_local").value),b=parse(f(rows()[k],"ends_local").value);if(a&&b&&b>a){return b-a;}}return 0;}
t.addEventListener("change",function(e){var el=e.target;if(!/\\[starts_local\\]$/.test(el.name||"")){return;}var row=el.closest("tr"),s=parse(el.value),endEl=f(row,"ends_local"),en=parse(endEl.value);if(!s){return;}
if(!en){endEl.value=fmt(new Date(s.getTime()+duration(row)));}else if(en<s||fmt(en).slice(0,10)!==fmt(s).slice(0,10)&&!endEl.dataset.touched){endEl.value=fmt(s).slice(0,10)+fmt(en).slice(10);if(parse(endEl.value)<s){endEl.value=fmt(new Date(s.getTime()+duration(row)));}}});
t.addEventListener("change",function(e){var c=e.target;if(c.type!=="checkbox"||!/\\[delete\\]$/.test(c.name||"")){return;}var tr=c.closest("tr");tr.style.opacity=c.checked?"0.45":"";tr.style.textDecoration=c.checked?"line-through":"";});
t.addEventListener("input",function(e){if(/\\[ends_local\\]$/.test(e.target.name||"")){e.target.dataset.touched="1";}});
function target(row){var all=rows();for(var i=all.indexOf(row)+1;i<all.length;i++){if(!f(all[i],"starts_local").value){return all[i];}}
var last=all[all.length-1],idx=all.length,c=last.cloneNode(true);c.querySelectorAll("[name]").forEach(function(n){n.name=n.name.replace(/\\[sessions\\]\\[\\d+\\]/,"[sessions]["+idx+"]");});
c.querySelectorAll("input[type=hidden],input[type=checkbox]").forEach(function(n){n.parentNode.removeChild(n);});c.querySelectorAll("input[type=datetime-local]").forEach(function(n){n.value="";delete n.dataset.touched;});t.tBodies[0].appendChild(c);return c;}
t.addEventListener("click",function(e){var b=e.target.closest("[data-psz-shift]");if(!b){return;}e.preventDefault();var row=b.closest("tr"),s=parse(f(row,"starts_local").value),en=parse(f(row,"ends_local").value);if(!s){alertless(b);return;}
var to=target(row);f(to,"starts_local").value=fmt(shift(s,b.dataset.pszShift));if(en){f(to,"ends_local").value=fmt(shift(en,b.dataset.pszShift));}
["session_status","is_required","location_id"].forEach(function(k){if(f(row,k)&&f(to,k)){f(to,k).value=f(row,k).value;}});f(to,"starts_local").focus();});
function alertless(b){b.title="Najpierw wpisz początek sesji";b.style.outline="2px solid #d63638";setTimeout(function(){b.style.outline="";},1200);}
})();</script>';
		foreach ( $sessions as $s ) {
			if ( isset( $s['timezone'] ) && $s['timezone'] !== $tz ) {
				echo '<p><label><input type="checkbox" name="psz[confirm_timezone]" value="1"> Przelicz istniejące sesje na strefę sklepu (' . esc_html( $tz ) . ') — zmieni to ich czas UTC. Bez zaznaczenia sesje zachowują swoją strefę.</label></p>';
				break;
			}
		}

		// Edytujemy wyłącznie własne relacje terminu; odziedziczonych nie zamieniamy w nadpisanie przy zwykłym zapisie (§5).
		$own = TrainerRelations::ownForEvent( $post->ID );
		if ( array() === $own ) {
			$names = array();
			foreach ( TrainerRelations::forEvent( $post->ID ) as $row ) {
				$names[] = get_the_title( $row['trainer_id'] );
			}
			echo '<p><em>Termin dziedziczy prowadzących ze szkolenia: ' . esc_html( array() === $names ? 'brak' : implode( ', ', $names ) ) . '. Wybierz poniżej, aby ustawić własną listę.</em></p>';
		}
		self::render_trainers( $own, 'Prowadzący terminu (pusta lista = dziedziczy ze szkolenia)', self::draftCount( $post->ID, 'trainers' ) );
		self::restoreScript( $post->ID );
	}

	/** @param list<array{trainer_id:int, sort_order:int, role_label:?string}> $current */
	private static function render_trainers( array $current, string $title, int $minRows = 0 ): void {
		$options = array( '' => '—' );
		foreach ( self::posts( PostTypes::TRAINER ) as $t ) {
			$options[ (string) $t->ID ] = $t->post_title;
		}
		for ( $i = 0; $i < self::EXTRA_ROWS || count( $current ) < $minRows; $i++ ) {
			$current[] = array( 'trainer_id' => 0, 'sort_order' => 0, 'role_label' => null );
		}
		echo '<h4>' . esc_html( $title ) . '</h4><table class="widefat"><thead><tr><th>Prowadzący</th><th>Rola</th></tr></thead><tbody>';
		foreach ( $current as $i => $row ) {
			echo '<tr><td>' . self::rawSelect( 'psz[trainers][' . $i . '][trainer_id]', $options, $row['trainer_id'] ? (string) $row['trainer_id'] : '' ) . '</td>';
			echo '<td>' . self::rawInput( 'psz[trainers][' . $i . '][role_label]', (string) ( $row['role_label'] ?? '' ), 'text' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/** @return array<string,mixed> dane z ostatniego nieudanego zapisu (puste, gdy zapis się udał) */
	private static function draft( int $postId ): array {
		if ( '' === (string) get_post_meta( $postId, self::FORM_ERRORS_META, true ) ) {
			return array();
		}
		$d = json_decode( (string) get_post_meta( $postId, self::FORM_DRAFT_META, true ), true );
		return is_array( $d ) ? $d : array();
	}

	private static function draftCount( int $postId, string $key ): int {
		$rows = self::draft( $postId )[ $key ] ?? array();
		return is_array( $rows ) && array() !== $rows ? max( array_map( 'intval', array_keys( $rows ) ) ) + 1 : 0;
	}

	/**
	 * Po nieudanym zapisie wpisuje z powrotem dane z formularza i podświetla pola z błędem.
	 * Dane są jednorazowe: po wyświetleniu usuwamy je, żeby kolejne otwarcie pokazało stan z bazy.
	 */
	private static function restoreScript( int $postId ): void {
		$draft  = self::draft( $postId );
		$errors = json_decode( (string) get_post_meta( $postId, self::FORM_ERRORS_META, true ), true );
		delete_post_meta( $postId, self::FORM_DRAFT_META );
		if ( array() === $draft && ! is_array( $errors ) ) {
			return;
		}
		$labels = array();
		foreach ( is_array( $errors ) ? $errors : array() as $field => $code ) {
			$labels[ (string) $field ] = ErrorMessages::label( (string) $field, (string) $code );
		}
		$data = wp_json_encode( array( 'draft' => (object) $draft, 'errors' => (object) $labels ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		echo '<style>.psz-field-error{outline:2px solid #d63638!important;outline-offset:1px;background:#fcf0f1!important}.psz-field-error-msg{display:block;color:#d63638;font-size:12px;margin-top:4px}</style>';
		echo '<script>(function(){var D=' . $data . ';var form=document.getElementById("post");if(!form){return;}' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON z flagami HEX
			. 'var flat={};(function walk(o,p){Object.keys(o).forEach(function(k){var v=o[k],n=p+"["+k+"]";if(v!==null&&typeof v==="object"){walk(v,n);}else{flat[n]=String(v);}});})(D.draft,"psz");'
			. 'if(Object.keys(D.draft).length){form.querySelectorAll("[name^=\"psz[\"]").forEach(function(el){if(el.type==="hidden"||el.readOnly){return;}var n=el.name;if(el.type==="checkbox"){el.checked=Object.prototype.hasOwnProperty.call(flat,n);el.dispatchEvent(new Event("change",{bubbles:true}));return;}if(Object.prototype.hasOwnProperty.call(flat,n)){el.value=flat[n];}});}'
			. 'var alias={sale_start_utc:"sale_start_local",sale_end_utc:"sale_end_local",installment_request_closes_at:"installment_request_closes_local",installment_schedule_template:"installment_schedule_text",product_id:"price",product:"price",course_product_id:"course_price"};var first=null;'
			. 'Object.keys(D.errors).forEach(function(k){var parts=k.split(".");parts[0]=alias[parts[0]]||parts[0];var name="psz"+parts.map(function(x){return"["+x+"]";}).join("");var el=form.querySelector("[name=\""+name+"\"]");'
			. 'if(!el&&parts[0]==="sessions"){el=document.getElementById("psz-sessions");}if(!el&&parts[0]==="trainers"){el=form.querySelector("[name^=\"psz[trainers]\"]");}if(!el){el=form.querySelector("[name^=\""+name.replace(/\]$/,"")+"\"]");}if(!el){return;}'
			. 'el.classList.add("psz-field-error");var m=document.createElement("span");m.className="psz-field-error-msg";m.textContent=D.errors[k];(el.closest("td")||el.parentNode).appendChild(m);if(!first){first=el;}'
			. 'el.addEventListener("input",function(){el.classList.remove("psz-field-error");},{once:true});});'
			. 'if(first){setTimeout(function(){first.scrollIntoView({block:"center"});},300);}})();</script>';
	}

	// ------------------------------------------------------------- pomocnicze

	/** @return list<\WP_Post> */
	private static function posts( string $type ): array {
		return get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'private', 'pending', \Pracownia\Portal\Content\LifecycleGuard::ARCHIVED ), 'posts_per_page' => 500, 'orderby' => 'title', 'order' => 'ASC' ) );
	}

	private static function productPrice( int $productId ): string {
		if ( $productId < 1 || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$p = wc_get_product( $productId );
		return $p ? (string) $p->get_regular_price() : '';
	}

	private static function toLocal( mixed $utc, string $tz ): string {
		if ( ! $utc instanceof DateTimeImmutable ) {
			return '';
		}
		return $utc->setTimezone( new DateTimeZone( $tz ) )->format( 'Y-m-d\TH:i' );
	}

	private static function dbLocal( mixed $dbValue ): string {
		return '' === (string) $dbValue ? '' : str_replace( ' ', 'T', substr( (string) $dbValue, 0, 16 ) );
	}

	/** @param array<string,mixed> $s */
	private static function hiddenId( string $n, array $s ): string {
		return isset( $s['id'] ) ? '<input type="hidden" name="psz[' . esc_attr( $n ) . 'id]" value="' . (int) $s['id'] . '">' : '';
	}

	/** @param string $only Model realizacji, którego dotyczy wiersz ('' = wszystkie). */
	private static function row( string $label, string $control, string $only = '' ): void {
		echo '<tr' . ( '' !== $only ? ' data-psz-model="' . esc_attr( $only ) . '"' : '' ) . '><th scope="row">' . esc_html( $label ) . '</th><td>' . $control . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kontrolki budują input()/select()
	}

	private static function input( string $field, string $value, string $type, string $extra = '' ): string {
		return self::rawInput( 'psz[' . $field . ']', $value, $type, $extra );
	}

	private static function rawInput( string $name, string $value, string $type, string $extra = '' ): string {
		return '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" class="regular-text" ' . ( 'readonly' === $extra ? 'readonly' : '' ) . '>';
	}

	/** @param array<string,string> $options */
	private static function select( string $field, array $options, string $selected ): string {
		return self::rawSelect( 'psz[' . $field . ']', $options, $selected );
	}

	/** @param array<string,string> $options */
	private static function rawSelect( string $name, array $options, string $selected ): string {
		$html = '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			$html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $value, $selected, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}
}
