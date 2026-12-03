# Rejestr zmian dokumentacji — wersja 2.6

**Data:** 28 listopada 2026 r.  
**Podstawa:** uzupełniająca lista zmian do wersji 2.5  
**Zakres:** punkty 1–3 specyfikacji

## 1. Cel wydania

Wersja 2.6 doprecyzowuje szczegóły operacyjne po recenzji v2.4 i nie nadpisuje wydanej dokumentacji v2.5. Najważniejsze zmiany dotyczą spóźnionej wpłaty, retencji danych, rozstrzygania `payment_review` oraz rozdzielenia formularza rat od checkoutu.

## 2. Raty poza checkoutem

- strona terminu pokazuje dwa działania: „Kup miejsce” i „Płatność w ratach”;
- formularz działa pod `/raty/{identyfikator-terminu}/`;
- wynik ma osobny adres `/raty/{identyfikator-terminu}/potwierdzenie/`;
- formularz ma nonce, klucz idempotencji, ochronę przed automatami i serwerowe limity;
- po wniosku nadal nie istnieje zamówienie WooCommerce.

## 3. Spóźniona wpłata

- zapis `expired` jest terminalny i nie jest ponownie otwierany;
- do 14 dni po `grace_expires_at` może powstać nowy zapis `installment_recovery`, nowy plan i nowy cykl miejsca;
- nowy zapis wskazuje poprzedni przez `reopened_from_registration_id`;
- dane, migawka harmonogramu i wpływ są przenoszone atomowo pod blokadą terminu;
- brak miejsca, rozpoczęty termin albo koniec retencji powoduje zadanie zwrotu dla Finansów.

## 4. Retencja wygasłego wniosku

Domyślne `retention_until` przypada 14 dni po `grace_expires_at`. Po terminie dane uczestnika i płatnika są usuwane lub anonimizowane, o ile nie istnieje podstawa finansowa albo prawna. Pozostaje nieosobowy ślad kwot, dat i przyczyny wygaśnięcia.

## 5. Rozstrzyganie `payment_review`

- każda sprawa ma `review_due_at` i wcześniejszy alert;
- niepotwierdzony wniosek ratalny po terminie zwalnia miejsce `domain` i tworzy `refund_request`;
- zakup online zwalnia miejsce przez `WooStockAdapter` zgodnie z `wc_order`;
- potwierdzony uczestnik po chargebacku nie traci miejsca automatycznie — sprawa jest eskalowana administratorowi;
- ręczny zwrot przelewu jest zadaniem Finansów, nie automatyczną operacją bankową.

## 6. Kalendarz i konfiguracja startowa

| Parametr | Domyślna wartość |
|---|---|
| rezerwacja ratalna | 5 dni roboczych |
| okres ochronny | 2 dni robocze |
| `review_due_at` | 5 dni roboczych |
| alert | 2 dni robocze przed terminem |
| retencja danych | 14 dni po `grace_expires_at` |

Dni robocze korzystają z edytowalnej, wersjonowanej listy świąt. Kontrola zdrowia wymaga danych dla bieżącego i następnego roku.

## 7. Dokument ratalny

- wszystkie statusy pozostają własnymi `wc-inst-*` i nie są statusami opłaconymi WooCommerce;
- `InstallmentOrderStockGuard` chroni również edycję oraz usunięcie pozycji;
- prototyp porówna pozycję produktową z pozycją opisową niepowiązaną z produktem terminu;
- wariant końcowy zależy od integracji fakturowej i księgowej.

## 8. Dokumenty wydania

- [Zakres MVP i ścieżki użytkownika](01-zakres-mvp-i-sciezki-uzytkownika.md)
- [Model danych i relacji](02-model-danych-i-relacji.md)
- [Architektura informacji, widoki i nawigacja](03-architektura-informacji-i-widoki.md)

## 9. Warianty oferty, płatności i przypomnienia

- szkolenie jednorazowe, dwudniowe i kurs mają wyłącznie pełną płatność online;
- szkolenie kilkumiesięczne ma pełną płatność online oraz opcjonalne raty ręczne przelewem;
- reguła jest walidowana w domenie, a nie tylko ukrywana w interfejsie;
- jedna sesja nie oznacza sztywno 60 minut, a wariant dwudniowy zachowuje konfigurowalne godziny i sesje;
- program kilkumiesięczny wysyła osobne przypomnienia przed każdą sesją i przed terminami płatności rat.

## 10. Bramki przed produkcją

1. Prawnik zatwierdza retencję, komunikaty, oświadczenia i skutki zaległości.
2. Księgowy zatwierdza dokument handlowy, VAT, zwroty i identyfikator operacji bankowej.
3. Prototyp potwierdza ochronę stanu dla każdego statusu oraz każdej operacji na pozycjach.
4. Makiety obejmują osobny formularz rat, jego wynik, panel rat i terminy rozstrzygnięcia spraw.

## Uzupełnienie: sekcje strony terminu (grudzień 2026)

- do szkolenia dodano pola treści `about`, `for_whom`, `materials`, `method`, `recording`, `check_before`, `faq`, `buy_note` (punkt 2 §4, punkt 3 §10.1–10.2); prowadzący ma krótki opis;
- strona terminu nie pokazuje linii „Prowadzi:” pod leadem (prowadzący są w osobnej sekcji, zgodnie z makietą 18).
