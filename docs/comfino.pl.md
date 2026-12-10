## WYMAGANIA

- **PrestaShop**: 1.6.x, 1.7.x, 8.x, 9.x (minimalna wspierana wersja PrestaShop to 1.6.1.11)
- **PHP**: 7.1 lub nowszy
- **Rozszerzenia PHP**: ctype, curl, json, mbstring, zlib

W przypadku starszych środowisk najnowsza wersja wtyczki zgodna z PHP 5.6 i PrestaShop 1.6.0.14+: [3.5.5](https://github.com/comfino/PrestaShop/releases/tag/3.5.5)  
Może zostać pobrana stąd: [comfino.zip](https://github.com/comfino/PrestaShop/releases/download/3.5.5/comfino.zip)  
Zdecydowanie zalecamy uaktualnienie środowiska sklepowego co najmniej do wersji 1.7.8.11 i korzystanie z wtyczek w wersji 4.x.

## POBIERANIE WTYCZKI

Pobierz najnowszą wersję wtyczki ze strony: https://github.com/comfino/PrestaShop/releases

## INSTALACJA

Wersja on-line dokumentacji: https://comfino.pl/plugins/PrestaShop/pl

PrestaShop 1.6
-------

Przejdź do zakładki `"Moduły -> Moduły i usługi"`, następnie kliknij przycisk `"Dodaj nowy moduł"`. Wysunie się panel z polem `"Plik modułu"`.
W tym polu należy wybrać plik z modułem, a następnie kliknąć `"Prześlij moduł"`. Kiedy moduł zostanie przesłany, wystarczy wybrać go z listy modułów, a następnie kliknąć `"Instaluj"`.

<img src="images/pl/modules_ps_16.png" width="1000">
<img src="images/pl/modules_ps_16_panel.png" width="1000">

PrestaShop 1.7, PrestaShop 8, PrestaShop 9
-------

Przejdź do zakładki `"Moduły -> Menedżer modułów"`, następnie kliknij przycisk `"Załaduj moduł"`. Z wyświetlonego pola do przesyłania modułów, należy wybrać odpowiedni plik z modułem. Wtyczka zainstaluje się automatycznie.

<img src="images/pl/modules_ps_9.png" width="1000">

## KONFIGURACJA

Parametry konfiguracyjne modułu są pogrupowane kategoriami odpowiadającymi zakładkom panelu konfiguracyjnego: `"USTAWIENIA PŁATNOŚCI"`, `"USTAWIENIA SPRZEDAŻY"`, `"USTAWIENIA WIDGETU"`, `"USTAWIENIA DEWELOPERSKIE"`.
Ostatnia zakładka `"DIAGNOSTYKA WTYCZKI"` nie zawiera żadnych parametrów do ustawienia i pełni funkcję informacyjno-diagnostyczną.
Zawiera między innymi informacje o zainstalowanej wtyczce, lokalny dziennik błędów (log błędów) oraz logi instalacji, aktualizacji i dezinstalacji.

Przed użyciem płatności ComfinoPay, moduł musi zostać skonfigurowany. Możesz to zrobić, klikając `"Konfiguruj"` w panelu informacyjnym modułu.

Najważniejsze pole, które musi być uzupełnione, to pole `"Klucz API środowiska produkcyjnego"` z zakładki `"USTAWIENIA PŁATNOŚCI"`.
W zakładce `"USTAWIENIA DEWELOPERSKIE"` znajduje się pole drugiego klucza - `"Klucz API środowiska testowego"`.

Pola parametrów konfiguracyjnych:

**USTAWIENIA PŁATNOŚCI**

* **Klucz API środowiska produkcyjnego** — unikalny klucz dostępowy umożliwiający komunikację modułu z API ComfinoPay (otrzymasz go od przedstawiciela ComfinoPay)
* **Własny tekst płatności** — gdy włączone, lista metod płatności pokazuje tekst poniżej; gdy wyłączone, pokazuje nazwy ofert finansowania wybranych poniżej
* **Tekst płatności** — tekst wyświetlany na liście metod płatności (domyślnie `"ComfinoPay"`); używany także wtedy, gdy poniżej nie wybrano żadnej oferty
* **Produkty finansowe w nazwie płatności** — maksymalnie dwie oferty finansowania, których nazwy są pokazywane w nazwie metody płatności, gdy własny tekst jest wyłączony
* **Minimalna kwota w koszyku** — wartość koszyka, od której dostępna jest płatność ComfinoPay (domyślnie: 30 zł)
* **Użyj numeru zamówienia jako zewnętrznego ID** — Używaj numeru zamówienia widocznego dla klienta zamiast numerycznego ID zamówienia w komunikacji z API ComfinoPay. Dotyczy tylko nowych zamówień.
* **Statystyki ścieżki klienta** — łączy wizyty tego samego klienta na stronie produktu i w koszyku w jedną ścieżkę w statystykach ComfinoPay; działa tylko wtedy, gdy klient zaakceptował statystyczne pliki cookie
* **Zgoda klientów na statystyki** — wyświetla pole wyboru ComfinoPay obok widgetu i metody płatności ComfinoPay, w którym klienci sami zezwalają na statystyki ścieżki klienta lub ich odmawiają; decyzja jest zapamiętywana w przeglądarce klienta na 12 miesięcy i można ją w każdej chwili zmienić. Działa tylko przy włączonych statystykach ścieżki klienta. Pozostaw wyłączone, jeśli sklep ma własny baner zgód na pliki cookie, który przekazuje decyzję do ComfinoPay: jego odpowiedź ma zawsze pierwszeństwo i ukrywa pole wyboru

Zapisane klucze API nie są nigdy wyświetlane. Pod każdym polem klucza widać cztery ostatnie znaki zapisanego klucza. Pozostaw pole puste, aby zachować zapisany klucz, albo wpisz nowy klucz, aby go zastąpić: nowy klucz jest sprawdzany w ComfinoPay przed zapisaniem, a nieprawidłowy klucz nie jest zapisywany. Klucz środowiska testowego można usunąć polem wyboru „Usuń zapisany klucz”.

**Ustawienia paywalla**

* **Tryb bezpośredniego przekierowania** — Nie wyświetlaj paywalla ComfinoPay, wyłącza automatyczne wyświetlanie paywalla na podsumowaniu płatności, pozwalając przejść na wniosek bez potrzeby wyboru jednego z produktów finansowych ComfinoPay.
* **Niestandardowy styl CSS paywalla** — Odnośnik do pliku CSS ze stylami nadpisującymi wygląd paywalla (akceptowane są tylko adresy bezwzględne z domeny sklepu)

<img src="images/pl/configuration1.png" width="1000">

**USTAWIENIA SPRZEDAŻY**

Zakładka zawiera ustawienia dotyczące zarządzania sprzedażą.

Reguły dostępności produktów finansowych (filtry kategorii produktowych) umożliwiają przypisanie płatności ComfinoPay do określonych kategorii produktów. Filtry kategorii są podzielone na sekcje odpowiadające dostępnym metodom finansowania zakupów w ramach umowy zawartej z ComfinoPay. Ponadto zarządzanie dostępnością płatności ComfinoPay jest możliwe tylko dla następujących typów produktów finansowych: "Raty zero procent", "Zapłać później", "Leasing". Jeśli zawarta umowa nie zawiera jednej z tych pozycji lub wszystkich, to zakładka będzie zawierała listę drzew ograniczonych do tej jednej metody finansowania lub będzie zawierać listę drzew dla pozostałych typów produktów z umowy, w przypadku braku obecności w umowie produktów "Raty zero procent", "Zapłać później" i "Leasing". 

Domyślnie płatności ComfinoPay są dostępne bezwarunkowo dla wszystkich typów produktów. W celu wyłączenia ComfinoPay dla wybranych typów produktów należy odznaczyć odpowiednie kategorie w drzewie kategorii dla każdego typu oferty finansowej i kliknąć "Zapisz".

**Filtruj według ID produktu**

Filtr po ID produktu umożliwia wykluczenie płatności ComfinoPay dla konkretnych produktów, niezależnie od ich kategorii. W polu tekstowym należy wpisać identyfikatory (ID) produktów oddzielone przecinkami (np. `15, 17`) i kliknąć "Zapisz". Jest to jedna wspólna lista obowiązująca wszystkie typy produktów finansowych.

Jeśli w koszyku klienta znajdzie się którykolwiek z wymienionych produktów, wszystkie płatności ComfinoPay zostaną ukryte, zarówno podczas finalizacji zamówienia (paywall), jak i w widgecie promocyjnym na stronie produktu. Pozostawienie pola pustego oznacza, że filtr jest nieaktywny i żaden produkt nie jest wykluczany na jego podstawie.

Filtr po ID produktu działa niezależnie od filtrów kategorii produktowych.

<img src="images/pl/configuration2.png" width="1000">

**USTAWIENIA WIDGETU**

**Ustawienia podstawowe**

* **Widget włączony?** — przełącznik aktywacji/deaktywacji widgetu promocyjnego na stronie produktu
* **Typ widgetu** — sposób prezentacji widgetu [`Widget standardowy`, `Widget klasyczny`]
* **Typy ofert** — typy promowanych ofert finansowania [`Raty zero procent`, `Niskie raty`, `Zapłać później`, `Raty dla firm`, `Odroczone płatności dla firm`, `Leasing`]
* **Pokaż loga dostawców usług finansowych** — przełącznik umożliwiający pokazanie loga każdego z dostępnych dostawców finansowych

Dostępność typów ofert na liście jest uzależniona od indywidualnej umowy i może różnić się od tej opisanej w dokumentacji.

<img src="images/pl/configuration3a.png" width="1000">

**Ustawienia zaawansowane**

* **Selektor elementu ceny widgetu** — element dokumentu HTML zawierający cenę produktu
* **Atrybut elementu ceny widgetu** — atrybut elementu ceny zawierający liczbową wartość ceny; po ustawieniu widget odczytuje cenę z tego atrybutu zamiast analizować tekst elementu, co pozwala uniknąć sytuacji wyścigu przy asynchronicznym renderowaniu ceny
* **Selektor elementu zakotwiczenia widgetu** — element kontenera widgetu (w nim jest osadzany widget)
* **Wykrywanie zmian ceny - selektor kontenera** — element dokumentu HTML zawierający w sobie element ceny bezpośrednio lub pośrednio używany do śledzenia zmian cen i przeliczania ofert
* **Wykrywanie zmian ceny - poziom hierarchii kontenera** — poziom hierarchii DOM używany do śledzenia zmian cen i przeliczania ofert
* **Metoda osadzania** — sposób orientacji widgetu względem elementu kontenera [`INSERT_INTO_FIRST`, `INSERT_INTO_LAST`, `INSERT_BEFORE`, `INSERT_AFTER`]
* **Niestandardowy styl CSS banera** — Odnośnik do pliku CSS ze stylami nadpisującymi wygląd banera (akceptowane są tylko adresy bezwzględne z domeny sklepu)
* **Niestandardowy styl CSS kalkulatora** — Odnośnik do pliku CSS ze stylami nadpisującymi wygląd kalkulatora (akceptowane są tylko adresy bezwzględne z domeny sklepu)
* **Samodzielny kalkulator** — ukrywa baner na stronie produktu; kalkulator rat otwiera się z elementu wskazanego w następnym polu
* **Element otwierający kalkulator** — selektor CSS elementu, który otwiera kalkulator, na przykład przycisku Twojego motywu

Szczegółowe informacje o działaniu widgetu i jego opcjach konfiguracyjnych znajdziesz w osobnej [dokumentacji widgetu ComfinoPay](https://comfino.pl/widgets/comfino-prestashop/pl).

<img src="images/pl/configuration3b.png" width="1000">

**USTAWIENIA DEWELOPERSKIE**

* **Użyj środowiska testowego** — przełącznik aktywacji/deaktywacji trybu deweloperskiego
* **Klucz API środowiska testowego** — unikalny klucz dostępowy umożliwiający komunikację modułu z testowym API ComfinoPay
* **Tryb debugowania** — przełącznik aktywacji/deaktywacji trybu debugowania
* **Tryb serwisowy** — przełącznik aktywacji/deaktywacji trybu serwisowego

Tryb debugowania przydaje się w przypadku problemów z dostępnością płatności ComfinoPay. W tym trybie moduł rejestruje szczegóły wewnętrznego procesu odpowiedzialnego za wyświetlenie opcji płatności ComfinoPay na liście metod płatności. Zaleca się korzystać z tej opcji wraz z aktywacją drugiej opcji `"Tryb serwisowy"` w celu minimalizacji zapisywanych logów.

Tryb serwisowy jest przydatny do testowania bramki płatniczej ComfinoPay bez konieczności udostępniania jej klientom. W tym trybie metoda płatności ComfinoPay widoczna jest tylko dla wybranych sesji, a logi debugowania są zbierane wyłącznie dla tych sesji.

<img src="images/pl/configuration4.png" width="1000">

**Uwaga**

Przed uruchomieniem płatności na sklepie produkcyjnym, wyłącz tryb deweloperski, aby zablokować użycie środowiska testowego płatności ComfinoPay.

**DIAGNOSTYKA WTYCZKI**

Zakładka zawiera informacje techniczne o wtyczce i środowisku (wersja wtyczki, wersja sklepu, wersja PHP i serwera www, itp.).\

<img src="images/pl/configuration5a.png" width="1000">

Sekcja **Połączenie i anulowania zamówień** pokazuje ostatnie udane połączenie z ComfinoPay, liczbę nieudanych połączeń z rzędu, anulowania zamówień oczekujące na wysłanie (w instalacji wielosklepowej osobno dla każdego sklepu), wynik ostatniego wysyłania to, czy wszystkie pliki modułu pochodzą z tej samej wersji, oraz różnicę między zegarem serwera sklepu a zegarem ComfinoPay. Jeśli ComfinoPay kilka razy z rzędu nie odpowie, płatność ComfinoPay jest ukrywana na kilka minut i wraca samoczynnie. Jeśli pliki modułu pochodzą z różnych wersji, wgraj paczkę modułu ponownie. Jeśli zegar serwera jest oznaczony jako nieprawidłowy, zleć jego poprawienie (np. dostawcy hostingu): do tego czasu okno płatności ComfinoPay może się nie wczytywać. Przycisk „Wyślij oczekujące anulowania teraz” wysyła oczekujące anulowania od razu.

Zawiera też listę ostatnich błędów wraz z podglądem lokalnego dziennika błędów (log błędów) oraz listę z zapisanymi w trybie debug operacjami wewnętrznymi wtyczki (log trybu debugowania).
Jest również opcja wyczyszczenia dziennika błędów, jak i listy operacji wewnętrznych w trybie debug.

<img src="images/pl/configuration5b.png" width="1000">

Sekcja **Reset modułu** służy do przywrócenia modułu do stanu początkowej konfiguracji bez utraty danych ani indywidualnych ustawień biznesowych.\
Operacja resetu wykonuje następujące czynności:
* Dodaje brakujące opcje konfiguracyjne – uzupełnia konfigurację o brakujące ustawienia, zachowując już istniejące wartości.
* Ponownie rejestruje wszystkie hooki PrestaShop – zapewnia poprawne podpięcie modułu do mechanizmów systemowych sklepu.
* Odtwarza niestandardowe statusy zamówień – przywraca statusy wykorzystywane przez moduł, jeśli zostały usunięte lub uszkodzone.
* Czyści pamięć podręczną modułu – usuwa cache, co pozwala wyeliminować problemy wynikające z nieaktualnych danych.

**Uwaga**: Reset modułu nie usuwa istniejącej konfiguracji ani danych (np. ustawień, mapowań, historii operacji).

Aby wykonać reset, należy użyć przycisku „Zresetuj moduł”.

<img src="images/pl/configuration5b1.png" height="320">
<img src="images/pl/configuration5b2.png" height="320">

Zakładka zawiera dodatkowo zapis operacji wykonanych podczas instalacji, aktualizacji i dezinstalacji modułu.

**Kiedy przeglądać logi:**

Log instalacyjny:
* **Po pierwszej instalacji modułu – weryfikacja poprawnej konfiguracji**
* **Gdy występują problemy ze statusami zamówień lub hook-ami**

Log aktualizacji:
* **Po aktualizacji modułu do nowszej wersji**
* **Gdy po aktualizacji pojawiają się nieoczekiwane błędy**

Log dezinstalacji:
* **Po odinstalowaniu – weryfikacja, czy proces zakończył się prawidłowo**

<img src="images/pl/configuration5c.png" width="1000">

Informacja o aktywności trybu deweloperskiego jest wyświetlana w zakładkach `"USTAWIENIA PŁATNOŚCI"` i `"DIAGNOSTYKA WTYCZKI"`.
W trybie tym wtyczka używa klucza z zakładki `"USTAWIENIA DEWELOPERSKIE"` do komunikacji z testowym API ComfinoPay. Klucz środowiska testowego również otrzymasz od przedstawiciela ComfinoPay.

## UWAGI

* Moduł płatności ComfinoPay wymaga ustawienia numeru telefonu klienta jako wymaganego w procesie wprowadzania danych kontaktowych klienta. Numer telefonu jest używany do przesyłania kodów i informowania klienta o statusie transakcji, na dalszym etapie procesowania płatności ComfinoPay. W przypadku braku numeru telefonu transakcja płatnicza ComfinoPay zakończy się błędem wyświetlonym na stronie sklepu. 
* Anulowania zamówień są wysyłane do ComfinoPay od razu. Jeśli ComfinoPay jest nieosiągalny, anulowanie czeka i jest wysyłane ponownie automatycznie: podczas wizyty w sklepie, gdy ComfinoPay znów odpowiada (moduł sprawdza kolejkę najwyżej raz na minutę, więc zadanie cron nie jest potrzebne), po aktualizacji statusu z ComfinoPay, przez cogodzinne zadanie modułu „Cron tasks manager” (cronjobs), jeśli jest zainstalowany, albo przyciskiem w zakładce "DIAGNOSTYKA WTYCZKI". Anulowanie, którego nie udało się wysłać przez 30 dni, jest usuwane. Jeśli anulowania sklepu są wstrzymane, bo ComfinoPay odrzucił jego klucz API, na pulpicie panelu administracyjnego widać komunikat, dopóki nie zostaną wysłane.
* Okno płatności ComfinoPay, widget i ich style są wczytywane z serwerów ComfinoPay. Jeśli przeglądarka klienta nie może ich wczytać (np. podczas awarii), ComfinoPay pozostaje dostępny jako zwykła metoda płatności: zamiast okna płatności klient widzi informację, że ofertę finansowania wybierze w serwisie ComfinoPay, zamówienie jest wysyłane z domyślną ofertą finansowania, a w zamówieniu zapisywana jest prywatna notatka z wyjaśnieniem. Inne metody płatności działają bez zmian. Sklep informuje ComfinoPay o takiej awarii raz na kilka minut, a nie przy każdym kliencie.
* Raz dziennie moduł sprawdza w ComfinoPay, czy jest dostępna nowa wersja modułu. Razem z tym zapytaniem przekazuje ComfinoPay, jak użyto powiadomienia o aktualizacji na pulpicie panelu administracyjnego: przez ile dni było wyświetlane, czy otwarto informacje o wydaniu lub zamknięto powiadomienie oraz kiedy zaktualizowano moduł. Wysyłane są tylko daty i liczniki, bez danych pracowników sklepu.
* Jeśli sklep używa pamięci podręcznej stron (moduł full-page cache, Varnish, Cloudflare, LiteSpeed), adresy modułu `/module/comfino/widgetsession`, `/module/comfino/paywalltoken`, `/module/comfino/processqueue` i `/module/comfino/sdkstatus` (oraz ich postać `index.php?fc=module&module=comfino&controller=…`) nie mogą być zapisywane w pamięci podręcznej.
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

## USŁUGI ZEWNĘTRZNE

Moduł współpracuje z usługą ComfinoPay i kontaktuje się z nią **dopiero po wpisaniu klucza API** w ustawieniach modułu. Wcześniej nie jest wysyłane żadne żądanie do ComfinoPay, na strony sklepu nie są dodawane skrypty ani style ComfinoPay, a błędy PHP modułu zostają w logach sklepu.

* **API ComfinoPay** - `api-ecommerce.comfino.pl` (środowisko testowe: `api-ecommerce.craty.pl`).
* **Serwer skryptów i stylów ComfinoPay (CDN)** - `sdk.comfino.pl` (środowisko testowe: `sdk.craty.pl`). Przeglądarka klienta pobiera z niego okno płatności, widget i ich style.

Co jest wysyłane i kiedy:

* Utworzenie zamówienia (klient wybiera ComfinoPay): dane zamówienia i koszyka, dane kontaktowe i adres klienta wymienione w UWAGACH oraz wybrana oferta finansowania. To samo połączenie służy do anulowania zamówień i sprawdzania kwoty zamówienia.
* Oferty finansowania, lista dostępnych produktów finansowych i ustawienia widgetu: pobierane, gdy potrzebuje ich strona ustawień, okno płatności lub widget (moduł je buforuje). Do wyliczenia ofert wysyłana jest kwota koszyka.
* Raport o środowisku sklepu (wersje modułu, PrestaShop, PHP i bazy danych, adres sklepu, informacja czy moduł „Cron tasks manager” jest zainstalowany i włączony): przy zapisie ustawień i aktualizacji modułu.
* Raporty błędów: błędy modułu są wysyłane do ComfinoPay wraz z danymi potrzebnymi do ich naprawy. Adresy e-mail, numery telefonów i podobne dane osobowe są przed wysłaniem maskowane.
* Sprawdzanie wydania: raz dziennie, wraz z krótkim podsumowaniem użycia powiadomienia o aktualizacji (tylko daty i liczby).
* Powiadomienie o usunięciu: jednorazowo, przy odinstalowaniu modułu.
* Statystyki ścieżki klienta: wysyła je skrypt ComfinoPay tylko wtedy, gdy opcja "Statystyki ścieżki klienta" jest włączona, a klient wyraził zgodę.
* Żądania ComfinoPay do sklepu (podpisane): zmiany statusów zamówień, zmiany zdalnej konfiguracji modułu, unieważnianie pamięci podręcznej i wysyłanie oczekujących anulowań zamówień.

Regulamin znajduje się pod adresem https://comfino.pl/regulamin/, a polityka prywatności pod adresem https://comfino.pl/polityka-prywatnosci-dla-kontrahentow/.

## PRZYKŁADOWY WYGLĄD KOSZYKA Z LISTĄ METOD PŁATNOŚCI

<img src="images/pl/cart_payment_view_folded.png" width="760">

<img src="images/pl/cart_payment_view_unfolded.png" width="760">

## PRZEBIEG PROCESU COMFINO

<img src="images/comfino-flow.png" width="1000">
