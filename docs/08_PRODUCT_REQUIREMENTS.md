\# 08\_PRODUCT\_REQUIREMENTS



\## 1. Cel dokumentu



Ten dokument opisuje docelowy sens biznesowy, zakres i wymagania dla projektu SolarLi, tak aby rozwój systemu był zgodny z realnym celem biznesowym, a nie tylko z techniczną interpretacją wykonawcy.



Dokument ma służyć jako warstwa nad:

\- architekturą techniczną,

\- backlogiem,

\- bieżącym stanem projektu,

\- zadaniami dla AI / programisty / Codex.



\---



\## 2. Czym jest SolarLi



SolarLi to system budowany pod mój biznes dropshippingowy w branży fotowoltaiki i osprzętu fotowoltaicznego.



SolarLi jest jednocześnie:

\- nazwą sklepu / projektu fotowoltaicznego,

\- praktycznym systemem sprzedażowym do obsługi produktów, dostawców i kanałów sprzedaży.



Na obecnym etapie SolarLi jest budowane głównie pode mnie i mój biznes.

W przyszłości wybrane elementy systemu lub integratory mogą zostać wykorzystane komercyjnie również w innych projektach i branżach.



\---



\## 3. Problem biznesowy, który system ma rozwiązać



System ma rozwiązać problem integracji:

\- danych produktowych od dostawców dropshippingowych,

\- stanów magazynowych,

\- cen,

\- ofert sprzedażowych,

\- wysyłek,

\- zamówień,

\- oraz docelowo komunikacji z klientami



między:

\- dostawcami,

\- platformami sprzedażowymi,

\- moim własnym sklepem,

\- oraz moim panelem operacyjnym.



Głównym celem jest zbudowanie systemu, który pozwala mi:

\- szybko wystawiać dużą liczbę ofert,

\- aktualizować je automatycznie,

\- ograniczać ręczną pracę,

\- rozwijać sprzedaż wielokanałową,

\- i z czasem przejść od pracy ręcznej do możliwie pełnej automatyzacji.



\---



\## 4. Dla kogo jest tworzony system



Na dziś system jest tworzony:

\- dla mnie,

\- dla mojego biznesu,

\- dla mojego sklepu SolarLi.



Docelowo system ma być budowany tak, aby dało się:

\- rozwinąć go na większą liczbę dostawców,

\- używać go także do innych kanałów sprzedaży,

\- a w przyszłości wykorzystać jego elementy także w innych branżach.



\---



\## 5. Model biznesowy na dziś



\### Aktualny model

\- mam jednego dostawcę,

\- dostawca działa na Shoperze,

\- pobieram od niego produkty, ceny, stany, zdjęcia i inne dane,

\- wystawiam oferty głównie na Allegro,

\- w przyszłości także na innych platformach i we własnym sklepie,

\- dostawca realizuje pakowanie i wysyłkę,

\- ja obsługuję klienta, sprzedaż i komunikację,

\- ja odpowiadam za marketing, rozwój oferty i organizację procesu.



\### Model docelowy

\- wielu dostawców,

\- wiele kanałów sprzedaży,

\- wiele kont sprzedażowych,

\- własny sklep internetowy,

\- własna platforma B2B,

\- pełny system operacyjny do zarządzania sprzedażą dropshippingową.



\---



\## 6. Kanały sprzedaży



\### Kanał startowy

\- Allegro



\### Kanały planowane dalej

\- kolejne konta Allegro

\- marketplace'y zgodne z dalszą analizą biznesową

\- OLX

\- Amazon

\- własny sklep internetowy

\- platformy branżowe związane z fotowoltaiką

\- docelowo również własna platforma B2B



\### Kolejność

1\. Allegro

2\. dalsze kanały zgodnie z analizą opłacalności i skalowania

3\. własny sklep

4\. B2B

5\. inne marketplace'y



\---



\## 7. Wspólny katalog i warianty ofert



System ma posiadać:

\- jeden wspólny katalog bazowy produktów,

\- ale wiele wariantów ofert sprzedażowych na różne kanały i konta.



To oznacza, że:

\- produkt bazowy jest jeden,

\- ale oferty na danej platformie mogą się różnić.



Oferta może się różnić per:

\- konto sprzedażowe,

\- kanał,

\- politykę cenową,

\- koszt dostawy,

\- opis,

\- zdjęcia,

\- strategię sprzedażową,

\- polityki sprzedażowe.



Przykład:

ten sam produkt może mieć dwie różne oferty Allegro:

\- jedna z wyższą ceną produktu i niższą wysyłką,

\- druga z niższą ceną produktu i wyższą wysyłką.



\---



\## 8. Dostawcy i źródła danych



\### Stan obecny

\- aktualnie system działa na jednym dostawcy



\### Docelowy kierunek

\- system ma być przygotowany na wielu dostawców

\- różni dostawcy mogą mieć różne API i różne formaty danych

\- w innych branżach ten sam produkt może występować u wielu dostawców



\### Wniosek projektowy

System powinien być budowany tak, aby:

\- dało się dodawać kolejnych dostawców,

\- dało się mapować różne źródła do wspólnego modelu,

\- dało się w przyszłości obsłużyć ten sam produkt od więcej niż jednego dostawcy.



Na dziś nie jest to główny priorytet SolarLi, ale architektura nie może tego blokować.



\---



\## 9. MVP



Za MVP uznaję system, który potrafi:



1\. pobierać produkty z Shopera dostawcy

2\. budować lokalny katalog produktów

3\. kategoryzować produkty

4\. tworzyć oferty Allegro z zachowaniem wymaganych parametrów

5\. aktualizować ceny i stany ofert

6\. zamykać oferty, gdy produkt znika lub staje się nieaktywny

7\. wznawiać oferty, gdy produkt wraca

8\. wysyłać zamówienia do Shopera dostawcy

9\. pozwalać dalej dopracowywać oferty, opisy, zdjęcia i atrybuty

10\. działać wystarczająco dobrze, by zacząć realnie sprzedawać



\---



\## 10. Co nie wchodzi obowiązkowo do MVP



Na później można odłożyć:

\- pełną automatyzację wszystkiego

\- dopracowane opisy premium wszystkich ofert

\- pełną wielodostawczość

\- pełne wsparcie wszystkich marketplace'ów

\- pełny system B2B

\- pełną automatyzację obsługi klienta

\- pełne autorespondery i rozbudowane workflow komunikacyjne

\- pełny, rozbudowany model compliance dla wszystkich przypadków

\- rozbudowany system rankingów, wyjątków i polityk biznesowych



\---



\## 11. Logika produktu i statusów



Należy rozróżnić:

1\. produkt bazowy w systemie

2\. ofertę sprzedażową na konkretnym kanale / koncie



\### Status produktu bazowego

Produkt bazowy powinien móc mieć statusy typu:

\- bez stanu magazynowego

\- ze stanem, ale nieaktywny

\- aktywny bez stanu

\- aktywny ze stanem



\### Status produktu/oferty kanałowej

Oferta kanałowa powinna mieć statusy typu:

\- niegotowy do wystawienia

\- gotowy do wystawienia

\- aktywny / wystawiony

\- wstrzymany

\- zakończony / wyłączony



System powinien też umieć wskazać:

\- czego brakuje do publikacji

\- dlaczego oferta nie jest gotowa

\- co spowodowało wstrzymanie



\---



\## 12. Co ma blokować publikację



Oferta nie może zostać opublikowana, jeśli brakuje:

\- kategorii

\- ceny

\- stocku

\- zdjęcia

\- podstawowych wymaganych parametrów Allegro

\- opisu

\- wymaganych danych producenta / compliance, jeśli są obowiązkowe

\- aktywności produktu po stronie źródła



Uwagi:

\- brak producenta w niektórych prostych produktach może być obsłużony przez dopuszczalny fallback

\- stan produktu na start ma być traktowany jako nowy



\---



\## 13. Wymagania wobec oferty



System ma docelowo umieć:

\- tworzyć oferty

\- aktualizować oferty

\- zamykać oferty

\- wznawiać oferty

\- różnicować oferty per konto i kanał

\- różnicować ceny

\- różnicować opisy

\- różnicować zdjęcia

\- różnicować profile dostawy

\- różnicować polityki sprzedażowe



Na dziś najważniejsze jest:

\- szybkie wystawienie jak największej liczby ofert,

\- a potem ich stopniowe dopracowywanie.



\---



\## 14. Ceny i polityka cenowa



\### Stan obecny

Aktualnie logika cen działa na podstawie:

\- danych z Shopera

\- wariantów / opcji

\- wyciągania najniższej ceny zakupu dla produktu

\- rabatu dostawcy

\- marży

\- VAT

\- prowizji Allegro



\### Założenia

Cena sprzedaży ma zależeć od:

\- ceny dostawcy

\- rabatu grupy / rabatu handlowego

\- marży

\- VAT

\- prowizji marketplace

\- w części przypadków także od kosztu dostawy

\- w przyszłości także od innych reguł handlowych



\### Ważne

System ma zostawiać furtkę na:

\- różne marże per kanał

\- różne marże per dostawca

\- różne marże per marka

\- różne marże per kategoria

\- różne strategie cenowe per konto



\---



\## 15. Stock



Stock ma być domyślnie brany z danych dostawcy.



\### Założenia

\- jeśli produkt znika u dostawcy lub staje się nieaktywny, oferta ma zostać zdjęta / zakończona

\- produkt powinien pozostać w bazie, ale jako nieaktywny / wyłączony

\- jeśli produkt znów stanie się aktywny i ma stan, oferta może zostać wznowiona



Na dziś nie jest głównym priorytetem dodawanie złożonych buforów bezpieczeństwa, ale architektura może zostawić na to miejsce.



\---



\## 16. Kategorie i parametry



System ma:

\- pobierać wszystko, co możliwe, automatycznie

\- wykorzystywać dane dostawcy

\- wykorzystywać dane z internetu i własnej bazy, jeśli są dostępne

\- pozwalać na ręczne uzupełnianie wyjątków



\### Założenie operacyjne

Docelowo dążymy do maksymalnej automatyzacji.

Na etapie MVP dopuszczamy pracę ręczną tam, gdzie jest to konieczne, żeby szybciej wejść na rynek.



\### Wniosek

System musi mieć:

\- mechanizm automatyczny

\- mechanizm ręcznych wyjątków

\- możliwość rozwijania automatyzacji w czasie



\---



\## 17. Opisy i content



Opisy mają być tworzone hybrydowo:

\- z danych dostawcy

\- z danych z internetu / danych dopisanych lokalnie

\- z użyciem AI

\- z użyciem szablonów



\### Strategia

\- na start można używać prostszych opisów

\- potem opisy mają być dopracowywane

\- docelowo mają być coraz lepsze biznesowo i sprzedażowo



\### Per kanał

Opisy mogą różnić się per kanał sprzedaży.



\### Zdjęcia

\- na start korzystamy z danych dostawcy

\- docelowo chcemy móc filtrować, wybierać i zmieniać kolejność zdjęć

\- jakość oferty ma być z czasem dopracowywana



\---



\## 18. Producent / compliance / bezpieczeństwo



Ten moduł jest obowiązkowy.



Powód:

bez poprawnych danych producenta / podmiotu odpowiedzialnego / bezpieczeństwa część ofert nie będzie mogła zostać opublikowana na Allegro.



\### Model danych

Dane compliance mogą być mieszane:

\- per produkt

\- per producent

\- per kategoria

\- przez reguły i wyjątki



\### Zasada

Jeśli dana kategoria lub platforma wymaga kompletu compliance, brak tych danych blokuje publikację.



\---



\## 19. Dostawy i logistyka



Na start system ma działać możliwie blisko logiki dostawcy z Shopera.



\### Założenie startowe

\- pobieramy model wysyłki z Shopera

\- mapujemy go do Allegro

\- używamy tego jako pierwszego praktycznego rozwiązania



\### Docelowo

System ma pozwalać na:

\- mapowanie profili wysyłki

\- przypisywanie wysyłki do produktu / typu produktu / kanału

\- ręczne override

\- późniejsze rozwijanie polityki dostaw



\---



\## 20. Zamówienia



Docelowo system ma obsługiwać również zamówienia.



\### Na dziś

Dla MVP nie jest to warunek wejścia na rynek, bo część rzeczy można wykonać ręcznie.



\### Docelowy przepływ

\- zamówienie trafia do naszego systemu

\- z naszego systemu może zostać wysłane do Shopera dostawcy

\- system ma obsługiwać statusy

\- system ma pobierać numery przesyłek

\- system ma przekazywać numery przesyłek dalej

\- system ma wspierać dalszą automatyzację



\### WooCommerce

WooCommerce ma być:

\- centralnym panelem,

\- a potencjalnie także aktywnym kanałem sprzedaży.



\---



\## 21. Poziom automatyzacji



\### Cel końcowy

System ma dążyć do możliwie pełnej automatyzacji.



\### Stan realny

Na dziś pełna automatyzacja nie jest możliwa od razu.

Dlatego:

\- robimy to, co da się zautomatyzować już teraz,

\- a z czasem zastępujemy ręczne etapy praktycznymi automatyzacjami.



\### Zasada

Na początku dopuszczamy ręczne etapy, jeśli przyspieszają wejście na rynek.

Docelowo ręczna praca ma maleć.



\---



\## 22. Priorytet biznesowy



Na dziś ważniejsze jest:

\- wrzucić jak najwięcej ofert,

\- uruchomić sprzedaż,

\- a potem te oferty dopracowywać.



To oznacza, że:

\- szybkość wejścia na rynek jest bardzo ważna,

\- ale nie kosztem całkowitego chaosu technicznego.



\---



\## 23. Kierunek architektoniczny



System ma być budowany jako:

\- długoterminowy,

\- skalowalny,

\- rozwijalny silnik,



a nie tylko jako jednorazowy skrypt.



\### Priorytety projektowe

1\. możliwość zarabiania i wejścia na rynek

2\. szybkość wdrożenia

3\. łatwość dalszego rozwoju

4\. jakość architektury

5\. rosnąca automatyzacja



System może wejść trochę później, jeśli dzięki temu będzie sensowniej zbudowany, ale nie może to oznaczać wielomiesięcznego przeciągania.



\---



\## 24. Definicja sukcesu



SolarLi działa dobrze, jeśli:



\- produkty są wystawione

\- oferty aktualizują się automatycznie

\- oferty znikają, gdy brakuje produktu lub aktywności

\- dostaję powiadomienie, jeśli coś się wywali

\- zamówienia trafiają do mojego panelu

\- mogę wysłać zamówienie do dostawcy / Shopera

\- mogę pobrać od dostawcy status i numer przesyłki

\- mogę wysłać status i numer przesyłki dalej na platformę sprzedażową

\- wysyłki są poprawnie zorganizowane

\- producenci i compliance są poprawnie ustawione

\- system nie wymaga ode mnie ciągłego ręcznego poprawiania

\- system pozwala rosnąć sprzedaży

\- system daje podstawę do dużej sprzedaży



\---



\## 25. Wnioski projektowe



Z punktu widzenia rozwoju systemu oznacza to, że SolarLi musi być budowane jako:



\- wspólny katalog produktów + wiele wariantów ofert

\- architektura gotowa na wielu dostawców

\- architektura gotowa na wiele kanałów sprzedaży

\- architektura gotowa na wiele kont sprzedażowych

\- system stopniowo przechodzący od ręczności do automatyzacji

\- system wspierający szybkie uruchomienie sprzedaży i późniejsze dopracowywanie jakości

