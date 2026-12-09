## POBIERANIE WTYCZKI

Pobierz najnowszą wersję wtyczki ze strony: https://github.com/comfino/PrestaShop/releases

## INSTALACJA

Wersja on-line dokumentacji: https://comfino.pl/plugins/PrestaShop/pl

PrestaShop 1.6
-------

Przejdź do zakładki `"Moduły -> Moduły i usługi"`, następnie kliknij przycisk `"Dodaj nowy moduł"`. Wysunie się panel z polem `"Plik modułu"`.
W tym polu należy wybrać plik z modułem, a następnie kliknąć `"Prześlij moduł"`. Kiedy moduł zostanie przesłany, wystarczy wybrać go z listy modułów, a następnie kliknąć `"Instaluj"`.

![Konfiguracja](images/pl/modules_ps_16.png "Konfiguracja")
![Konfiguracja](images/pl/modules_ps_16_panel.png "Konfiguracja")

PrestaShop 1.7, PrestaShop 8
-------

Przejdź do zakładki `"Moduły -> Manager modułów"`, następnie kliknij przycisk `"Załaduj moduł"`. Z wyświetlonego pola do przesyłania modułów, należy wybrać odpowiedni plik z modułem. Wtyczka zainstaluje się automatycznie.

![Konfiguracja](images/pl/modules_ps_17.png "Konfiguracja")

## KONFIGURACJA

Parametry konfiguracyjne modułu są pogrupowane kategoriami odpowiadającymi zakładkom panelu konfiguracyjnego: `"USTAWIENIA PŁATNOŚCI"`, `"USTAWIENIA SPRZEDAŻY"`, `"USTAWIENIA WIDGETU"`, `"USTAWIENIA DEWELOPERSKIE"`.
Ostatnia zakładka `"DIAGNOSTYKA WTYCZKI"` nie zawiera żadnych parametrów do ustawienia i pełni funkcję informacyjno-diagnostyczną. Zawiera między innymi lokalny dziennik błędów (log błędów).

Przed użyciem płatności ComfinoPay, moduł musi zostać skonfigurowany. Możesz to zrobić, klikając `"Konfiguruj"` w panelu informacyjnym modułu.

Najważniejsze pole, które musi być uzupełnione, to pole `"Klucz API środowiska produkcyjnego"` z zakładki `"USTAWIENIA PŁATNOŚCI"`.
W zakładce `"USTAWIENIA DEWELOPERSKIE"` znajduje się pole drugiego klucza - `"Klucz API środowiska testowego"`.

Pola parametrów konfiguracyjnych:

**USTAWIENIA PŁATNOŚCI**

* **Klucz API środowiska produkcyjnego** — unikalny klucz dostępowy umożliwiający komunikację modułu z API ComfinoPay (otrzymasz go od przedstawiciela ComfinoPay)
* **Prezentacja płatności** — sposób prezentacji ComfinoPay na liście metod płatności [`Tylko ikona`, `Tylko tekst`, `Ikona i tekst`]
* **Tekst płatności** — tekst wyświetlany na liście metod płatności (domyślnie `"(Raty | Kup Teraz, Zapłać Później | Finansowanie dla Firm)"`)
* **Minimalna kwota w koszyku** — wartość koszyka, od której dostępna jest płatność ComfinoPay (domyślnie: 30 zł)

![Konfiguracja](images/pl/configuration1.png "Konfiguracja")

**USTAWIENIA SPRZEDAŻY**

Zakładka zawiera ustawienia dotyczące zarządzania sprzedażą.

Reguły dostępności produktów finansowych (filtry kategorii produktowych) umożliwiają przypisanie płatności ComfinoPay do określonych kategorii produktów. Filtry kategorii są podzielone na sekcje odpowiadające dostępnym metodom finansowania zakupów w ramach umowy zawartej z ComfinoPay. Ponadto zarządzanie dostępnością płatności ComfinoPay jest możliwe tylko dla następujących typów produktów finansowych: "Raty zero procent", "Zapłać później". Jeśli zawarta umowa nie zawiera jednej z tych pozycji lub wszystkich, to zakładka będzie zawierała listę drzew ograniczonych do tej jednej metody finansowania lub będzie zawierać listę drzew dla pozostałych typów produktów z umowy, w przypadku braku obecności w umowie produktów "Raty zero procent" i "Zapłać później". 

Domyślnie płatności ComfinoPay są dostępne bezwarunkowo dla wszystkich typów produktów. W celu wyłączenia ComfinoPay dla wybranych typów produktów należy odznaczyć odpowiednie kategorie w drzewie kategorii dla każdego typu oferty finansowej i kliknąć "Zapisz".

![Konfiguracja](images/pl/configuration6.png "Konfiguracja")

**USTAWIENIA WIDGETU**

**Ustawienia podstawowe**

* **Widget włączony?** — przełącznik aktywacji/deaktywacji widgetu promocyjnego na stronie produktu
* **Typ widgetu** — sposób prezentacji widgetu [`Widget tekstowy`, `Widget graficzny z banerem`, `Widget graficzny z kalkulatorem rat`, `Widget graficzny z rozszerzonym kalkulatorem rat`]
* **Typ oferty** — typ promowanej oferty finansowania [`Raty zero procent`, `Niskie raty`, `Zapłać później`, `Odroczone płatności dla firm`]

Dostępność typów ofert na liście jest uzależniona od indywidualnej umowy i może różnić się od tej opisanej w dokumentacji.

**Ustawienia zaawansowane**

* **Selektor elementu ceny widgetu** — element dokumentu HTML zawierający cenę produktu
* **Selektor elementu zakotwiczenia widgetu** — element kontenera widgetu (w nim jest osadzany widget)
* **Wykrywanie zmian ceny - selektor kontenera** — element dokumentu HTML zawierający w sobie element ceny bezpośrednio lub pośrednio używany do śledzenia zmian cen i przeliczania ofert
* **Wykrywanie zmian ceny - poziom hierarchii kontenera** — poziom hierarchii DOM używany do śledzenia zmian cen i przeliczania ofert
* **Metoda osadzania** — sposób orientacji widgetu względem elementu kontenera [`INSERT_INTO_FIRST`, `INSERT_INTO_LAST`, `INSERT_BEFORE`, `INSERT_AFTER`]
* **Kod inicjalizacji widgetu** — skrypt JavaScript inicjalizujący widget na stronie produktu (wprowadzanie zmian niezalecane dla niezaawansowanych użytkowników bez znajomości JavaScript)

Szczegółowe informacje o działaniu widgetu i jego opcjach konfiguracyjnych znajdziesz w osobnej [dokumentacji widgetu ComfinoPay](https://comfino.pl/widgets/comfino-prestashop/pl).

![Konfiguracja](images/pl/configuration2.png "Konfiguracja")

**USTAWIENIA DEWELOPERSKIE**

* **Użyj środowiska testowego** — przełącznik aktywacji/deaktywacji trybu deweloperskiego
* **Klucz API środowiska testowego** — unikalny klucz dostępowy umożliwiający komunikację modułu z testowym API ComfinoPay

![Konfiguracja](images/pl/configuration3.png "Konfiguracja")

**Uwaga**

Przed uruchomieniem płatności na sklepie produkcyjnym, wyłącz tryb deweloperski, aby zablokować użycie środowiska testowego płatności ComfinoPay.

**DIAGNOSTYKA WTYCZKI**

Zakładka zawiera informacje techniczne o wtyczce i środowisku (wersja wtyczki, wersja sklepu, wersja PHP i serwera www, itp.).\
Zawiera też listę ostatnich błędów wraz z podglądem lokalnego dziennika błędów (log błędów).

![Konfiguracja](images/pl/configuration4.png "Konfiguracja")

Informacja o aktywności trybu deweloperskiego jest wyświetlana w zakładkach `"USTAWIENIA PŁATNOŚCI"` i `"DIAGNOSTYKA WTYCZKI"`.
W trybie tym wtyczka używa klucza z zakładki `"USTAWIENIA DEWELOPERSKIE"` do komunikacji z testowym API ComfinoPay. Klucz środowiska testowego również otrzymasz od przedstawiciela ComfinoPay.

![Konfiguracja](images/pl/configuration5.png "Konfiguracja")

## UWAGI

* Moduł płatności ComfinoPay wymaga ustawienia numeru telefonu klienta jako wymaganego w procesie wprowadzania danych kontaktowych klienta. Numer telefonu jest używany do przesyłania kodów i informowania klienta o statusie transakcji, na dalszym etapie procesowania płatności ComfinoPay. W przypadku braku numeru telefonu transakcja płatnicza ComfinoPay zakończy się błędem wyświetlonym na stronie sklepu. 
* System notyfikacji modułu wymaga dostępności metody HTTP "PUT". Moduł otrzymuje informacje o zmianach statusu transakcji ComfinoPay i stosownie zmienia wewnętrzny status zamówienia w PrestaShop. W przypadku problemów z notyfikacjami należy sprawdzić ustawienia serwera www w Twoim panelu hostingu.
* Dane klienta i zamówienia wymagane przez moduł ComfinoPay:
    * Klient:
        * imię — 2-63 znaków
        * nazwisko — 2-63 znaków
        * e-mail — poprawny adres e-mail
        * telefon — poprawny polski numer komórkowy (oczekiwany format: xxxxxxxxx, xxx xxx xxx, +48 xxxxxxxxx).
    * Koszyk:
        * kwota koszyka
        * lista produktów
            * nazwa
            * ilość
            * cena
    * Adres:
        * ulica
        * numer budynku
        * numer mieszkania
        * kod pocztowy
        * miasto
        * kod kraju

## USŁUGI I PRZESYŁANE DANE

Moduł łączy się z usługami ComfinoPay dopiero po wprowadzeniu klucza API w jego ustawieniach. Wcześniej nie wysyła
niczego do ComfinoPay i nie wczytuje niczego z ComfinoPay na stronach sklepu.

* Usługi:
    * API ComfinoPay: `https://api-ecommerce.comfino.pl` (produkcja), `https://api-ecommerce.craty.pl` (środowisko testowe).
    * Skrypty, style i obrazy ComfinoPay (okno płatności, widget na stronie produktu): `https://sdk.comfino.pl`
      (produkcja), `https://sdk.craty.pl` (środowisko testowe). Wczytuje je przeglądarka klienta.
* Dane wysyłane przez moduł:
    * Gdy klient płaci przez ComfinoPay: dane zamówienia i koszyka (produkty, ceny, ilości, koszt dostawy, kwoty) oraz
      dane klienta wymienione w sekcji "UWAGI", potrzebne do przygotowania wniosku o finansowanie.
    * W odpowiedziach na aktualizacje statusu płatności wysyłane przez ComfinoPay: produkty i kwoty zamówienia, jego
      waluta, oferta finansowania wysłana z zamówieniem i bieżący status zamówienia. Bez danych klienta.
    * Raporty błędów: treść błędu, wersje modułu, PrestaShop, PHP i bazy danych, nazwa serwera oraz żądanie wysłane do
      ComfinoPay z usuniętymi danymi osobowymi.
    * Raport środowiska sklepu (po zapisaniu ustawień): domena, szablon, język i waluta sklepu, wersje modułu,
      PrestaShop, PHP i bazy danych oraz adres przykładowej strony produktu. Bez danych klienta.
    * Powiadomienie o usunięciu: wysyłane raz, przy odinstalowaniu modułu.
* Pliki cookie i pamięć przeglądarki w domenie sklepu:
    * Przy wyłączonych "Statystykach ścieżki klienta" (domyślnie) widget i okno płatności nie zapisują plików cookie
      ani niczego w pamięci lokalnej przeglądarki i nie wysyłają statystyk kliknięć klienta. Widget wysyła tylko to,
      czego potrzebuje do pokazania oferty (cenę produktu), oraz krótkie raporty błędów (adres strony z zamaskowaną
      ścieżką, rodzaj przeglądarki).
    * Po ich włączeniu plik cookie `comfino_journey_track_id` (30 minut, odnawiany w trakcie przeglądania) łączy
      wizyty jednego klienta na stronie produktu i w koszyku, a kliknięcia w baner i kalkulator są wysyłane do
      ComfinoPay. Plik cookie jest zapisywany dopiero wtedy, gdy klient zaakceptuje statystyki: w banerze zgód sklepu
      (baner ustawia `window.comfinoJourneyConsent = true` albo `false` lub wysyła zdarzenie `comfino:journey-consent`
      z `detail: { granted: true }` albo `false`) albo, przy włączonej opcji "Zgoda klientów na statystyki", w polu
      wyboru ComfinoPay. Pole wyboru zapisuje decyzję klienta w pamięci lokalnej przeglądarki
      (`comfino_journey_consent`, 12 miesięcy). Odmowa od razu usuwa plik cookie.
    * Moduł ani widget nie przekazują danych innym firmom.
* Regulamin: https://comfino.pl/regulamin/
* Polityka prywatności dla kontrahentów: https://comfino.pl/polityka-prywatnosci-dla-kontrahentow/

## PRZYKŁADOWY WYGLĄD KOSZYKA Z LISTĄ METOD PŁATNOŚCI

![Koszyk](images/pl/cart_payment_view_folded.png "Koszyk")

![Koszyk](images/pl/cart_payment_view_unfolded.png "Koszyk")

## PRZEBIEG PROCESU COMFINO

![Flow](images/comfino-flow.png "Flow")
