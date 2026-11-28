<?php
/**
 * Łowca Książek – wersja jednoplikowa.
 *
 * Konfiguracja, backend, renderowanie, CSS i JavaScript w jednym pliku.
 * Bez podkatalogów poza opcjonalnym cache/, bez którego też działa.
 *
 * Endpoint JSON:  ?api=1&q=Chłopki&a=Joanna+Kuciel-Frydryszak
 * Diagnostyka:    ?api=1&selftest=1
 * Wersja pliku:   ?wersja=1
 */

define('LK_WERSJA', '2026-08-30 11:22');

/* ============================ KONFIGURACJA ============================ */

$cfg = [
    // Identyfikator widgetu BUY.BOX z panelu wydawcy.
    'buybox_id' => '21555',

    // Czas życia cache w sekundach.
    'cache_ttl' => 21600, // 6 godzin
    'cache_dir' => __DIR__ . '/cache',

    // Timeout zapytania HTTP w sekundach.
    'http_timeout' => 8,

    // Ceny planów wpisane ręcznie, gdy automat jeszcze ich nie policzył.
    // Klucz to nazwa sklepu małymi literami, wartość - lista kwot.
    // Legimi 14,99 zł potwierdzone na dwóch różnych tytułach.
    'plany_reczne' => [
        'legimi'        => [14.99],
        'audioteka.com' => [14.99],
    ],

    // Po ilu RÓŻNYCH książkach ta sama kwota u jednego sklepu jest uznawana
    // za cenę planu. Niżej = szybsze rozpoznanie, wyżej = pewniejsze.
    'plany_prog' => 3,

    // Czy oferty z przedrostkiem "od" (pricePrefix w BUY.BOX) mogą zdobyć
    // etykietę "najtaniej".
    //
    // false = nie mogą. Powód jest ostrożnościowy, nie interpretacyjny:
    // "od 37,50 zł" nie jest ceną pewną, więc nazwanie jej najniższą
    // obiecywałoby coś, czego nie potrafimy potwierdzić. Oferta pozostaje
    // widoczna na liście, z przedrostkiem i adnotacją "cena wyjściowa".
    //
    // Znaczenie samego przedrostka jest po stronie sklepu i bywa różne —
    // warto to potwierdzić bezpośrednio w BUY.BOX.
    'subscription_can_win' => false,

    // Maskowanie linków: zamiast go.buybox.click użytkownik widzi
    // lowcaksiazek.pl/?go=... i dopiero stamtąd jest przekierowywany.
    //
    // UWAGA: sprawdź w regulaminie BUY.BOX, czy dopuszczają przekierowania
    // przez własną domenę. Jeśli nie, ustaw false — inaczej ryzykujesz
    // utratę prowizji przy zachowaniu pozorów, że wszystko działa.
    'cloak_links' => true,

    // Parametry abpar BUY.BOX (p1/p2/p3).
    'abpar' => ['p1' => '', 'p2' => '', 'p3' => ''],

    // Baza SQLite: katalog książek i historia cen.
    // Plik powstaje sam przy pierwszym uruchomieniu.
    'db_file' => __DIR__ . '/dane/lowca.sqlite',

    // Katalog rośnie automatycznie: każde wyszukanie z wynikami dopisuje
    // książkę i tworzy dla niej stronę pod /ksiazka/slug.
    'catalog_enabled' => true,

    // Próg jakości dla podstron książek.
    //
    // Domyślnie 1/1 = każdy tytuł z ofertami dostaje własną stronę
    // i wpis w sitemap.xml.
    //
    // Gdyby Search Console pokazał, że Google odrzuca część podstron,
    // podnieś progi — np. min_formats na 2 odetnie ćwiczeniówki
    // i kolorowanki, które istnieją tylko w papierze. Zmiana działa
    // od następnego przebiegu crona, nic nie trzeba przebudowywać.
    'min_formats' => 1,
    'min_offers'  => 1,

    // Okres ochronny dla nowości, w dniach.
    //
    // Nowa powieść wychodzi najpierw w papierze — ebook i audiobook
    // dochodzą po tygodniach. Próg liczby formatów zastosowany od razu
    // odciąłby ją w jedynym momencie, gdy jest naprawdę wartościowa.
    // Przez ten czas tytuł ma stronę bez względu na progi; dopiero
    // później decyduje o tym to, czy dorobił się kolejnych formatów.
    'grace_days' => 120,

    // Wzorce tytułów wyłączanych z indeksowania niezależnie od reszty.
    // Domyślnie pusta lista — nic nie jest odrzucane.
    // Przykład dla materiałów edukacyjnych:
    //   ['/\b\d-\d\s*(lat|lata)\b/ui', '/kolorowank/ui', '/teczka edukacyjna/ui']
    'exclude_title' => [],

    // Kategorie dopuszczone i wykluczone z zakładki "Bestsellery".
    //
    // Porównanie działa na fragmencie ścieżki kategorii z feedu, np.
    // "Książki / Literatura piękna / Kryminał, sensacja, thriller".
    //
    // include pusty = wszystkie kategorie poza wykluczonymi.
    // Podejrzyj, co faktycznie masz w bazie:
    //   /?import=KLUCZ&kategorie=1
    'bestsellery_kategorie' => [
        'include' => ['Kryminał, sensacja, thriller', 'Fantastyka'],
        'exclude' => [],
    ],

    // Skąd brać ceny do wyświetlenia.
    //
    // true  = z tabeli 'oferty', zapełnianej feedami sklepowymi.
    //         Zero zapytań do BUY.BOX przy wyświetlaniu; link partnerski
    //         powstaje dopiero w chwili kliknięcia.
    // false = po staremu, z API przy każdym wyświetleniu.
    //
    // Przełącznik zostaje, bo przy 15 feedach i milionie ofert warto móc
    // wrócić jednym ustawieniem, gdyby coś okazało się nie tak.
    // UWAGA: tabela 'oferty' została przeniesiona do osobnego pliku
    // przy odchudzaniu bazy (796 MB -> 126 MB). Jest pusta, więc
    // przełącznik musi zostać na false — inaczej każda strona książki
    // wykonuje bezużyteczne wyszukiwanie ISBN-u.
    'ceny_z_feedow' => false,

    // Własne statystyki po stronie serwera.
    //
    // Działają BEZ zgody na ciasteczka, bo nie tworzą profilu osoby:
    // brak identyfikatora sesji, brak ciasteczka, adres IP obcinany
    // przed użyciem i nigdzie nie zapisywany. To licznik ruchu,
    // nie śledzenie — i dlatego obejmuje wszystkich odwiedzających,
    // także tych, którzy odrzucili ciasteczka.
    // Ile przejść do sklepu na minutę z jednego odcisku.
    //
    // Człowiek klika najwyżej kilka ofert w minutę — porównuje ceny,
    // czyta, wraca. Kilkanaście to już nie człowiek. Ten limit chroni
    // przed tym, czego nie łapie rozpoznawanie po nazwie przeglądarki:
    // robotami, które przedstawiają się poprawnie.
    // Ile przejść do sklepu na minutę z jednego odcisku.
    //
    // Podniesione z 8 na 20: przy porównywarce cen ktoś może otwierać
    // wiele ofert w nowych kartach, żeby je porównać. Blokada takiej
    // osoby to najgorszy możliwy błąd — traci się prowizję od kogoś,
    // kto naprawdę chciał kupić.
    //
    // Limit i tak nie dotyczy wejść z odsyłaczem z naszej strony,
    // więc w praktyce zatrzymuje tylko roboty chodzące po adresach
    // z listy.
    'go_limit' => 20,

    // Rejestr wejść na adres przekierowania — do ustalenia, skąd biorą
    // się kliknięcia widoczne u partnera. Wpisy starsze niż 7 dni
    // kasowane automatycznie.
    'go_log' => true,

    'statystyki' => true,
    'domena'     => 'lowcaksiazek.pl',

    // Podgląd bieżącego ruchu w panelu.
    //
    // Wymaga rozpoznania, że dwie odsłony pochodzą od tej samej osoby —
    // bez tego dałoby się policzyć tylko odsłony, nie odwiedzających.
    // Odcisk to skrót z obciętego IP i przeglądarki, mieszany sekretem
    // zmienianym CO DOBĘ: rozpoznaje kogoś przez kilka minut, ale jutro
    // jest już inny. Wpisy kasowane po 15 minutach — nie powstaje historia.
    'statystyki_zywo' => true,

    // Dziennik pojedynczych zdarzeń — każda odsłona i każde kliknięcie
    // z dokładnością do sekundy, ale BEZ identyfikatora odwiedzającego.
    // Widać, co się dzieje, nie da się odtworzyć ścieżki jednej osoby.
    // Wpisy trzymane 90 dni.
    'dziennik' => true,

    // Ile odsłon na minutę uznajemy jeszcze za ludzkie.
    //
    // Powyżej tego progu odsłony przestają być liczone — to roboty
    // podszywające się pod przeglądarkę. Zwykły użytkownik, nawet
    // szybko klikający, nie przekracza kilkunastu stron na minutę.
    // Ustawienie na 0 wyłącza to ograniczenie.
    'statystyki_limit' => 15,

    // Promocje — progi odsiewające artefakty.
    //
    // Zapisujemy najniższą cenę spośród ofert, więc dołożenie tańszego
    // sklepu wygląda jak obniżka. Dlatego porównujemy w obrębie JEDNEGO
    // sklepu, a te progi odsiewają resztę przypadków.
    'promo_min_proc' => 5,
    // Ile dni książka musi być obserwowana, żeby spadek uznać za realny.
    // Bez tego 97% wyników to artefakt dochodzenia ofert.
    'promo_min_dni'  => 5,
    // Co ile godzin przeliczać listę promocji.
    'promo_co_godzin' => 6,    // poniżej nie warto pokazywać
    'promo_max_proc' => 70,   // powyżej prawie zawsze błąd danych
    'promo_min_zl'   => 2,    // spadek o złotówkę to nie promocja
    'promo_dni'      => 7,    // jak stare zmiany brać pod uwagę

    // Sklepy pomijane w promocjach.
    //
    // Allegro to giełda, gdzie ta sama książka bywa nowa i używana,
    // a dane tego nie rozróżniają — egzemplarz antykwaryczny za 4 zł
    // obok nowego za 80 wygląda jak wyprzedaż stulecia.
    'promo_pomin_sklepy' => ['Allegro'],

    // Lokalny cache okładek.
    //
    // true  = okładki pobierane raz, skalowane i serwowane z Twojej domeny
    //         jako WebP. Jedna domena zamiast siedmiu, pliki kilka razy
    //         mniejsze. Pobieranie leniwe — przy pierwszym wyświetleniu.
    // false = okładki prosto z serwerów księgarni, jak dotąd.
    'okladki_lokalnie' => true,

    // Szerokość zapisywanych okładek w pikselach. 200 wystarcza dla
    // kafli na półce i dla strony książki przy ekranach o podwójnej
    // gęstości pikseli.
    'okladki_szerokosc' => 200,

    // Feed produktowy z BUY.BOX (TaniaKsiazka). Źródło katalogu z ISBN-ami.
    'feed_url' => 'https://cf-tk.statiki.pl/images/integracje/ads4books.xml',

    // Klucz do wywołania odświeżania cen przez cron.
    //
    // NIE WPISUJ GO TUTAJ. Umieść w pliku lowca-sekrety.php o poziom wyżej
    // niż public_html — tam żadne żądanie HTTP nie sięga, więc klucz
    // przetrwa nawet awarię PHP, przy której serwer poda kod jako tekst.
    // Pusta wartość = cron wyłączony.
    'cron_key' => '',

    // Ile pozycji sprawdzać w jednym przebiegu importu, na źródło.
    // Realnym ogranicznikiem jest i tak budżet czasu — ten limit chroni
    // tylko przed sytuacją, w której jedno źródło zagarnia całe okno.
    'import_limit' => 1000,

    // Czy cron ma sam pobierać i importować feedy sklepowe.
    // Jeden feed na przebieg, pełny obieg przez wszystkie sklepy
    // rozłożony na kilka godzin. Pliki kasowane po przerobieniu.
    'cron_feedy' => true,

    // Co ile sekund powtarzać pełny obieg feedów. Domyślnie doba —
    // ceny w feedach nie zmieniają się częściej.
    'feed_odstep' => 86400,

    // Ile sekund przebiegu przeznaczyć na feedy i opisy.
    'cron_feedy_seconds' => 60,

    // Czy POKAZYWAĆ opisy na stronach książek.
    //
    // Osobny przełącznik od 'cron_opisy': tamten steruje dokładaniem
    // nowych, ten samym wyświetlaniem. Ustawienie na false ukrywa
    // wszystkie opisy natychmiast, bez kasowania czegokolwiek —
    // droga odwrotu, gdyby dopasowania okazały się niepewne.
    'opisy_widoczne' => true,

    // Czy dopuszczać przypisanie opisu po SAMYM tytule, bez autora.
    //
    // false = tylko dopasowania pewne: po ISBN-ie oraz po tytule
    //         z nazwiskiem autora. Część książek zostanie bez opisu.
    // true  = dopuszcza dopasowanie po samym tytule, z progiem długości.
    //         Ryzyko: dwie różne książki o tym samym tytule.
    'opisy_po_tytule'   => false,
    'opisy_prog_tytulu' => 25,

    // Czy cron ma sam przypisywać opisy z feedów do książek.
    'cron_opisy' => true,

    // Czy cron ma sam dociągać nowe zapowiedzi z empik-watch.
    // Dzięki temu katalog nadąża za źródłem bez ręcznego uruchamiania
    // importu. Pozycje już obecne są pomijane, więc nic się nie dubluje.
    'cron_import' => true,

    // Co ile dni odświeżać ceny na poszczególnych poziomach.
    //
    // 1 — bestsellery, nowe roczniki i tytuły odwiedzane przez użytkowników
    // 2 — reszta z ofertami
    // 3 — pojedyncze oferty i stare wydania
    //
    // Bez podziału odświeżenia rozłożyłyby się równo po całym katalogu
    // i żadna książka nie miałaby codziennej historii cen.
    // Odstępy odświeżania dla poziomów, w dniach.
    //
    // 0 = co godzinę (0,042 dnia). Bestsellery i książki z wejściami —
    //     cel to utrzymanie CIEPŁEGO CACHE, żeby strona otwierała się
    //     natychmiast zamiast czekać na odpowiedź partnera.
    // 1 = co 0,7 dnia. Nowości i wydania z bieżącego roku.
    // 2 = co tydzień. Reszta z sensowną liczbą ofert.
    // 3 = co miesiąc. Długi ogon.
    'tier_dni' => [0 => 0.042, 1 => 0.7, 2 => 7, 3 => 30],

    // Zawężenie poziomu zerowego.
    //
    // Odświeżanie co godzinę mieści około 2500 książek — reszta budżetu
    // idzie na poziomy 1-3. Bez tych progów wpadało tu 4966 pozycji
    // i poziom zerowy odświeżał się realnie co ~48 h zamiast co godzinę.
    /*
     * Szukanie po ISBN zamiast po tytule i autorze.
     *
     * ZA: dopasowanie tekstowe potrafi trafić w inną książkę —
     *     "Siedem sióstr" dostawało oferty "Kuracji witaminą D3".
     * PRZECIW: ebooki i audiobooki mają WŁASNE numery ISBN, inne niż
     *     wydanie papierowe. Szukanie po ISBN z katalogu (papierowym)
     *     może zwrócić same oferty papierowe i zgubić pozostałe formaty
     *     — a scalanie formatów było powodem, dla którego wybraliśmy API.
     *
     * SPRAWDZONE NA DANYCH (02.08): przy "Spadek po mojemu" oba zapytania
     * zwróciły identyczne 29 ofert i komplet formatów (papier, ebook,
     * audiobook), a po ISBN było SZYBCIEJ: 1633 ms wobec 2593 ms.
     * Obawa o utratę formatów się nie potwierdziła — BUY.BOX scala
     * wydania także przy zapytaniu po numerze.
     *
     * Porównanie na innej książce: /?import=KLUCZ&sklep=x&porownaj=ADRES
     */
    'szukaj_po_isbn' => true,

    /*
     * Sklepy giełdowe — ich oferty książek papierowych trafiają
     * do zakładki "Używane".
     *
     * Allegro sprzedaje nowe i używane pod tym samym typem, a BUY.BOX
     * nie podaje stanu egzemplarza. Bez tego antykwaryczny egzemplarz
     * za 3 zł lądował obok nowych i zaniżał cenę "najtaniej".
     *
     * Ebooki i audiobooki z tych sklepów zostają w swoich zakładkach —
     * tam używanych nie ma.
     */
    /*
     * Alerty cenowe — powiadomienia o spadku ceny.
     *
     * Jedyna funkcja dająca powód do POWROTU na stronę. Bez kont
     * i haseł: adres, książka, próg, potwierdzenie odnośnikiem.
     */
    'alerty'       => true,
    'alerty_limit' => 40,          // ile alertów na jeden adres
    'mail_from'    => 'alerty@lowcaksiazek.pl',
    'mail_name'    => 'Łowca Książek',
    'mail_reply'   => 'kontakt@lowcaksiazek.pl',
    'base_url'     => 'https://lowcaksiazek.pl',

    /*
     * Opisy książek z zaczytajsie.pl.
     *
     * Klucz publiczny (rola 'anon') — pozwala TYLKO czytać, zapis jest
     * zablokowany po tamtej stronie. Ten sam, którego używa front
     * zaczytajsie, więc jego ujawnienie niczego nie otwiera.
     */
    // Ile książek dopisywać do indeksu autorów na przebieg crona.
    'autorzy_batch' => 1500,

    'zaczytajsie_url'   => 'https://auth.zaczytajsie.pl/rest/v1/announcements',
    // Co ile godzin przejść przez całą listę i ile pozycji na przebieg.
    'zaczytajsie_co_godzin' => 24,
    'zaczytajsie_porcja'    => 250,
    /*
     * Klucz wprost tutaj, bo jest PUBLICZNY — rola 'anon' pozwala tylko
     * czytać, zapis jest zablokowany po stronie Supabase. Ten sam klucz
     * widnieje w kodzie strony zaczytajsie.pl, więc jego obecność
     * w tym pliku niczego nie otwiera.
     */
    'zaczytajsie_klucz' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9'
        . '.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6Imtrc3B4d3ZlcnhpcXp2YWdiaHlqIiwi'
        . 'cm9sZSI6ImFub24iLCJpYXQiOjE3ODIwNTg3OTcsImV4cCI6MjA5NzYzNDc5N30'
        . '.qKciY3d5O0HRSSPuEWYoTXOSzCTPgBNl_iiYvbDY13Q',

    'sklepy_gieldowe' => ['Allegro'],


    // Identyfikator przestrzeni w BUY.BOX — do budowania odnośników
    // bezpośrednich (linkclick). Bez niego prowizja się nie nalicza.
    'buybox_space' => '10172',

    /*
     * Feedy z używanymi egzemplarzami.
     *
     * BUY.BOX podaje jedną cenę na sklep i nie rozróżnia stanu — pole
     * condition w feedach ma wszędzie "new". Prawdziwy stan siedzi
     * w etykiecie własnej sklepu, więc bierzemy go stamtąd.
     *
     * Bookseller ma 46 tys. używanych z ISBN-em i opisanym stopniem
     * zużycia. To coś, czego nie pokazuje żadna polska porównywarka.
     */
    // Co ile godzin odświeżać feedy z używanymi.
    'uzywane_co_godzin' => 24,

    'feedy_uzywane' => [
        'bookseller' => [
            'nazwa'       => 'bookseller.pl',
            'url'         => 'https://www.bookseller.pl/google/feed',
            'buybox_shop' => '765',
        ],
    ],

    'tier0_lata'    => 3,   // bestsellery młodsze niż tyle lat
    'tier0_wejscia' => 1,   // albo: ktoś tę książkę oglądał

    // Ile książek odświeżać w jednym wywołaniu crona.
    'cron_batch' => 120,

    // Ile zapytań do BUY.BOX wysyłać równolegle.
    //
    // 1 = po jednym, jak dotąd. Każde kolejne mniej więcej proporcjonalnie
    // przyspiesza wycenę — ale też proporcjonalnie zwiększa liczbę zapytań
    // na dobę. Przy 4 kolejka schodzi kilka razy szybciej, kosztem ruchu
    // rzędu 50 tys. zapytań dziennie w czasie nadrabiania.
    //
    // Zanim podniesiesz powyżej 4, potwierdź limit w BUY.BOX.
    'rownolegle' => 4,

    // Budżet czasu jednego przebiegu, w sekundach.
    //
    // Musi być WYRAŹNIE niższy niż limit połączenia hostingu, bo inaczej
    // serwer zrywa żądanie w połowie. Przy wywołaniu co godzinę mniejsze
    // porcje są i tak lepsze niż jedna duża.
    'cron_seconds' => 70,

    // Ile z tego budżetu przeznaczyć na dociąganie nowości.
    'cron_import_seconds' => 25,

    // Tryb diagnostyczny: /api/search.php?q=potop&debug=1
    'debug_enabled' => true,
];

/* ============================== HTTP ================================= */

/**
 * Zgodność: część hostingów nie ma rozszerzenia mbstring.
 * Bez tych zapasowych definicji skrypt przerywa działanie w połowie
 * odpowiedzi, co w przeglądarce wygląda jak "niepoprawny JSON".
 * Wersje zapasowe są uproszczone, ale dla tytułów książek wystarczą.
 */
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($s, $enc = null) { return strtolower((string) $s); }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen($s, $enc = null) { return strlen((string) $s); }
}
if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $len = null, $enc = null) {
        return $len === null ? substr((string) $s, $start) : substr((string) $s, $start, $len);
    }
}

/**
 * Warstwa HTTP + cache plikowy.
 * Bez zależności zewnętrznych – działa na każdym hostingu z cURL.
 */

/**
 * Licznik zapytań do BUY.BOX.
 *
 * Każde odświeżenie, wycena i sprawdzenie zapowiedzi to osobne zapytanie
 * HTTP. Przy katalogu liczonym w setkach tysięcy łatwo stracić rachubę,
 * a to od tej liczby zależy, czy partner uzna ruch za obsługę użytkowników,
 * czy za zaciąganie bazy.
 */
function lk_licznik(?string $co = null): array
{
    static $l = ['buybox' => 0, 'inne' => 0];
    if ($co !== null) {
        $l[$co] = ($l[$co] ?? 0) + 1;
    }
    return $l;
}

/**
 * Pomiar warstwy równoległej.
 *
 * Bez tego nie da się odróżnić trzech sytuacji: curl faktycznie czeka
 * na kilka odpowiedzi naraz, serwer po drugiej stronie szereguje je i tak,
 * albo pętla oczekiwania jest źle napisana i sama zjada czas.
 */
function lk_multi_stat(?float $czas = null, ?int $wZapytan = null): array
{
    static $s = ['fal' => 0, 'zapytan' => 0, 'czas' => 0.0, 'najdluzsza' => 0.0];
    if ($czas !== null) {
        $s['fal']++;
        $s['zapytan'] += (int) $wZapytan;
        $s['czas']    += $czas;
        $s['najdluzsza'] = max($s['najdluzsza'], $czas);
    }
    return $s;
}

function lk_http_get(string $url, int $timeout = 8, ?array &$diag = null): ?string
{
    $started = microtime(true);
    lk_licznik(stripos($url, 'buybox.click') !== false ? 'buybox' : 'inne');

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_USERAGENT      => 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_ENCODING       => '',
        ]);
        $body   = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);
    } else {
        // Awaryjnie, gdy hosting nie ma cURL.
        $ctx = stream_context_create(['http' => [
            'timeout' => $timeout,
            'header'  => "Accept: application/json\r\nUser-Agent: LowcaKsiazek/2.0\r\n",
        ]]);
        $body   = @file_get_contents($url, false, $ctx);
        $status = $body === false ? 0 : 200;
        $err    = $body === false ? 'file_get_contents zawiódł (allow_url_fopen wyłączone?)' : '';
    }

    if ($diag !== null) {
        $diag[] = [
            'url'    => $url,
            'status' => $status,
            'ms'     => (int) round((microtime(true) - $started) * 1000),
            'error'  => $err ?: null,
            'bytes'  => is_string($body) ? strlen($body) : 0,
        ];
    }

    if ($body === false || $status < 200 || $status >= 300) {
        return null;
    }
    return $body;
}

function lk_http_get_json(string $url, int $timeout = 8, ?array &$diag = null): ?array
{
    $raw = lk_http_get($url, $timeout, $diag);
    if ($raw === null) {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

/* ---------- cache ---------- */

function lk_cache_path(string $dir, string $key): string
{
    return rtrim($dir, '/') . '/' . sha1($key) . '.json';
}

function lk_cache_get(string $dir, string $key, int $ttl)
{
    $file = lk_cache_path($dir, $key);
    if (!is_readable($file)) {
        return null;
    }
    if (filemtime($file) + $ttl < time()) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

/**
 * Usuwa wpis z cache.
 *
 * Potrzebne, gdy zapamiętany wynik okaże się błędny — bez tego wracałby
 * przy każdym wejściu aż do wygaśnięcia, mimo że kod już go odrzuca.
 */
function lk_cache_del(string $dir, string $key): void
{
    $file = lk_cache_path($dir, $key);
    if (is_file($file)) {
        @unlink($file);
    }
}

function lk_cache_set(string $dir, string $key, array $value): void
{
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_writable($dir)) {
        return; // cache jest miły, ale nieobowiązkowy – nie wywracamy strony
    }
    $file = lk_cache_path($dir, $key);
    @file_put_contents($file, json_encode($value, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/**
 * Sprzątanie starych plików cache. Wywoływane losowo, żeby katalog nie puchł.
 */
function lk_cache_sweep(string $dir, int $ttl): void
{
    if (mt_rand(1, 50) !== 1 || !is_dir($dir)) {
        return;
    }
    foreach (glob(rtrim($dir, '/') . '/*.json') ?: [] as $f) {
        if (filemtime($f) + ($ttl * 4) < time()) {
            @unlink($f);
        }
    }
}

/**
 * Kilka zapytań naraz.
 *
 * Pojedyncze zapytanie do BUY.BOX trwa około sekundy, z czego serwer
 * przez większość czasu tylko czeka. curl_multi pozwala czekać na kilka
 * jednocześnie — przy czterech równoległych ten sam budżet czasu daje
 * czterokrotnie więcej wyników.
 *
 * Zwraca tablicę: klucz zadania => treść odpowiedzi albo null.
 */
function lk_http_multi(array $urls, int $timeout = 8, int $rownolegle = 4): array
{
    if (!function_exists('curl_multi_init')) {
        // Awaryjnie: po kolei. Wolniej, ale działa.
        $out = [];
        foreach ($urls as $k => $u) {
            $out[$k] = lk_http_get($u, $timeout);
        }
        return $out;
    }

    $wynik = [];
    $rownolegle = max(1, min(12, $rownolegle));

    foreach (array_chunk($urls, $rownolegle, true) as $paczka) {
        $tFali = microtime(true);
        $mh = curl_multi_init();
        $uchwyty = [];

        foreach ($paczka as $k => $u) {
            lk_licznik(stripos($u, 'buybox.click') !== false ? 'buybox' : 'inne');
            $ch = curl_init($u);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
                CURLOPT_USERAGENT      => 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)',
                CURLOPT_HTTPHEADER     => ['Accept: application/json'],
                CURLOPT_ENCODING       => '',
            ]);
            curl_multi_add_handle($mh, $ch);
            $uchwyty[$k] = $ch;
        }

        $aktywne = null;
        do {
            $status = curl_multi_exec($mh, $aktywne);
            if ($aktywne) {
                // Gdy select nie ma na czym czekać, zwraca -1 natychmiast.
                // Bez krótkiej pauzy pętla kręci się jałowo na procesorze.
                if (curl_multi_select($mh, 0.5) === -1) {
                    usleep(2000);
                }
            }
        } while ($aktywne && $status === CURLM_OK);

        foreach ($uchwyty as $k => $ch) {
            $kod  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $tresc = curl_multi_getcontent($ch);
            $wynik[$k] = ($kod >= 200 && $kod < 300 && is_string($tresc)) ? $tresc : null;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        lk_multi_stat(microtime(true) - $tFali, count($paczka));
    }

    return $wynik;
}

/**
 * Czy odwiedzający jest robotem wyszukiwarki?
 *
 * Roboty dostają stronę wygenerowaną w całości, razem z ofertami
 * i danymi strukturalnymi. Ludzie dostają wersję szybką, w której
 * oferty dociągają się zaraz po wyświetleniu.
 *
 * Treść jest identyczna — różni się tylko moment dostarczenia, więc
 * nie jest to maskowanie w rozumieniu wytycznych Google. Gdyby roboty
 * dostawały co innego niż użytkownicy, byłoby to naruszenie.
 */
function lk_czy_robot(): bool
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '') {
        return true;   // brak przedstawienia się — traktujemy ostrożnie
    }

    $roboty = [
        // wyszukiwarki
        'googlebot', 'bingbot', 'slurp', 'duckduckbot', 'baiduspider',
        'yandex', 'sogou', 'exabot', 'applebot', 'petalbot', 'seznambot',
        'qwantify', 'mojeekbot', 'naver',
        // sieci społecznościowe i podglądy linków
        'facebot', 'facebookexternalhit', 'twitterbot', 'linkedinbot',
        'whatsapp', 'telegrambot', 'discordbot', 'slackbot', 'skypeuripreview',
        'pinterest', 'redditbot', 'embedly', 'vkshare',
        // narzędzia SEO i analityczne
        'ahrefs', 'semrush', 'mj12bot', 'dotbot', 'blexbot', 'dataforseo',
        'serpstat', 'sistrix', 'screaming frog', 'seokicks', 'zoominfo',
        // pomiar wydajności
        'lighthouse', 'pagespeed', 'gtmetrix', 'pingdom', 'uptimerobot',
        'statuscake', 'site24x7', 'newrelic',
        // modele językowe i ich roboty
        'claude', 'anthropic', 'gptbot', 'chatgpt', 'oai-searchbot',
        'perplexity', 'ccbot', 'bytespider', 'amazonbot', 'meta-external',
        'google-extended', 'applebot-extended', 'cohere', 'diffbot',
        'timpibot', 'youbot', 'imagesiftbot',
        // biblioteki i narzędzia wiersza poleceń
        'python-requests', 'python-urllib', 'scrapy', 'httpclient',
        'go-http-client', 'java/', 'okhttp', 'axios', 'node-fetch',
        'curl/', 'wget', 'libwww', 'guzzle', 'postman', 'insomnia',
        'headlesschrome', 'phantomjs', 'puppeteer', 'playwright', 'selenium',
        // archiwa
        'ia_archiver', 'archive.org', 'wayback',
    ];

    $ua = mb_strtolower($ua, 'UTF-8');
    foreach ($roboty as $r) {
        if (strpos($ua, $r) !== false) {
            return true;
        }
    }

    /*
     * Wzorce ogólne — BEZ granicy wyrazu.
     *
     * Wcześniej było '\b(bot|crawler)\b', przez co "Claude-SearchBot"
     * przechodził jako człowiek: słowo "bot" jest tam sklejone z "Search",
     * więc granica wyrazu nie pasowała. Kosztowało to 32 fałszywe odsłony
     * w kilka minut.
     */
    if (preg_match('~(bot|crawler|spider|scraper|fetcher|monitor|preview|indexer)~', $ua)) {
        return true;
    }

    // Przeglądarka zawsze podaje "mozilla" na początku. Jej brak to
    // niemal pewny znak narzędzia albo skryptu.
    if (strpos($ua, 'mozilla') !== 0) {
        return true;
    }

    return false;
}

/* ============================= BUY.BOX =============================== */

/**
 * Klient BUY.BOX – jedyne źródło danych w tym serwisie.
 *
 * Endpoint:  https://buybox.click/{BB-ID}/buybox.json
 * Parametry: name (tytuł), info (autor), number (ISBN/GTIN), p1/p2/p3
 *
 * REALNY format odpowiedzi (zweryfikowany na widgecie 21555):
 *
 * {
 *   "status": true,
 *   "data": {
 *     "https://go.buybox.click/bbclick_21555_232405657": {
 *        "id": 232405657,
 *        "name": "Allegro",              <- nazwa SKLEPU
 *        "icon": "https://assets.buybox.click/....png",
 *        "logo": "https://assets.buybox.click/....png",
 *        "type": "book",                 <- book | ebook | audiobook | used
 *        "typeId": 1,
 *        "typeName": "książka",
 *        "shopId": 137,
 *        "currency": "PLN",
 *        "price": "1.12",                <- STRING
 *        "pricePrefix": "od"             <- OPCJONALNE: cena "od", znaczenie zalezy od sklepu
 *     }
 *   },
 *   "name": "Potop",                     <- tytuł produktu
 *   "info": "Henryk Sienkiewicz",        <- autor
 *   "image": "https://...",              <- OKŁADKA
 *   "statistics": { "shopsCount":27, "minPrice":"1.12", "byType":{...} }
 * }
 *
 * Dwa szczegóły, o które łatwo się potknąć:
 *   1. Link afiliacyjny jest KLUCZEM obiektu w "data", nie polem w środku.
 *   2. "pricePrefix":"od" oznacza, że cena zaczyna się od podanej kwoty.
 *      Co dokładnie za tym stoi, zależy od sklepu — bywa najtańsze wydanie,
 *      bywa wariant abonamentowy. NIE zakładamy znaczenia; przedrostek
 *      pokazujemy użytkownikowi tak, jak przyszedł.
 */


/** type z BUY.BOX -> nasz klucz formatu. */
function lk_map_format(array $row, array $cfg = []): string
{
    /*
     * Giełdy, gdzie używane mieszają się z nowymi.
     *
     * BUY.BOX nie podaje stanu egzemplarza — sprawdzone, w odpowiedzi
     * takiego pola po prostu nie ma. Allegro zwraca dla używanej książki
     * to samo `type: book` co zwykła księgarnia, więc egzemplarz
     * antykwaryczny trafiał do zakładki "Papier" i zaniżał cenę "najtaniej".
     *
     * Kierunek błędu jest tu ważniejszy niż jego brak: oznaczenie nowej
     * książki jako używanej co najwyżej zaniży oczekiwania, a odwrotnie —
     * wprowadza w błąd i psuje zaufanie.
     */
    $gieldy = $cfg['sklepy_gieldowe'] ?? [];
    if ($gieldy) {
        $sklep = mb_strtolower((string) ($row['name'] ?? ''), 'UTF-8');
        foreach ($gieldy as $g) {
            if (strpos($sklep, mb_strtolower($g, 'UTF-8')) !== false) {
                $t = mb_strtolower((string) ($row['type'] ?? ''), 'UTF-8');
                // Ebooki i audiobooki zostają — tam używanych nie ma.
                if ($t === '' || $t === 'book' || $t === 'used') {
                    return 'used';
                }
            }
        }
    }

    $t = mb_strtolower(trim((string) ($row['type'] ?? '')), 'UTF-8');

    switch ($t) {
        case 'book':      return 'paper';
        case 'ebook':     return 'ebook';
        case 'audiobook': return 'audiobook';
        case 'used':      return 'used';
    }

    // Zapasowo po nazwie polskiej, gdyby "type" kiedyś zniknął.
    $n = mb_strtolower(trim((string) ($row['typeName'] ?? '')), 'UTF-8');
    if (strpos($n, 'audio') !== false)                                   return 'audiobook';
    if (strpos($n, 'ebook') !== false || strpos($n, 'e-book') !== false) return 'ebook';
    if (strpos($n, 'używ') !== false || strpos($n, 'uzyw') !== false)    return 'used';
    return 'paper';
}

/** "1.12", "44,90 zł", 44.9 -> float */
function lk_bb_price($raw): ?float
{
    if (is_numeric($raw)) {
        return (float) $raw;
    }
    if (!is_string($raw)) {
        return null;
    }
    $s = str_replace(["\xC2\xA0", ' ', 'zł', 'PLN'], '', $raw);
    $s = str_replace(',', '.', $s);
    $s = preg_replace('/[^0-9.]/', '', $s);
    return ($s !== '' && is_numeric($s)) ? (float) $s : null;
}

function lk_is_url($s): bool
{
    return is_string($s) && stripos($s, 'http') === 0;
}

/**
 * Jedno zapytanie do BUY.BOX.
 * Zwraca ['offers' => [...], 'meta' => [...]].
 */
/** Adres zapytania — używany też przez tryb równoległy. */
function lk_buybox_url(array $params, array $cfg): string
{
    foreach ($cfg['abpar'] as $k => $v) {
        if ($v !== '') {
            $params[$k] = $v;
        }
    }
    return 'https://buybox.click/' . rawurlencode((string) $cfg['buybox_id'])
         . '/buybox.json?' . http_build_query($params);
}

function lk_buybox_pusty(): array
{
    return ['offers' => [], 'meta' => ['title' => '', 'author' => '', 'cover' => '', 'shops' => 0]];
}

/** Rozbiór odpowiedzi — wspólny dla trybu pojedynczego i równoległego. */
function lk_buybox_parse($data, array $cfgG = []): array
{
    $empty = lk_buybox_pusty();

    if ($data === null || !is_array($data)
        || (array_key_exists('status', $data) && $data['status'] === false)) {
        return $empty;
    }
    if (empty($data['data']) || !is_array($data['data'])) {
        return $empty;
    }

    $offers = [];

    foreach ($data['data'] as $link => $row) {
        if (!is_array($row) || !lk_is_url($link)) {
            continue;
        }

        $price = lk_bb_price($row['price'] ?? null);
        $shop  = trim((string) ($row['name'] ?? ''));

        if ($price === null || $price <= 0 || $shop === '') {
            continue;
        }

        $prefix = trim((string) ($row['pricePrefix'] ?? ''));

        $offers[] = [
            'shop'         => $shop,
            'price'        => round($price, 2),
            'url'          => $link,
            // Numer oferty — pozwala potem zapytać o TEN produkt.
            'id'           => (string) ($row['id'] ?? ''),
            'format'       => lk_map_format($row, $cfgG),
            'icon'         => (string) ($row['icon'] ?? ''),
            'logo'         => (string) ($row['logo'] ?? ''),
            'shopId'       => (string) ($row['shopId'] ?? ''),
            'currency'     => (string) ($row['currency'] ?? 'PLN'),
            'prefix'       => $prefix,
            'subscription' => $prefix !== '',
        ];
    }

    /*
     * Numer pierwszej oferty — klucz do pytania o ten sam produkt
     * przy kolejnych odświeżeniach, bez dopasowywania po tekście.
     */
    $oidZnaleziony = '';
    foreach ($offers as $o) {
        if (!empty($o['id'])) { $oidZnaleziony = (string) $o['id']; break; }
    }

    $meta = [
        'title'  => trim((string) ($data['name'] ?? '')),
        'author' => trim((string) ($data['info'] ?? '')),
        'cover'  => lk_is_url($data['image'] ?? null) ? (string) $data['image'] : '',
        'shops'  => (int) ($data['statistics']['shopsCount'] ?? 0),
        'oid'    => $oidZnaleziony,
    ];

    return ['offers' => $offers, 'meta' => $meta];
}

function lk_buybox_fetch(array $params, array $cfg, ?array &$diag = null): array
{
    $url  = lk_buybox_url($params, $cfg);
    $data = lk_http_get_json($url, (int) $cfg['http_timeout'], $diag);
    return lk_buybox_parse($data, $cfg);
}

/**
 * Wyszukiwanie z łańcuchem prób.
 *
 * BUY.BOX rozdziela tytuł (name) od autora (info), a użytkownik nie zawsze
 * wpisze je osobno. Próbujemy po kolei, aż coś wróci.
 */
function lk_buybox_search(string $title, string $author, array $cfg,
                          ?array &$diag = null, string $isbn = '', string $oid = ''): array
{
    /*
     * NUMER OFERTY — najpewniejsza droga.
     *
     * Partner zwraca wtedy wszystkie oferty tego samego produktu, bez
     * dopasowywania po tekście. Zapisujemy go tylko przy pewnym trafieniu,
     * więc jeśli tu jest, można mu ufać.
     */
    $oid = preg_replace('~[^0-9]~', '', $oid) ?? '';
    if ($oid !== '') {
        $r = lk_buybox_fetch(['oid' => $oid], $cfg, $diag);
        if ($r['offers']) {
            return $r;
        }
        // Produkt zniknął z bazy partnera — schodzimy niżej.
    }

    $title  = trim($title);
    $author = trim($author);

    /*
     * ISBN Z KATALOGU — najpewniejsza ścieżka.
     *
     * Wcześniej ISBN był używany tylko wtedy, gdy użytkownik wpisał go
     * ręcznie w wyszukiwarkę. Książki z katalogu szły po tytule i autorze,
     * mimo że 98% z nich ma ISBN w bazie — a dopasowanie tekstowe potrafi
     * trafić w zupełnie inną książkę.
     *
     * Objaw: "Siedem sióstr" Lucindy Riley dostawało okładkę i oferty
     * "Kuracji witaminą D3" Jeffa Bowlesa. ISBN identyfikuje konkretne
     * wydanie, więc takie pomyłki znikają u źródła.
     */
    $zKatalogu = !empty($cfg['szukaj_po_isbn'])
        ? preg_replace('/[^0-9Xx]/', '', $isbn)
        : '';
    if ($zKatalogu !== null && $zKatalogu !== ''
        && (strlen($zKatalogu) === 13 || strlen($zKatalogu) === 10)) {
        $r = lk_buybox_fetch(['number' => strtoupper($zKatalogu)], $cfg, $diag);
        if ($r['offers']) {
            return $r;
        }
        // Brak trafienia po ISBN — schodzimy na tytuł, ale to już
        // ścieżka mniej pewna.
    }

    // ISBN wpisany wprost w pole wyszukiwania.
    $digits = preg_replace('/[^0-9Xx]/', '', $title);
    if ($digits !== null && (strlen($digits) === 13 || strlen($digits) === 10)) {
        $r = lk_buybox_fetch(['number' => strtoupper($digits)], $cfg, $diag);
        if ($r['offers']) {
            return $r;
        }
    }

    $attempts = [];

    if ($author !== '') {
        $attempts[] = ['name' => $title, 'info' => $author];
    }

    // Użytkownik wkleił "Potop - Henryk Sienkiewicz" w jedno pole.
    if ($author === '' && preg_match('/^(.+?)\s*[-–—]\s*(.+)$/u', $title, $m)) {
        $attempts[] = ['name' => trim($m[1]), 'info' => trim($m[2])];
    }

    $attempts[] = ['name' => $title];

    // Ostatnia deska ratunku: ostatnie słowo jako nazwisko autora.
    $words = preg_split('/\s+/u', $title);
    if ($author === '' && is_array($words) && count($words) >= 2) {
        $attempts[] = [
            'name' => implode(' ', array_slice($words, 0, -1)),
            'info' => end($words),
        ];
    }

    $last = ['offers' => [], 'meta' => ['title' => '', 'author' => '', 'cover' => '', 'shops' => 0]];
    /*
     * Każdą próbę sprawdzamy po AUTORZE zwróconym przez BUY.BOX.
     * Jeśli pytamy o książkę Lucindy Riley, a wraca Jeff T Bowles —
     * to inna pozycja i nie wolno jej zapisać do katalogu.
     */
    foreach ($attempts as $params) {
        if (trim((string) $params['name']) === '') {
            continue;
        }

        $last = lk_buybox_fetch($params, $cfg, $diag);

        if ($last['offers']) {
            $zwroconyAutor = (string) ($last['meta']['author'] ?? '');

            if (lk_wynik_pasuje($author, $zwroconyAutor)) {
                return $last;
            }

            if (is_array($diag)) {
                $diag[] = [
                    'odrzucony_autor' => $zwroconyAutor,
                    'pytalismy_o'     => $author,
                    'tytul'           => $title,
                ];
            }
        }
    }

    return lk_buybox_pusty();
}

/**
 * Deduplikacja: ten sam sklep + format = zostaje tańsza oferta.
 * Oferty z przedrostkiem "od" trzymamy osobno od cen pewnych.
 */
function lk_dedupe(array $offers): array
{
    $best = [];
    foreach ($offers as $o) {
        $ident = $o['shopId'] !== '' ? 'S' . $o['shopId'] : mb_strtolower($o['shop'], 'UTF-8');
        $key   = $ident . '|' . $o['format'] . '|' . ($o['subscription'] ? 'sub' : 'buy');
        if (!isset($best[$key]) || $o['price'] < $best[$key]['price']) {
            $best[$key] = $o;
        }
    }
    $out = array_values($best);
    usort($out, fn($a, $b) => $a['price'] <=> $b['price']);
    return $out;
}

/* ===================== maskowanie linków ===================== */

/** URL -> token w adresie (base64url, bez znaków wymagających kodowania). */
function lk_go_encode(string $url): string
{
    return rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
}

function lk_go_decode(string $token): string
{
    $b64 = strtr($token, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    return (string) base64_decode($b64, true);
}

/**
 * Obsługa ?go=... — przekierowanie do sklepu przez własną domenę.
 * Wywoływane na samym początku, przed jakimkolwiek wyjściem.
 *
 * Przekierowujemy WYŁĄCZNIE na buybox.click. Bez tego sprawdzenia adres
 * stałby się otwartym przekierowaniem, którego każdy mógłby użyć do
 * podszywania się pod Twoją domenę w phishingu.
 */
/**
 * Przekierowanie oferty z feedu przez link partnerski.
 *
 * Format tokenu: f|ISBN|sklep|format — dane potrzebne, by odtworzyć
 * ofertę i zapytać BUY.BOX o link w chwili kliknięcia.
 */
function lk_handle_go_feed(array $cfg, string $token): void
{
    $czesci = explode('|', $token);
    if (count($czesci) < 4) {
        return;
    }
    [, $isbn, $sklep, $format] = $czesci;

    $db = lk_db($cfg);
    if (!$db) {
        return;
    }

    // Tytuł i autor bierzemy z bazy — BUY.BOX szuka po nich, nie po ISBN.
    $st = $db->prepare('SELECT tytul, autor, url FROM oferty
                        WHERE isbn = ? AND sklep = ? AND format = ? LIMIT 1');
    $st->execute([$isbn, $sklep, $format]);
    $o = $st->fetch();
    $st->closeCursor();
    if (!$o) {
        return;
    }

    $link = lk_link_partnerski($cfg, (string) $o['tytul'], (string) $o['autor'],
                               $sklep, $format);

    /*
     * Gdy BUY.BOX nie zna tego tytułu albo nie ma go u tego sklepu,
     * kierujemy na zwykły adres z feedu. Użytkownik trafia tam, gdzie
     * chciał — bez prowizji, ale to lepsze niż komunikat o błędzie.
     */
    $cel = $link ?: (string) $o['url'];
    if ($cel === '') {
        return;
    }

    header('Location: ' . $cel, true, 302);
    header('Cache-Control: no-store');
    header('Referrer-Policy: origin');
    exit;
}

function lk_handle_go(array $cfg): void
{
    if (!isset($_GET['go'])) {
        return;
    }

    /*
     * Roboty NIE są przekierowywane do partnera.
     *
     * Linki mają nofollow, ale część robotów to ignoruje — a każde ich
     * przejście liczy się u partnera jako kliknięcie. Przy 131 kliknięciach
     * dziennie rozłożonych równomiernie po wszystkich programach i zerowej
     * sprzedaży wygląda to jak próba nadużycia, a nie ruch.
     *
     * Robotowi odpowiadamy stroną z informacją zamiast przekierowania.
     * Człowiek nigdy tego nie zobaczy.
     */
    /*
     * Drugie sito: TEMPO przejść.
     *
     * Roboty podszywające się pod przeglądarkę mają poprawny nagłówek,
     * więc lk_czy_robot() ich nie łapie. Ale klikają dziesiątki ofert
     * w minutę — człowiek nie jest w stanie. Przy 150 kliknięciach
     * u partnera i zerowej sprzedaży to najpewniejszy trop.
     *
     * Limit dotyczy jednego odcisku (obcięte IP + przeglądarka),
     * więc nie blokuje różnych osób z tej samej sieci nawzajem.
     */
    $zaSzybko = false;
    if (function_exists('lk_zywo_odcisk') && !empty($cfg['go_limit'])) {
        try {
            $dbL = lk_db($cfg);
            if ($dbL) {
                $dbL->exec("CREATE TABLE IF NOT EXISTS go_tempo (
                              odcisk TEXT PRIMARY KEY,
                              okno   INTEGER NOT NULL,
                              ile    INTEGER NOT NULL DEFAULT 0)");

                $odc  = lk_zywo_odcisk($cfg);
                $okno = (int) floor(time() / 60);
                $lim  = max(3, (int) $cfg['go_limit']);

                $st = $dbL->prepare('SELECT okno, ile FROM go_tempo WHERE odcisk = ?');
                $st->execute([$odc]);
                $w = $st->fetch();
                $st->closeCursor();

                if ($w && (int) $w['okno'] === $okno) {
                    /*
                     * Limit dotyczy TYLKO tych, którzy przyszli bez odsyłacza
                     * z naszej strony.
                     *
                     * Człowiek klikający ofertę ma w nagłówku adres strony
                     * książki, z której wyszedł. Robot chodzący po adresach
                     * z listy zwykle go nie ma. Bez tego rozróżnienia
                     * ktoś porównujący ceny kilkunastu ofert mógłby zostać
                     * zablokowany — a to najgorszy możliwy błąd, bo tracimy
                     * prowizję od kogoś, kto naprawdę chciał kupić.
                     */
                    $zNaszej = false;
                    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
                    if ($ref !== '') {
                        $host = parse_url($ref, PHP_URL_HOST);
                        $zNaszej = $host && strpos((string) $host, 'lowcaksiazek.pl') !== false;
                    }

                    if ((int) $w['ile'] >= $lim && !$zNaszej) {
                        $zaSzybko = true;
                    }
                    $dbL->prepare('UPDATE go_tempo SET ile = ile + 1 WHERE odcisk = ?')
                        ->execute([$odc]);
                } else {
                    $dbL->prepare('INSERT INTO go_tempo (odcisk, okno, ile) VALUES (?,?,1)
                                   ON CONFLICT(odcisk) DO UPDATE SET okno = excluded.okno, ile = 1')
                        ->execute([$odc, $okno]);
                }

                // Sprzątanie starych okien, rzadko.
                if (random_int(1, 50) === 1) {
                    $dbL->prepare('DELETE FROM go_tempo WHERE okno < ?')->execute([$okno - 10]);
                }
            }
        } catch (Throwable $e) {
            // Limit nie może zablokować przejścia człowiekowi.
        }
    }

    /*
     * Rejestr KAŻDEGO wejścia na ?go= — także zablokowanego.
     *
     * Bez tego nie da się ustalić, skąd bierze się 150 kliknięć
     * u partnera przy kilku odsłonach u nas. Zapisujemy powód decyzji,
     * przeglądarkę i sklep; adres IP obcięty, jak wszędzie.
     */
    if (!empty($cfg['go_log'])) {
        try {
            $dbG = lk_db($cfg);
            if ($dbG) {
                $dbG->exec("CREATE TABLE IF NOT EXISTS go_log (
                              id INTEGER PRIMARY KEY AUTOINCREMENT,
                              ts INTEGER NOT NULL, decyzja TEXT, sklep TEXT,
                              ua TEXT, ip TEXT, ref TEXT)");

                $decyzja = $zaSzybko ? 'tempo'
                    : ((function_exists('lk_czy_robot') && lk_czy_robot()) ? 'robot' : 'przepuszczony');

                $dbG->prepare('INSERT INTO go_log (ts, decyzja, sklep, ua, ip, ref)
                               VALUES (?,?,?,?,?,?)')
                    ->execute([
                        time(), $decyzja,
                        mb_substr((string) ($_GET['s'] ?? ''), 0, 40, 'UTF-8'),
                        mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200, 'UTF-8'),
                        function_exists('lk_stat_ip_obetnij') ? lk_stat_ip_obetnij(lk_stat_ip()) : '',
                        mb_substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 120, 'UTF-8'),
                    ]);

                if (random_int(1, 100) === 1) {
                    $dbG->prepare('DELETE FROM go_log WHERE ts < ?')->execute([time() - 7 * 86400]);
                }
            }
        } catch (Throwable $e) {
            // cisza
        }
    }

    if ($zaSzybko || (function_exists('lk_czy_robot') && lk_czy_robot())) {
        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');
        exit('<!doctype html><html lang="pl"><head><meta charset="utf-8">'
           . '<meta name="robots" content="noindex, nofollow">'
           . '<title>Przejście do sklepu</title></head><body>'
           . '<p>Ten adres przenosi do księgarni. Dostępny tylko dla odwiedzających.</p>'
           . '</body></html>');
    }

    /*
     * Kliknięcie liczymy TUTAJ, wewnątrz obsługi przekierowania.
     *
     * Wcześniej robił to osobny blok w index.php, ale generator wersji
     * jednoplikowej układa sekcje w innej kolejności i przekierowanie
     * wykonywało się PRZED licznikiem — a ono kończy skrypt, więc
     * zliczanie nigdy nie dochodziło do skutku. BUY.BOX rejestrował
     * kliknięcia, my nie.
     */
    if (function_exists('lk_stat_klikniecie') && !empty($cfg['statystyki'])) {
        try {
            $dbK = lk_db($cfg);
            if ($dbK) {
                lk_stat_klikniecie(
                    $dbK, $cfg,
                    (string) ($_GET['s'] ?? ''),
                    (string) ($_GET['f'] ?? '')
                );

                if (function_exists('lk_dziennik')) {
                    lk_dziennik($dbK, $cfg, 'klik', [
                        'sklep'  => (string) ($_GET['s'] ?? ''),
                        'format' => (string) ($_GET['f'] ?? ''),
                        'strona' => (string) ($_SERVER['HTTP_REFERER'] ?? ''),
                    ]);
                }
            }
        } catch (Throwable $e) {
            // Statystyka nie może zablokować przejścia do sklepu.
        }
    }

    $url  = lk_go_decode((string) $_GET['go']);

    // Token oferty z feedu — rozpoznajemy po prefiksie "f|".
    if (strpos($url, 'f|') === 0) {
        lk_handle_go_feed($cfg, $url);
        header('Location: /', true, 302);
        exit;
    }

    $host = $url !== '' ? parse_url($url, PHP_URL_HOST) : null;

    $ok = $host !== null
        && preg_match('~^https://~i', $url)
        && preg_match('~(^|\.)buybox\.click$~i', $host);

    if ($ok) {
        // 302, nie 301: cel może się zmienić, a 301 zostaje w cache przeglądarki.
        header('Location: ' . $url, true, 302);
        header('Cache-Control: no-store');
        // "origin" zamiast "no-referrer": BUY.BOX i sklep zobaczą samo
        // lowcaksiazek.pl, bez pełnego adresu z tytułem szukanej książki.
        // Ruch całkiem bez referera bywa traktowany przez sieci afiliacyjne
        // jako podejrzany, a tytuł i tak zostaje prywatny.
        header('Referrer-Policy: origin');
        exit;
    }

    header('Location: /', true, 302);
    exit;
}

/**
 * Czy zwrócony wynik dotyczy tej książki, o którą pytaliśmy?
 *
 * KLUCZOWE: pole "name" w odpowiedzi BUY.BOX to ECHO naszego zapytania,
 * nie tytuł znalezionej książki. Porównywanie tytułów jest więc bezużyteczne
 * — zawsze wypada pozytywnie.
 *
 * Sygnałem jest pole "info", czyli AUTOR znalezionej pozycji. Sprawdzone:
 * przy zapytaniu bez podanego autora wróciło "Praca zbiorowa" i "Callie Hart"
 * — dane produktu, nie nasze.
 *
 * Objaw, który to naprawia: "Siedem sióstr" Lucindy Riley (w bazie
 * z literówką "rilley") dostawało 26 ofert książki Jeffa Bowlesa.
 */
function lk_wynik_pasuje(string $naszAutor, string $zwroconyAutor): bool
{
    // Nie mamy czego porównać — nie blokujemy.
    if (trim($naszAutor) === '' || trim($zwroconyAutor) === '') {
        return true;
    }

    $slowa = function (string $t): array {
        $t = mb_strtolower(lk_bez_ogonkow($t), 'UTF-8');
        $t = preg_replace('~[^a-z0-9\s]~', ' ', $t) ?? '';
        return array_values(array_filter(preg_split('~\s+~', trim($t)) ?: [],
            function ($w) { return mb_strlen($w) > 2; }));
    };

    $a = $slowa($naszAutor);
    $b = $slowa($zwroconyAutor);

    if (!$a || !$b) {
        return true;
    }

    /*
     * "Praca zbiorowa" i podobne zbitki nie identyfikują nikogo.
     *
     * Przepuszczamy TYLKO wtedy, gdy obie strony są nieokreślone.
     * Wcześniej wystarczyło, że jedna — przez co zapytanie o konkretne
     * nazwisko trafiało w książkę pracy zbiorowej: "Umowa na weekend
     * / Hegmit" kończyła się na "Umowa na weekend / Praca Zbiorowa".
     *
     * Gdy pytamy o nazwisko, a wracamy z "pracą zbiorową", to nie
     * jest brak danych — to inna książka.
     */
    $zbiorowe = ['praca', 'zbiorowa', 'opracowanie', 'zbiorowe', 'redakcja',
                 'zbior', 'zbiorowy', 'autor', 'autorzy', 'rozni'];

    $naszeZbiorowe = !array_diff($a, $zbiorowe);
    $ichZbiorowe   = !array_diff($b, $zbiorowe);

    if ($naszeZbiorowe && $ichZbiorowe) {
        return true;   // obie strony nieokreślone — nie ma czego porównać
    }
    if ($naszeZbiorowe !== $ichZbiorowe) {
        return false;  // jedna konkretna, druga nie — to różne książki
    }

    // Wystarczy JEDNO wspólne słowo — zwykle nazwisko.
    // Autorzy bywają zapisani w różnej kolejności i z inicjałami.
    return count(array_intersect($a, $b)) >= 1;
}

/* ============================ WYSZUKIWANIE =========================== */

/**
 * Warstwa wyszukiwania — wspólna dla strony (SSR) i endpointu JSON.
 *
 * Wcześniej ta logika siedziała w api/search.php i była dostępna wyłącznie
 * przez JavaScript. Google widział pustą stronę. Teraz ten sam kod obsługuje
 * renderowanie serwerowe, więc treść jest w HTML-u od pierwszego bajtu.
 */



/**
 * Podpisy zakładek z formatami.
 *
 * "Giełda" zamiast "Używane" — Allegro sprzedaje nowe i używane pod tym
 * samym typem, a BUY.BOX nie podaje stanu egzemplarza. Nie wiemy więc,
 * czy książka jest używana; wiemy tylko, skąd pochodzi oferta.
 *
 * Podpis mówiący o źródle jest uczciwszy niż zgadywanie stanu, a
 * użytkownik sam wie, czego spodziewać się po giełdzie.
 */
function lk_format_labels(): array
{
    return [
        'paper'     => 'Papier',
        'ebook'     => 'Ebook',
        'audiobook' => 'Audiobook',
        'used'      => 'Giełda',
    ];
}

/**
 * Pełny wynik wyszukiwania z cache.
 * Zwraca: query, author, book, groups, total, cached.
 */
function lk_search(string $title, string $author, array $cfg, bool $fresh = false, ?array &$diag = null, array $plany = [], string $isbn = '', string $oid = ''): array
{
    $title  = trim(mb_substr($title, 0, 160, 'UTF-8'));
    $author = trim(mb_substr($author, 0, 120, 'UTF-8'));

    $pusty = [
        'query'  => $title,
        'author' => $author,
        'book'   => ['title' => $title, 'author' => $author, 'cover' => '', 'shops' => 0],
        'groups' => [],
        'total'  => 0,
        'cached' => false,
    ];

    if (mb_strlen($title, 'UTF-8') < 2) {
        return $pusty + ['error' => 'too_short'];
    }

    /*
     * Numer oferty MUSI być częścią klucza.
     *
     * Bez tego przypięcie numeru do książki nic nie dawało: klucz
     * pozostawał ten sam, więc strona wyciągała stary wynik sprzed
     * przypięcia i pokazywała jedną ofertę zamiast dziesięciu.
     */
    $key = 'search:v11:' . mb_strtolower($title . '|' . $author, 'UTF-8')
         . ($oid !== '' ? '|o' . preg_replace('~[^0-9]~', '', $oid) : '');

    if (!$fresh) {
        $hit = lk_cache_get($cfg['cache_dir'], $key, (int) $cfg['cache_ttl']);
        if ($hit !== null) {
            /*
             * Kontrola autora TAKŻE przy trafieniu w cache.
             *
             * Wcześniej sprawdzaliśmy tylko świeże odpowiedzi, więc wynik
             * zapamiętany przed dodaniem zabezpieczenia wracał do skutku:
             * zapytanie "Cierń / Żarski" oddawało książkę T. Kingfishera,
             * bo taki wpis leżał w cache.
             *
             * Zły wpis wyrzucamy, żeby nie wracał przy kolejnych wejściach.
             */
            $autorZC = (string) ($hit['book']['author'] ?? '');
            if ($author === '' || lk_wynik_pasuje($author, $autorZC)) {
                $hit['cached'] = true;
                return lk_oznacz($hit, $plany, $cfg);
            }

            lk_cache_del($cfg['cache_dir'], $key);
        }
    }

    // ISBN z katalogu ma pierwszeństwo — identyfikuje wydanie jednoznacznie.
    $res    = lk_buybox_search($title, $author, $cfg, $diag, $isbn, $oid);
    $offers = lk_dedupe($res['offers']);
    $meta   = $res['meta'];

    if (!empty($cfg['cloak_links'])) {
        foreach ($offers as $i => $o) {
            $offers[$i]['go'] = lk_go_encode($o['url']);
            unset($offers[$i]['url']);
        }
    }

    $book = [
        'title'  => ($meta['title']  ?? '') !== '' ? $meta['title']  : $title,
        'author' => ($meta['author'] ?? '') !== '' ? $meta['author'] : $author,
        'cover'  => $meta['cover'] ?? '',
        'shops'  => (int) ($meta['shops'] ?? 0),
    ];

    $groups = lk_grupuj($offers);

    $wynik = [
        'query'  => $title,
        'author' => $author,
        'book'   => $book,
        'groups' => $groups,
        'total'  => count($offers),
        'cached' => false,
    ];

    // Zapisujemy ZAWSZE, także przy $fresh — cron podgrzewa w ten sposób
    // cache dla użytkowników.
    //
    // Do cache trafiają WYŁĄCZNIE dane ze źródła. Flagi "plan" i "najtaniej"
    // zależą od listy rozpoznanych cen planów, która bywa różna u różnych
    // wywołujących — zapisane w cache potrafiłyby zatruć wynik oglądany
    // przez użytkowników. Dlatego liczymy je zawsze na świeżo, niżej.
    if ($groups) {
        lk_cache_set($cfg['cache_dir'], $key, $wynik);
    }

    return lk_oznacz($wynik, $plany, $cfg);
}

/** Najniższa cena spośród wszystkich formatów. */
/**
 * Najniższa cena — z pominięciem egzemplarzy używanych.
 *
 * "Najtaniej" w nagłówku ma dotyczyć nowej książki. Wliczanie
 * antykwarycznych obniżałoby tę liczbę do poziomu, którego nie da się
 * uzyskać kupując nową — a to dokładnie ten rodzaj obietnicy, który
 * kosztuje zaufanie po kliknięciu.
 *
 * Gdy NIE MA nic poza używanymi, bierzemy je — lepiej pokazać cenę
 * niż nic.
 */
function lk_lowest(array $groups): ?float
{
    $m = null;
    foreach ($groups as $g) {
        if (($g['format'] ?? '') === 'used') { continue; }
        if ($m === null || $g['min'] < $m) { $m = $g['min']; }
    }

    if ($m === null) {
        foreach ($groups as $g) {
            if ($m === null || $g['min'] < $m) { $m = $g['min']; }
        }
    }

    return $m;
}

/** Najwyższa cena spośród wszystkich formatów. */
function lk_highest(array $groups): ?float
{
    $m = null;
    foreach ($groups as $g) {
        if ($m === null || $g['max'] > $m) { $m = $g['max']; }
    }
    return $m;
}

/** Grupowanie ofert po formacie, bez wyznaczania najtańszej. */
function lk_grupuj(array $offers): array
{
    $groups = [];
    foreach (lk_format_labels() as $fmt => $label) {
        $list = array_values(array_filter($offers, function ($o) use ($fmt) {
            return $o['format'] === $fmt;
        }));
        if (!$list) {
            continue;
        }
        usort($list, function ($a, $b) { return $a['price'] <=> $b['price']; });
        $ceny = array_column($list, 'price');
        $groups[] = [
            'format' => $fmt,
            'label'  => $label,
            'offers' => $list,
            'min'    => min($ceny),
            'max'    => max($ceny),
            'count'  => count($list),
        ];
    }
    return $groups;
}

/**
 * Nadaje flagi "plan" i "najtaniej".
 *
 * Liczone poza cache, bo zależą od listy rozpoznanych cen planów, a ta
 * może być inna przy różnych wywołaniach (strona, cron, diagnostyka).
 * Zapisanie ich w cache sprawiało, że jedno wywołanie z pustą listą
 * psuło wynik dla wszystkich na czas życia wpisu.
 */
function lk_oznacz(array $r, array $plany, array $cfg): array
{
    if (empty($r['groups'])) {
        return $r;
    }

    /*
     * Cenę planu rozpoznajemy WYŁĄCZNIE po powtarzalności między różnymi
     * książkami: ta sama kwota u tego samego sklepu przy kilku odrębnych
     * tytułach nie może być ceną żadnego z nich.
     *
     * Wcześniej próbowałem dwóch skrótów i oba okazały się błędne.
     * Sam przedrostek "od" nic nie znaczy — bywa przy realnych cenach.
     * Identyczna cena w dwóch formatach też nie — Legimi potrafi wycenić
     * ebooka i audiobooka tak samo, i wtedy reguła fałszywie oznaczała
     * prawdziwą cenę jako abonament.
     *
     * Zostaje więc jedyny sygnał oparty na obserwacji, a nie na domyśle.
     */
    $moznaWygrac = !empty($cfg['subscription_can_win']);

    foreach ($r['groups'] as $gi => $g) {
        $lista = $g['offers'];

        foreach ($lista as $i => $o) {
            $plan = !empty($o['subscription'])
                 && lk_czy_plan($plany, $o['shop'], (float) $o['price']);
            $lista[$i]['plan'] = $plan;
            $lista[$i]['best'] = false;
        }

        $porownywalne = $moznaWygrac ? $lista : array_values(array_filter($lista, function ($o) {
            return empty($o['plan']);
        }));
        if (!$porownywalne) {
            $porownywalne = $lista;
        }

        $min = min(array_column($porownywalne, 'price'));
        $max = max(array_column($porownywalne, 'price'));

        $ust = false;
        foreach ($lista as $i => $o) {
            if (!$ust && ($moznaWygrac || empty($o['plan'])) && $o['price'] === $min) {
                $lista[$i]['best'] = true;
                $ust = true;
            }
        }

        $r['groups'][$gi]['offers'] = $lista;
        $r['groups'][$gi]['min']    = $min;
        $r['groups'][$gi]['max']    = $max;
    }

    $r['plany_uzyte'] = count($plany);
    return $r;
}

/**
 * Wycena wielu książek naraz.
 *
 * Pierwsza próba (tytuł + autor) idzie równolegle dla całej paczki — to
 * ona trafia w zdecydowanej większości przypadków. Nieliczne pudła
 * dobijamy pojedynczo pełnym łańcuchem prób, bo nie warto komplikować
 * zrównoleglenia dla wyjątków.
 *
 * $zadania: [ klucz => ['title' => ..., 'author' => ...] ]
 * Zwraca:   [ klucz => wynik jak z lk_search() ]
 */
function lk_search_batch(array $zadania, array $cfg, array $plany = [], int $rownolegle = 4, bool $fresh = false): array
{
    $wyniki = [];
    $urls   = [];
    $klucze = [];

    foreach ($zadania as $k => $z) {
        $tytul  = trim((string) $z['title']);
        $autor  = trim((string) ($z['author'] ?? ''));
        if (mb_strlen($tytul, 'UTF-8') < 2) {
            continue;
        }

        // Cache ma pierwszeństwo — bez sensu pytać o to, co już wiemy.
        // Przy $fresh (odświeżanie w cronie) pomijamy ODCZYT, bo celem
        // jest pobranie aktualnej ceny. Zapis do cache i tak nastąpi,
        // więc kolejni użytkownicy dostaną świeży wynik od razu.
        $key = 'search:v11:' . mb_strtolower($tytul . '|' . $autor, 'UTF-8');
        if (!$fresh) {
            $hit = lk_cache_get($cfg['cache_dir'], $key, (int) $cfg['cache_ttl']);
            if ($hit !== null) {
                $hit['cached'] = true;
                $wyniki[$k] = lk_oznacz($hit, $plany, $cfg);
                continue;
            }
        }

        /*
         * ISBN ma pierwszeństwo przed tytułem.
         *
         * Dopasowanie po tekście potrafi trafić w inną książkę —
         * "Siedem sióstr" dostawało oferty "Kuracji witaminą D3".
         * ISBN identyfikuje konkretne wydanie, więc pomyłki znikają.
         */
        /*
         * NUMER OFERTY ma pierwszeństwo przed wszystkim.
         *
         * Zapisujemy go tylko przy pewnym dopasowaniu, więc jeśli jest,
         * pyta o TEN produkt — bez zgadywania po tekście.
         */
        $oidZ = preg_replace('~[^0-9]~', '', (string) ($z['oid'] ?? '')) ?? '';

        $isbnZ = !empty($cfg['szukaj_po_isbn'])
            ? (preg_replace('/[^0-9Xx]/', '', (string) ($z['isbn'] ?? '')) ?? '')
            : '';

        if ($oidZ !== '') {
            $params = ['oid' => $oidZ];
        } elseif (strlen($isbnZ) === 13 || strlen($isbnZ) === 10) {
            $params = ['number' => strtoupper($isbnZ)];
        } else {
            $params = ['name' => $tytul];
            if ($autor !== '') {
                $params['info'] = $autor;
            }
        }

        $urls[$k]   = lk_buybox_url($params, $cfg);
        $klucze[$k] = ['title' => $tytul, 'author' => $autor,
                       'isbn' => $isbnZ, 'cache' => $key];
    }

    if (!$urls) {
        return $wyniki;
    }

    $odpowiedzi = lk_http_multi($urls, (int) $cfg['http_timeout'], $rownolegle);

    foreach ($klucze as $k => $z) {
        $raw = $odpowiedzi[$k] ?? null;
        $res = lk_buybox_parse($raw === null ? null : json_decode($raw, true), $cfg);

        // Pierwsza próba pusta — dobijamy pojedynczo, pełnym łańcuchem.
        if (!$res['offers']) {
            // Po ISBN nic nie wróciło — pełny łańcuch prób po tytule.
            $wyniki[$k] = lk_search($z['title'], $z['author'], $cfg, true, $nic, $plany,
                                    (string) ($z['isbn'] ?? ''), (string) ($z['oid'] ?? ''));
            continue;
        }

        /*
         * Kontrola dopasowania — TA SAMA co w trybie pojedynczym.
         *
         * Cron chodzi tą ścieżką, więc bez tego sprawdzenia poprawka
         * działała tylko przy wejściu użytkownika na stronę, a odświeżanie
         * i tak zapisywało cudze oferty. Objaw: "Siedem sióstr" dostawało
         * 48 ofert Jeffa Bowlesa mimo blokady w drugim trybie.
         */
        if (!lk_wynik_pasuje((string) $z['author'], (string) ($res['meta']['author'] ?? ''))) {
            $wyniki[$k] = [
                'query'  => $z['title'],
                'author' => $z['author'],
                'book'   => ['title' => $z['title'], 'author' => $z['author'],
                             'cover' => '', 'shops' => 0],
                'groups' => [],
                'total'  => 0,
                'cached' => false,
            ];
            continue;
        }

        $offers = lk_dedupe($res['offers']);
        $meta   = $res['meta'];

        if (!empty($cfg['cloak_links'])) {
            foreach ($offers as $i => $o) {
                $offers[$i]['go'] = lk_go_encode($o['url']);
                unset($offers[$i]['url']);
            }
        }

        $wynik = [
            'query'  => $z['title'],
            'author' => $z['author'],
            'book'   => [
                'title'  => ($meta['title']  ?? '') !== '' ? $meta['title']  : $z['title'],
                'author' => ($meta['author'] ?? '') !== '' ? $meta['author'] : $z['author'],
                'cover'  => $meta['cover'] ?? '',
                'shops'  => (int) ($meta['shops'] ?? 0),
            ],
            'groups' => lk_grupuj($offers),
            'total'  => count($offers),
            'cached' => false,
        ];

        if ($wynik['groups']) {
            lk_cache_set($cfg['cache_dir'], $z['cache'], $wynik);
        }
        $wyniki[$k] = lk_oznacz($wynik, $plany, $cfg);
    }

    return $wyniki;
}


/**
 * Wynik zbudowany z FEEDÓW zamiast z API.
 *
 * Ceny pochodzą z plików pobranych raz na dobę, więc strona nie wykonuje
 * ani jednego zapytania do BUY.BOX przy wyświetlaniu. Link partnerski
 * powstaje dopiero w chwili kliknięcia.
 *
 * Zwraca strukturę zgodną z lk_search(), żeby warstwa renderująca
 * nie wymagała zmian.
 */
function lk_wynik_z_feedow(PDO $db, string $isbn, array $cfg, array $plany = []): ?array
{
    // Po UTWORZE, nie po wydaniu: inaczej strona pokazuje tylko ten
    // format, do którego należy akurat ten ISBN.
    $oferty = lk_oferty_utworu($db, $isbn);
    if (!$oferty) {
        return null;
    }

    $tytul = '';
    $autor = '';
    $okladka = '';
    $sklepy = [];

    $lista = [];
    foreach ($oferty as $o) {
        // Dane książki bierzemy z pierwszej oferty, która je ma —
        // nie każdy feed podaje komplet.
        if ($tytul === '' && $o['tytul'] !== '')     { $tytul = $o['tytul']; }
        if ($autor === '' && $o['autor'] !== '')     { $autor = $o['autor']; }
        if ($okladka === '' && $o['okladka'] !== '') { $okladka = $o['okladka']; }

        $sklepy[$o['sklep']] = true;

        $lista[] = [
            'shop'         => $o['sklep'],
            'price'        => (float) $o['cena'],
            'format'       => $o['format'],
            'icon'         => '',
            'logo'         => '',
            'shopId'       => '',
            'currency'     => 'PLN',
            'prefix'       => '',
            'subscription' => false,
            // Token niosący dane potrzebne do zbudowania linku przy kliknięciu.
            'go'           => lk_go_encode('f|' . $o['isbn'] . '|' . $o['sklep'] . '|' . $o['format']),
        ];
    }

    $wynik = [
        'query'  => $tytul,
        'author' => $autor,
        'book'   => [
            'title'  => $tytul,
            'author' => $autor,
            'cover'  => $okladka,
            'shops'  => count($sklepy),
        ],
        'groups' => lk_grupuj($lista),
        'total'  => count($lista),
        'cached' => false,
        'zrodlo' => 'feed',
    ];

    return lk_oznacz($wynik, $plany, $cfg);
}

/** Szuka ISBN-u po tytule i autorze w tabeli ofert. */
function lk_isbn_po_tytule(PDO $db, string $tytul, string $autor = ''): ?string
{
    $tytul = trim($tytul);
    if ($tytul === '') {
        return null;
    }

    // Najpierw dokładne trafienie w tytuł i autora.
    if ($autor !== '') {
        $st = $db->prepare('SELECT isbn, COUNT(DISTINCT sklep) AS ile FROM oferty
                            WHERE tytul = ? AND autor LIKE ?
                            GROUP BY isbn ORDER BY ile DESC LIMIT 1');
        $st->execute([$tytul, '%' . $autor . '%']);
        $w = $st->fetchColumn();
        $st->closeCursor();
        if ($w) {
            return (string) $w;
        }
    }

    // Potem sam tytuł — wybieramy wydanie obecne w największej liczbie
    // sklepów, bo ono daje najbogatsze porównanie.
    $st = $db->prepare('SELECT isbn, COUNT(DISTINCT sklep) AS ile FROM oferty
                        WHERE tytul = ? GROUP BY isbn ORDER BY ile DESC LIMIT 1');
    $st->execute([$tytul]);
    $w = $st->fetchColumn();
    $st->closeCursor();
    if ($w) {
        return (string) $w;
    }

    // Na końcu dopasowanie częściowe.
    $st = $db->prepare('SELECT isbn, COUNT(DISTINCT sklep) AS ile FROM oferty
                        WHERE tytul LIKE ? GROUP BY isbn ORDER BY ile DESC LIMIT 1');
    $st->execute([$tytul . '%']);
    $w = $st->fetchColumn();
    $st->closeCursor();
    return $w ? (string) $w : null;
}


/**
 * Czy wynik dla tego tytułu leży już w cache?
 *
 * Sprawdzenie bez pobierania — jeśli odpowiedź jest na dysku, nie ma
 * sensu odkładać ofert na później, bo ich wyświetlenie nic nie kosztuje.
 */
function lk_search_w_cache(string $tytul, string $autor, array $cfg): bool
{
    $tytul = trim($tytul);
    if ($tytul === '') {
        return false;
    }
    $key = 'search:v11:' . mb_strtolower($tytul . '|' . $autor, 'UTF-8');
    return lk_cache_get($cfg['cache_dir'], $key, (int) $cfg['cache_ttl']) !== null;
}

/* ============================ RENDEROWANIE =========================== */

/**
 * Renderowanie wyników w PHP.
 *
 * Wszystkie formaty trafiają do HTML-a naraz. JavaScript jedynie chowa
 * nieaktywne zakładki — dzięki temu z wyłączonym skryptem strona nadal
 * pokazuje komplet ofert, a wyszukiwarki widzą całą treść.
 */

function lk_e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** 24.9 -> "24,90 zł" */
function lk_zl(float $n): string
{
    return number_format($n, 2, ',', ' ') . ' zł';
}

/** Odmiana: 1 oferta, 3 oferty, 27 ofert */
function lk_oferty(int $n): string
{
    $d = $n % 10;
    $s = $n % 100;
    if ($n === 1) { return 'oferta'; }
    if ($d >= 2 && $d <= 4 && !($s >= 12 && $s <= 14)) { return 'oferty'; }
    return 'ofert';
}

function lk_initial(string $s): string
{
    $s = trim($s);
    return $s === '' ? '?' : mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8');
}

function lk_render_book(array $book, ?float $best, ?float $najdrozej = null): string
{
    $cover = $book['cover'] !== ''
        ? '<img class="book__cover" src="' . lk_e(lk_okl_url($GLOBALS['cfg'] ?? [], (string) $book['cover'], 200))
          . '" alt="Okładka: ' . lk_e($book['title'])
          // Okładka na stronie książki jest treścią główną, więc bez lazy
          // i z wysokim priorytetem — ale z wymiarami, żeby nie skakał układ.
          . '" width="200" height="300" decoding="async" fetchpriority="high">'
        : '<div class="book__cover book__cover--none">' . lk_e(lk_initial($book['title'])) . '</div>';

    $fakty = [];
    if (!empty($book['shops'])) {
        $fakty[] = (int) $book['shops'] . ' księgarni';
    }

    $h = '<div class="book">' . $cover . '<div class="book__meta">';
    $h .= '<h2 class="book__title">' . lk_e($book['title']) . '</h2>';
    if ($book['author'] !== '') {
        /*
         * Odnośnik do strony autora, gdy istnieje w indeksie.
         *
         * Naturalne miejsce, żeby przejść do reszty jego książek —
         * a przy okazji zatrzymuje czytelnika w serwisie zamiast
         * wypuszczać go do sklepu po pierwszym spojrzeniu.
         *
         * Nie każdy autor ma stronę: odrzucamy "pracę zbiorową",
         * wydawnictwa i zapisy zbyt ogólne. Wtedy zostaje sam tekst.
         */
        $slugAut = '';
        if (!empty($GLOBALS['db']) && function_exists('lk_autor_klucz')) {
            try {
                $kl = lk_autor_klucz((string) $book['author']);
                if ($kl !== '') {
                    $st = $GLOBALS['db']->prepare('SELECT slug FROM autorzy
                                                   WHERE klucz = ? AND ksiazek > 1 LIMIT 1');
                    $st->execute([$kl]);
                    $slugAut = (string) ($st->fetchColumn() ?: '');
                    $st->closeCursor();
                }
            } catch (Throwable $e) {
                // Indeksu może jeszcze nie być — pokazujemy sam tekst.
            }
        }

        $h .= $slugAut !== ''
            ? '<p class="book__author"><a href="/autor/' . lk_e($slugAut) . '">'
              . lk_e($book['author']) . '</a></p>'
            : '<p class="book__author">' . lk_e($book['author']) . '</p>';
    }
    if ($fakty) {
        $h .= '<p class="book__facts">' . lk_e(implode(' · ', $fakty)) . '</p>';
    }
    // Odsyłacz obok liczby księgarni — tam, gdzie wzrok już jest,
    // gdy ktoś sprawdza pochodzenie danych.
    $h .= ' <span class="book__sep">·</span> '
        . lk_render_zglos_link('book__zglos');
    $h .= '</div>';
    if ($best !== null) {
        $h .= '<div class="book__best">';
        $h .= '<span class="lbl">Najtaniej</span>';
        $h .= '<span class="val">' . lk_zl($best) . '</span>';

        /*
         * Skąd bierze się procent z plakietki na półce.
         *
         * Na kaflu widać "−35%", ale po wejściu na stronę książki nie było
         * żadnego wyjaśnienia — użytkownik widział samą cenę i nie wiedział,
         * od czego liczona jest oszczędność. Te same progi co na kaflu
         * (15% i 3 zł), żeby obie liczby zawsze się zgadzały.
         */
        if ($najdrozej !== null && $best > 0 && $najdrozej > $best) {
            $roznica = $najdrozej - $best;
            $proc    = (int) round((1 - $best / $najdrozej) * 100);

            if ($proc >= 15 && $roznica >= 3.0) {
                $h .= '<span class="book__oszcz">'
                    . 'Najdrożej ' . lk_zl($najdrozej)
                    . ' - oszczędzasz <strong>' . lk_zl($roznica) . '</strong>'
                    . ' <span class="book__proc">−' . $proc . '%</span>'
                    . '</span>';
            }
        }

        $h .= '</div>';
    }
    return $h . '</div>';
}

function lk_render_tabs(array $groups): string
{
    $h = '<div class="tabs" role="tablist">';
    foreach ($groups as $i => $g) {
        $on = $i === 0;
        $h .= '<button class="tab' . ($on ? ' tab--on' : '') . '" type="button" role="tab"'
            . ' aria-selected="' . ($on ? 'true' : 'false') . '"'
            . ' data-f="' . lk_e($g['format']) . '">'
            . '<span class="tab__name">' . lk_e($g['label']) . '</span>'
            . '<span class="tab__meta">' . $g['count'] . ' ' . lk_oferty($g['count'])
            . ' · od ' . lk_zl($g['min']) . '</span>'
            . '</button>';
    }
    return $h . '</div>';
}

function lk_render_offer(array $o, array $plany = []): string
{
    $ikona = ($o['icon'] !== '' || $o['logo'] !== '')
        /*
         * Wymiary przy logotypach — żeby serwisy społecznościowe nie
         * brały ich za kandydatów na podgląd.
         *
         * Facebook przy podglądzie w komentarzu wybierał kwadratowy
         * logotyp księgarni zamiast okładki. Zadeklarowany mały rozmiar
         * wyklucza je z wyboru, bo wymagają co najmniej 200 pikseli.
         */
        ? '<img class="offer__icon" width="24" height="24" src="'
          . lk_e($o['icon'] !== '' ? $o['icon'] : $o['logo'])
          . '" alt="" loading="lazy" decoding="async">'
        : '<span class="offer__icon offer__icon--none">' . lk_e(lk_initial($o['shop'])) . '</span>';

    /*
     * Do adresu dokładamy sklep i format — służą wyłącznie statystyce
     * kliknięć po naszej stronie, nie trafiają nigdzie dalej, bo
     * przekierowanie buduje adres docelowy z samego tokenu.
     */
    $href = !empty($o['go'])
        ? '?go=' . rawurlencode($o['go'])
          . '&s=' . rawurlencode(mb_substr((string) $o['shop'], 0, 40, 'UTF-8'))
          . '&f=' . rawurlencode((string) ($o['format'] ?? ''))
        : ($o['url'] ?? '#');

    // Przedrostek "od" pokazujemy TYLKO przy rozpoznanej cenie planu.
    // Przy zwykłej cenie książki nie ma czego dopowiadać — to po prostu cena.
    $plan = !empty($o['plan']);
    $cena = ($plan && !empty($o['prefix']) ? lk_e($o['prefix']) . ' ' : '') . lk_zl($o['price']);

    /*
     * Stan egzemplarza — tylko przy ofertach z własnych feedów
     * antykwarycznych. BUY.BOX tej informacji nie ma.
     */
    $stan = '';
    if (!empty($o['stan'])) {
        $stan = '<span class="offer__stan">' . lk_e($o['stan']) . '</span>';
    }

    $tagi = '';
    if (!empty($o['best'])) {
        $tagi .= '<span class="offer__tag">najtaniej</span>';
    }
    // BUY.BOX oznacza część ofert przedrostkiem "od". Nie wiemy, co za nim
    // stoi w konkretnym sklepie — bywa cena najtańszego wydania, bywa cena
    // wejścia w abonament. Pokazujemy więc dokładnie to, co przyszło,
    // bez dopowiadania znaczenia.
    $uwaga = $plan ? '<span class="offer__diff">cena abonamentu</span>' : '';

    return '<li><a class="offer' . (!empty($o['best']) ? ' offer--best' : '') . '"'
         . ' href="' . lk_e($href) . '" target="_blank" rel="nofollow sponsored noopener">'
         . $ikona
         . '<span class="offer__shop">' . lk_e($o['shop']) . $tagi . $stan . '</span>'
         . '<span><span class="offer__price">' . $cena . '</span>' . $uwaga . '</span>'
         . '</a></li>';
}

function lk_render_panes(array $groups, array $hist = [], array $plany = []): string
{
    $h = '';
    foreach ($groups as $i => $g) {
        $h .= '<div class="pane' . ($i === 0 ? ' pane--on' : '') . '" data-f="' . lk_e($g['format']) . '">';
        $h .= '<h3 class="pane__head">' . lk_e($g['label']) . ' - ' . $g['count'] . ' ' . lk_oferty($g['count']) . '</h3>';
        if (!empty($hist[$g['format']])) {
            $h .= $hist[$g['format']];
        }
        $h .= '<ul class="offers">';
        foreach ($g['offers'] as $o) {
            $h .= lk_render_offer($o, $plany);
        }
        $h .= '</ul></div>';
    }
    return $h;
}

function lk_render_note(string $tytul, string $tresc): string
{
    return '<div class="note note--warn"><h2>' . lk_e($tytul) . '</h2><p>' . lk_e($tresc) . '</p></div>';
}

/** Cała scena wyników. */
function lk_render_stage(array $r, array $hist = [], array $plany = []): string
{
    if (!empty($r['error']) && $r['error'] === 'too_short') {
        return '';
    }
    if (!$r['groups']) {
        return lk_render_note(
            'Nie znalazłem „' . $r['query'] . '”',
            'Spróbuj podać sam tytuł bez podtytułu, dopisać nazwisko autora albo wkleić ISBN z tylnej okładki.'
        );
    }
    return lk_render_book($r['book'], lk_lowest($r['groups']), lk_highest($r['groups']))
         . lk_render_tabs($r['groups'])
         . lk_render_panes($r['groups'], $hist, $plany);
}

/**
 * Dane strukturalne dla wyszukiwarek. Dzięki nim Google może pokazać
 * przedział cenowy i liczbę ofert bezpośrednio w wynikach wyszukiwania.
 */
function lk_render_jsonld(array $r): string
{
    if (!$r['groups']) {
        return '';
    }

    $dane = [
        '@context' => 'https://schema.org',
        '@type'    => 'Book',
        'name'     => $r['book']['title'],
        'offers'   => [
            '@type'         => 'AggregateOffer',
            'priceCurrency' => 'PLN',
            'lowPrice'      => number_format((float) lk_lowest($r['groups']), 2, '.', ''),
            'highPrice'     => number_format((float) lk_highest($r['groups']), 2, '.', ''),
            'offerCount'    => (int) $r['total'],
        ],
    ];
    if ($r['book']['author'] !== '') {
        $dane['author'] = ['@type' => 'Person', 'name' => $r['book']['author']];
    }
    if ($r['book']['cover'] !== '') {
        $dane['image'] = $r['book']['cover'];
    }

    return '<script type="application/ld+json">'
         . json_encode($dane, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
         . '</script>';
}

/* ===================== historia cen ===================== */

/**
 * Wykres przebiegu ceny. Rysowany jako SVG po stronie serwera —
 * bez JavaScriptu, więc widoczny też dla wyszukiwarek.
 * Poniżej trzech pomiarów nie ma czego rysować.
 */
function lk_render_history(array $hist, ?array $stats, float $teraz): string
{
    if (count($hist) < 3) {
        return '<p class="hist hist--wait">Zbieramy historię cen tego tytułu. Wykres pojawi się po kilku dniach.</p>';
    }

    $ceny = array_map(function ($h) { return (float) $h['min_price']; }, $hist);
    $dni  = array_map(function ($h) { return (string) $h['day']; }, $hist);
    $n    = count($ceny);

    $mn = min($ceny);
    $mx = max($ceny);

    // Margines 8% u góry i u dołu, żeby linia nie kleiła się do krawędzi.
    // Przy cenie stałej rozpiętość zerowa — rozsuwamy sztucznie, inaczej
    // dzielenie przez zero i płaska linia w połowie wysokości.
    $roz = ($mx - $mn) > 0.01 ? ($mx - $mn) : max(1.0, $mx * 0.1);
    $mnS = $mn - $roz * 0.08;
    $mxS = $mx + $roz * 0.08;
    $rozS = $mxS - $mnS;

    // Marginesy na opisy. BEZ preserveAspectRatio="none" — tamto
    // rozciągało płótno i zniekształcałoby litery.
    $W = 640; $H = 210;
    $L = 62;  $R = 66; $T = 14; $B = 30;
    $pw = $W - $L - $R;
    $ph = $H - $T - $B;

    $X = function (int $i) use ($L, $pw, $n) {
        return round($L + ($i / max(1, $n - 1)) * $pw, 1);
    };
    $Y = function (float $c) use ($T, $ph, $mnS, $rozS) {
        return round($T + (1 - ($c - $mnS) / $rozS) * $ph, 1);
    };

    $svg = '<svg class="hist__svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img"'
         . ' aria-label="Przebieg najniższej ceny od ' . lk_zl($mn) . ' do ' . lk_zl($mx) . '">';

    // Siatka pozioma z podpisami cen — bez nich wykres pokazuje kształt,
    // ale nie mówi, czy spadek to dwa złote czy trzydzieści.
    for ($k = 0; $k <= 2; $k++) {
        $c = $mnS + $rozS * $k / 2;
        $y = $Y($c);
        $svg .= '<line x1="' . $L . '" y1="' . $y . '" x2="' . ($W - $R) . '" y2="' . $y . '"'
              . ' stroke="#D5D3C8" stroke-width="1"' . ($k === 0 ? '' : ' stroke-dasharray="3 3"') . '/>';
        $svg .= '<text x="' . ($L - 8) . '" y="' . ($y + 4) . '" text-anchor="end"'
              . ' font-family="IBM Plex Mono, monospace" font-size="12" fill="#6B7A72">'
              . lk_e(number_format($c, 2, ',', ' ')) . '</text>';
    }

    // Obszar pod linią
    $pkt = [];
    foreach ($ceny as $i => $c) {
        $pkt[] = $X($i) . ',' . $Y($c);
    }
    $svg .= '<polygon points="' . implode(' ', $pkt) . ' ' . $X($n - 1) . ',' . ($H - $B)
          . ' ' . $L . ',' . ($H - $B) . '" fill="rgba(30,71,54,.10)"/>';
    $svg .= '<polyline points="' . implode(' ', $pkt) . '" fill="none" stroke="#1E4736"'
          . ' stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';

    // Punkt na każdym pomiarze — widać, ile faktycznie mamy danych,
    // zamiast gładkiej linii sugerującej ciągły pomiar.
    foreach ($ceny as $i => $c) {
        $ostatni = ($i === $n - 1);
        $svg .= '<circle cx="' . $X($i) . '" cy="' . $Y($c) . '" r="' . ($ostatni ? '5' : '3.5') . '"'
              . ' fill="' . ($ostatni ? '#B07E0C' : '#1E4736') . '"'
              . ' stroke="#fff" stroke-width="' . ($ostatni ? '2' : '1.5') . '"/>';
    }

    // Etykieta aktualnej ceny przy ostatnim punkcie
    $svg .= '<text x="' . ($X($n - 1) + 10) . '" y="' . ($Y($ceny[$n - 1]) + 5) . '"'
          . ' font-family="IBM Plex Mono, monospace" font-size="14" font-weight="600" fill="#B07E0C">'
          . lk_e(number_format($ceny[$n - 1], 2, ',', ' ')) . '</text>';

    // Daty: pierwsza, ostatnia i środkowa, jeśli jest miejsce.
    $etykiety = [0 => 'start', $n - 1 => 'koniec'];
    if ($n >= 5) {
        $etykiety[intdiv($n - 1, 2)] = 'srodek';
    }
    foreach ($etykiety as $i => $_) {
        $kotwica = $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle');
        $x = $i === 0 ? $L : ($i === $n - 1 ? $X($i) : $X($i));
        $svg .= '<text x="' . $x . '" y="' . ($H - 10) . '" text-anchor="' . $kotwica . '"'
              . ' font-family="IBM Plex Mono, monospace" font-size="11" fill="#6B7A72">'
              . lk_e(substr($dni[$i], 5)) . '</text>';
    }

    $svg .= '</svg>';

    $ocena = '';
    if ($stats && $stats['naj'] !== null) {
        $najnizsza = (float) $stats['naj'];
        if ($teraz <= $najnizsza + 0.01) {
            $ocena = '<p class="hist__verdict hist__verdict--good">Dziś najtaniej w całej mierzonej historii.</p>';
        } else {
            $ocena = '<p class="hist__verdict">Najniżej notowano ' . lk_zl($najnizsza)
                   . ' - dziś jest o ' . lk_zl($teraz - $najnizsza) . ' drożej.</p>';
        }
    }

    $zakres = '<p class="hist__zakres">' . $n . ' pomiarów · od ' . lk_e(substr($dni[0], 5))
            . ' do ' . lk_e(substr($dni[$n - 1], 5)) . '</p>';

    return '<div class="hist"><p class="hist__label">Przebieg najniższej ceny</p>'
         . $svg . $zakres . $ocena . '</div>';
}



/**
 * Opis książki od wydawcy.
 *
 * Pochodzi z feedu sklepowego, nie jest naszym tekstem — stąd wzmianka
 * o źródle. Poza wartością dla czytelnika to jedyna treść odróżniająca
 * od siebie kilkadziesiąt tysięcy podstron o identycznej strukturze.
 */
function lk_render_opis(string $opis): string
{
    $opis = trim($opis);
    if ($opis === '') {
        return '';
    }

    /*
     * Opisy z zaczytajsie to CZYSTY TEKST, nie HTML — trzeba je
     * zabezpieczyć przed wstawieniem i samodzielnie rozbić na akapity.
     * Wcześniej trafiały tu gotowe fragmenty HTML z feedów sklepowych.
     */
    if (strip_tags($opis) === $opis) {
        $akapity = preg_split('~\n\s*\n~u', $opis) ?: [$opis];
        $tresc = '';
        foreach ($akapity as $a) {
            $a = trim($a);
            if ($a === '') { continue; }

            // Hasło reklamowe wydawcy: krótkie i wersalikami.
            $wielkie = mb_strtoupper($a, 'UTF-8') === $a
                       && mb_strlen($a, 'UTF-8') < 160
                       && preg_match('~\p{L}~u', $a);

            $tresc .= $wielkie
                ? '<p class="opis__lead">' . lk_e($a) . '</p>'
                : '<p>' . nl2br(lk_e($a)) . '</p>';
        }
    } else {
        $tresc = $opis;
    }

    return '<section class="opis">'
         . '<h3 class="opis__head">O książce</h3>'
         . '<div class="opis__tresc">' . $tresc . '</div>'
         . '</section>';
}

/* ===================== kategorie ===================== */

/** Kafel książki — ten sam wygląd co na półce na stronie głównej. */
function lk_render_kafel(array $b): string
{
    $okladka = !empty($b['cover'])
        ? '<img src="' . lk_e(lk_okl_url($GLOBALS['cfg'] ?? [], (string) $b['cover'], 200))
          . '" alt="" width="200" height="300"'
          . ' loading="lazy" decoding="async" fetchpriority="low">'
        : '<span class="rec__ph">' . lk_e(lk_initial((string) $b['title'])) . '</span>';

    $cena = $b['min_price'] !== null
        ? '<span class="rec__p">' . lk_zl((float) $b['min_price']) . '</span>' : '';

    $proc = '';
    if ($b['min_price'] !== null && !empty($b['max_price'])) {
        $mn = (float) $b['min_price'];
        $mx = (float) $b['max_price'];
        if ($mx > $mn && $mn > 0) {
            $p = (int) round((1 - $mn / $mx) * 100);
            if ($p >= 15 && ($mx - $mn) >= 3.0) {
                $proc = '<span class="rec__diff">−' . $p . '%</span>';
            }
        }
    }

    return '<a class="rec" href="/ksiazka/' . lk_e($b['slug']) . '">'
         . '<span class="rec__cover">' . $okladka . $proc . $cena . '</span>'
         . '<span class="rec__t">' . lk_e($b['title']) . '</span>'
         . (!empty($b['author']) ? '<span class="rec__a">' . lk_e($b['author']) . '</span>' : '')
         . '</a>';
}

/** Spis wszystkich działów — strona /kategorie */
function lk_render_dzialy(array $dzialy): string
{
    $h = '<div class="dzialy">';
    foreach ($dzialy as $d) {
        $h .= '<a class="dzial" href="/kategoria/' . lk_e($d['slug']) . '">'
            . '<span class="dzial__nazwa">' . lk_e($d['nazwa']) . '</span>'
            . '<span class="dzial__ile">' . (int) $d['ile'] . '</span>'
            . '</a>';
    }
    return $h . '</div>';
}

/** Podkategorie wewnątrz działu. */
function lk_render_podkategorie(array $dzial): string
{
    if (empty($dzial['pod'])) {
        return '';
    }
    $h = '<div class="podkat">';
    foreach ($dzial['pod'] as $p) {
        $h .= '<a class="podkat__link" href="/kategoria/' . lk_e($dzial['slug'])
            . '/' . lk_e($p['slug']) . '">' . lk_e($p['nazwa'])
            . ' <span>' . (int) $p['ile'] . '</span></a>';
    }
    return $h . '</div>';
}


/**
 * Stronicowanie kategorii.
 *
 * Pokazywanie 60 pozycji z 329 bez przejścia dalej było mylące — licznik
 * obiecywał więcej, niż dawało się obejrzeć.
 *
 * Numery skracamy przy większej liczbie stron: pierwsze, ostatnie
 * i sąsiadujące z bieżącą. Przy 50 stronach wypisanie wszystkich
 * zajęłoby więcej miejsca niż same książki.
 */
function lk_render_stronicowanie(string $baza, int $strona, int $stron,
                                 array $dodatkowe = []): string
{
    if ($stron < 2) {
        return '';
    }

    /*
     * Dodatkowe parametry, na przykład sortowanie.
     *
     * Bez nich przejście na drugą stronę gubiło wybór użytkownika
     * i lista wracała do kolejności domyślnej.
     */
    $link = function (int $n) use ($baza, $dodatkowe) {
        $p = $dodatkowe;
        if ($n > 1) { $p['strona'] = $n; }
        return $baza . ($p ? '?' . http_build_query($p) : '');
    };

    $h = '<nav class="stron" aria-label="Strony wyników">';

    if ($strona > 1) {
        $h .= '<a class="stron__krok" href="' . lk_e($link($strona - 1)) . '" rel="prev">'
            . '<span aria-hidden="true">←</span> Poprzednia</a>';
    }

    $h .= '<div class="stron__numery">';

    // Które numery pokazać: 1, ostatni, oraz bieżący z sąsiadami.
    $pokaz = [1, $stron, $strona, $strona - 1, $strona + 1];
    if ($strona <= 3) { $pokaz = array_merge($pokaz, [2, 3, 4]); }
    if ($strona >= $stron - 2) { $pokaz = array_merge($pokaz, [$stron - 3, $stron - 2, $stron - 1]); }

    $pokaz = array_values(array_unique(array_filter($pokaz, function ($n) use ($stron) {
        return $n >= 1 && $n <= $stron;
    })));
    sort($pokaz);

    $poprzedni = 0;
    foreach ($pokaz as $n) {
        if ($poprzedni && $n > $poprzedni + 1) {
            $h .= '<span class="stron__przerwa">…</span>';
        }
        $h .= $n === $strona
            ? '<span class="stron__nr stron__nr--on" aria-current="page">' . $n . '</span>'
            : '<a class="stron__nr" href="' . lk_e($link($n)) . '">' . $n . '</a>';
        $poprzedni = $n;
    }

    $h .= '</div>';

    if ($strona < $stron) {
        $h .= '<a class="stron__krok" href="' . lk_e($link($strona + 1)) . '" rel="next">'
            . 'Następna <span aria-hidden="true">→</span></a>';
    }

    return $h . '</nav>';
}

/**
 * Przyciski udostępniania.
 *
 * CELOWO bez oficjalnych skryptów Facebooka, X-a czy Messengera —
 * każdy z nich ładuje setki kilobajtów kodu i śledzi użytkownika,
 * zanim ten w cokolwiek kliknie. Zgoda na ciasteczka obejmuje u nas
 * wyłącznie statystyki, więc obce skrypty byłyby jej naruszeniem.
 *
 * Zwykłe odsyłacze robią dokładnie to samo: otwierają okno serwisu
 * z gotowym adresem. Nic nie ładuje się, dopóki ktoś nie kliknie.
 */
function lk_render_udostepnij(string $url, string $tytul, ?float $cena, ?float $najdrozej): string
{
    // Tekst zachęty zależny od tego, czy jest realna okazja cenowa.
    $tekst = $tytul;
    if ($cena !== null) {
        $tekst .= ' - od ' . lk_zl($cena);
        if ($najdrozej !== null && $najdrozej > $cena && $cena > 0) {
            $proc = (int) round((1 - $cena / $najdrozej) * 100);
            if ($proc >= 15 && ($najdrozej - $cena) >= 3.0) {
                $tekst .= ' (taniej o ' . $proc . '%)';
            }
        }
    }

    $u = rawurlencode($url);
    $t = rawurlencode($tekst);

    $linki = [
        'Facebook'  => 'https://www.facebook.com/sharer/sharer.php?u=' . $u,
        'X'         => 'https://twitter.com/intent/tweet?url=' . $u . '&text=' . $t,
        'WhatsApp'  => 'https://api.whatsapp.com/send?text=' . $t . '%20' . $u,
        'Messenger' => 'https://www.facebook.com/dialog/send?link=' . $u
                     . '&app_id=291494419107518&redirect_uri=' . $u,
        'E-mail'    => 'mailto:?subject=' . rawurlencode($tytul)
                     . '&body=' . $t . '%0A%0A' . $u,
    ];

    $h = '<section class="udost">';
    $h .= '<h3 class="udost__head">Podziel się</h3>';
    $h .= '<div class="udost__lista">';

    foreach ($linki as $nazwa => $adres) {
        // rel="noopener" — bez tego otwarta strona ma dostęp do naszej
        // przez window.opener i może ją podmienić.
        $h .= '<a class="udost__link udost__link--' . lk_e(mb_strtolower($nazwa, 'UTF-8')) . '"'
            . ' href="' . lk_e($adres) . '"'
            . ' target="_blank" rel="noopener noreferrer nofollow">'
            . lk_e($nazwa) . '</a>';
    }

    // Kopiowanie adresu — najczęściej używane, więc na końcu jako wyróżnione.
    $h .= '<button class="udost__link udost__link--kopiuj" type="button"'
        . ' data-kopiuj="' . lk_e($url) . '">Kopiuj link</button>';

    $h .= '</div></section>';

    return $h;
}



/**
 * Kafel promocji — jak zwykły, ale z ceną przed i po.
 *
 * Pokazujemy nazwę sklepu, bo obniżka dotyczy konkretnej księgarni,
 * nie „rynku". Bez tego użytkownik mógłby oczekiwać, że wszędzie
 * jest taniej.
 */
function lk_render_kafel_promo(array $p): string
{
    $okladka = !empty($p['cover'])
        ? '<img src="' . lk_e(lk_okl_url($GLOBALS['cfg'] ?? [], (string) $p['cover'], 200))
          . '" alt="" width="200" height="300" loading="lazy" decoding="async" fetchpriority="low">'
        : '<span class="rec__ph">' . lk_e(lk_initial((string) $p['title'])) . '</span>';

    $format = ['paper' => 'papier', 'ebook' => 'ebook',
               'audiobook' => 'audiobook', 'used' => 'giełda'];

    /*
     * Nazwy pól z przepisanego zapytania. Poprzednia wersja porównywała
     * ceny w obrębie jednego sklepu i zwracała inne kolumny.
     */
    $teraz  = (float) ($p['promo_cena'] ?? 0);
    $przed  = (float) ($p['promo_bylo'] ?? 0);
    $proc   = (int)   round((float) ($p['promo_proc'] ?? 0));
    $fmt    = (string) ($p['promo_format'] ?? 'paper');
    $roznica = $przed - $teraz;

    /*
     * Strzałka w dół, nie minus.
     *
     * Ta plakietka mówi o spadku ceny W CZASIE, a identyczna na stronie
     * książki o różnicy MIĘDZY KSIĘGARNIAMI. Obie liczby są poprawne,
     * ale przy tym samym zapisie wyglądały jak sprzeczne: "To Kill
     * A Mockingbird" miała tu −42%, a tam −50%.
     *
     * Strzałka i słowo "potaniała" jasno wskazują upływ czasu.
     */
    return '<a class="rec promo" href="/ksiazka/' . lk_e($p['slug']) . '">'
         . '<span class="rec__cover">'
         . $okladka
         . '<span class="promo__proc" title="Spadek ceny w ciągu tygodnia">↓'
         . $proc . '%</span>'
         . '<span class="rec__p">' . lk_zl($teraz) . '</span>'
         . '</span>'
         . '<span class="rec__t">' . lk_e($p['title']) . '</span>'
         . (!empty($p['author']) ? '<span class="rec__a">' . lk_e($p['author']) . '</span>' : '')
         . '<span class="promo__info">'
         . 'potaniała o ' . lk_zl($roznica)
         . ' <s>' . lk_zl($przed) . '</s>'
         . ' · ' . lk_e($format[$fmt] ?? $fmt)
         . '</span>'
         . '</a>';
}

/* ===================== autorzy ===================== */

/** Pasek liter — nawigacja alfabetyczna. */
function lk_render_litery(array $litery, string $aktywna = ''): string
{
    $h = '<nav class="litery" aria-label="Alfabet">';
    foreach ($litery as $l) {
        $on = ($l['litera'] === $aktywna);
        $h .= '<a class="litery__l' . ($on ? ' litery__l--on' : '') . '"'
            . ' href="/autorzy/' . lk_e(mb_strtolower($l['litera'], 'UTF-8')) . '"'
            . ' title="' . (int) $l['ile'] . ' autorów">'
            . lk_e($l['litera']) . '</a>';
    }
    return $h . '</nav>';
}

/** Lista autorów w kolumnach. */
function lk_render_autorzy(array $autorzy): string
{
    if (!$autorzy) {
        return '<p class="stage__blad">Brak autorów na tę literę.</p>';
    }

    $h = '<div class="autlista">';
    foreach ($autorzy as $a) {
        $h .= '<a class="autlista__a" href="/autor/' . lk_e($a['slug']) . '">'
            . '<span class="autlista__nazwa">'
              . lk_e(lk_autor_lista_nazwa((string) $a['nazwa'])) . '</span>'
            . '<span class="autlista__ile">' . (int) $a['ksiazek'] . '</span>'
            . '</a>';
    }
    return $h . '</div>';
}

/**
 * Zapis "Nazwisko Imię" na potrzeby listy alfabetycznej.
 *
 * Lista jest porządkowana po nazwisku, ale wyświetlanie "Sara Maas"
 * ukrywa ten porządek — oko szuka pierwszej litery i widzi S zamiast M.
 * Na stronie autora zostaje naturalna kolejność.
 */
function lk_autor_lista_nazwa(string $pelna): string
{
    $nazwisko = lk_autor_nazwisko($pelna);
    $reszta = trim(preg_replace('~\s+~', ' ',
        str_replace($nazwisko, '', $pelna)) ?? '');

    if ($reszta === '' || $nazwisko === '') {
        return $pelna;
    }
    return $nazwisko . ' ' . $reszta;
}


/**
 * Konfigurator widgetu na stronie książki.
 *
 * Bloger trafia tu na książkę, o której pisze — nie musi jej szukać
 * drugi raz w osobnym narzędziu. Ustawienia zmieniają podgląd na żywo,
 * a kod do skopiowania aktualizuje się sam.
 */
function lk_render_widget_kod(string $slug): string
{
    $h = '<section class="wdg">';
    $h .= '<details class="wdg__box" id="wdg">';
    $h .= '<summary class="wdg__head">Wstaw ceny tej książki na swoją stronę</summary>';
    $h .= '<div class="wdg__tresc" data-slug="' . lk_e($slug) . '">';

    $h .= '<p class="wdg__opis">Prowadzisz bloga o książkach? Wstaw ramkę '
        . 'z aktualną najniższą ceną. Odświeża się sama - nic nie musisz '
        . 'aktualizować. Za darmo.</p>';

    // Ustawienia
    $h .= '<div class="wdg__opcje">';

    $grupy = [
        ['styl', 'Wygląd', ['karta' => 'Karta', 'pasek' => 'Pasek', 'cytat' => 'Cytat']],
        /*
         * Wielkość — szerokość treści na blogach bywa bardzo różna,
         * od 700 pikseli po pełny ekran. "Pełna" rozciąga się na
         * szerokość rodzica i pasuje wszędzie.
         */
        ['rozmiar', 'Wielkość', ['sredni' => 'Średni', 'maly' => 'Mały',
                                 'duzy' => 'Duży', 'pelny' => 'Pełna szerokość']],
        ['motyw', 'Kolory', ['jasny' => 'Jasne', 'ciemny' => 'Ciemne',
                             'przezroczysty' => 'Przezroczyste', 'dopasuj' => 'Jak na blogu']],
        ['font', 'Krój pisma', ['wlasny' => 'Własny', 'dziedzicz' => 'Jak na blogu']],
        ['okladka', 'Okładka', ['1' => 'Pokaż', '0' => 'Ukryj']],
    ];

    foreach ($grupy as [$klucz, $etykieta, $wartosci]) {
        $h .= '<div class="wdg__grupa"><span class="wdg__label">' . lk_e($etykieta) . '</span>';
        $h .= '<div class="wdg__wybor">';
        $pierwszy = true;
        foreach ($wartosci as $w => $et) {
            $h .= '<button type="button" class="wdg__opcja' . ($pierwszy ? ' wdg__opcja--on' : '') . '"'
                . ' data-pole="' . lk_e($klucz) . '" data-wartosc="' . lk_e((string) $w) . '">'
                . lk_e($et) . '</button>';
            $pierwszy = false;
        }
        $h .= '</div></div>';
    }

    // Kolor akcentu
    $h .= '<div class="wdg__grupa"><span class="wdg__label">Kolor</span>';
    $h .= '<div class="wdg__wybor">';
    foreach (['B07E0C' => 'Ochra', '1E4736' => 'Zieleń', '8C2F39' => 'Bordo',
              '2C5282' => 'Granat', '444444' => 'Grafit',
              '000000' => 'Czarny'] as $hex => $nazwa) {
        $h .= '<button type="button" class="wdg__kolor' . ($hex === 'B07E0C' ? ' wdg__kolor--on' : '') . '"'
            . ' data-pole="akcent" data-wartosc="' . $hex . '"'
            . ' style="background:#' . $hex . '" title="' . lk_e($nazwa) . '"'
            . ' aria-label="' . lk_e($nazwa) . '"></button>';
    }
    $h .= '</div></div>';
    $h .= '</div>';

    // Podgląd
    $h .= '<span class="wdg__label">Podgląd</span>';
    $h .= '<iframe class="wdg__podglad" id="wdg-podglad" loading="lazy"'
        . ' title="Podgląd widgetu"></iframe>';

    // Kod
    $h .= '<span class="wdg__label" for="wdg-kod">Kod do wklejenia</span>';
    $h .= '<textarea class="wdg__kod" id="wdg-kod" readonly rows="2"></textarea>';
    $h .= '<button class="wdg__kopiuj" type="button" id="wdg-kopiuj">Kopiuj kod</button>';

    $h .= '<p class="wdg__uwaga">Ustawienie <strong>Jak na blogu</strong> sprawia, '
        . 'że widget sam odczyta kolory i krój pisma z Twojej strony - '
        . 'zadziała też, jeśli kiedyś zmienisz szatę graficzną.</p>';
    $h .= '<p class="wdg__uwaga">Widget zawiera odnośnik do Łowcy Książek - '
        . 'prosimy o jego zostawienie. To jedyny warunek.</p>';

    $h .= '</div></details></section>';
    return $h;
}

/**
 * Formularz zgłaszania błędu.
 *
 * Ukryty do czasu kliknięcia w odsyłacz — przy nagłówku albo pod listą
 * ofert. Oba prowadzą tutaj, bo to dwa różne momenty zauważenia problemu:
 * zła okładka widoczna jest od razu, zły link do sklepu dopiero po
 * kliknięciu w ofertę.
 */
function lk_render_zglos(string $slug, string $tytul): string
{
    $rodzaje = [
        'zly-link'    => 'Link prowadzi do innej książki',
        'zle-dane'    => 'Zła okładka, tytuł albo autor',
        'zla-cena'    => 'Cena się nie zgadza',
        'inne'        => 'Coś innego',
    ];

    $h = '<div class="zgl" id="zglos" hidden>';
    $h .= '<div class="zgl__box">';
    $h .= '<p class="zgl__head">Co jest nie tak?</p>';
    $h .= '<p class="zgl__ksiazka">' . lk_e($tytul) . '</p>';

    $h .= '<form class="zgl__form" method="post" action="/?zglos=1">';
    $h .= '<input type="hidden" name="slug" value="' . lk_e($slug) . '">';
    $h .= '<input type="hidden" name="tytul" value="' . lk_e($tytul) . '">';

    $pierwszy = true;
    foreach ($rodzaje as $klucz => $etykieta) {
        $h .= '<label class="zgl__opcja">'
            . '<input type="radio" name="rodzaj" value="' . lk_e($klucz) . '"'
            . ($pierwszy ? ' checked' : '') . '>'
            . '<span>' . lk_e($etykieta) . '</span></label>';
        $pierwszy = false;
    }

    // Pole opisu pojawia się TYLKO przy "coś innego" — puste pole
    // tekstowe przy gotowych kategoriach tylko zniechęca.
    $h .= '<div class="zgl__opis" hidden>'
        . '<textarea name="opis" rows="3" maxlength="600"'
        . ' placeholder="Opisz krótko, co zauważyłeś"></textarea></div>';

    $h .= '<div class="zgl__stopka">'
        . '<button class="zgl__wyslij" type="submit">Wyślij zgłoszenie</button>'
        . '<button class="zgl__anuluj" type="button">Anuluj</button>'
        . '</div>';
    $h .= '</form>';
    $h .= '</div></div>';

    return $h;
}

/** Odsyłacz otwierający formularz. */
function lk_render_zglos_link(string $klasa = '', string $tekst = 'zgłoś błąd'): string
{
    return '<a class="zgl__link' . ($klasa !== '' ? ' ' . $klasa : '') . '" href="#zglos"'
         . ' data-zglos="1"><i class="zgl__ikona" aria-hidden="true">⚑</i> '
         . lk_e($tekst) . '</a>';
}

/**
 * Ekran przy braku wyników.
 *
 * Zamiast samej rady "sprawdź literówkę" pokazujemy, co użytkownik
 * prawdopodobnie miał na myśli — mamy 143 tys. tytułów i kolumnę
 * przygotowaną do porównań.
 *
 * Gdy nic nie przypomina wpisanej frazy, zostają odsyłacze do
 * przeglądania. Ślepy zaułek to najgorsze, co można pokazać.
 */
function lk_render_brak(string $fraza, array $podpowiedzi): string
{
    $h = '<div class="brak">';
    $h .= '<p class="brak__head">Nie znalazłem „' . lk_e($fraza) . '”</p>';

    if ($podpowiedzi) {
        $h .= '<p class="brak__lead">Może chodziło o jedną z tych?</p>';
        $h .= '</div><div class="brak__lista">';

        foreach ($podpowiedzi as $p) {
            $okladka = !empty($p['cover'])
                ? '<img src="' . lk_e(lk_okl_url($GLOBALS['cfg'] ?? [], (string) $p['cover'], 200))
                  . '" alt="" width="30" height="42" loading="lazy" decoding="async">'
                : '<span class="brak__ph">' . lk_e(lk_initial((string) $p['title'])) . '</span>';

            $h .= '<a class="brak__poz" href="/ksiazka/' . lk_e($p['slug']) . '">'
                . '<span class="brak__okl">' . $okladka . '</span>'
                . '<span class="brak__tekst">'
                . '<span class="brak__tytul">' . lk_e($p['title']) . '</span>'
                . (!empty($p['author'])
                   ? '<span class="brak__autor">' . lk_e($p['author']) . '</span>' : '')
                . '</span>'
                . (!empty($p['min_price'])
                   ? '<span class="brak__cena">' . lk_zl((float) $p['min_price']) . '</span>' : '')
                . '</a>';
        }

        $h .= '</div><p class="brak__stopka">Nie ta? Spróbuj wpisać sam tytuł '
            . 'albo wklej ISBN z tylnej okładki.</p>';

        return $h;
    }

    // Nic nie przypomina — zostają odsyłacze do przeglądania.
    $h .= '<p class="brak__lead">Sprawdź, czy nie ma literówki - albo poszukaj inaczej:</p>';
    $h .= '<div class="brak__skroty">';
    foreach ([
        '/autorzy'     => 'Przeglądaj autorów',
        '/kategorie'   => 'Kategorie',
        '/bestsellery' => 'Bestsellery',
    ] as $adres => $etykieta) {
        $h .= '<a class="brak__skrot" href="' . $adres . '">' . lk_e($etykieta) . '</a>';
    }
    $h .= '</div></div>';

    return $h;

    /*
     * Powiadomienie, gdy książka się pojawi.
     *
     * Ktoś, kto tu trafił, chciał kupić konkretną książkę i odszedł
     * z niczym. To jedyny moment, w którym możemy go zatrzymać —
     * a przy okazji dowiadujemy się, czego brakuje w katalogu.
     */
    $h .= '<div class="brak__alert">'
        . '<p class="brak__alert-head">Nie ma tej książki?</p>'
        . '<p class="brak__alert-lead">Zostaw adres, a napiszę, gdy pojawi się w sprzedaży.</p>'
        . '<form class="brak__form" method="post" action="/?szukam=1">'
        . '<input type="hidden" name="tytul" value="' . lk_e($fraza) . '">'
        . '<input type="email" name="email" required maxlength="120"'
        . ' placeholder="jan@example.com" autocomplete="email" class="brak__pole">'
        . '<button type="submit" class="brak__wyslij">Powiadom mnie</button>'
        . '</form>'
        . '<p class="brak__drobne">Wyślę wiadomość z prośbą o potwierdzenie.'
        . ' Napiszę raz i tylko o tej książce.</p>'
        . '</div>';

    return $h;
}

/**
 * Formularz alertu cenowego.
 *
 * Dwie możliwości: powiadomienie przy JAKIMKOLWIEK spadku (domyślnie)
 * albo przy przekroczeniu własnego progu. Pierwsza jest prostsza
 * w decyzji — człowiek nie musi zgadywać, ile ta książka może kosztować.
 */
function lk_render_alert(array $ksiazka, float $cena, int $ilu, array $ceny = []): string
{
    /*
     * Format wybierany przez użytkownika.
     *
     * Bez tego alert pilnował najniższej ceny ze wszystkich formatów,
     * więc czekający na papierową książkę dostawał powiadomienie
     * o przecenie audiobooka.
     *
     * Domyślnie papier, bo tego szuka większość.
     */
    $domyslny = isset($ceny['paper']) ? 'paper' : (string) (array_key_first($ceny) ?: 'paper');
    $cenaDom  = (float) ($ceny[$domyslny] ?? $cena);

    $podpowiedz = $cenaDom > 0 ? floor($cenaDom * 0.9) : 0;
    if ($podpowiedz < 1) { $podpowiedz = max(1, floor($cenaDom)); }

    $h = '<div class="alert" id="alert" hidden>';
    $h .= '<div class="alert__box">';
    $h .= '<p class="alert__head">Napiszę, gdy stanieje</p>';
    $h .= '<p class="alert__ksiazka">' . lk_e($ksiazka['title']) . '</p>';

    $h .= '<form class="alert__form" method="post" action="/?alert=1">';
    $h .= '<input type="hidden" name="slug" value="' . lk_e($ksiazka['slug']) . '">';
    $h .= '<div class="alert__wybor">';

    // Który format śledzimy.
    if (count($ceny) > 1) {
        $h .= '<p class="alert__etykieta">Który format Cię interesuje?</p>';
        $h .= '<div class="alert__formaty">';
        foreach ($ceny as $f => $c) {
            $h .= '<label class="alert__format">'
                . '<input type="radio" name="format" value="' . lk_e($f) . '"'
                . ' data-cena="' . lk_e((string) $c) . '"'
                . ($f === $domyslny ? ' checked' : '') . '>'
                . '<span>' . lk_e(lk_format_nazwa($f))
                . ' <span class="alert__cf">' . lk_zl((float) $c) . '</span></span></label>';
        }
        $h .= '</div>';
    } else {
        $h .= '<input type="hidden" name="format" value="' . lk_e($domyslny) . '">';
    }

    $h .= '<p class="alert__etykieta">Kiedy mam napisać?</p>';

    $h .= '<label class="alert__opcja">'
        . '<input type="radio" name="kiedy" value="spadek" checked>'
        . '<span>Gdy cena spadnie poniżej dzisiejszej '
        . '<span class="alert__teraz" data-teraz="1">'
        . lk_zl($cenaDom) . '</span></span></label>';

    $h .= '<label class="alert__opcja">'
        . '<input type="radio" name="kiedy" value="prog">'
        . '<span>Gdy spadnie poniżej mojej kwoty</span></label>';

    $h .= '<div class="alert__kwota" hidden>'
        . '<input type="number" name="prog" min="1" max="9999" step="0.01"'
        . ' value="' . lk_e((string) $podpowiedz) . '"> zł</div>';

    $h .= '</div>';

    $h .= '<label class="alert__pole"><span>Twój e-mail</span>'
        . '<input type="email" name="email" required maxlength="120"'
        . ' placeholder="jan@example.com" autocomplete="email"></label>';

    $h .= '<div class="alert__stopka">'
        . '<button class="alert__wyslij" type="submit">Ustaw powiadomienie</button>'
        . '<button class="alert__anuluj" type="button">Anuluj</button>'
        . '</div>';

    $h .= '<p class="alert__drobne">Wyślę wiadomość z prośbą o potwierdzenie. '
        . 'Adres służy wyłącznie do tego powiadomienia i możesz zrezygnować '
        . 'jednym kliknięciem.</p>';
    $h .= '</form></div></div>';

    return $h;
}

/** Odsyłacz otwierający formularz alertu. */
function lk_render_alert_link(int $ilu = 0): string
{
    $tekst = 'Powiadom mnie, gdy stanieje';
    return '<a class="alert__link" href="#alert" data-alert="1">'
         . '<i class="alert__ikona" aria-hidden="true">🔔</i> ' . lk_e($tekst) . '</a>';
}

/**
 * Kafel zapowiedzi — bez ceny, z przyciskiem powiadomienia.
 *
 * Wygląda inaczej niż zwykły kafel, bo to inna sytuacja: książki
 * jeszcze nie ma w sprzedaży. Plakietka i przygaszona okładka mówią
 * to od razu, bez czytania.
 */
function lk_render_kafel_zapowiedz(array $b): string
{
    /*
     * Zapowiedzi nie mają okładek — pochodzą z tabeli 'misses', gdzie
     * trzymamy tylko tytuł, autora i źródło. Zastępczy kafel z inicjałem
     * jest tu regułą, nie wyjątkiem.
     */
    $okladka = !empty($b['cover'])
        ? '<img src="' . lk_e(lk_okl_url($GLOBALS['cfg'] ?? [], (string) $b['cover'], 200))
          . '" alt="" loading="lazy" decoding="async" width="150" height="225">'
        : '<span class="zap__ph">' . lk_e(lk_initial((string) $b['title'])) . '</span>';

    return '<div class="zap" data-slug="' . lk_e($b['slug']) . '"'
         . ' data-tytul="' . lk_e($b['title']) . '">'
         . '<span class="zap__okl">' . $okladka
         . '<span class="zap__plakietka">zapowiedź</span></span>'
         . '<span class="zap__t">' . lk_e($b['title']) . '</span>'
         . (!empty($b['author'])
            ? '<span class="zap__a">' . lk_e($b['author']) . '</span>' : '')
         . '<span class="zap__brak">brak ofert</span>'
         . '<button type="button" class="zap__btn" data-zapowiedz="1">'
         . '<span aria-hidden="true">🔔</span> Powiadom mnie</button>'
         . '</div>';
}

/**
 * Lista książek o tym samym tytule.
 *
 * Wyświetlana, gdy ktoś wpisał sam tytuł, a pasuje więcej niż jedna
 * pozycja. Wcześniej kierowaliśmy na pierwszą lepszą — przy "Cierniu"
 * oznaczało to książkę Kingfishera zamiast Żarskiego, bez żadnego
 * sygnału, że wybór był przypadkowy.
 *
 * Przy okazji człowiek widzi, że autorzy się różnią, i uczy się,
 * że warto wpisać nazwisko.
 */
function lk_render_wybor(string $fraza, array $ksiazki): string
{
    $h = '<div class="brak">';
    $h .= '<p class="brak__head">Kilka książek o tytule „' . lk_e($fraza) . '”</p>';
    $h .= '<p class="brak__lead">Wybierz właściwą albo doprecyzuj autora w wyszukiwarce.</p>';
    $h .= '</div><div class="brak__lista">';

    foreach ($ksiazki as $k) {
        $okladka = !empty($k['cover'])
            ? '<img src="' . lk_e(lk_okl_url($GLOBALS['cfg'] ?? [], (string) $k['cover'], 200))
              . '" alt="" width="30" height="42" loading="lazy" decoding="async">'
            : '<span class="brak__ph">' . lk_e(lk_initial((string) $k['title'])) . '</span>';

        $h .= '<a class="brak__poz" href="/ksiazka/' . lk_e($k['slug']) . '">'
            . '<span class="brak__okl">' . $okladka . '</span>'
            . '<span class="brak__tekst">'
            . '<span class="brak__tytul">' . lk_e($k['title']) . '</span>'
            . (!empty($k['author'])
               ? '<span class="brak__autor">' . lk_e($k['author']) . '</span>' : '')
            . '</span>'
            . (!empty($k['min_price'])
               ? '<span class="brak__cena">' . lk_zl((float) $k['min_price']) . '</span>' : '')
            . '</a>';
    }

    return $h . '</div>';
}

/* =============================== BAZA ================================ */

/**
 * Baza SQLite — katalog książek i historia cen.
 *
 * Jeden plik na dysku, bez haseł i bez konfiguracji. Kopię zapasową
 * robisz pobierając go przez FTP.
 *
 * books   — katalog tytułów, rośnie z wyszukiwań użytkowników
 * prices  — po jednym zapisie dziennie na książkę i format
 */

/**
 * Kładzie własny .htaccess w katalogu danych.
 *
 * Baza i feed leżą w public_html, więc bez tego byłyby do pobrania pod
 * adresem /dane/lowca.sqlite. Reguła w głównym .htaccess też je blokuje,
 * ale zabezpieczenie powinno stać w miejscu, którego dotyczy — przetrwa
 * wtedy nadpisanie albo przeniesienie strony.
 */
function lk_zabezpiecz_katalog(string $kat): void
{
    $plik = rtrim($kat, '/') . '/.htaccess';
    if (is_file($plik)) {
        return;
    }
    @file_put_contents($plik,
        "Deny from all\n" .
        "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n");
    @file_put_contents(rtrim($kat, '/') . '/index.html', '');
}

function lk_db(array $cfg): ?PDO
{
    static $db = null;
    if ($db !== null) {
        return $db;
    }
    if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        return null;
    }

    $plik = $cfg['db_file'];
    $kat  = dirname($plik);
    if (!is_dir($kat)) {
        @mkdir($kat, 0755, true);
    }
    lk_zabezpiecz_katalog($kat);

    try {
        $db = new PDO('sqlite:' . $plik, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // WAL pozwala czytać w trakcie zapisu — przydatne, gdy cron
        // odświeża ceny, a użytkownik akurat przegląda stronę.
        $db->exec('PRAGMA journal_mode = WAL');
        /*
         * Czekanie na zwolnienie bazy.
         *
         * SQLite pozwala pisać jednemu procesowi naraz. Cron potrafi
         * trzymać blokadę dłużej niż kilka sekund, więc przy pięciu
         * strony książek zaczynały zwracać błąd 500 zamiast się wyświetlić.
         *
         * Trzydzieści sekund to znacznie więcej niż trwa najdłuższy
         * zapis crona, a użytkownik i tak nie czeka — bo przy odczycie
         * blokady nie ma.
         */
        $db->exec('PRAGMA busy_timeout = 30000');
        lk_db_schema($db);
    } catch (Throwable $e) {
        $db = null;
    }
    return $db;
}

function lk_db_schema(PDO $db): void
{
    $db->exec("
        CREATE TABLE IF NOT EXISTS books (
            id           INTEGER PRIMARY KEY,
            slug         TEXT    NOT NULL UNIQUE,
            title        TEXT    NOT NULL,
            author       TEXT    NOT NULL DEFAULT '',
            cover        TEXT    NOT NULL DEFAULT '',
            q_title      TEXT    NOT NULL,
            q_author     TEXT    NOT NULL DEFAULT '',
            offers       INTEGER NOT NULL DEFAULT 0,
            min_price    REAL,
            shops        INTEGER NOT NULL DEFAULT 0,
            hits         INTEGER NOT NULL DEFAULT 0,
            created_at   TEXT    NOT NULL,
            checked_at   TEXT
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_checked ON books(checked_at)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_created ON books(created_at)");

    $db->exec("
        CREATE TABLE IF NOT EXISTS prices (
            id        INTEGER PRIMARY KEY,
            book_id   INTEGER NOT NULL,
            day       TEXT    NOT NULL,
            format    TEXT    NOT NULL,
            min_price REAL    NOT NULL,
            shop      TEXT    NOT NULL DEFAULT '',
            offers    INTEGER NOT NULL DEFAULT 0,
            checks    INTEGER NOT NULL DEFAULT 1,
            UNIQUE(book_id, day, format)
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_prices_book ON prices(book_id, format, day)");

    /*
     * Indeks po DNIU — dla strony promocji.
     *
     * Tamten zaczyna się od identyfikatora książki, a promocje filtrują
     * po dacie. Bez tego baza przegląda wszystkie 856 tys. wierszy,
     * co dawało 1450 ms na każde z czterech zapytań strony.
     */
    $db->exec("CREATE INDEX IF NOT EXISTS idx_prices_dzien
               ON prices(day, book_id, format, min_price)");

    // Zapowiedzi bez ofert. Bez tej tabeli cron sprawdzałby te same pudła
    // przy każdym przebiegu. Ponawiamy z rosnącym odstępem, bo zapowiedziana
    // książka prędzej czy później trafia do sprzedaży — i wtedy chcemy ją
    // złapać wcześniej niż ktokolwiek inny.
    $db->exec("
        CREATE TABLE IF NOT EXISTS misses (
            id        INTEGER PRIMARY KEY,
            slug      TEXT    NOT NULL UNIQUE,
            source    TEXT    NOT NULL DEFAULT '',
            source_id TEXT    NOT NULL DEFAULT '',
            title     TEXT    NOT NULL,
            author    TEXT    NOT NULL DEFAULT '',
            tries     INTEGER NOT NULL DEFAULT 1,
            first_try TEXT    NOT NULL,
            last_try  TEXT    NOT NULL
        )");

    /*
     * Okładka zapowiedzi — wpisywana ręcznie w panelu.
     *
     * Tabela nie przechowuje obrazków, bo pochodzą od partnera i pojawiają
     * się dopiero z pierwszą ofertą. Przy zapowiedziach przed premierą
     * łatwiej wskazać adres ze strony wydawcy niż czekać.
     */
    try { $db->exec("ALTER TABLE misses ADD COLUMN cover TEXT NOT NULL DEFAULT ''"); }
    catch (Throwable $e) { /* kolumna już jest */ }
    $db->exec("CREATE INDEX IF NOT EXISTS idx_misses_last ON misses(last_try)");

    // Drobne ustawienia trwałe — m.in. pozycja w feedzie, żeby import
    // sam wiedział, gdzie skończył, zamiast wymagać przepisywania liczb.
    $db->exec("CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)");

    /*
     * Oferty z feedów sklepowych.
     *
     * Klucz to ISBN + sklep + format: ten sam tytuł u tego samego sklepu
     * może istnieć osobno jako papier, ebook i audiobook, ale w obrębie
     * jednego formatu ma jedną cenę.
     *
     * Dzięki tej tabeli porównanie cen powstaje bez odpytywania API —
     * dane pochodzą z feedów, które i tak trzeba pobrać raz na dobę.
     */
    $db->exec("
        CREATE TABLE IF NOT EXISTS oferty (
            isbn     TEXT    NOT NULL,
            sklep    TEXT    NOT NULL,
            format   TEXT    NOT NULL,
            cena     REAL    NOT NULL,
            cena_baz REAL,
            url      TEXT    NOT NULL DEFAULT '',
            tytul    TEXT    NOT NULL DEFAULT '',
            autor    TEXT    NOT NULL DEFAULT '',
            okladka  TEXT    NOT NULL DEFAULT '',
            zrodlo   TEXT    NOT NULL DEFAULT '',
            opis     TEXT    NOT NULL DEFAULT '',
            updated  TEXT    NOT NULL,
            PRIMARY KEY (isbn, sklep, format)
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_oferty_isbn ON oferty(isbn, format, cena)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_oferty_zrodlo ON oferty(zrodlo, updated)");
    /*
     * Indeks na tytule — KRYTYCZNY dla trybu feedowego.
     *
     * Łączenie ofert w utwór szuka po tytule i autorze. Bez tego indeksu
     * SQLite przy każdym wyświetleniu strony przeglądał wszystkie 1,28 mln
     * wierszy po kolei, co dawało zauważalne zawieszenie. Pomiar na
     * 860 tys. wierszy: 54,6 ms bez indeksu, 0,1 ms z indeksem.
     */
    $db->exec("CREATE INDEX IF NOT EXISTS idx_oferty_tytul ON oferty(tytul, autor)");
    // Opisy dodane po pierwszym imporcie — kolumna dokładana migracją.
    try { $db->exec("ALTER TABLE oferty ADD COLUMN opis TEXT NOT NULL DEFAULT ''"); }
    catch (Throwable $e) { /* kolumna już istnieje */ }

    // Opisy przypisane do książek w katalogu (tabela books).
    $db->exec("
        CREATE TABLE IF NOT EXISTS opisy (
            book_id  INTEGER PRIMARY KEY,
            opis     TEXT NOT NULL,
            zrodlo   TEXT NOT NULL DEFAULT '',
            sposob   TEXT NOT NULL DEFAULT '',
            updated  TEXT NOT NULL
        )");

    // Obserwacje ofert z przedrostkiem "od".
    //
    // Cena abonamentu jest u danego sklepu stała i powtarza się przy
    // dowolnych tytułach. Cena konkretnej książki jest za każdym razem
    // inna. Zliczamy więc, przy ilu RÓŻNYCH książkach dana kwota wystąpiła
    // u danego sklepu — i na tej podstawie rozpoznajemy ceny planów,
    // zamiast wpisywać je na sztywno.
    $db->exec("
        CREATE TABLE IF NOT EXISTS prefix_obs (
            shop    TEXT NOT NULL,
            price   REAL NOT NULL,
            book_id INTEGER NOT NULL,
            PRIMARY KEY (shop, price, book_id)
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_prefix_obs ON prefix_obs(shop, price)");

    // Migracja: kolumny pochodzenia dodane przy imporcie z empik-watch.
    // SQLite nie ma "ADD COLUMN IF NOT EXISTS", więc próbujemy i ignorujemy błąd.
    foreach ([
        "ALTER TABLE books ADD COLUMN source     TEXT NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN source_id  TEXT NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN category   TEXT NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN first_seen TEXT NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN formats    INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE books ADD COLUMN indexable  INTEGER NOT NULL DEFAULT 1",
        "ALTER TABLE prices ADD COLUMN checks     INTEGER NOT NULL DEFAULT 1",
        /* Dane z feedu produktowego */
        "ALTER TABLE books ADD COLUMN isbn       TEXT    NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN publisher  TEXT    NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN year       TEXT    NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN pages      INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE books ADD COLUMN binding    TEXT    NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN feed_price REAL",
        "ALTER TABLE books ADD COLUMN bestseller INTEGER NOT NULL DEFAULT 0",
        /* priced=0 = w katalogu, ale bez ofert z BUY.BOX */
        "ALTER TABLE books ADD COLUMN priced     INTEGER NOT NULL DEFAULT 1",
        "ALTER TABLE books ADD COLUMN tier       INTEGER NOT NULL DEFAULT 2",
        // Najwyższa cena wśród sklepów — do pokazania rozpiętości na półce.
        "ALTER TABLE books ADD COLUMN max_price  REAL",
        // Prawdziwe wejścia użytkowników. Kolumna 'hits' okazała się
        // licznikiem odświeżeń crona (hits = hits + 1 przy każdym
        // zapisie ceny), więc nie mówiła nic o ruchu.
        "ALTER TABLE books ADD COLUMN wejscia    INTEGER NOT NULL DEFAULT 0",
        /*
         * Tytuł znormalizowany: małe litery, bez polskich znaków.
         *
         * SQLite ma LOWER() działające TYLKO na alfabecie łacińskim bez
         * ogonków — "Ó" zostaje wielkie. Przez to wyszukiwanie
         * "siedem sióstr" nie trafiało w "Siedem Sióstr. Tom 1",
         * bo porównanie rozbijało się na jednej literze.
         *
         * Kolumna rozwiązuje to raz na zawsze i przy okazji pozwala
         * szukać bez ogonków: "siedem siostr" też znajdzie.
         */
        "ALTER TABLE books ADD COLUMN title_norm TEXT NOT NULL DEFAULT ''",
        /*
         * Numer oferty u partnera — klucz do pytania o KONKRETNY produkt.
         *
         * BUY.BOX przyjmuje parametr 'oid' z numerem dowolnej oferty
         * i zwraca wszystkie pozostałe oferty tego samego produktu.
         * To usuwa dopasowywanie po tekście, które dawało cudze książki:
         * "Siostra Burzy" dostawała oferty "Kuracji witaminą D3",
         * "Jesień w chacie" jeden audiobook zamiast dziesięciu ofert.
         *
         * Zapisujemy TYLKO przy pewnym dopasowaniu — inaczej utrwalilibyśmy
         * błąd na stałe i już nigdy by się nie naprawił.
         */
        "ALTER TABLE books ADD COLUMN bb_oid TEXT NOT NULL DEFAULT ''",

        /*
         * Opis książki.
         *
         * Strony książek różnią się dziś tylko tytułem i cenami, przez co
         * Google pomija część jako "bardzo podobne". Opis to jedyna treść,
         * która realnie je odróżnia.
         *
         * 'opis_stan' pilnuje, żeby nie pokazać opisu przepisanego wprost
         * od wydawcy — taki duplikat konkurowałby z zaczytajsie.pl, czyli
         * z własną stroną. Pokazujemy dopiero po przepisaniu.
         *   surowy    = pobrany, NIE pokazujemy
         *   wlasny    = przepisany, można pokazać
         */
        "ALTER TABLE books ADD COLUMN opis TEXT NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN opis_stan TEXT NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN opis_zrodlo TEXT NOT NULL DEFAULT ''",

        /*
         * Okładka wpisana RĘCZNIE.
         *
         * Partner podaje własne obrazki przy każdym odświeżeniu i potrafi
         * podstawić cudzą okładkę. Bez tej flagi poprawka wpisana w panelu
         * znikała przy najbliższym przebiegu crona.
         */
        "ALTER TABLE books ADD COLUMN cover_reczna INTEGER NOT NULL DEFAULT 0",
        // Klucz wydawnictwa — pozwala filtrować w SQL zamiast w PHP.
        "ALTER TABLE books ADD COLUMN wyd_klucz  TEXT    NOT NULL DEFAULT ''",
        "ALTER TABLE books ADD COLUMN ostatnie_wejscie TEXT",
    ] as $sql) {
        try { $db->exec($sql); } catch (Throwable $e) { /* kolumna już jest */ }
    }
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_first_seen ON books(first_seen)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_priced ON books(priced, bestseller, year)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_tier ON books(priced, tier, checked_at)");
    // Kolejka wyceny sortuje po tych kolumnach na tabeli ze 134 tys. wierszy.
    // Bez indeksu SQLite robi pełne sortowanie przy każdym przebiegu crona.
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_kolejka ON books(priced, checked_at, bestseller, year)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_source ON books(source, source_id)");

    /*
     * Indeksy dodane po pomiarze z 31.07 — trzy zapytania zajmowały
     * po ~2,5 s każde, bo przeglądały całe 135 tys. wierszy:
     *
     *   polka "nowosci"        2622 ms
     *   drzewo kategorii       2779 ms
     *   liczenie w kategorii   2390 ms
     *
     * Razem ponad 5 s na samo wygenerowanie strony glownej.
     */

    // Półka "nowości": source IN (empik,tk) + priced + offers, sort po first_seen.
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_nowosci
               ON books(source, priced, offers, first_seen DESC)");

    // Drzewo kategorii: grupowanie po category z filtrem priced/offers.
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_kategoria
               ON books(priced, offers, category)");

    // Bestsellery na półce.
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_best
               ON books(bestseller, priced, year)");

    /*
     * Indeks dla strony /bestsellery.
     *
     * Bez niego SQLite wybierał idx_books_kategoria — zaczyna się od
     * 'priced', więc pasuje do 132 tys. wierszy i baza przeglądała cały
     * katalog, żeby znaleźć 2564 bestsellery. Kosztowało to 440 ms przy
     * 0,5 ms na stronie nowości.
     *
     * Kolejność kolumn odpowiada zapytaniu: najpierw równości
     * (bestseller, priced, indexable), potem nierówność (offers),
     * na końcu sortowanie (year, min_price).
     */
    // Wyszukiwanie duplikatów po tytule — bez tego zapytanie porównujące
    // tytuły przeszukuje całą tabelę dla każdego wiersza.
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_title ON books(title)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_title_norm ON books(title_norm)");

    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_bestlista
               ON books(bestseller, priced, indexable, offers, year DESC, min_price ASC)");

    /*
     * Autorzy w osobnej tabeli.
     *
     * Pole 'author' w books zawiera surowy zapis ze sklepu — ten sam
     * autor bywa jako "Backman Fredrik" i "Fredrik Backman", a bywa
     * i kilku autorów w jednym polu. Tutaj trzymamy postać uporządkowaną.
     */
    $db->exec("
        CREATE TABLE IF NOT EXISTS autorzy (
            klucz    TEXT PRIMARY KEY,
            nazwa    TEXT NOT NULL,
            slug     TEXT NOT NULL,
            litera   TEXT NOT NULL,
            nazwisko TEXT NOT NULL DEFAULT '',
            ksiazek  INTEGER NOT NULL DEFAULT 0
        )");
    try { $db->exec("ALTER TABLE autorzy ADD COLUMN nazwisko TEXT NOT NULL DEFAULT ''"); }
    catch (Throwable $e) { /* kolumna już jest */ }
    $db->exec("CREATE INDEX IF NOT EXISTS idx_autorzy_slug ON autorzy(slug)");
    // Wyszukiwarka szuka autorów po nazwisku, gdy ktoś wpisze samo nazwisko.
    $db->exec("CREATE INDEX IF NOT EXISTS idx_autorzy_nazwisko ON autorzy(nazwisko)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_autorzy_litera ON autorzy(litera, nazwisko)");

    // Powiązanie książka–autor. Jedna książka może mieć kilku.
    $db->exec("
        CREATE TABLE IF NOT EXISTS ksiazka_autor (
            book_id INTEGER NOT NULL,
            klucz   TEXT NOT NULL,
            PRIMARY KEY (book_id, klucz)
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_ka_klucz ON ksiazka_autor(klucz)");

    /*
     * Wydawnictwa — tabela tworzona TUTAJ, nie przy budowaniu indeksu.
     *
     * Wcześniej powstawała dopiero w lk_wydawnictwa_przebuduj(), więc
     * wejście na /wydawnictwa przed zbudowaniem indeksu trafiało
     * w nieistniejącą tabelę i kończyło się błędem 500.
     */
    $db->exec("CREATE TABLE IF NOT EXISTS wydawnictwa (
                 klucz   TEXT PRIMARY KEY,
                 nazwa   TEXT NOT NULL,
                 slug    TEXT NOT NULL,
                 litera  TEXT NOT NULL,
                 ksiazek INTEGER NOT NULL DEFAULT 0)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_wyd_slug ON wydawnictwa(slug)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_wyd_litera ON wydawnictwa(litera, nazwa)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_wyd
               ON books(wyd_klucz, bestseller DESC, min_price ASC)");

    /*
     * ANALYZE zbiera statystyki o rozkładzie danych w indeksach.
     * Przy dwunastu indeksach na jednej tabeli SQLite bez nich zgaduje,
     * który wybrać — i potrafi wybrać źle, jak przy bestsellerach.
     *
     * Wykonywane raz na dobę, bo to operacja kosztowna.
     */
    $ostatnie = (int) lk_meta_get($db, 'analyze_ts', '0');
    if ($ostatnie < time() - 86400) {
        try {
            $db->exec('ANALYZE');
            lk_meta_set($db, 'analyze_ts', (string) time());
        } catch (Throwable $e) {
            // Nie krytyczne — baza działa też bez statystyk.
        }
    }

    // Tabele statystyk — tworzone razem z resztą schematu.
    if (function_exists('lk_stat_schema')) {
        lk_stat_schema($db);
        lk_zywo_schema($db);
        lk_zgloszenia_schema($db);
        if (function_exists('lk_uzywane_schema')) { lk_uzywane_schema($db); }
        lk_alerty_schema($db);
        lk_promo_cache_schema($db);
        lk_szukane_schema($db);

        /*
         * Skróty adresów: lowcaksiazek.pl/empik → odnośnik partnerski.
         *
         * Przydatne w postach i filmikach, gdzie długi adres z parametrami
         * wygląda podejrzanie i nie da się go podyktować.
         */
        $db->exec("
            CREATE TABLE IF NOT EXISTS skroty (
                slug      TEXT PRIMARY KEY,
                cel       TEXT NOT NULL,
                opis      TEXT NOT NULL DEFAULT '',
                klikniec  INTEGER NOT NULL DEFAULT 0,
                utworzony INTEGER NOT NULL,
                ostatnie  INTEGER NOT NULL DEFAULT 0
            )");

        /*
         * Stare adresy książek.
         *
         * Poprawienie autora zmienia adres strony. Bez przekierowania
         * wszystko, co do niej prowadziło — odnośniki, zakładki, wyniki
         * w Google — trafiałoby na pustkę.
         */
        $db->exec("
            CREATE TABLE IF NOT EXISTS stare_adresy (
                stary  TEXT PRIMARY KEY,
                nowy   TEXT NOT NULL,
                kiedy  INTEGER NOT NULL
            )");

        lk_dziennik_schema($db);
    }
}

/* ---------------- adresy ---------------- */

/** "Ścigani" + "Marcel Moss" -> "scigani-marcel-moss" */
function lk_slug(string $title, string $author = ''): string
{
    $s = trim($title . ' ' . $author);
    $s = mb_strtolower($s, 'UTF-8');
    $s = str_replace(
        ['ą','ć','ę','ł','ń','ó','ś','ź','ż','á','à','ä','é','è','ë','í','ï','ó','ö','ú','ü','ñ','ç','ß'],
        ['a','c','e','l','n','o','s','z','z','a','a','a','e','e','e','i','i','o','o','u','u','n','c','ss'],
        $s
    );
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim((string) $s, '-');
    $s = preg_replace('/-{2,}/', '-', $s);

    if ($s === '') {
        $s = 'ksiazka';
    }
    // Adresy powyżej ~90 znaków są niewygodne i nic nie wnoszą.
    if (strlen($s) > 90) {
        $s = substr($s, 0, 90);
        $s = substr($s, 0, (int) strrpos($s, '-') ?: 90);
    }
    return $s;
}

/* ---------------- katalog ---------------- */

/**
 * Dopisuje książkę do katalogu albo aktualizuje istniejącą.
 * Zwraca id rekordu lub null.
 */
function lk_book_save(PDO $db, array $r, array $cfg = []): ?int
{
    /*
     * Zapis NIGDY nie może wywalić strony.
     *
     * Wyświetlenie ofert jest ważniejsze niż zapisanie ich do katalogu.
     * Gdy baza jest zajęta przez cron, lepiej pokazać stronę i zapisać
     * przy następnym wejściu niż zwrócić błąd 500.
     */
    try {
        return lk_book_save_wewn($db, $r, $cfg);
    } catch (Throwable $e) {
        return null;
    }
}

function lk_book_save_wewn(PDO $db, array $r, array $cfg = []): ?int
{
    if (empty($r['groups'])) {
        return null;
    }

    $book = $r['book'];
    $slug = lk_slug($book['title'], $book['author']);
    $min  = lk_lowest($r['groups']);
    $max  = lk_highest($r['groups']);
    $now  = gmdate('Y-m-d H:i:s');

    // Liczba formatów to najlepszy dostępny wskaźnik "prawdziwej" książki:
    // powieść wychodzi w papierze, ebooku i audiobooku, ćwiczeniówka tylko
    // w papierze. Progi z konfiguracji decydują, czy tytuł dostaje stronę.
    $formats = count($r['groups']);
    $tier    = lk_tier($db, $slug, $book, (int) $r['total']);
    $indeks  = lk_indexable($db, $slug, $formats, (int) $r['total'], $book['title'], $cfg);

    /*
     * Numer oferty zapisujemy TYLKO przy pewnym dopasowaniu.
     *
     * Pewne znaczy: trafiliśmy po ISBN-ie albo autor zwrócony przez
     * partnera zgadza się z naszym. Zapisanie numeru ze złego trafienia
     * utrwaliłoby błąd na stałe — "Siostra Burzy" pytałaby już zawsze
     * o "Kurację witaminą D3".
     */
    $oidDoZapisu = '';
    $mamIsbn = trim((string) ($r['isbn'] ?? '')) !== '';
    $autorZgodny = function_exists('lk_wynik_pasuje')
        && lk_wynik_pasuje((string) ($r['author'] ?? ''), (string) ($book['author'] ?? ''));

    if (!empty($book['oid']) && ($mamIsbn || $autorZgodny)) {
        $oidDoZapisu = (string) $book['oid'];
    }

    $st = $db->prepare('SELECT id FROM books WHERE slug = ?');
    $st->execute([$slug]);
    $id = $st->fetchColumn();
    $st->closeCursor();   // inaczej otwarty odczyt zablokuje zapis poniżej

    /*
     * Zanim utworzymy NOWY wpis — sprawdź, czy ta książka już jest.
     *
     * Wyszukiwarka buduje adres z tytułu i autora WPISANYCH PRZEZ
     * UŻYTKOWNIKA. Wystarczy inna kolejność ("Sapkowski Andrzej"),
     * literówka albo brak drugiego imienia, żeby powstał drugi wpis
     * tej samej książki — tym razem bez ISBN-u.
     *
     * Tak uzbierało się 1926 duplikatów. Gorzej: to właśnie te wpisy
     * bez ISBN-u trafiały potem na złe dopasowania w BUY.BOX.
     *
     * Szukamy po tytule, biorąc ten z ISBN-em — pochodzi z feedu,
     * więc jest wiarygodniejszy niż to, co ktoś wpisał w pole.
     */
    if (!$id && trim((string) $book['title']) !== '') {
        /*
         * AUTOR MUSI SIĘ ZGADZAĆ.
         *
         * Samo dopasowanie po tytule scalało różne książki: "Cierń"
         * Przemysława Żarskiego dołączał się do "Cierń" T. Kingfishera,
         * przejmował jego adres, oferty i nadpisywał okładkę.
         *
         * To nie jest przypadek brzegowy — BUY.BOX odsyła nasze zapytanie
         * jako tytuł i autora, więc żadna wcześniejsza kontrola tego nie
         * wyłapie. Dopiero tutaj mamy po jednej stronie dane z katalogu,
         * a po drugiej to, o co pytał użytkownik.
         */
        $ist = $db->prepare("SELECT id, slug, author FROM books
                             WHERE title = ? AND isbn != ''
                             ORDER BY offers DESC LIMIT 5");
        $ist->execute([trim((string) $book['title'])]);
        $kandydaci = $ist->fetchAll();
        $ist->closeCursor();

        foreach ($kandydaci as $kand) {
            $naszAutor = trim((string) ($book['author'] ?? ''));
            $ichAutor  = trim((string) $kand['author']);

            /*
             * Gdy któraś strona nie zna autora, nie da się nic
             * rozstrzygnąć — wtedy nie scalamy, bo pomyłka kosztuje
             * więcej niż osobny wpis.
             */
            if ($naszAutor === '' || $ichAutor === ''
                || !lk_wynik_pasuje($naszAutor, $ichAutor)) {
                continue;
            }

            $id   = (int) $kand['id'];
            $slug = (string) $kand['slug'];
            break;
        }
    }

    if ($id) {
        // cover: pusta wartość NIE nadpisuje istniejącej. BUY.BOX nie zawsze
        // zwraca obrazek dla tego samego tytułu — bez tego zabezpieczenia
        // jedno odświeżenie bez okładki kasowało dobrą okładkę z bazy.
        $db->prepare('UPDATE books SET
                      title  = CASE WHEN title  != "" THEN title  ELSE ? END,
                      author = CASE WHEN author != "" THEN author ELSE ? END,
                      cover = CASE WHEN cover_reczna = 1 THEN cover
                                   WHEN ? != "" THEN ? ELSE cover END,
                      offers=?, min_price=?, max_price=?,
                      shops=?, formats=?, indexable=?, priced=1, tier=?,
                      bb_oid = CASE WHEN ? != "" THEN ? ELSE bb_oid END,
                      checked_at=? WHERE id=?')
           /*
            * Autor z katalogu MA PIERWSZEŃSTWO nad tym z BUY.BOX.
            *
            * Partner zwraca autora znalezionej pozycji, a przy niepewnym
            * dopasowaniu to może być zupełnie inna książka. Tak powstał
            * wpis "Siedem sióstr / Jeff T Bowles": użytkownik wpisał
            * Lucindę Riley z literówką, BUY.BOX trafił w cudzy tytuł,
            * a my nadpisaliśmy tym katalog.
            *
            * Tytuł też zostaje nasz — jest z feedu albo z zapytania
            * użytkownika, więc bliższy prawdzie niż echo z API.
            */
           // cover podany DWA razy: raz do sprawdzenia w CASE, raz jako wartość.
           // oid podany DWA razy: raz do sprawdzenia w CASE, raz jako wartość.
           ->execute([$book['title'], $book['author'],
                      $book['cover'], $book['cover'],
                      (int) $r['total'],
                      $min, $max, (int) ($book['shops'] ?? 0), $formats, $indeks, $tier,
                      $oidDoZapisu, $oidDoZapisu,
                      $now, $id]);
        return (int) $id;
    }

    // title_norm ustawiane razem z tytułem — inaczej nowe wpisy
    // byłyby niewidoczne dla wyszukiwania po katalogu.
    $db->prepare('INSERT INTO books (slug, title, title_norm, author, cover, q_title, q_author,
                  offers, min_price, max_price, shops, formats, indexable, tier, hits, created_at, checked_at)
                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)')
       ->execute([$slug, $book['title'], lk_title_norm((string) $book['title']),
                  $book['author'], $book['cover'],
                  $r['query'], $r['author'] ?? '', (int) $r['total'], $min, $max,
                  (int) ($book['shops'] ?? 0), $formats, $indeks, $tier, $now, $now]);

    return (int) $db->lastInsertId();
}

/**
 * Czy tytuł zasługuje na własną stronę?
 *
 * Kolejność ma znaczenie:
 *   1. wykluczenia po tytule — zawsze odrzucają
 *   2. okres ochronny — nowość zawsze dostaje stronę
 *   3. progi formatów i ofert — dopiero po okresie ochronnym
 */
function lk_indexable(PDO $db, string $slug, int $formats, int $offers, string $title, array $cfg): int
{
    foreach ((array) ($cfg['exclude_title'] ?? []) as $wzor) {
        if (@preg_match($wzor, $title)) {
            return 0;
        }
    }

    $minF = (int) ($cfg['min_formats'] ?? 1);
    $minO = (int) ($cfg['min_offers'] ?? 1);

    // Progi wyłączone — nie ma czego rozstrzygać.
    if ($minF <= 1 && $minO <= 1) {
        return 1;
    }

    $grace = (int) ($cfg['grace_days'] ?? 120);
    if ($grace > 0) {
        $st = $db->prepare('SELECT created_at, first_seen FROM books WHERE slug = ?');
        $st->execute([$slug]);
        $row = $st->fetch();
        $st->closeCursor();
        // Datę premiery bierzemy z empik-watch, jeśli jest; inaczej z chwili
        // dodania do katalogu.
        $od = $row['first_seen'] ?? '';
        if ($od === '') {
            $od = $row['created_at'] ?? gmdate('Y-m-d');
        }
        if (strtotime($od) + $grace * 86400 > time()) {
            return 1;
        }
    }

    return ($formats >= $minF && $offers >= $minO) ? 1 : 0;
}

/**
 * Wyszukanie po identyfikatorze produktu ze źródła.
 *
 * Slug bywa zawodny: gdy tytuł przychodzi bez autora, wyszukiwarka
 * dopisuje autora z odpowiedzi BUY.BOX i zapis trafia pod innym adresem
 * niż ten sprawdzany. Bez tej kontroli import w kółko przetwarza te same
 * pozycje. Identyfikator ze źródła jest jednoznaczny.
 */
function lk_book_by_source(PDO $db, string $source, string $sourceId): ?array
{
    if ($sourceId === '') {
        return null;
    }
    $st = $db->prepare('SELECT * FROM books WHERE source = ? AND source_id = ?');
    $st->execute([$source, $sourceId]);
    $row = $st->fetch();
    $st->closeCursor();
    return $row ?: null;
}

function lk_book_by_slug(PDO $db, string $slug): ?array
{
    $st = $db->prepare('SELECT * FROM books WHERE slug = ?');
    $st->execute([$slug]);
    $row = $st->fetch();
    $st->closeCursor();
    return $row ?: null;
}

/** Książki najdłużej nieodświeżane — kolejka dla crona. */
function lk_books_due(PDO $db, int $limit, array $cfg = []): array
{
    // Tylko pozycje już wycenione. Świeże wpisy z feedu mają własną
    // kolejkę — inaczej zalałyby odświeżanie i historia cen przestałaby
    // się zbierać dla stron, które faktycznie istnieją.
    // Bierzemy tylko te, którym minął odstęp właściwy dla ich poziomu.
    $d = $cfg['tier_dni'] ?? [0 => 0.042, 1 => 0.7, 2 => 7, 3 => 30];
    // CAST(? AS REAL) jest tu konieczny: PDO::execute() wiąże wszystkie
    // parametry jako TEKST, a SQLite w porównaniach uznaje liczbę za
    // zawsze "mniejszą" od tekstu, niezależnie od wartości. Bez jawnego
    // rzutowania warunek ">=" nigdy nie był prawdziwy i odświeżanie
    // stało w miejscu od samego początku.
    $st = $db->prepare('SELECT * FROM books WHERE priced = 1 AND (
                            checked_at IS NULL OR
                            julianday(\'now\') - julianday(checked_at) >=
                                CASE tier WHEN 0 THEN CAST(? AS REAL)
                                          WHEN 1 THEN CAST(? AS REAL)
                                          WHEN 2 THEN CAST(? AS REAL)
                                          ELSE CAST(? AS REAL) END)
                        ORDER BY tier ASC, checked_at IS NULL DESC, checked_at ASC
                        LIMIT ?');
    $st->execute([$d[0] ?? 0.042, $d[1], $d[2], $d[3], $limit]);
    return $st->fetchAll();
}

function lk_books_recent(PDO $db, int $limit = 40): array
{
    $st = $db->prepare('SELECT * FROM books WHERE offers > 0 AND indexable = 1 ORDER BY created_at DESC LIMIT ?');
    $st->execute([$limit]);
    return $st->fetchAll();
}

/**
 * Bestsellery na stronę główną.
 *
 * Feed daje samą flagę, bez rankingu sprzedaży. Najlepszym dostępnym
 * sygnałem jest więc rok wydania: bestseller z tego roku jest aktualny,
 * bestseller z 2016 to pozycja, która kiedyś dobrze szła.
 *
 * Sortowanie po cenie odpada — wyciąga końcówki nakładów i wyprzedaże,
 * przez co witryna wygląda jak przecena, a nie jak polecenie.
 *
 * RANDOM() na końcu sprawia, że półka zmienia się między wizytami
 * i z czasem pokazuje wyszukiwarkom szerszy wycinek katalogu.
 */
function lk_books_bestsellery(PDO $db, int $limit = 18, array $cfg = []): array
{
    $odRoku = (string) ((int) date('Y') - 2);

    // Filtr kategorii z konfiguracji.
    $kat  = $cfg['bestsellery_kategorie'] ?? [];
    $warP = '';
    $argP = [];
    foreach ((array) ($kat['include'] ?? []) as $k) {
        $warP .= ($warP === '' ? ' AND (' : ' OR ') . 'category LIKE ?';
        $argP[] = '%' . $k . '%';
    }
    if ($warP !== '') {
        $warP .= ')';
    }
    foreach ((array) ($kat['exclude'] ?? []) as $k) {
        $warP .= ' AND category NOT LIKE ?';
        $argP[] = '%' . $k . '%';
    }

    // Rocznik jest FILTREM, nie sortowaniem. Gdyby sortował, najnowsze
    // pozycje wygrywałyby zawsze i półka stałaby w miejscu — losowanie
    // tasowałoby tylko tę samą garstkę.
    $st = $db->prepare('SELECT * FROM books
                        WHERE bestseller = 1 AND priced = 1 AND offers > 0
                          AND min_price IS NOT NULL AND year >= ?' . $warP . '
                        ORDER BY RANDOM() LIMIT ?');
    $st->execute(array_merge([$odRoku], $argP, [$limit]));
    $w = $st->fetchAll();

    // Za mało świeżych — dobieramy starsze, żeby półka nie świeciła pustkami.
    if (count($w) >= 6) {
        return $w;
    }

    $st = $db->prepare('SELECT * FROM books
                        WHERE bestseller = 1 AND priced = 1 AND offers > 0
                          AND min_price IS NOT NULL' . $warP . '
                        ORDER BY RANDOM() LIMIT ?');
    $st->execute(array_merge($argP, [$limit]));
    return $st->fetchAll();
}

/**
 * Nowości i zapowiedzi — tytuły wyłapane w monitoringu zapowiedzi
 * Empiku i TaniejKsiążki, od najświeżej wykrytych.
 *
 * Nie rozdzielamy przedsprzedaży od książek już wydanych, bo nie mamy
 * daty premiery: feed jej nie podaje, a obecność ofert niczego nie
 * rozstrzyga — księgarnie prowadzą przedsprzedaż na długo przed premierą.
 */
function lk_books_nowosci(PDO $db, int $limit = 18): array
{
    $st = $db->prepare("SELECT * FROM books
                        WHERE source IN ('empik','tk') AND priced = 1 AND offers > 0
                          AND min_price IS NOT NULL
                        ORDER BY COALESCE(NULLIF(first_seen,''), substr(created_at,1,10)) DESC,
                                 id DESC
                        LIMIT ?");
    $st->execute([$limit]);
    return $st->fetchAll();
}

function lk_books_all(PDO $db): array
{
    return $db->query('SELECT slug, checked_at FROM books WHERE offers > 0 AND indexable = 1 ORDER BY id')->fetchAll();
}

function lk_books_count(PDO $db): int
{
    return (int) $db->query('SELECT COUNT(*) FROM books WHERE offers > 0')->fetchColumn();
}

/* ---------------- historia cen ---------------- */

/**
 * Zapisuje dzienny stan cen. Jeden wpis na książkę, format i dzień —
 * powtórne wywołanie tego samego dnia nadpisuje, nie duplikuje.
 */
function lk_price_snapshot(PDO $db, int $bookId, array $groups): void
{
    /*
     * Zapis historii cen NIE MOŻE przerywać przebiegu crona.
     *
     * Przy równoczesnych zapisach z odświeżania i z wejść na strony
     * baza bywa zajęta. Utrata jednego pomiaru jest nieszkodliwa —
     * kolejny przebieg zapisze cenę za kilka minut. Przerwany cron
     * kosztuje znacznie więcej, bo gubi całą resztę pracy.
     */
    try {
        lk_price_snapshot_wewn($db, $bookId, $groups);
    } catch (Throwable $e) {
        // Cicho: pomiar przepadnie, reszta przebiegu idzie dalej.
    }
}

function lk_price_snapshot_wewn(PDO $db, int $bookId, array $groups): void
{
    $day = gmdate('Y-m-d');
    // Przy kilku sprawdzeniach dziennie zostaje NAJNIŻSZA cena tego dnia,
    // nie ostatnia zaobserwowana. Dzięki temu częstszy cron faktycznie
    // wnosi informację: łapie krótkie promocje, które do wieczora znikają.
    // Nazwa sklepu zmienia się tylko wtedy, gdy to on zbił cenę.
    $st  = $db->prepare('INSERT INTO prices (book_id, day, format, min_price, shop, offers, checks)
                         VALUES (?,?,?,?,?,?,1)
                         ON CONFLICT(book_id, day, format) DO UPDATE SET
                             shop      = CASE WHEN excluded.min_price < prices.min_price
                                              THEN excluded.shop ELSE prices.shop END,
                             min_price = MIN(prices.min_price, excluded.min_price),
                             offers    = excluded.offers,
                             checks    = prices.checks + 1');

    foreach ($groups as $g) {
        $naj = null;
        foreach ($g['offers'] as $o) {
            if (!empty($o['best'])) { $naj = $o; break; }
        }
        $st->execute([
            $bookId, $day, $g['format'], (float) $g['min'],
            $naj['shop'] ?? '', (int) $g['count'],
        ]);
    }
}

/** Historia dla jednego formatu, od najstarszej. */
function lk_price_history(PDO $db, int $bookId, string $format, int $dni = 90): array
{
    $st = $db->prepare('SELECT day, min_price, shop FROM prices
                        WHERE book_id = ? AND format = ? AND day >= ?
                        ORDER BY day ASC');
    $st->execute([$bookId, $format, gmdate('Y-m-d', strtotime("-{$dni} days"))]);
    return $st->fetchAll();
}

/** Podsumowanie: najniższa i najwyższa cena w historii danego formatu. */
function lk_price_stats(PDO $db, int $bookId, string $format): ?array
{
    $st = $db->prepare('SELECT MIN(min_price) AS naj, MAX(min_price) AS max, COUNT(*) AS dni
                        FROM prices WHERE book_id = ? AND format = ?');
    $st->execute([$bookId, $format]);
    $row = $st->fetch();
    $st->closeCursor();
    return ($row && $row['dni'] > 0) ? $row : null;
}

/** Ile pozycji katalogu przeszłoby dany próg. Do oceny jakości. */
function lk_books_progi(PDO $db): array
{
    $q = $db->query('SELECT
            COUNT(*) AS razem,
            SUM(CASE WHEN formats >= 2 THEN 1 ELSE 0 END) AS f2,
            SUM(CASE WHEN formats >= 2 AND offers >= 8 THEN 1 ELSE 0 END) AS f2o8,
            SUM(CASE WHEN indexable = 1 THEN 1 ELSE 0 END) AS z_strona
          FROM books WHERE offers > 0');
    return $q->fetch() ?: [];
}

/* ---------------- pamięć nietrafień ---------------- */

/**
 * Ile dni odczekać przed kolejną próbą.
 * Rośnie wykładniczo, ale nie dalej niż 21 dni — dłuższa przerwa
 * oznaczałaby przegapienie premiery.
 */
function lk_miss_odstep(int $tries): int
{
    $dni = 1 << max(0, $tries - 1);   // 1, 2, 4, 8, 16...
    return min(21, $dni);
}

/** Czy ten tytuł można teraz sprawdzić, czy jeszcze odczekać? */
function lk_miss_pomijac(PDO $db, string $slug): bool
{
    $st = $db->prepare('SELECT tries, last_try FROM misses WHERE slug = ?');
    $st->execute([$slug]);
    $m = $st->fetch();
    $st->closeCursor();
    if (!$m) {
        return false;
    }
    $czekaj = lk_miss_odstep((int) $m['tries']);
    return strtotime($m['last_try']) + $czekaj * 86400 > time();
}

function lk_miss_zapisz(PDO $db, string $slug, array $p): void
{
    $now = gmdate('Y-m-d H:i:s');
    $db->prepare('INSERT INTO misses (slug, source, source_id, title, author, tries, first_try, last_try)
                  VALUES (?,?,?,?,?,1,?,?)
                  ON CONFLICT(slug) DO UPDATE SET tries = misses.tries + 1, last_try = excluded.last_try')
       ->execute([$slug, $p['zrodlo'] ?? '', $p['id'] ?? '', $p['tytul'] ?? '', $p['autor'] ?? '', $now, $now]);
}

/** Tytuł wreszcie trafił do sprzedaży — usuwamy go z poczekalni. */
function lk_miss_usun(PDO $db, string $slug): void
{
    $db->prepare('DELETE FROM misses WHERE slug = ?')->execute([$slug]);
}

function lk_miss_licznik(PDO $db): int
{
    return (int) $db->query('SELECT COUNT(*) FROM misses')->fetchColumn();
}

/* ---------------- katalog z feedu ---------------- */

/** Wstawia pozycję z feedu jako katalog bez cen. Zwraca 1 gdy dodano. */
function lk_feed_insert(PDO $db, array $p): int
{
    $slug = lk_slug($p['tytul'], $p['autor']);

    $st = $db->prepare('SELECT id FROM books WHERE slug = ?');
    $st->execute([$slug]);
    if ($st->fetchColumn()) {
        return 0;   // mamy już ten tytuł, także w innym wydaniu
    }

    $db->prepare('INSERT INTO books
        (slug, title, author, cover, q_title, q_author, offers, min_price, shops,
         formats, indexable, priced, hits, created_at, checked_at,
         isbn, publisher, year, pages, binding, feed_price, bestseller, category, source)
        VALUES (?,?,?,?,?,?,0,NULL,0,0,0,0,0,?,NULL,?,?,?,?,?,?,?,?,?)')
       ->execute([
           $slug, $p['tytul'], $p['autor'], $p['okladka'], $p['tytul'], $p['autor'],
           gmdate('Y-m-d H:i:s'),
           $p['isbn'], $p['wydawnictwo'], $p['rok'], (int) $p['stron'], $p['oprawa'],
           $p['cena'], $p['bestseller'] ? 1 : 0, $p['kategoria'], 'feed',
       ]);
    return 1;
}

/**
 * Kolejka do wyceny: najpierw bestsellery, potem nowsze wydania.
 * Dzięki temu cron wycenia to, czego ludzie faktycznie szukają,
 * zamiast iść po kolei przez setki tysięcy pozycji.
 */
function lk_books_niewycenione(PDO $db, int $limit): array
{
    // checked_at IS NULL = jeszcze nieprzymierzane. Pozycje sprawdzone
    // i bez ofert wracają na koniec kolejki, więc nie blokują reszty.
    $st = $db->prepare('SELECT * FROM books WHERE priced = 0
                        ORDER BY checked_at IS NULL DESC, bestseller DESC, year DESC, id ASC
                        LIMIT ?');
    $st->execute([$limit]);
    return $st->fetchAll();
}

function lk_books_stan(PDO $db): array
{
    return $db->query('SELECT
            COUNT(*) AS razem,
            SUM(CASE WHEN priced = 1 AND offers > 0 THEN 1 ELSE 0 END) AS wycenione,
            SUM(CASE WHEN priced = 0 THEN 1 ELSE 0 END) AS w_kolejce,
            SUM(CASE WHEN bestseller = 1 AND priced = 0 THEN 1 ELSE 0 END) AS bestsellery_w_kolejce
          FROM books')->fetch() ?: [];
}

/** Obecna okładka w bazie — żeby nie nadpisać feedowej pustką z BUY.BOX. */
function lk_book_cover(PDO $db, int $id): string
{
    $st = $db->prepare('SELECT cover FROM books WHERE id = ?');
    $st->execute([$id]);
    return (string) ($st->fetchColumn() ?: '');
}

/** Pozycja z kolejki nie ma ofert — odkładamy ją na koniec, bez pętli. */
function lk_book_bez_ofert(PDO $db, int $id): void
{
    $db->prepare('UPDATE books SET checked_at = ?, offers = 0 WHERE id = ?')
       ->execute([gmdate('Y-m-d H:i:s'), $id]);
}

/**
 * Poziom odświeżania.
 *
 * 1 = codziennie. Bestsellery, wydania z ostatnich dwóch lat oraz tytuły,
 *     których ktoś realnie szukał — tam zmiany cen mają znaczenie.
 * 2 = co tydzień. Pozostałe książki z sensowną liczbą ofert.
 * 3 = co miesiąc. Pojedyncze oferty, stare wydania, długi ogon lektur.
 */
function lk_tier(PDO $db, string $slug, array $book, int $offers): int
{
    $st = $db->prepare('SELECT bestseller, year, hits, wejscia, created_at, source FROM books WHERE slug = ?');
    $st->execute([$slug]);
    $w = $st->fetch() ?: [];
    $st->closeCursor();

    $rok = (int) ($w['year'] ?? 0);

    // Świeżo dodane liczy się TYLKO dla zapowiedzi z empik-watch, bo tam
    // data dodania oznacza faktyczną nowość. Przy feedzie oznaczałaby
    // jedynie datę importu — a wtedy całe 134 tysiące pozycji wpadłoby
    // na poziom dzienny i podział przestałby cokolwiek dawać.
    $swieza = in_array((string) ($w['source'] ?? ''), ['empik', 'tk'], true)
           && !empty($w['created_at'])
           && strtotime((string) $w['created_at']) > time() - 90 * 86400;

    // Wcześniej próg roku (bieżący minus jeden) łapał niemal cały feed —
    // 2025/2026 to w danych TaniejKsiążki głównie rok wznowienia, nie
    // premiery, więc 99% katalogu wpadało na poziom dzienny i podział
    // przestawał cokolwiek znaczyć. Zostaje tylko rok bieżący.
    /*
     * Poziom pierwszy: to, co realnie warto odświeżać codziennie.
     *
     * WCZEŚNIEJ warunkiem było hits > 0 — ale 'hits' rosło przy KAŻDYM
     * odświeżeniu przez crona, więc spełniał go cały katalog i podział
     * na poziomy nie miał żadnego znaczenia. Teraz liczy się 'wejscia',
     * zwiększane wyłącznie przy wyświetleniu strony użytkownikowi.
     */
    /*
     * Poziom ZEROWY — odświeżany co godzinę.
     *
     * Tu trafia to, co ludzie faktycznie oglądają: bestsellery oraz
     * książki z odnotowanymi wejściami. Cel jest inny niż przy pozostałych
     * poziomach — nie chodzi o świeżość danych w bazie, tylko o to, żeby
     * CACHE był stale ciepły. Wtedy strona takiej książki otwiera się
     * natychmiast, bez czekania ~600-2800 ms na odpowiedź partnera.
     *
     * Pula musi być mała: przy limicie ~1,4 zapytania na sekundę w godzinę
     * mieści się około 5000 pozycji. Bestsellerów jest 2573, więc starcza
     * z zapasem.
     */
    /*
     * Poziom ZEROWY — odświeżany co godzinę, żeby cache był stale ciepły.
     *
     * Pula musi być MAŁA. Rachunek: przy najgorszej zmierzonej
     * przepustowości (4296 zapytań/h) i 1785 zużywanych przez poziomy
     * 1-3 zostaje 2511 miejsc. Wcześniej wpadało tu 4966 książek —
     * dwa razy za dużo, więc poziom zerowy odświeżał się realnie
     * co ~48 h zamiast co godzinę, a cache i tak wygasał.
     *
     * Stąd dwa zawężenia wobec poprzedniej reguły:
     *   - bestsellery tylko z ostatnich lat (stare wznowienia odpadają)
     *   - książki, które ktoś faktycznie oglądał, niezależnie od wieku
     */
    $lat = (int) ($cfg['tier0_lata'] ?? 3);
    $swiezyBest = !empty($w['bestseller']) && $rok >= (int) date('Y') - $lat;

    if ($swiezyBest || (int) ($w['wejscia'] ?? 0) >= (int) ($cfg['tier0_wejscia'] ?? 1)) {
        return 0;
    }

    if ($rok >= (int) date('Y') || $swieza) {
        return 1;
    }
    if ($offers >= 3) {
        return 2;
    }
    return 3;
}

/** Rozkład katalogu po poziomach — do raportu crona. */
function lk_tier_stan(PDO $db): array
{
    return $db->query('SELECT
            SUM(CASE WHEN tier=0 THEN 1 ELSE 0 END) AS t0,
            SUM(CASE WHEN tier=1 THEN 1 ELSE 0 END) AS t1,
            SUM(CASE WHEN tier=2 THEN 1 ELSE 0 END) AS t2,
            SUM(CASE WHEN tier=3 THEN 1 ELSE 0 END) AS t3
          FROM books WHERE priced = 1')->fetch() ?: [];
}

/* ---------------- ustawienia trwałe ---------------- */

function lk_meta_get(PDO $db, string $k, string $domyslne = ''): string
{
    /*
     * closeCursor jest tu KRYTYCZNY.
     *
     * Ta funkcja bywa wywoływana wewnątrz transakcji zapisu. Otwarty
     * kursor blokuje wtedy kolejne polecenia na tym samym połączeniu
     * i kończy się błędem "database is locked" — nawet gdy nikt inny
     * nie korzysta z bazy.
     */
    $st = $db->prepare('SELECT v FROM meta WHERE k = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    $st->closeCursor();
    return $v === false ? $domyslne : (string) $v;
}

function lk_meta_set(PDO $db, string $k, string $v): void
{
    $db->prepare('INSERT INTO meta (k, v) VALUES (?, ?)
                  ON CONFLICT(k) DO UPDATE SET v = excluded.v')
       ->execute([$k, $v]);
}

/* ---------------- poprawa zapisu nazw ---------------- */

/** Czy tekst zawiera choć jedną wielką literę? */
function lk_ma_wielka(string $s): bool
{
    return mb_strtolower($s, 'UTF-8') !== $s;
}

/** Czy tekst jest w całości wielkimi literami? */
function lk_same_wielkie(string $s): bool
{
    return mb_strtoupper($s, 'UTF-8') === $s && lk_ma_wielka($s);
}

function lk_wielka_pierwsza(string $s): string
{
    if ($s === '') {
        return $s;
    }
    return mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($s, 1, null, 'UTF-8');
}

/**
 * Tytuł — zapis zdaniowy.
 *
 * W polszczyźnie tytuły pisze się zdaniowo: "Ostatnie życzenie", a nie
 * "Ostatnie Życzenie". Podnosimy więc pierwszą literę całości oraz każdą
 * po kropce, resztę zostawiając małą.
 */
function lk_case_tytul(string $s): string
{
    $s = trim($s);
    if ($s === '') {
        return $s;
    }
    if (lk_same_wielkie($s)) {
        $s = mb_strtolower($s, 'UTF-8');
    }
    $s = lk_wielka_pierwsza($s);

    // Po kropce, wykrzykniku, pytajniku i dwukropku.
    return (string) preg_replace_callback(
        '/([.!?:]\s+)(\p{Ll})/u',
        function ($m) { return $m[1] . mb_strtoupper($m[2], 'UTF-8'); },
        $s
    );
}

/**
 * Autor — każdy człon wielką literą, także po myślniku i apostrofie.
 * "kuciel-frydryszak" -> "Kuciel-Frydryszak", "o'brien" -> "O'Brien"
 */
function lk_case_autor(string $s): string
{
    $s = trim($s);
    if ($s === '') {
        return $s;
    }
    if (lk_same_wielkie($s)) {
        $s = mb_strtolower($s, 'UTF-8');
    }
    return (string) preg_replace_callback(
        '/(^|[\s\-\'’.])(\p{Ll})/u',
        function ($m) { return $m[1] . mb_strtoupper($m[2], 'UTF-8'); },
        $s
    );
}

/**
 * Poprawia zapis tytułu i autora w wyniku wyszukiwania.
 *
 * Najpierw sięgamy do katalogu: jeśli ta książka jest już w bazie z feedu,
 * bierzemy jej oryginalny zapis od wydawcy. To rozwiązuje nazwy własne
 * wewnątrz tytułu, których żadna reguła nie odgadnie.
 * Dopiero gdy jej nie ma, stosujemy reguły językowe.
 */
function lk_popraw_nazwy(?PDO $db, array $r): array
{
    $tytul = (string) ($r['book']['title'] ?? '');
    $autor = (string) ($r['book']['author'] ?? '');

    if ($db) {
        $st = $db->prepare('SELECT title, author FROM books WHERE slug = ?');
        $st->execute([lk_slug($tytul, $autor)]);
        $w = $st->fetch();
        $st->closeCursor();
        if ($w && lk_ma_wielka((string) $w['title'])) {
            $r['book']['title']  = $w['title'];
            $r['book']['author'] = $w['author'] !== '' ? $w['author'] : lk_case_autor($autor);
            return $r;
        }
    }

    $r['book']['title']  = lk_case_tytul($tytul);
    $r['book']['author'] = lk_case_autor($autor);
    return $r;
}

/* ---------------- rozpoznawanie cen planów ---------------- */

/** Zapisuje obserwacje ofert z przedrostkiem dla danej książki. */
function lk_prefix_obserwuj(PDO $db, int $bookId, array $groups): void
{
    $st = $db->prepare('INSERT OR IGNORE INTO prefix_obs (shop, price, book_id) VALUES (?,?,?)');
    foreach ($groups as $g) {
        foreach ($g['offers'] as $o) {
            if (!empty($o['subscription'])) {
                $st->execute([$o['shop'], (float) $o['price'], $bookId]);
            }
        }
    }
}

/**
 * Kwoty uznane za ceny planów: te, które u danego sklepu powtórzyły się
 * przy co najmniej $prog różnych książkach.
 *
 * Wynik trzymamy w meta i odświeżamy raz na dobę — to zapytanie agregujące,
 * nie ma sensu puszczać go przy każdym wyświetleniu strony.
 */
function lk_plany(PDO $db, array $cfg = []): array
{
    $prog = max(2, (int) ($cfg['plany_prog'] ?? 3));

    // Wpisy ręczne obowiązują od razu, bez czekania na obserwacje.
    $plany = [];
    foreach (($cfg['plany_reczne'] ?? []) as $sklep => $kwoty) {
        foreach ((array) $kwoty as $k) {
            $plany[mb_strtolower((string) $sklep, 'UTF-8') . '|' . number_format((float) $k, 2, '.', '')] = -1;
        }
    }

    $cache = lk_meta_get($db, 'plany', '');
    $kiedy = (int) lk_meta_get($db, 'plany_ts', '0');

    if ($cache !== '' && $kiedy > time() - 3600) {
        return $plany + (json_decode($cache, true) ?: []);
    }

    $st = $db->prepare('SELECT shop, price, COUNT(*) AS ile
                        FROM prefix_obs GROUP BY shop, price
                        HAVING ile >= ?');
    $st->execute([$prog]);

    $wykryte = [];
    foreach ($st->fetchAll() as $w) {
        $wykryte[mb_strtolower($w['shop'], 'UTF-8') . '|' . number_format((float) $w['price'], 2, '.', '')] = (int) $w['ile'];
    }

    lk_meta_set($db, 'plany', json_encode($wykryte, JSON_UNESCAPED_UNICODE));
    lk_meta_set($db, 'plany_ts', (string) time());
    return $plany + $wykryte;
}

function lk_czy_plan(array $plany, string $shop, float $price): bool
{
    return isset($plany[mb_strtolower($shop, 'UTF-8') . '|' . number_format($price, 2, '.', '')]);
}

/**
 * Ile RÓŻNYCH książek miało tę kwotę u tego sklepu.
 * Wartość -1 oznacza wpis z listy ręcznej w konfiguracji.
 */
function lk_plan_obserwacji(array $plany, string $shop, float $price): int
{
    $k = mb_strtolower($shop, 'UTF-8') . '|' . number_format($price, 2, '.', '');
    return (int) ($plany[$k] ?? 0);
}

/** Ile bestsellerów jest w puli do losowania — diagnostyka rotacji. */
function lk_bestsellery_pula(PDO $db): array
{
    $odRoku = (string) ((int) date('Y') - 2);
    $st = $db->prepare('SELECT COUNT(*) FROM books WHERE bestseller = 1 AND priced = 1
                        AND offers > 0 AND min_price IS NOT NULL AND year >= ?');
    $st->execute([$odRoku]);
    $swieze = (int) $st->fetchColumn();

    $wszystkie = (int) $db->query('SELECT COUNT(*) FROM books WHERE bestseller = 1 AND priced = 1
                                   AND offers > 0 AND min_price IS NOT NULL')->fetchColumn();
    return ['swieze' => $swieze, 'wszystkie' => $wszystkie];
}

/** Rozkład kategorii — do zbudowania filtru na realnych danych. */
function lk_kategorie(PDO $db, bool $tylkoBestsellery = true, int $limit = 60): array
{
    $war = $tylkoBestsellery ? 'AND bestseller = 1' : '';
    return $db->query("SELECT category, COUNT(*) AS ile
                       FROM books
                       WHERE priced = 1 AND offers > 0 AND category != '' $war
                       GROUP BY category ORDER BY ile DESC LIMIT $limit")->fetchAll();
}

/**
 * Oznacza wiersz jako duplikat innego tytułu.
 *
 * Zdarza się, gdy pozycja z feedu ma sam tytuł, a BUY.BOX odsyła tytuł
 * z autorem — wynik zapisuje się wtedy pod innym slugiem. Bez oznaczenia
 * wiersz źródłowy zostaje z priced=0 i wraca do kolejki przy każdym
 * przebiegu, mieląc w kółko te same pozycje z cache.
 */
function lk_book_duplikat(PDO $db, int $id, int $kanoniczny): void
{
    $db->prepare('UPDATE books SET priced = 1, indexable = 0, offers = 0,
                  tier = 3, checked_at = ?, source_id = ? WHERE id = ?')
       ->execute([gmdate('Y-m-d H:i:s'), 'dup:' . $kanoniczny, $id]);
}

/** Ile wierszy oznaczono jako duplikaty. */
function lk_duplikaty_licznik(PDO $db): int
{
    return (int) $db->query("SELECT COUNT(*) FROM books WHERE source_id LIKE 'dup:%'")->fetchColumn();
}

/**
 * Diagnostyka kolejki odświeżania.
 *
 * Pokazuje surowe dane wejściowe zapytania z lk_books_due — daty w bazie,
 * próg z konfiguracji i to, ile wierszy przechodzi warunek. Bez tego
 * "kolejka jest pusta" to czarna skrzynka.
 */
function lk_diag_kolejka(PDO $db, array $cfg): array
{
    $d = $cfg['tier_dni'] ?? [0 => 0.042, 1 => 0.7, 2 => 7, 3 => 30];

    $rozklad = $db->query('SELECT tier, COUNT(*) AS ile,
                           MIN(checked_at) AS najstarsza, MAX(checked_at) AS najnowsza
                           FROM books WHERE priced = 1 GROUP BY tier')->fetchAll();

    $terazUtc = gmdate('Y-m-d H:i:s');
    $terazSql = (string) $db->query("SELECT datetime('now')")->fetchColumn();

    /*
     * CAST(? AS REAL) i poziom 0 — obowiązkowo.
     *
     * Bez rzutowania PDO wiąże próg jako TEKST, a SQLite uznaje liczbę
     * za zawsze mniejszą od tekstu, więc warunek nigdy nie jest prawdziwy
     * i diagnostyka pokazywała zero mimo tysięcy zaległych pozycji.
     * Prawdziwe zapytanie crona miało to poprawione już wcześniej —
     * tutaj zostało po staremu i wprowadzało w błąd.
     */
    $test = $db->prepare("SELECT COUNT(*) FROM books WHERE priced = 1 AND (
                            checked_at IS NULL OR
                            julianday('now') - julianday(checked_at) >=
                                CASE tier WHEN 0 THEN CAST(? AS REAL)
                                          WHEN 1 THEN CAST(? AS REAL)
                                          WHEN 2 THEN CAST(? AS REAL)
                                          ELSE CAST(? AS REAL) END)");
    $test->execute([$d[0] ?? 0.042, $d[1], $d[2], $d[3]]);
    $przeszloby = (int) $test->fetchColumn();

    // Próbka: jeden konkretny wiersz i policzona dla niego różnica dni.
    $probka = $db->query("SELECT id, title, tier, checked_at,
                          julianday('now') - julianday(checked_at) AS roznica_dni
                          FROM books WHERE priced = 1 AND checked_at IS NOT NULL
                          ORDER BY checked_at ASC LIMIT 3")->fetchAll();

    return [
        'teraz_php_utc' => $terazUtc,
        'teraz_sqlite'  => $terazSql,
        'progi_dni'     => $d,
        'rozklad_tier'  => $rozklad,
        'przeszloby_warunek' => $przeszloby,
        'probka_najstarszych' => $probka,
    ];
}

/**
 * Diagnostyka odświeżania — fakty z bazy, nie przypuszczenia.
 *
 * Poprzednia zagadka (odswiezanie=0 mimo tysięcy starych wpisów tier=1)
 * nie dała się rozwiązać analizą samego zapytania — ono jest poprawne
 * w izolacji. Ten widok pokazuje rzeczywisty stan tabeli, żeby następny
 * log opierał się na faktach.
 */
function lk_diag_odswiezanie(PDO $db, array $cfg): array
{
    $d = $cfg['tier_dni'] ?? [0 => 0.042, 1 => 0.7, 2 => 7, 3 => 30];

    $rozklad = $db->query("SELECT tier, COUNT(*) AS ile,
                                  MIN(checked_at) AS najstarszy,
                                  MAX(checked_at) AS najnowszy,
                                  SUM(CASE WHEN checked_at IS NULL THEN 1 ELSE 0 END) AS bez_daty
                           FROM books WHERE priced = 1 GROUP BY tier")->fetchAll();

    $st = $db->prepare("SELECT COUNT(*) FROM books WHERE priced = 1 AND (
                            checked_at IS NULL OR
                            julianday('now') - julianday(checked_at) >=
                                CASE tier WHEN 0 THEN CAST(? AS REAL)
                                          WHEN 1 THEN CAST(? AS REAL)
                                          WHEN 2 THEN CAST(? AS REAL)
                                          ELSE CAST(? AS REAL) END)");
    $st->execute([$d[0] ?? 0.042, $d[1], $d[2], $d[3]]);
    $naleznych = (int) $st->fetchColumn();

    // Ten sam warunek, ale liczony w PHP na pobranych wierszach — jeśli
    // wynik różni się od powyższego zapytania SQL, problem jest w silniku
    // SQLite/sterowniku, a nie w naszej logice.
    $probka = $db->query("SELECT id, tier, checked_at,
                                  julianday('now') - julianday(checked_at) AS dni_temu
                           FROM books WHERE priced = 1 AND checked_at IS NOT NULL
                           ORDER BY checked_at ASC LIMIT 5")->fetchAll();

    return ['rozklad' => $rozklad, 'naleznych_teraz' => $naleznych, 'probka_najstarszych' => $probka,
            'progi' => $d, 'teraz_sql' => $db->query("SELECT datetime('now')")->fetchColumn()];
}

/* ---------------- oferty z feedów ---------------- */

/** Zapis jednej oferty. Powtórny import nadpisuje cenę, nie duplikuje. */
function lk_oferta_zapisz(PDO $db, array $o): void
{
    $db->prepare('INSERT INTO oferty
        (isbn, sklep, format, cena, cena_baz, url, tytul, autor, okladka, zrodlo, opis, updated)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
        ON CONFLICT(isbn, sklep, format) DO UPDATE SET
            cena     = excluded.cena,
            cena_baz = excluded.cena_baz,
            url      = excluded.url,
            tytul    = CASE WHEN excluded.tytul   != "" THEN excluded.tytul   ELSE oferty.tytul   END,
            autor    = CASE WHEN excluded.autor   != "" THEN excluded.autor   ELSE oferty.autor   END,
            okladka  = CASE WHEN excluded.okladka != "" THEN excluded.okladka ELSE oferty.okladka END,
            opis     = CASE WHEN LENGTH(excluded.opis) > LENGTH(oferty.opis)
                            THEN excluded.opis ELSE oferty.opis END,
            updated  = excluded.updated')
       ->execute([
           $o['isbn'], $o['sklep'], $o['format'], $o['cena'], $o['cena_baz'] ?? null,
           $o['url'], $o['tytul'], $o['autor'], $o['okladka'], $o['zrodlo'],
           $o['opis'] ?? '',
           gmdate('Y-m-d H:i:s'),
       ]);
}

/** Wszystkie oferty dla danego ISBN-u, pogrupowane po formacie. */
function lk_oferty_dla_isbn(PDO $db, string $isbn): array
{
    $st = $db->prepare('SELECT * FROM oferty WHERE isbn = ? ORDER BY format, cena ASC');
    $st->execute([$isbn]);
    return $st->fetchAll();
}

/** Statystyka: ile ofert z którego źródła i jak świeże. */
function lk_oferty_stan(PDO $db): array
{
    return $db->query('SELECT zrodlo, COUNT(*) AS ile, MAX(updated) AS ostatnio,
                              COUNT(DISTINCT isbn) AS tytulow
                       FROM oferty GROUP BY zrodlo ORDER BY ile DESC')->fetchAll();
}

function lk_oferty_licznik(PDO $db): int
{
    return (int) $db->query('SELECT COUNT(*) FROM oferty')->fetchColumn();
}

/**
 * Uzupełnia brakujących autorów po ISBN-ie.
 *
 * Feed Świata Książki nie zawiera autora w ogóle (ma tylko "Producent",
 * czyli wydawnictwo) — to 184 tys. ofert bez tej informacji. Ale ten sam
 * ISBN występuje zwykle też u Woblinka albo TaniejKsiążki, gdzie autor
 * jest. Przepisujemy go tam, gdzie go brakuje.
 *
 * Zwraca liczbę uzupełnionych wierszy.
 */
function lk_uzupelnij_autorow(PDO $db, int $limit = 100000): int
{
    $sql = "UPDATE oferty
            SET autor = (
                SELECT o2.autor FROM oferty o2
                WHERE o2.isbn = oferty.isbn AND o2.autor != ''
                ORDER BY LENGTH(o2.autor) DESC LIMIT 1
            )
            WHERE autor = ''
              AND rowid IN (
                SELECT rowid FROM oferty WHERE autor = '' LIMIT ?
              )
              AND EXISTS (
                SELECT 1 FROM oferty o3 WHERE o3.isbn = oferty.isbn AND o3.autor != ''
              )";
    $st = $db->prepare($sql);
    $st->execute([$limit]);
    return $st->rowCount();
}

/** To samo dla okładek — nie każdy feed je podaje. */
function lk_uzupelnij_okladki(PDO $db, int $limit = 100000): int
{
    $sql = "UPDATE oferty
            SET okladka = (
                SELECT o2.okladka FROM oferty o2
                WHERE o2.isbn = oferty.isbn AND o2.okladka != '' LIMIT 1
            )
            WHERE okladka = ''
              AND rowid IN (SELECT rowid FROM oferty WHERE okladka = '' LIMIT ?)
              AND EXISTS (
                SELECT 1 FROM oferty o3 WHERE o3.isbn = oferty.isbn AND o3.okladka != ''
              )";
    $st = $db->prepare($sql);
    $st->execute([$limit]);
    return $st->rowCount();
}

/**
 * Klucz utworu: znormalizowany tytuł + nazwisko autora.
 *
 * ISBN identyfikuje WYDANIE, nie utwór — papier, ebook i audiobook mają
 * osobne numery. Żeby pokazać wszystkie trzy formaty na jednej stronie,
 * trzeba je połączyć czymś, co jest wspólne dla wydań.
 */
function lk_utwor_klucz(string $tytul, string $autor): string
{
    $t = mb_strtolower(trim($tytul), 'UTF-8');
    $t = str_replace(['ą','ć','ę','ł','ń','ó','ś','ź','ż'],
                     ['a','c','e','l','n','o','s','z','z'], $t);
    // Podtytuł po kropce bywa różnie zapisywany w różnych sklepach.
    $t = preg_replace('~[^a-z0-9 ]+~', ' ', $t);
    $t = trim(preg_replace('~\s+~', ' ', (string) $t));

    $a = mb_strtolower(trim($autor), 'UTF-8');
    $a = str_replace(['ą','ć','ę','ł','ń','ó','ś','ź','ż'],
                     ['a','c','e','l','n','o','s','z','z'], $a);
    $a = preg_replace('~[^a-z0-9 ]+~', ' ', $a);
    $a = trim(preg_replace('~\s+~', ' ', (string) $a));

    return $t . '|' . $a;
}

/**
 * Wszystkie oferty tego samego UTWORU — po wszystkich wydaniach.
 *
 * Startujemy od jednego ISBN-u, ustalamy z niego tytuł i autora,
 * a potem zbieramy wszystkie oferty pasujące do tego utworu,
 * niezależnie od numeru wydania. Dzięki temu strona pokazuje
 * papier, ebook i audiobook razem.
 */
function lk_oferty_utworu(PDO $db, string $isbn): array
{
    $st = $db->prepare("SELECT tytul, autor FROM oferty
                        WHERE isbn = ? AND tytul != '' LIMIT 1");
    $st->execute([$isbn]);
    $baza = $st->fetch();
    $st->closeCursor();

    if (!$baza) {
        return lk_oferty_dla_isbn($db, $isbn);
    }

    $tytul = (string) $baza['tytul'];
    $autor = (string) $baza['autor'];

    // Autor bywa zapisany różnie ("Mróz Remigiusz" vs "Remigiusz Mróz"),
    // więc dopasowujemy po najdłuższym członie nazwiska.
    $czlony = preg_split('~[\s,]+~', $autor) ?: [];
    usort($czlony, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); });
    $nazwisko = $czlony[0] ?? '';

    if ($nazwisko !== '' && mb_strlen($nazwisko) >= 3) {
        $st = $db->prepare("SELECT * FROM oferty
                            WHERE tytul = ? AND (autor LIKE ? OR autor = '')
                            ORDER BY format, cena ASC");
        $st->execute([$tytul, '%' . $nazwisko . '%']);
    } else {
        $st = $db->prepare('SELECT * FROM oferty WHERE tytul = ? ORDER BY format, cena ASC');
        $st->execute([$tytul]);
    }

    $w = $st->fetchAll();
    return $w ?: lk_oferty_dla_isbn($db, $isbn);
}

/* ---------------- opisy książek ---------------- */

/**
 * Przypisuje opisy z feedów do książek w katalogu.
 *
 * Trójstopniowo, od najpewniejszego dopasowania:
 *   1. po ISBN-ie — jednoznaczne, jeśli książka pochodzi z feedu
 *   2. po tytule i nazwisku autora — pewne przy zgodnym zapisie
 *   3. po samym tytule — ostatnia deska, tylko gdy tytuł jest długi
 *
 * Wynik zapisujemy w tabeli 'opisy', żeby dopasowanie liczyło się raz,
 * a nie przy każdym wyświetleniu strony.
 */
function lk_opisy_przypisz(PDO $db, int $limit = 500, array $cfg = []): array
{
    $stat = ['po_isbn' => 0, 'po_tytule_autorze' => 0, 'po_tytule' => 0, 'bez_opisu' => 0];
    $now  = gmdate('Y-m-d H:i:s');

    $ksiazki = $db->prepare("SELECT b.id, b.isbn, b.title, b.author
                             FROM books b
                             LEFT JOIN opisy o ON o.book_id = b.id
                             WHERE b.offers > 0 AND o.book_id IS NULL
                             LIMIT ?");
    $ksiazki->execute([$limit]);

    $zapisz = $db->prepare('INSERT OR REPLACE INTO opisy (book_id, opis, zrodlo, sposob, updated)
                            VALUES (?,?,?,?,?)');

    $poIsbn = $db->prepare("SELECT opis, zrodlo FROM oferty
                            WHERE isbn = ? AND opis != ''
                            ORDER BY LENGTH(opis) DESC LIMIT 1");
    $poTA   = $db->prepare("SELECT opis, zrodlo FROM oferty
                            WHERE tytul = ? AND autor LIKE ? AND opis != ''
                            ORDER BY LENGTH(opis) DESC LIMIT 1");
    $poT    = $db->prepare("SELECT opis, zrodlo FROM oferty
                            WHERE tytul = ? AND opis != ''
                            ORDER BY LENGTH(opis) DESC LIMIT 1");

    $db->beginTransaction();

    foreach ($ksiazki->fetchAll() as $k) {
        $znaleziony = null;
        $sposob = '';

        if (!empty($k['isbn'])) {
            $poIsbn->execute([$k['isbn']]);
            $w = $poIsbn->fetch();
            $poIsbn->closeCursor();
            if ($w) { $znaleziony = $w; $sposob = 'isbn'; }
        }

        if (!$znaleziony && $k['title'] !== '' && $k['author'] !== '') {
            // Nazwisko: najdłuższy człon, bo kolejność bywa odwrócona.
            $czlony = preg_split('~[\s,]+~', (string) $k['author']) ?: [];
            usort($czlony, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); });
            $nazwisko = $czlony[0] ?? '';
            if (mb_strlen($nazwisko) >= 3) {
                $poTA->execute([$k['title'], '%' . $nazwisko . '%']);
                $w = $poTA->fetch();
                $poTA->closeCursor();
                if ($w) { $znaleziony = $w; $sposob = 'tytul+autor'; }
            }
        }

        /*
         * Dopasowanie po SAMYM tytule jest WYŁĄCZONE.
         *
         * To był jedyny stopień oparty na zgadywaniu — dwie różne książki
         * mogą nosić ten sam tytuł, zwłaszcza wznowienia i tłumaczenia.
         * Błędny opis szkodzi bardziej niż jego brak: użytkownik, który
         * przy jednym tytule zobaczy streszczenie innej książki, traci
         * zaufanie do całej strony.
         *
         * Włączenie: 'opisy_po_tytule' => true w konfiguracji.
         * Próg długości tytułu odcina krótkie nazwy typu "Azyl", "Fiolet".
         */
        if (!$znaleziony && !empty($cfg['opisy_po_tytule'])
            && mb_strlen((string) $k['title'], 'UTF-8') >= (int) ($cfg['opisy_prog_tytulu'] ?? 25)) {
            $poT->execute([$k['title']]);
            $w = $poT->fetch();
            $poT->closeCursor();
            if ($w) { $znaleziony = $w; $sposob = 'tytul'; }
        }

        if ($znaleziony) {
            $zapisz->execute([$k['id'], $znaleziony['opis'], $znaleziony['zrodlo'], $sposob, $now]);
            $klucz = $sposob === 'isbn' ? 'po_isbn'
                   : ($sposob === 'tytul+autor' ? 'po_tytule_autorze' : 'po_tytule');
            $stat[$klucz]++;
        } else {
            $stat['bez_opisu']++;
        }
    }

    $db->commit();
    return $stat;
}

/** Opis dla strony książki. */
function lk_opis_ksiazki(PDO $db, int $bookId): string
{
    $st = $db->prepare('SELECT opis FROM opisy WHERE book_id = ?');
    $st->execute([$bookId]);
    return (string) ($st->fetchColumn() ?: '');
}

function lk_opisy_stan(PDO $db): array
{
    return $db->query("SELECT sposob, COUNT(*) AS ile FROM opisy
                       GROUP BY sposob ORDER BY ile DESC")->fetchAll();
}

/* ---------------- kategorie ---------------- */

/**
 * Rozbija ścieżkę kategorii na człony.
 * "Książki / Fantastyka / Fantasy" -> ['Fantastyka', 'Fantasy']
 *
 * Pierwszy człon ("Książki") pomijamy — jest w każdej ścieżce i nic
 * nie wnosi. Bierzemy najwyżej dwa poziomy, bo trzeci ("Książki dla
 * dzieci / 3-5 / Bajki") rozdrabnia drzewo bez korzyści dla użytkownika.
 */
function lk_kat_czlony(string $sciezka): array
{
    $c = array_values(array_filter(array_map('trim', explode('/', $sciezka))));
    if ($c && mb_strtolower($c[0], 'UTF-8') === 'książki') {
        array_shift($c);
    }

    /*
     * Przedziały wiekowe pomijamy jako poziom drzewa.
     *
     * W gałęzi dziecięcej ścieżka wygląda tak:
     *   Książki dla dzieci / 3-5 / Bajki, wiersze i opowiadania
     * Bez tego wyjątku drugim poziomem zostałoby "3-5" — strona
     * o nazwie "3-5" nic użytkownikowi nie mówi, a gubi gatunek.
     */
    $bezWieku = [];
    foreach ($c as $czlon) {
        if (!preg_match('~^\d{1,2}\s*-\s*\d{1,2}$~', $czlon)) {
            $bezWieku[] = $czlon;
        }
    }

    return array_slice($bezWieku ?: $c, 0, 2);
}

/** Adres kategorii: "Kryminał, sensacja, thriller" -> "kryminal-sensacja-thriller" */
function lk_kat_slug(string $nazwa): string
{
    $s = mb_strtolower(trim($nazwa), 'UTF-8');
    $s = str_replace(['ą','ć','ę','ł','ń','ó','ś','ź','ż'],
                     ['a','c','e','l','n','o','s','z','z'], $s);
    $s = preg_replace('~[^a-z0-9]+~', '-', $s);
    return trim((string) $s, '-');
}

/** Lista działów pierwszego poziomu z liczbą książek. */
function lk_kat_dzialy(PDO $db): array
{
    /*
     * Bufor na godzinę — dla WSZYSTKICH wywołań, nie tylko menu.
     *
     * To zapytanie grupuje 135 tys. wierszy i na produkcji zajmowało
     * 2779 ms. Wołały je: menu na każdej stronie, każda strona kategorii
     * i generowanie mapy strony. Teraz liczy się raz na godzinę,
     * a reszta czyta gotowy wynik.
     */
    static $pamiec = null;
    if ($pamiec !== null) {
        return $pamiec;
    }

    $cache = lk_meta_get($db, 'katdrzewo', '');
    $kiedy = (int) lk_meta_get($db, 'katdrzewo_ts', '0');
    if ($cache !== '' && $kiedy > time() - 3600) {
        $x = json_decode($cache, true);
        if (is_array($x)) {
            $pamiec = $x;
            return $x;
        }
    }

    $w = $db->query("SELECT category, COUNT(*) AS ile FROM books
                     WHERE priced = 1 AND offers > 0 AND category != ''
                     GROUP BY category")->fetchAll();

    $dzialy = [];
    foreach ($w as $r) {
        $c = lk_kat_czlony((string) $r['category']);
        if (!$c) {
            continue;
        }
        $slug = lk_kat_slug($c[0]);
        if (!isset($dzialy[$slug])) {
            $dzialy[$slug] = ['nazwa' => $c[0], 'slug' => $slug, 'ile' => 0, 'pod' => []];
        }
        $dzialy[$slug]['ile'] += (int) $r['ile'];

        if (isset($c[1])) {
            $ps = lk_kat_slug($c[1]);
            if (!isset($dzialy[$slug]['pod'][$ps])) {
                $dzialy[$slug]['pod'][$ps] = ['nazwa' => $c[1], 'slug' => $ps, 'ile' => 0];
            }
            $dzialy[$slug]['pod'][$ps]['ile'] += (int) $r['ile'];
        }
    }

    uasort($dzialy, function ($a, $b) { return $b['ile'] <=> $a['ile']; });
    foreach ($dzialy as $k => $d) {
        uasort($dzialy[$k]['pod'], function ($a, $b) { return $b['ile'] <=> $a['ile']; });
    }

    lk_meta_set($db, 'katdrzewo', json_encode($dzialy, JSON_UNESCAPED_UNICODE));
    lk_meta_set($db, 'katdrzewo_ts', (string) time());
    $pamiec = $dzialy;

    return $dzialy;
}

/** Znajduje dział (i ewentualnie podkategorię) po adresie. */
function lk_kat_znajdz(PDO $db, string $dzialSlug, string $podSlug = ''): ?array
{
    $dzialy = lk_kat_dzialy($db);
    if (!isset($dzialy[$dzialSlug])) {
        return null;
    }
    $d = $dzialy[$dzialSlug];

    if ($podSlug === '') {
        return ['dzial' => $d, 'pod' => null];
    }
    if (!isset($d['pod'][$podSlug])) {
        return null;
    }
    return ['dzial' => $d, 'pod' => $d['pod'][$podSlug]];
}

/**
 * Książki z kategorii, od najtańszych.
 *
 * Dopasowanie po fragmencie ścieżki — nazwa działu i podkategorii
 * występuje w niej dosłownie, więc LIKE wystarczy i nie wymaga
 * przechowywania slugów w bazie.
 */
/**
 * Dostępne sposoby sortowania listy książek.
 *
 * Klucz trafia do adresu, więc musi być krótki i bez polskich znaków.
 * Wartość to fragment zapytania — nie bierzemy niczego od użytkownika
 * wprost, tylko wybieramy z tej listy.
 */
function lk_sortowania(): array
{
    return [
        'polecane' => ['etykieta' => 'Popularne',
                       'sql' => 'wejscia DESC, bestseller DESC, offers DESC'],
        'nowe'     => ['etykieta' => 'Najnowsze',
                       'sql' => 'year DESC, first_seen DESC'],
        'tanie'    => ['etykieta' => 'Najtańsze',
                       'sql' => 'min_price ASC'],
        'promo'    => ['etykieta' => 'Największa oszczędność',
                       /*
                        * Sortujemy po KWOCIE, nie po udziale.
                        *
                        * Przy udziale procentowym lista niemal pokrywała się
                        * z najtańszymi — bo przy książce za 5 zł wystarczy
                        * różnica dwóch złotych, żeby wyszło 40%.
                        *
                        * Kwota wyciąga na wierzch pozycje droższe, gdzie
                        * rozpiętość między księgarniami sięga kilkudziesięciu
                        * złotych. To inna lista niż najtańsze, więc obie mają
                        * sens obok siebie.
                        */
                       'sql' => '(max_price - min_price) DESC, min_price ASC',
                       'warunek' => 'max_price > min_price AND max_price > 0'],
        'ofert'    => ['etykieta' => 'Najwięcej ofert',
                       'sql' => 'offers DESC, min_price ASC'],
    ];
}

/** Sprawdza nazwę sortowania z adresu i zwraca bezpieczną. */
function lk_sortowanie_wybierz(string $co): string
{
    return isset(lk_sortowania()[$co]) ? $co : 'polecane';
}

function lk_kat_ksiazki(PDO $db, string $dzial, string $pod = '',
                        int $limit = 60, int $od = 0, string $sort = 'polecane'): array
{
    $war = "category LIKE ?";
    $arg = ['%' . $dzial . '%'];
    if ($pod !== '') {
        $war .= " AND category LIKE ?";
        $arg[] = '%' . $pod . '%';
    }

    $s = lk_sortowania()[lk_sortowanie_wybierz($sort)];
    if (!empty($s['warunek'])) {
        $war .= ' AND ' . $s['warunek'];
    }

    $st = $db->prepare("SELECT * FROM books
                        WHERE priced = 1 AND offers > 0 AND indexable = 1 AND $war
                        ORDER BY {$s['sql']}
                        LIMIT ? OFFSET ?");
    $st->execute(array_merge($arg, [$limit, $od]));
    return $st->fetchAll();
}

function lk_kat_licznik(PDO $db, string $dzial, string $pod = ''): int
{
    /*
     * Liczba z gotowego, buforowanego drzewa — zamiast COUNT z LIKE,
     * które na produkcji zajmowało 2390 ms. Wzorzec "%tekst%" z gwiazdką
     * na początku nie może skorzystać z indeksu, więc baza i tak
     * przeglądała wszystkie 135 tys. wierszy.
     */
    foreach (lk_kat_dzialy($db) as $d) {
        if ($d['nazwa'] !== $dzial) {
            continue;
        }
        if ($pod === '') {
            return (int) $d['ile'];
        }
        foreach ($d['pod'] as $p) {
            if ($p['nazwa'] === $pod) {
                return (int) $p['ile'];
            }
        }
    }
    return 0;
}

/**
 * Skrócone nazwy działów do paska nawigacji.
 *
 * "Kryminał, sensacja, thriller" zajmuje w pasku tyle co dwie inne
 * pozycje. Na stronie kategorii zostaje pełna nazwa — skracamy tylko
 * etykietę w menu.
 */
function lk_kat_skrot(string $nazwa): string
{
    $skroty = [
        'Kryminał, sensacja, thriller' => 'Kryminał',
        'Literatura faktu, reportaż'   => 'Literatura faktu',
        'Nauki ścisłe, medycyna'       => 'Nauki ścisłe',
        'Literatura obcojęzyczna'      => 'Obcojęzyczne',
        'Literatura obyczajowa'        => 'Obyczajowa',
        'Książki dla dzieci'           => 'Dla dzieci',
        'Książki dla młodzieży'        => 'Dla młodzieży',
        'Podróże i turystyka'          => 'Podróże',
        'Nauki humanistyczne'          => 'Humanistyka',
        'Poezja i dramat'              => 'Poezja',
        'Kultura i sztuka'             => 'Kultura',
        'Ezoteryka i parapsychologia'  => 'Ezoteryka',
        'Lektury i pomoce szkolne'     => 'Lektury',
        'Kuchnia i diety'              => 'Kuchnia',
    ];
    return $skroty[$nazwa] ?? $nazwa;
}

/**
 * Działy do paska w nagłówku — najpopularniejsze, z buforowaniem.
 *
 * lk_kat_dzialy() przelicza całe drzewo z 54 tys. wierszy, a pasek jest
 * na KAŻDEJ stronie. Bez cache byłoby to zapytanie agregujące przy
 * każdym wyświetleniu.
 */
function lk_kat_menu(PDO $db, int $ile = 10): array
{
    $cache = lk_meta_get($db, 'katmenu2', '');
    $kiedy = (int) lk_meta_get($db, 'katmenu2_ts', '0');

    if ($cache !== '' && $kiedy > time() - 3600) {
        $w = json_decode($cache, true);
        if (is_array($w)) {
            return $w;
        }
    }

    // Pełne drzewo z podkategoriami — potrzebne i menu na komputerze,
    // i panelowi na telefonie. Liczone raz na godzinę.
    $menu = [];
    foreach (lk_kat_dzialy($db) as $d) {
        $pod = [];
        foreach (array_slice($d['pod'], 0, 12, true) as $p) {
            $pod[] = ['slug' => $p['slug'], 'nazwa' => $p['nazwa'], 'ile' => (int) $p['ile']];
        }
        $menu[] = [
            'slug'   => $d['slug'],
            'nazwa'  => $d['nazwa'],
            'skrot'  => lk_kat_skrot($d['nazwa']),
            'ile'    => (int) $d['ile'],
            'pod'    => $pod,
        ];
    }

    lk_meta_set($db, 'katmenu2', json_encode($menu, JSON_UNESCAPED_UNICODE));
    lk_meta_set($db, 'katmenu2_ts', (string) time());
    return $menu;
}

/**
 * Uzupełnia brakujące okładki w katalogu z tabeli ofert.
 *
 * BUY.BOX nie zawsze zwraca obrazek — książka wyceniona w takim momencie
 * zostawała z pustą kolumną cover i na półce pokazywała szare tło, mimo
 * że po wejściu na jej stronę okładka się pojawiała (bo tam pochodzi
 * ze świeżej odpowiedzi API).
 *
 * Feedy sklepowe mają okładki niemal zawsze, więc bierzemy je stamtąd —
 * po ISBN-ie, a gdy go brak, po tytule i nazwisku autora.
 */
function lk_uzupelnij_okladki_katalogu(PDO $db, int $limit = 500): array
{
    $stat = ['po_isbn' => 0, 'po_tytule' => 0, 'bez' => 0];

    $braki = $db->prepare("SELECT id, isbn, title, author FROM books
                           WHERE offers > 0 AND (cover IS NULL OR cover = '')
                           LIMIT ?");
    $braki->execute([$limit]);

    $poIsbn = $db->prepare("SELECT okladka FROM oferty
                            WHERE isbn = ? AND okladka != '' LIMIT 1");
    $poTyt  = $db->prepare("SELECT okladka FROM oferty
                            WHERE tytul = ? AND autor LIKE ? AND okladka != '' LIMIT 1");
    $zapisz = $db->prepare('UPDATE books SET cover = ? WHERE id = ?');

    $db->beginTransaction();

    foreach ($braki->fetchAll() as $b) {
        $url = '';

        if (!empty($b['isbn'])) {
            $poIsbn->execute([$b['isbn']]);
            $url = (string) ($poIsbn->fetchColumn() ?: '');
            if ($url !== '') { $stat['po_isbn']++; }
        }

        if ($url === '' && $b['title'] !== '' && $b['author'] !== '') {
            $czlony = preg_split('~[\s,]+~', (string) $b['author']) ?: [];
            usort($czlony, function ($x, $y) { return mb_strlen($y) <=> mb_strlen($x); });
            $nazwisko = $czlony[0] ?? '';
            if (mb_strlen($nazwisko) >= 3) {
                $poTyt->execute([$b['title'], '%' . $nazwisko . '%']);
                $url = (string) ($poTyt->fetchColumn() ?: '');
                if ($url !== '') { $stat['po_tytule']++; }
            }
        }

        if ($url !== '') {
            $zapisz->execute([$url, $b['id']]);
        } else {
            $stat['bez']++;
        }
    }

    $db->commit();
    return $stat;
}

/**
 * Naprawa powtarzających się okładek.
 *
 * BUY.BOX szuka po tytule i autorze, więc przy seriach zwraca okładkę
 * innego tomu — piętnaście tomów Fairy Tail dostawało jeden obrazek.
 * W tabeli 'oferty' okładka jest przypisana do konkretnego ISBN-u,
 * więc tam każdy tom ma własną.
 *
 * Podmieniamy tylko wtedy, gdy feed faktycznie daje INNY adres —
 * inaczej niepotrzebnie unieważnialibyśmy zapisane pliki okładek.
 */
function lk_napraw_okladki(PDO $db, int $limit = 500): array
{
    $stat = ['sprawdzonych' => 0, 'poprawionych' => 0, 'brak_w_feedach' => 0, 'taka_sama' => 0];

    // Książki dzielące okładkę z inną, mające ISBN.
    $lista = $db->prepare("SELECT b.id, b.isbn, b.cover, b.title FROM books b
                           WHERE b.offers > 0 AND b.cover != '' AND b.isbn != ''
                             AND b.cover IN (SELECT cover FROM books
                                             WHERE offers > 0 AND cover != ''
                                             GROUP BY cover HAVING COUNT(*) > 1)
                           LIMIT ?");
    $lista->execute([$limit]);

    $zFeedu = $db->prepare("SELECT okladka FROM oferty
                            WHERE isbn = ? AND okladka != ''
                            ORDER BY LENGTH(okladka) DESC LIMIT 1");
    $zapisz = $db->prepare('UPDATE books SET cover = ? WHERE id = ?');

    $db->beginTransaction();

    foreach ($lista->fetchAll() as $b) {
        $stat['sprawdzonych']++;

        $zFeedu->execute([$b['isbn']]);
        $nowa = (string) ($zFeedu->fetchColumn() ?: '');

        if ($nowa === '') {
            $stat['brak_w_feedach']++;
            continue;
        }
        if ($nowa === $b['cover']) {
            $stat['taka_sama']++;
            continue;
        }

        $zapisz->execute([$nowa, $b['id']]);
        $stat['poprawionych']++;
    }

    $db->commit();
    return $stat;
}

/**
 * Odnotowuje wejście użytkownika na stronę książki.
 *
 * Wywoływane TYLKO przy wyświetleniu strony człowiekowi — nie przez
 * crona i nie przez roboty. Dzięki temu wiadomo, które tytuły są
 * naprawdę oglądane, a które leżą w katalogu bez ruchu.
 */
function lk_book_wejscie(PDO $db, int $id): void
{
    $db->prepare('UPDATE books SET wejscia = wejscia + 1, ostatnie_wejscie = ? WHERE id = ?')
       ->execute([gmdate('Y-m-d H:i:s'), $id]);
}

/** Najczęściej odwiedzane książki — pula do utrzymywania w cache. */
function lk_books_popularne(PDO $db, int $limit = 3000): array
{
    $st = $db->prepare("SELECT * FROM books
                        WHERE priced = 1 AND offers > 0 AND wejscia > 0
                        ORDER BY wejscia DESC, ostatnie_wejscie DESC
                        LIMIT ?");
    $st->execute([$limit]);
    return $st->fetchAll();
}

/** Rozkład wejść — do oceny, ile realnie trzeba odświeżać. */
function lk_wejscia_rozklad(PDO $db): array
{
    $w = ['razem' => (int) $db->query('SELECT COUNT(*) FROM books WHERE priced = 1')->fetchColumn()];
    foreach ([1, 2, 5, 10, 25] as $prog) {
        $st = $db->prepare('SELECT COUNT(*) FROM books WHERE priced = 1 AND wejscia >= ?');
        $st->execute([$prog]);
        $w['od_' . $prog] = (int) $st->fetchColumn();
    }
    $w['suma_wejsc'] = (int) $db->query('SELECT COALESCE(SUM(wejscia),0) FROM books')->fetchColumn();
    return $w;
}

/* ---------------- promocje ---------------- */

/**
 * Książki, które realnie potaniały.
 *
 * KLUCZOWE: porównujemy cenę W TYM SAMYM SKLEPIE, nie najniższą
 * z całości. Inaczej dołożenie tańszej oferty wygląda jak obniżka —
 * przy rosnącym katalogu dawało to absurdy w rodzaju "-94%", gdzie
 * żaden sklep ceny nie zmienił.
 *
 * Progi odsiewają resztę artefaktów:
 *   - spadek powyżej 70% jest podejrzany (zwykle błąd danych)
 *   - poniżej 5% i 2 zł nie jest wart pokazywania
 */
/**
 * Prawdziwe obniżki cen.
 *
 * Kluczowy warunek: książka musi być OBSERWOWANA od kilku dni.
 * Bez niego 97% wyników to artefakt — pozycja wchodzi do katalogu
 * z ceną jednego sklepu, dochodzą kolejne, cena "spada". To nie
 * obniżka, tylko lepsze rozpoznanie oferty.
 *
 * Sprawdzone na danych: bez warunków 4179 pozycji, przy pięciu dniach
 * obserwacji zostaje 111. Te 111 to obniżki, które da się obronić.
 *
 * CAST przy każdym progu jest OBOWIĄZKOWY — PDO wiąże liczby jako tekst,
 * a SQLite uznaje liczbę za zawsze mniejszą od tekstu, więc bez rzutowania
 * warunek jest zawsze fałszywy i lista wychodzi pusta.
 */
function lk_promocje(PDO $db, int $limit = 60, int $od = 0, array $cfg = [],
                     string $format = '', string $kat = ''): array
{
    $minProc = (float) ($cfg['promo_min_proc'] ?? 5);
    $maxProc = (float) ($cfg['promo_max_proc'] ?? 80);
    $minZl   = (float) ($cfg['promo_min_zl'] ?? 2);
    $minDni  = (int)   ($cfg['promo_min_dni'] ?? 5);
    $okno    = (int)   ($cfg['promo_dni'] ?? 7);

    $dzis    = (string) $db->query('SELECT MAX(day) FROM prices')->fetchColumn();
    if ($dzis === '') { return []; }
    $odKiedy = gmdate('Y-m-d', strtotime($dzis) - $okno * 86400);

    /*
     * Filtry: format i kategoria.
     *
     * Wstawiane do zapytania dopiero po sprawdzeniu z listy dozwolonych —
     * nic nie trafia tam wprost od użytkownika.
     */
    $warFmt = '';
    if (in_array($format, ['paper', 'ebook', 'audiobook', 'used'], true)) {
        $warFmt = ' AND t.format = ' . $db->quote($format);
    }

    $warKat = '';
    if ($kat !== '') {
        $warKat = ' AND b.category LIKE ' . $db->quote('%' . $kat . '%');
    }

    $st = $db->prepare("
    WITH teraz AS (
        SELECT book_id, format, min_price AS cena, shop
        FROM prices WHERE day = :dzis1
    ),
    wczesniej AS (
        SELECT book_id, format,
               MIN(min_price) AS bylo,
               COUNT(DISTINCT day) AS dni
        FROM prices
        WHERE day >= :odkiedy AND day < :dzis2
        GROUP BY book_id, format
    )
    SELECT b.*, t.cena AS promo_cena, t.format AS promo_format,
           t.shop AS promo_shop, w.bylo AS promo_bylo, w.dni AS promo_dni,
           (w.bylo - t.cena) AS promo_roznica,
           ((w.bylo - t.cena) / w.bylo * 100) AS promo_proc
    FROM teraz t
    JOIN wczesniej w ON w.book_id = t.book_id AND w.format = t.format
    JOIN books b ON b.id = t.book_id
    WHERE b.priced = 1 AND b.offers > 0 AND b.indexable = 1
      AND w.dni >= CAST(:mindni AS INTEGER)
      AND t.cena > 0 AND w.bylo > t.cena
      AND (w.bylo - t.cena) >= CAST(:minzl AS REAL)
      AND ((w.bylo - t.cena) / w.bylo * 100) >= CAST(:minproc AS REAL)
      AND ((w.bylo - t.cena) / w.bylo * 100) <= CAST(:maxproc AS REAL)
      $warFmt $warKat
    ORDER BY promo_roznica DESC
    LIMIT :lim OFFSET :od");

    $st->execute([
        ':dzis1'   => $dzis,
        ':dzis2'   => $dzis,
        ':odkiedy' => $odKiedy,
        ':mindni'  => $minDni,
        ':minzl'   => $minZl,
        ':minproc' => $minProc,
        ':maxproc' => $maxProc,
        ':lim'     => $limit,
        ':od'      => $od,
    ]);

    $w = $st->fetchAll();
    $st->closeCursor();
    return $w;
}

function lk_promocje_licznik(PDO $db, array $cfg = [],
                             string $format = '', string $kat = ''): int
{
    $minProc = (float) ($cfg['promo_min_proc'] ?? 5);
    $maxProc = (float) ($cfg['promo_max_proc'] ?? 80);
    $minZl   = (float) ($cfg['promo_min_zl'] ?? 2);
    $minDni  = (int)   ($cfg['promo_min_dni'] ?? 5);
    $okno    = (int)   ($cfg['promo_dni'] ?? 7);

    $dzis = (string) $db->query('SELECT MAX(day) FROM prices')->fetchColumn();
    if ($dzis === '') { return 0; }
    $odKiedy = gmdate('Y-m-d', strtotime($dzis) - $okno * 86400);

    $warFmt = '';
    if (in_array($format, ['paper', 'ebook', 'audiobook', 'used'], true)) {
        $warFmt = ' AND t.format = ' . $db->quote($format);
    }
    $warKat = $kat !== '' ? ' AND b.category LIKE ' . $db->quote('%' . $kat . '%') : '';

    $st = $db->prepare("
    WITH teraz AS (
        SELECT book_id, format, min_price AS cena FROM prices WHERE day = :dzis1
    ),
    wczesniej AS (
        SELECT book_id, format, MIN(min_price) AS bylo, COUNT(DISTINCT day) AS dni
        FROM prices WHERE day >= :odkiedy AND day < :dzis2
        GROUP BY book_id, format
    )
    SELECT COUNT(*) FROM teraz t
    JOIN wczesniej w ON w.book_id = t.book_id AND w.format = t.format
    JOIN books b ON b.id = t.book_id
    WHERE b.priced = 1 AND b.offers > 0 AND b.indexable = 1
      AND w.dni >= CAST(:mindni AS INTEGER)
      AND t.cena > 0 AND w.bylo > t.cena
      AND (w.bylo - t.cena) >= CAST(:minzl AS REAL)
      AND ((w.bylo - t.cena) / w.bylo * 100) >= CAST(:minproc AS REAL)
      AND ((w.bylo - t.cena) / w.bylo * 100) <= CAST(:maxproc AS REAL)
      $warFmt $warKat");

    $st->execute([
        ':dzis1' => $dzis, ':dzis2' => $dzis, ':odkiedy' => $odKiedy,
        ':mindni' => $minDni, ':minzl' => $minZl,
        ':minproc' => $minProc, ':maxproc' => $maxProc,
    ]);

    $n = (int) $st->fetchColumn();
    $st->closeCursor();
    return $n;
}

/* ---------------- autorzy ---------------- */

/** Usuwa polskie znaki diakrytyczne — do kluczy i adresów. */
function lk_bez_ogonkow(string $t): string
{
    return str_replace(
        ['ą','ć','ę','ł','ń','ó','ś','ź','ż','Ą','Ć','Ę','Ł','Ń','Ó','Ś','Ź','Ż'],
        ['a','c','e','l','n','o','s','z','z','a','c','e','l','n','o','s','z','z'],
        $t
    );
}

/**
 * Rozbija pole autora na osobne osoby.
 *
 * W bazie bywa "Ewa Mysłowska-Marczuk, Paweł E. Janas, Katarzyna Kazimierczak"
 * albo autorzy rozdzieleni pionową kreską (tak podaje Woblink).
 *
 * Przecinek dzieli tylko wtedy, gdy po nim stoi wielka litera — inaczej
 * "Sullivan, Michael" rozpadłoby się na dwie osoby zamiast jednej.
 */
function lk_autor_rozbij(string $pole): array
{
    $pole = trim($pole);
    if ($pole === '') {
        return [];
    }

    $czesci = preg_split('~[|;]|,(?=\s*\p{Lu})~u', $pole) ?: [$pole];
    $czesci = array_values(array_filter(array_map('trim', $czesci), function ($x) {
        return $x !== '';
    }));

    return $czesci ?: [$pole];
}

/**
 * Klucz porównawczy autora.
 *
 * Człony nazwiska posortowane alfabetycznie, bez ogonków i wielkości
 * liter — dzięki temu "Backman Fredrik" i "Fredrik Backman" dają ten
 * sam klucz. W bazie ten sam autor występuje w obu postaciach i bez
 * tego lista pokazywałaby go dwa razy w różnych miejscach alfabetu.
 */
function lk_autor_klucz(string $autor): string
{
    $a = mb_strtolower(lk_bez_ogonkow(trim($autor)), 'UTF-8');
    $a = preg_replace('~[^a-z0-9\s-]~', ' ', $a);

    $czlony = array_filter(preg_split('~\s+~', (string) $a) ?: [], function ($x) {
        return mb_strlen($x) > 1;   // inicjały pomijamy — "J." nie odróżnia osób
    });

    sort($czlony);
    return implode(' ', $czlony);
}

/** Adres autora: "Remigiusz Mróz" -> "remigiusz-mroz" */
function lk_autor_slug(string $autor): string
{
    $s = mb_strtolower(lk_bez_ogonkow(trim($autor)), 'UTF-8');
    $s = preg_replace('~[^a-z0-9]+~', '-', $s);
    return trim((string) $s, '-');
}

/**
 * Czy ten wpis to w ogóle autor?
 *
 * "Praca zbiorowa" i jej warianty to ponad 11 tys. książek — jedna
 * dziesiąta katalogu przypisana do nieistniejącej osoby. Wydawnictwa
 * też trafiają do tego pola.
 */
function lk_autor_odrzucic(string $autor): bool
{
    $a = trim($autor);
    if (mb_strlen($a, 'UTF-8') < 3) {
        return true;
    }

    $n = mb_strtolower(lk_bez_ogonkow($a), 'UTF-8');
    $n = trim(preg_replace('~[^a-z0-9\s]~', ' ', $n) ?: '');
    $n = trim(preg_replace('~\s+~', ' ', $n) ?: '');

    $zbiorowe = [
        'praca zbiorowa', 'zbiorowa praca', 'opracowanie zbiorowe',
        'zbiorowe opracowanie', 'praca zbiorowe', 'opracowanie',
        'zbiorowa', 'nieznany', 'autor nieznany', 'brak', 'brak danych',
        'redakcja', 'red', 'oprac',
    ];
    if (in_array($n, $zbiorowe, true)) {
        return true;
    }

    // Wydawnictwa i firmy w polu autora.
    if (preg_match('~^(wydawnictwo|wyd\b|lingea|edipresse|olesiejuk|greg\b|sbm\b|arti\b)~i', $a)) {
        return true;
    }

    // Sam ciąg cyfr albo znaków.
    if (!preg_match('~\p{L}{2,}~u', $a)) {
        return true;
    }

    /*
     * Śmieci widoczne na liście po pierwszej budowie indeksu:
     * "ma2", "M.Wilga", "Hennessey Iain A m" — urwane fragmenty
     * i wpisy z cyframi w środku nazwiska.
     */
    if (preg_match('~\d~', $a) && !preg_match('~\b(I{1,3}|IV|VI{0,3}|IX|XI{0,2})\b~', $a)) {
        return true;   // cyfra w nazwisku, poza numeracją rzymską
    }

    // Pojedyncze litery na końcu: "Hennessey Iain A m"
    $czlony = preg_split('~\s+~', $a) ?: [];
    $krotkie = 0;
    foreach ($czlony as $c) {
        if (mb_strlen(trim($c, '.'), 'UTF-8') <= 1) { $krotkie++; }
    }
    if (count($czlony) > 2 && $krotkie >= 2) {
        return true;
    }

    return false;
}

/**
 * Przebudowuje indeks autorów z pola 'author' w tabeli books.
 *
 * Działa porcjami, bo przy 112 tys. książek jeden przebieg nie zmieści
 * się w limicie czasu. Postępy zapamiętane w meta.
 *
 * Wybór postaci wyświetlanej: najczęstsza wśród wariantów. Jeśli
 * "Fredrik Backman" występuje przy 12 książkach, a "Backman Fredrik"
 * przy 3 — pokazujemy pierwszą.
 */
/**
 * Ponawia zapis, gdy baza jest chwilowo zajęta.
 *
 * SQLite pozwala pisać jednemu procesowi naraz, a przy porównywarce
 * piszą wszyscy: cron odświeża ceny, każde wejście na stronę książki
 * zapisuje oferty. Ustawiony czas oczekiwania nie zawsze wystarcza,
 * bo przy przejściu z odczytu na zapis SQLite potrafi poddać się od razu.
 *
 * Kilka prób z rosnącą przerwą rozwiązuje to w praktyce.
 */
function lk_ponow(callable $co, int $proby = 6)
{
    $ostatni = null;
    for ($i = 0; $i < $proby; $i++) {
        try {
            return $co();
        } catch (Throwable $e) {
            $ostatni = $e;
            if (stripos($e->getMessage(), 'locked') === false
                && stripos($e->getMessage(), 'busy') === false) {
                throw $e;   // inny błąd — nie ma sensu ponawiać
            }
            usleep((int) (200000 * pow(1.8, $i)));   // 0,2 s → 3,8 s
        }
    }
    throw $ostatni;
}

function lk_autorzy_przebuduj(PDO $db, int $limit = 5000, bool $odNowa = false): array
{
    if ($odNowa) {
        $db->exec('DELETE FROM autorzy');
        $db->exec('DELETE FROM ksiazka_autor');
        lk_meta_set($db, 'autorzy_pos', '0');
    }

    $od = (int) lk_meta_get($db, 'autorzy_pos', '0');

    $st = $db->prepare("SELECT id, author FROM books
                        WHERE priced = 1 AND offers > 0 AND author != ''
                          AND id > ?
                        ORDER BY id LIMIT ?");
    $st->execute([$od, $limit]);
    $ksiazki = $st->fetchAll();

    if (!$ksiazki) {
        lk_meta_set($db, 'autorzy_pos', '0');
        return ['koniec' => true, 'przetworzonych' => 0, 'powiazan' => 0, 'odrzuconych' => 0];
    }

    // Zliczamy warianty zapisu, żeby wybrać najczęstszy do wyświetlania.
    $warianty = [];
    $powiazania = [];
    $odrzuconych = 0;
    $ostatni = $od;

    foreach ($ksiazki as $k) {
        $ostatni = (int) $k['id'];
        foreach (lk_autor_rozbij((string) $k['author']) as $a) {
            if (lk_autor_odrzucic($a)) {
                $odrzuconych++;
                continue;
            }
            $klucz = lk_autor_klucz($a);
            if ($klucz === '') {
                $odrzuconych++;
                continue;
            }
            $warianty[$klucz][$a] = ($warianty[$klucz][$a] ?? 0) + 1;
            $powiazania[] = [(int) $k['id'], $klucz];
        }
    }

    /*
     * Cała transakcja w ponawianiu.
     *
     * Gdy w trakcie zapisu ktoś wejdzie na stronę książki, jego zapis
     * zablokuje naszą transakcję. Wycofujemy ją i próbujemy od nowa
     * po chwili — dane są w pamięci, więc powtórka nic nie kosztuje.
     */
    $db->beginTransaction();

    $wstawA = $db->prepare('INSERT INTO autorzy (klucz, nazwa, slug, litera, nazwisko, ksiazek)
                            VALUES (?,?,?,?,?,0)
                            ON CONFLICT(klucz) DO NOTHING');

    // Adres musi być niepowtarzalny — dwie różne osoby mogą dać ten sam
    // zapis po usunięciu znaków diakrytycznych (np. "Łąka" i "Laka").
    $zajety = $db->prepare('SELECT klucz FROM autorzy WHERE slug = ? LIMIT 1');
    $wstawP = $db->prepare('INSERT OR IGNORE INTO ksiazka_autor (book_id, klucz) VALUES (?,?)');

    foreach ($warianty as $klucz => $formy) {
        arsort($formy);
        // Postać ujednolicona — inaczej adres byłby raz /autor/king-stephen,
        // raz /autor/ernest-bledowski, zależnie od tego, który wariant
        // zapisu przeważał w danych.
        $nazwa    = lk_autor_kanoniczna(
                        lk_autor_wielkosc((string) array_key_first($formy)));
        $slug     = lk_autor_slug($nazwa);

        // Litera i porządek alfabetyczny z NAZWISKA — "Remigiusz Mróz"
        // ma stać pod M, nie pod R.
        $nazwisko = lk_autor_nazwisko($nazwa);
        $litera   = mb_strtoupper(mb_substr(lk_bez_ogonkow($nazwisko), 0, 1, 'UTF-8'), 'UTF-8');
        if (!preg_match('~^[A-Z]$~', $litera)) {
            $litera = '#';   // cyfry i znaki obce do jednego worka
        }
        // Jeśli adres jest już zajęty przez INNEGO autora, dokładamy
        // rozróżnik. Bez tego jeden z nich byłby niedostępny.
        /*
         * closeCursor OBOWIĄZKOWO.
         *
         * fetchColumn pobiera jedną wartość, ale nie zamyka zapytania.
         * PDO trzyma wtedy otwarty odczyt, a kolejny zapis w tej samej
         * transakcji kończy się błędem "database is locked" — mimo że
         * nikt inny nie pisze. Blokujemy sami siebie.
         */
        $zajety->execute([$slug]);
        $kto = $zajety->fetchColumn();
        $zajety->closeCursor();

        if ($kto !== false && $kto !== $klucz) {
            $slug .= '-' . substr(md5($klucz), 0, 4);
        }

        $wstawA->execute([$klucz, $nazwa, $slug, $litera,
                          mb_strtolower(lk_bez_ogonkow($nazwisko), 'UTF-8')]);
    }

    foreach ($powiazania as [$id, $klucz]) {
        $wstawP->execute([$id, $klucz]);
    }

    $db->commit();
    lk_meta_set($db, 'autorzy_pos', (string) $ostatni);

    return [
        'koniec'         => count($ksiazki) < $limit,
        'przetworzonych' => count($ksiazki),
        'powiazan'       => count($powiazania),
        'odrzuconych'    => $odrzuconych,
        'pozycja'        => $ostatni,
    ];
}

/** Przelicza liczbę książek przy każdym autorze. */
function lk_autorzy_przelicz(PDO $db): int
{
    $db->exec("UPDATE autorzy SET ksiazek = (
                 SELECT COUNT(*) FROM ksiazka_autor ka WHERE ka.klucz = autorzy.klucz)");
    $db->exec("DELETE FROM autorzy WHERE ksiazek = 0");
    return (int) $db->query('SELECT COUNT(*) FROM autorzy')->fetchColumn();
}

/** Autorzy na daną literę, od najpłodniejszych. */
function lk_autorzy_litera(PDO $db, string $litera, int $limit = 200, int $od = 0): array
{
    // Alfabetycznie PO NAZWISKU, nie po całej nazwie.
    $st = $db->prepare('SELECT * FROM autorzy WHERE litera = ?
                        ORDER BY nazwisko ASC, nazwa ASC LIMIT ? OFFSET ?');
    $st->execute([$litera, $limit, $od]);
    return $st->fetchAll();
}

/** Litery z liczbą autorów — do nawigacji alfabetycznej. */
function lk_autorzy_litery(PDO $db): array
{
    $cache = lk_meta_get($db, 'autlitery', '');
    $kiedy = (int) lk_meta_get($db, 'autlitery_ts', '0');
    if ($cache !== '' && $kiedy > time() - 3600) {
        $x = json_decode($cache, true);
        if (is_array($x)) { return $x; }
    }

    $w = $db->query('SELECT litera, COUNT(*) AS ile FROM autorzy
                     GROUP BY litera ORDER BY litera')->fetchAll();

    lk_meta_set($db, 'autlitery', json_encode($w, JSON_UNESCAPED_UNICODE));
    lk_meta_set($db, 'autlitery_ts', (string) time());
    return $w;
}

function lk_autor_po_slug(PDO $db, string $slug): ?array
{
    $st = $db->prepare('SELECT * FROM autorzy WHERE slug = ? LIMIT 1');
    $st->execute([$slug]);
    $w = $st->fetch();
    $st->closeCursor();
    return $w ?: null;
}

/** Książki danego autora. */
function lk_autor_ksiazki(PDO $db, string $klucz, int $limit = 60, int $od = 0): array
{
    $st = $db->prepare('SELECT b.* FROM books b
                        JOIN ksiazka_autor ka ON ka.book_id = b.id
                        WHERE ka.klucz = ? AND b.offers > 0 AND b.indexable = 1
                        ORDER BY b.bestseller DESC, b.min_price ASC
                        LIMIT ? OFFSET ?');
    $st->execute([$klucz, $limit, $od]);
    return $st->fetchAll();
}

/**
 * Wyciąga nazwisko z pełnego zapisu autora.
 *
 * Potrzebne do porządkowania alfabetycznego — "Remigiusz Mróz" ma
 * stać pod M, nie pod R. W bazie ten sam autor bywa zapisany w obu
 * kolejnościach, więc nie da się po prostu wziąć ostatniego członu.
 *
 * Trzy reguły, od najpewniejszej:
 *   1. końcówka charakterystyczna dla nazwiska (-ski, -cka, -owicz…)
 *   2. znane imię na jednej z pozycji — nazwiskiem jest ta druga
 *   3. gdy nic nie pasuje: ostatni człon, bo zapis "imię nazwisko"
 *      jest w feedach częstszy
 *
 * Sprawdzone na 24 prawdziwych zapisach z bazy, w obu kolejnościach.
 */
function lk_autor_nazwisko(string $pelne): string
{
    static $imiona = null;
    if ($imiona === null) {
        $imiona = array_flip(preg_split('~\s+~', trim('
anna maria katarzyna małgorzata agnieszka barbara ewa krystyna elżbieta
magdalena joanna aleksandra monika jadwiga danuta irena zofia janina teresa
halina beata marta dorota marzena bożena alicja iwona justyna paulina karolina
natalia weronika sylwia kamila patrycja emilia julia zuzanna maja urszula wanda
helena stanisława władysława czesława genowefa lucyna renata dominika klaudia
piotr krzysztof andrzej jan stanisław tomasz paweł józef marcin marek michał
grzegorz jerzy tadeusz adam łukasz zbigniew ryszard dariusz henryk mariusz
wojciech robert kazimierz mateusz rafał jacek jakub artur bartosz maciej
sebastian damian kamil hubert filip oskar antoni leszek eryk greg remigiusz
juliusz julian bogusław bogumił witold wiktor władysław czesław mirosław
sławomir radosław przemysław bartłomiej konrad norbert cezary emil ignacy
ernest jarosław agata artiom paulette
stephen michael john james david william richard thomas charles daniel george
fredrik yuta miranda samantha rachel tessa ruth matthew joe alan tom oliver
adriano francesco susana carolyn honor katie shannon adele lucinda danielle
sam andrew jamie stan philip elizabeth harper peter paul mark anna sarah')) ?: []);
    }

    $czlony = preg_split('~\s+~', trim($pelne)) ?: [];

    // Inicjały odrzucamy — "J." ani "S.K." nie są nazwiskiem.
    $czlony = array_values(array_filter($czlony, function ($c) {
        $bez = str_replace('.', '', $c);
        return !(mb_strlen($bez, 'UTF-8') <= 3 && strpos($c, '.') !== false);
    }));

    if (!$czlony) {
        return trim($pelne);
    }
    if (count($czlony) === 1) {
        return $czlony[0];
    }

    // 1. Końcówka typowa dla nazwiska — najpewniejszy sygnał.
    foreach ($czlony as $c) {
        if (preg_match('~(ski|cki|dzki|ska|cka|dzka|owicz|ewicz|czyk|owa|ówna|iński|yński|ińska|yńska)$~ui',
                       trim($c, '.,'))) {
            return $c;
        }
    }

    // 2. Znane imię na jednej z pozycji.
    $pierwszy = mb_strtolower(trim($czlony[0], '.,'), 'UTF-8');
    $ostatni  = mb_strtolower(trim($czlony[count($czlony) - 1], '.,'), 'UTF-8');
    $pIm = isset($imiona[$pierwszy]);
    $oIm = isset($imiona[$ostatni]);

    if ($pIm && !$oIm) {
        return $czlony[count($czlony) - 1];
    }
    if ($oIm && !$pIm) {
        return $czlony[0];
    }

    // 3. Domyślnie ostatni człon.
    return $czlony[count($czlony) - 1];
}


/**
 * Ujednolica zapis autora do postaci "Imię Nazwisko".
 *
 * W bazie ten sam autor bywa zapisany w obu kolejnościach, a do indeksu
 * trafiał wariant najczęstszy — stąd adresy raz /autor/king-stephen,
 * raz /autor/ernest-bledowski. Tutaj wymuszamy jedną postać, żeby
 * adresy i nazwy wyświetlane były przewidywalne.
 *
 * Kolejność "imię nazwisko" wybrana świadomie: tak brzmi naturalnie
 * na stronie autora i w wynikach wyszukiwania. Lista alfabetyczna
 * odwraca to osobno, przez lk_autor_lista_nazwa().
 */
function lk_autor_kanoniczna(string $pelna): string
{
    $pelna = trim(preg_replace('~\s+~u', ' ', $pelna) ?? '');
    if ($pelna === '') {
        return '';
    }

    $nazwisko = lk_autor_nazwisko($pelna);
    if ($nazwisko === '' || $nazwisko === $pelna) {
        return $pelna;
    }

    // Reszta członów w kolejności, w jakiej wystąpiły, bez nazwiska.
    $czlony = preg_split('~\s+~u', $pelna) ?: [];
    $reszta = [];
    $usunieto = false;
    foreach ($czlony as $c) {
        if (!$usunieto && $c === $nazwisko) {
            $usunieto = true;
            continue;
        }
        $reszta[] = $c;
    }

    if (!$reszta) {
        return $nazwisko;
    }

    return implode(' ', $reszta) . ' ' . $nazwisko;
}

/** Ilu autorów na daną literę — do stronicowania. */
function lk_autorzy_litera_ile(PDO $db, string $litera): int
{
    $st = $db->prepare('SELECT COUNT(*) FROM autorzy WHERE litera = ?');
    $st->execute([$litera]);
    return (int) $st->fetchColumn();
}

/**
 * Poprawia wielkość liter w nazwisku.
 *
 * Sklepy wpisują autorów jak popadnie — "PODGÓRSKA ANNA", "wilenska
 * agnieszka". Do indeksu trafiał wariant najczęstszy, więc gdy sklep
 * z 243 książkami krzyczał wielkimi literami, tak zostawało na liście.
 *
 * Poprawiamy tylko wtedy, gdy zapis jest ewidentnie zepsuty — same
 * wielkie albo same małe litery. Formy mieszane zostawiamy w spokoju,
 * bo tam bywa celowo: "MacDonald", "van Gogh", "O'Brien".
 */
function lk_autor_wielkosc(string $nazwa): string
{
    $n = trim($nazwa);
    if ($n === '') {
        return $n;
    }

    $litery = preg_replace('~[^\p{L}]~u', '', $n) ?? '';
    if ($litery === '') {
        return $n;
    }

    $wielkie = mb_strtoupper($litery, 'UTF-8') === $litery;
    $male    = mb_strtolower($litery, 'UTF-8') === $litery;

    // Zapis mieszany — zostawiamy, autor mógł mieć tak w nazwisku.
    if (!$wielkie && !$male) {
        return $n;
    }

    // Każdy człon z wielkiej litery, także po myślniku i apostrofie.
    $wynik = preg_replace_callback(
        '~(^|[\s\-\'’])(\p{L})~u',
        function ($m) {
            return $m[1] . mb_strtoupper($m[2], 'UTF-8');
        },
        mb_strtolower($n, 'UTF-8')
    );

    return $wynik !== null ? $wynik : $n;
}

/**
 * Przelicza poziomy dla całego katalogu.
 *
 * Poziom jest ustalany przy zapisie książki, więc po zmianie reguł
 * istniejące pozycje zostają ze starym. Bez przeliczenia bestsellery
 * czekałyby na awans do poziomu zerowego aż do swojego odświeżenia,
 * czyli nawet 17 godzin.
 */
function lk_tier_przelicz(PDO $db, array $cfg = []): array
{
    // Poziom 0: bestsellery z ostatnich lat + to, co ktoś realnie oglądał.
    // Zawężone, bo pula 4966 nie mieściła się w godzinnym odświeżaniu.
    $lat = (int) ($cfg['tier0_lata'] ?? 3);
    $minW = (int) ($cfg['tier0_wejscia'] ?? 1);

    $db->prepare("UPDATE books SET tier = 1 WHERE tier = 0")->execute();

    $st = $db->prepare("UPDATE books SET tier = 0
                        WHERE priced = 1 AND offers > 0
                          AND ((bestseller = 1 AND year >= ?) OR wejscia >= ?)");
    $st->execute([(int) date('Y') - $lat, $minW]);
    $zero = $st->rowCount();

    // Poziom 1: reszta z bieżącego roku albo świeże zapowiedzi.
    $st = $db->prepare("UPDATE books SET tier = 1
                        WHERE priced = 1 AND offers > 0 AND tier != 0
                          AND (year >= ? OR (source IN ('empik','tk')
                               AND created_at > ?))");
    $st->execute([(int) date('Y'), gmdate('Y-m-d', time() - 90 * 86400)]);
    $jeden = $st->rowCount();

    return ['poziom0' => $zero, 'poziom1' => $jeden];
}

/* ---------------- wydawnictwa ---------------- */

/**
 * Klucz porównawczy wydawnictwa.
 *
 * Ta sama oficyna bywa zapisana jako "Wydawnictwo Znak", "Znak" i "ZNAK".
 * Usuwamy słowa organizacyjne i sprowadzamy do postaci porównywalnej.
 */
function lk_wyd_klucz(string $nazwa): string
{
    $n = mb_strtolower(lk_bez_ogonkow(trim($nazwa)), 'UTF-8');

    // Słowa, które nic nie wnoszą do rozróżnienia.
    $n = preg_replace('~\b(wydawnictwo|wydawnicza|wydawnictwa|oficyna|grupa|spolka|'
                    . 'sp\s*z\s*o\s*o|s\s*a|sa|dom\s+wydawniczy|studio|edycja)\b~u', ' ', $n);

    $n = preg_replace('~[^a-z0-9]+~', ' ', (string) $n);
    return trim(preg_replace('~\s+~', ' ', (string) $n) ?? '');
}

/** Adres wydawnictwa. */
function lk_wyd_slug(string $nazwa): string
{
    $s = mb_strtolower(lk_bez_ogonkow(trim($nazwa)), 'UTF-8');
    $s = preg_replace('~[^a-z0-9]+~', '-', $s);
    return trim((string) $s, '-');
}

/** Czy to w ogóle wydawnictwo? */
function lk_wyd_odrzucic(string $n): bool
{
    $t = trim($n);
    if (mb_strlen($t, 'UTF-8') < 2) {
        return true;
    }
    if (!preg_match('~\p{L}{2,}~u', $t)) {
        return true;
    }
    // Śmieci z feedów.
    $z = mb_strtolower(lk_bez_ogonkow($t), 'UTF-8');
    return in_array($z, ['brak', 'nieznane', 'inne', 'b d', 'null', '-'], true);
}

/**
 * Przebudowuje indeks wydawnictw.
 *
 * Tak samo jak przy autorach: warianty zapisu łączymy kluczem
 * porównawczym, a do wyświetlenia bierzemy najczęstszą formę.
 */
function lk_wydawnictwa_przebuduj(PDO $db, ?callable $krok = null): array
{
    $k = $krok ?? function (string $x) { };

    $db->exec("CREATE TABLE IF NOT EXISTS wydawnictwa (
                 klucz   TEXT PRIMARY KEY,
                 nazwa   TEXT NOT NULL,
                 slug    TEXT NOT NULL,
                 litera  TEXT NOT NULL,
                 ksiazek INTEGER NOT NULL DEFAULT 0)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_wyd_slug ON wydawnictwa(slug)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_wyd_litera ON wydawnictwa(litera, nazwa)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_books_wyd
               ON books(wyd_klucz, bestseller DESC, min_price ASC)");

    $k('schemat gotowy');
    $db->exec('DELETE FROM wydawnictwa');
    $k('stary indeks skasowany');

    $warianty = [];
    $q = $db->query("SELECT publisher, COUNT(*) AS ile FROM books
                     WHERE priced = 1 AND offers > 0 AND publisher != ''
                     GROUP BY publisher");

    foreach ($q as $r) {
        $nazwa = trim((string) $r['publisher']);
        if (lk_wyd_odrzucic($nazwa)) {
            continue;
        }
        $klucz = lk_wyd_klucz($nazwa);
        if ($klucz === '') {
            continue;
        }
        $warianty[$klucz][$nazwa] = ($warianty[$klucz][$nazwa] ?? 0) + (int) $r['ile'];
    }

    $k('zebrano warianty: ' . count($warianty));

    $wstaw = $db->prepare('INSERT OR IGNORE INTO wydawnictwa
                           (klucz, nazwa, slug, litera, ksiazek) VALUES (?,?,?,?,?)');
    $zajete = [];
    $db->beginTransaction();

    foreach ($warianty as $klucz => $formy) {
        arsort($formy);
        $nazwa = (string) array_key_first($formy);
        $suma  = array_sum($formy);

        $slug = lk_wyd_slug($nazwa);
        if (isset($zajete[$slug])) {
            $slug .= '-' . substr(md5($klucz), 0, 4);
        }
        $zajete[$slug] = true;

        $litera = mb_strtoupper(mb_substr(lk_bez_ogonkow($nazwa), 0, 1, 'UTF-8'), 'UTF-8');
        if (!preg_match('~^[A-Z]$~', $litera)) {
            $litera = '#';
        }

        $wstaw->execute([$klucz, $nazwa, $slug, $litera, $suma]);
    }

    $db->commit();

    /*
     * Zapisujemy klucz przy każdej książce.
     *
     * Bez tego filtrowanie musiałoby odbywać się w PHP — a wtedy trzeba
     * pobrać z bazy dużo więcej wierszy, niż się pokaże, i stronicowanie
     * przestaje działać, bo przesunięcie liczy się po niewłaściwej liście.
     */
    /*
     * Zapisanie klucza przy książkach — przez tabelę pomocniczą.
     *
     * Pierwsza wersja wykonywała osobny UPDATE dla każdego z 3956
     * wydawnictw, a każdy przeszukiwał 132 tys. wierszy bez indeksu.
     * To pół miliarda odczytów i pewny limit czasu.
     *
     * Teraz: mapowanie do tabeli tymczasowej, potem JEDEN update
     * łączący po niej. Sekundy zamiast minut.
     */
    $db->exec('DROP TABLE IF EXISTS wyd_map');
    $db->exec('CREATE TABLE wyd_map (publisher TEXT PRIMARY KEY, klucz TEXT NOT NULL)');
    $k('tabela pomocnicza utworzona');

    /*
     * Najpierw ODCZYT do końca, dopiero potem zapis.
     *
     * Iterowanie po kursorze przy jednoczesnym zapisie trzyma otwarty
     * odczyt na tym samym połączeniu i potrafi zablokować własną
     * transakcję. Tu działało przypadkiem, ale to ta sama pułapka,
     * która wysypała przebudowę indeksu autorów.
     */
    $stW = $db->query("SELECT DISTINCT publisher FROM books WHERE publisher != ''");
    $wydawcy = $stW->fetchAll();
    $stW->closeCursor();

    $db->beginTransaction();
    $wstawM = $db->prepare('INSERT OR REPLACE INTO wyd_map (publisher, klucz) VALUES (?,?)');
    foreach ($wydawcy as $r) {
        $wstawM->execute([$r['publisher'], lk_wyd_klucz((string) $r['publisher'])]);
    }
    $db->commit();
    $k('mapowanie zapisane');

    $db->exec("UPDATE books
               SET wyd_klucz = COALESCE(
                     (SELECT m.klucz FROM wyd_map m WHERE m.publisher = books.publisher), '')
               WHERE publisher != ''");

    $k('ksiazki oznaczone');
    $db->exec('DROP TABLE IF EXISTS wyd_map');
    $k('sprzatanie zakonczone');

    return [
        'wydawnictw' => (int) $db->query('SELECT COUNT(*) FROM wydawnictwa')->fetchColumn(),
        'oznaczonych' => (int) $db->query("SELECT COUNT(*) FROM books WHERE wyd_klucz != ''")->fetchColumn(),
    ];
}

function lk_wyd_po_slug(PDO $db, string $slug): ?array
{
    $st = $db->prepare('SELECT * FROM wydawnictwa WHERE slug = ? LIMIT 1');
    $st->execute([$slug]);
    $w = $st->fetch();
    $st->closeCursor();
    return $w ?: null;
}

/** Książki danego wydawnictwa — po kluczu, więc łapie wszystkie warianty. */
function lk_wyd_ksiazki(PDO $db, string $klucz, int $limit = 60, int $od = 0): array
{
    $st = $db->prepare("SELECT * FROM books
                        WHERE wyd_klucz = ? AND priced = 1 AND offers > 0 AND indexable = 1
                        ORDER BY bestseller DESC, min_price ASC
                        LIMIT ? OFFSET ?");
    $st->execute([$klucz, $limit, $od]);
    return $st->fetchAll();
}

/** Ile książek ma dane wydawnictwo — liczone z katalogu, nie z indeksu. */
function lk_wyd_ile(PDO $db, string $klucz): int
{
    $st = $db->prepare("SELECT COUNT(*) FROM books
                        WHERE wyd_klucz = ? AND priced = 1 AND offers > 0 AND indexable = 1");
    $st->execute([$klucz]);
    return (int) $st->fetchColumn();
}

/** Wydawnictwa na literę. */
function lk_wydawnictwa_litera(PDO $db, string $litera, int $limit = 300, int $od = 0): array
{
    $st = $db->prepare('SELECT * FROM wydawnictwa WHERE litera = ?
                        ORDER BY nazwa ASC LIMIT ? OFFSET ?');
    $st->execute([$litera, $limit, $od]);
    return $st->fetchAll();
}

function lk_wydawnictwa_litery(PDO $db): array
{
    return $db->query('SELECT litera, COUNT(*) AS ile FROM wydawnictwa
                       GROUP BY litera ORDER BY litera')->fetchAll();
}

/* ---------------- formaty i bestsellery ---------------- */

/**
 * Książki dostępne w danym formacie.
 *
 * Kolumna 'formats' w tabeli books przechowuje LICZBĘ formatów, nie ich
 * nazwy — nie da się z niej ustalić, czy książka ma audiobooka. Nazwy
 * formatów są natomiast w tabeli 'prices', gdzie każdy dzienny zapis
 * ma swój format.
 */
function lk_ksiazki_format(PDO $db, string $format, int $limit = 60, int $od = 0): array
{
    $st = $db->prepare("SELECT b.*, p.min_price AS cena_formatu
                        FROM books b
                        JOIN (SELECT book_id, MIN(min_price) AS min_price
                              FROM prices WHERE format = ? AND day >= ?
                              GROUP BY book_id) p ON p.book_id = b.id
                        WHERE b.offers > 0 AND b.indexable = 1
                        ORDER BY b.bestseller DESC, p.min_price ASC
                        LIMIT ? OFFSET ?");
    $st->execute([$format, gmdate('Y-m-d', time() - 30 * 86400), $limit, $od]);
    return $st->fetchAll();
}

/** Ile książek w danym formacie — buforowane, bo zapytanie jest ciężkie. */
function lk_format_ile(PDO $db, string $format): int
{
    $klucz = 'format_ile:' . $format;
    $cache = lk_meta_get($db, $klucz, '');
    $kiedy = (int) lk_meta_get($db, $klucz . '_ts', '0');

    if ($cache !== '' && $kiedy > time() - 3600) {
        return (int) $cache;
    }

    $st = $db->prepare("SELECT COUNT(DISTINCT p.book_id) FROM prices p
                        JOIN books b ON b.id = p.book_id
                        WHERE p.format = ? AND p.day >= ?
                          AND b.offers > 0 AND b.indexable = 1");
    $st->execute([$format, gmdate('Y-m-d', time() - 30 * 86400)]);
    $ile = (int) $st->fetchColumn();

    lk_meta_set($db, $klucz, (string) $ile);
    lk_meta_set($db, $klucz . '_ts', (string) time());
    return $ile;
}

/** Bestsellery — te z flagą, od najnowszych i najtańszych. */
function lk_ksiazki_bestsellery(PDO $db, int $limit = 60, int $od = 0): array
{
    $st = $db->prepare("SELECT * FROM books
                        WHERE bestseller = 1 AND priced = 1 AND offers > 0 AND indexable = 1
                        ORDER BY year DESC, min_price ASC
                        LIMIT ? OFFSET ?");
    $st->execute([$limit, $od]);
    return $st->fetchAll();
}

function lk_bestsellery_ile(PDO $db): int
{
    return (int) $db->query("SELECT COUNT(*) FROM books
                             WHERE bestseller = 1 AND priced = 1
                               AND offers > 0 AND indexable = 1")->fetchColumn();
}

/**
 * Nowości i zapowiedzi.
 *
 * Źródłem są pozycje pobrane z empik-watch — czyli zapowiedzi i świeże
 * premiery, nie cały katalog. Kolejność po dacie pierwszego pojawienia
 * się u nas, bo to najbliższe faktycznej dacie premiery, jaką mamy.
 */
function lk_ksiazki_nowosci(PDO $db, int $limit = 60, int $od = 0): array
{
    $st = $db->prepare("SELECT * FROM books
                        WHERE source IN ('empik','tk')
                          AND priced = 1 AND offers > 0 AND indexable = 1
                        ORDER BY first_seen DESC, id DESC
                        LIMIT ? OFFSET ?");
    $st->execute([$limit, $od]);
    return $st->fetchAll();
}

function lk_nowosci_ile(PDO $db): int
{
    return (int) $db->query("SELECT COUNT(*) FROM books
                             WHERE source IN ('empik','tk')
                               AND priced = 1 AND offers > 0 AND indexable = 1")->fetchColumn();
}




/** Tytuł do porównań: małe litery, bez ogonków, bez zbędnych znaków. */
function lk_title_norm(string $t): string
{
    $t = mb_strtolower(lk_bez_ogonkow(trim($t)), 'UTF-8');
    $t = preg_replace('~[^a-z0-9]+~', ' ', $t) ?? '';
    return trim(preg_replace('~\s+~', ' ', $t) ?? '');
}

/**
 * Uzupełnia kolumnę z tytułem znormalizowanym.
 *
 * Działa porcjami — przy 136 tys. wierszy jeden przebieg nie zmieści się
 * w limicie czasu.
 */
function lk_title_norm_uzupelnij(PDO $db, int $limit = 20000): array
{
    $st = $db->prepare("SELECT id, title FROM books WHERE title_norm = '' LIMIT ?");
    $st->execute([$limit]);
    $w = $st->fetchAll();

    if (!$w) {
        return ['zrobione' => 0, 'koniec' => true];
    }

    $up = $db->prepare('UPDATE books SET title_norm = ? WHERE id = ?');
    $db->beginTransaction();
    foreach ($w as $r) {
        $up->execute([lk_title_norm((string) $r['title']), (int) $r['id']]);
    }
    $db->commit();

    $zostalo = (int) $db->query("SELECT COUNT(*) FROM books WHERE title_norm = ''")->fetchColumn();
    return ['zrobione' => count($w), 'koniec' => $zostalo === 0, 'zostalo' => $zostalo];
}


/* ---------------- zgłoszenia błędów ---------------- */

/**
 * Zgłoszenia od użytkowników.
 *
 * Nie da się wykryć maszynowo, że oferta prowadzi do innej książki —
 * dostajemy gotowy adres przekierowania i nie widzimy, co jest po drugiej
 * stronie. Człowiek widzi to od razu, więc niech ma jak powiedzieć.
 */
function lk_zgloszenia_schema(PDO $db): void
{
    $db->exec("
        CREATE TABLE IF NOT EXISTS zgloszenia (
            id      INTEGER PRIMARY KEY AUTOINCREMENT,
            ts      INTEGER NOT NULL,
            slug    TEXT NOT NULL DEFAULT '',
            tytul   TEXT NOT NULL DEFAULT '',
            rodzaj  TEXT NOT NULL DEFAULT '',
            opis    TEXT NOT NULL DEFAULT '',
            sklep   TEXT NOT NULL DEFAULT '',
            odcisk  TEXT NOT NULL DEFAULT '',
            stan    TEXT NOT NULL DEFAULT 'nowe'
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_zgl_ts ON zgloszenia(ts DESC)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_zgl_stan ON zgloszenia(stan, ts DESC)");
}

/** Zapisuje zgłoszenie. Zwraca false przy przekroczeniu limitu. */
function lk_zgloszenie_zapisz(PDO $db, array $cfg, array $d): bool
{
    $odcisk = function_exists('lk_zywo_odcisk') ? lk_zywo_odcisk($cfg) : '';

    /*
     * Limit na odcisk: bez tego jedna osoba potrafi zasypać tabelę.
     * Odcisk zmienia się co dobę, więc to ograniczenie dzienne.
     */
    $limit = max(1, (int) ($cfg['zgloszenia_limit'] ?? 10));
    if ($odcisk !== '') {
        $st = $db->prepare('SELECT COUNT(*) FROM zgloszenia WHERE odcisk = ? AND ts >= ?');
        $st->execute([$odcisk, time() - 86400]);
        if ((int) $st->fetchColumn() >= $limit) {
            return false;
        }
    }

    // To samo zgłoszenie tej samej książki — nie duplikujemy.
    $st = $db->prepare('SELECT COUNT(*) FROM zgloszenia
                        WHERE slug = ? AND rodzaj = ? AND odcisk = ? AND ts >= ?');
    $st->execute([$d['slug'] ?? '', $d['rodzaj'] ?? '', $odcisk, time() - 86400]);
    if ((int) $st->fetchColumn() > 0) {
        return true;   // udajemy sukces, żeby nie zachęcać do prób
    }

    $db->prepare('INSERT INTO zgloszenia (ts, slug, tytul, rodzaj, opis, sklep, odcisk)
                  VALUES (?,?,?,?,?,?,?)')
       ->execute([
           time(),
           mb_substr((string) ($d['slug'] ?? ''), 0, 160, 'UTF-8'),
           mb_substr((string) ($d['tytul'] ?? ''), 0, 200, 'UTF-8'),
           mb_substr((string) ($d['rodzaj'] ?? ''), 0, 40, 'UTF-8'),
           mb_substr((string) ($d['opis'] ?? ''), 0, 600, 'UTF-8'),
           mb_substr((string) ($d['sklep'] ?? ''), 0, 60, 'UTF-8'),
           $odcisk,
       ]);
    return true;
}

/** Zgłoszenia do panelu. */
function lk_zgloszenia_lista(PDO $db, string $stan = '', int $limit = 100): array
{
    if ($stan !== '') {
        $st = $db->prepare('SELECT * FROM zgloszenia WHERE stan = ? ORDER BY ts DESC LIMIT ?');
        $st->execute([$stan, $limit]);
    } else {
        $st = $db->prepare('SELECT * FROM zgloszenia ORDER BY ts DESC LIMIT ?');
        $st->execute([$limit]);
    }
    return $st->fetchAll();
}

/** Ile nowych zgłoszeń czeka. */
function lk_zgloszenia_nowe(PDO $db): int
{
    try {
        return (int) $db->query("SELECT COUNT(*) FROM zgloszenia WHERE stan = 'nowe'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Podpowiedzi przy braku wyników wyszukiwania.
 *
 * Zamiast zostawiać człowieka z radą "sprawdź literówkę", pokazujemy,
 * co prawdopodobnie miał na myśli. Mamy 143 tys. tytułów i kolumnę
 * title_norm przygotowaną do porównań — szkoda tego nie wykorzystać.
 *
 * Trzy próby, od najściślejszej:
 *   1. tytuł ZACZYNA SIĘ od frazy — najpewniejsze
 *   2. tytuł ZAWIERA frazę
 *   3. dopasowanie po pojedynczych słowach — łapie literówkę w jednym
 *      z nich oraz przestawioną kolejność
 *
 * Brak polskich znaków obsługuje sama kolumna, bo jest bez ogonków.
 */
function lk_podpowiedzi(PDO $db, string $fraza, int $limit = 4): array
{
    $norm = lk_title_norm($fraza);

    // Przy dwóch, trzech literach wszystko pasuje do wszystkiego.
    if (mb_strlen($norm, 'UTF-8') < 4) {
        return [];
    }

    $wynik = [];
    $widziane = [];

    $dodaj = function (array $wiersze) use (&$wynik, &$widziane, $limit) {
        foreach ($wiersze as $w) {
            $s = (string) $w['slug'];
            if (isset($widziane[$s])) { continue; }
            $widziane[$s] = true;
            $wynik[] = $w;
            if (count($wynik) >= $limit) { return true; }
        }
        return count($wynik) >= $limit;
    };

    $pobierz = function (string $war, array $arg) use ($db, $limit) {
        $st = $db->prepare("SELECT slug, title, author, cover, min_price
                            FROM books
                            WHERE $war AND priced = 1 AND offers > 0 AND indexable = 1
                            ORDER BY LENGTH(title) ASC, offers DESC
                            LIMIT ?");
        $st->execute(array_merge($arg, [$limit * 2]));
        return $st->fetchAll();
    };

    if ($dodaj($pobierz('title_norm LIKE ?', [$norm . '%']))) { return $wynik; }
    if ($dodaj($pobierz('title_norm LIKE ?', ['%' . $norm . '%']))) { return $wynik; }

    /*
     * Dopasowanie po słowach — tu łapiemy literówki.
     *
     * Bierzemy najdłuższe słowo, bo ono najmocniej zawęża. Przy
     * "wiedzmin krew elfow" będzie to "wiedzmin", więc znajdziemy
     * całą serię nawet przy błędzie w pozostałych słowach.
     */
    $slowa = array_filter(preg_split('~\s+~', $norm) ?: [], function ($w) {
        return mb_strlen($w, 'UTF-8') >= 4;
    });

    usort($slowa, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); });

    foreach (array_slice($slowa, 0, 2) as $s) {
        if ($dodaj($pobierz('title_norm LIKE ?', ['%' . $s . '%']))) { return $wynik; }
    }

    /*
     * Ostatnia próba: PRZEDROSTEK słowa.
     *
     * Literówka w środku ("kasacia" zamiast "kasacja") sprawia, że
     * całe słowo nie pasuje. Ale początek zwykle jest poprawny —
     * ludzie mylą się dalej, nie na pierwszych literach.
     *
     * Bierzemy dwie trzecie długości, minimum cztery znaki.
     */
    foreach (array_slice($slowa, 0, 2) as $s) {
        $dl = max(4, (int) floor(mb_strlen($s, 'UTF-8') * 0.66));
        if ($dl >= mb_strlen($s, 'UTF-8')) { continue; }
        $pocz = mb_substr($s, 0, $dl, 'UTF-8');
        if ($dodaj($pobierz('title_norm LIKE ?', ['%' . $pocz . '%']))) { return $wynik; }
    }

    return $wynik;
}

/**
 * Szuka autorów po fragmencie imienia lub nazwiska.
 *
 * Przy 51 tys. autorów przeglądanie po literach jest niewygodne,
 * a wyszukiwarka książek wymaga tytułu — więc samo nazwisko
 * nie miało gdzie trafić.
 *
 * Kolejność prób od najściślejszej, żeby dokładne trafienie było
 * pierwsze na liście.
 */
function lk_autorzy_szukaj(PDO $db, string $fraza, int $limit = 60): array
{
    $f = trim($fraza);
    if (mb_strlen($f, 'UTF-8') < 3) {
        return [];
    }

    $norm = mb_strtolower(lk_bez_ogonkow($f), 'UTF-8');
    $klucz = lk_autor_klucz($f);

    $wynik = [];
    $widziane = [];

    $dodaj = function (array $wiersze) use (&$wynik, &$widziane, $limit) {
        foreach ($wiersze as $w) {
            $s = (string) $w['slug'];
            if (isset($widziane[$s])) { continue; }
            $widziane[$s] = true;
            $wynik[] = $w;
            if (count($wynik) >= $limit) { return true; }
        }
        return count($wynik) >= $limit;
    };

    $pobierz = function (string $war, array $arg) use ($db, $limit) {
        $st = $db->prepare("SELECT klucz, nazwa, slug, nazwisko, ksiazek
                            FROM autorzy
                            WHERE $war AND ksiazek > 0
                            ORDER BY ksiazek DESC LIMIT ?");
        $st->execute(array_merge($arg, [$limit]));
        $w = $st->fetchAll();
        $st->closeCursor();
        return $w;
    };

    // 1. Dokładnie ten autor — klucz nie zależy od kolejności członów.
    if ($klucz !== '' && $dodaj($pobierz('klucz = ?', [$klucz]))) {
        return $wynik;
    }

    // 2. Nazwisko dokładnie — gdy ktoś wpisał samo nazwisko.
    if ($dodaj($pobierz('nazwisko = ?', [$norm]))) {
        return $wynik;
    }

    // 3. Nazwisko zaczyna się od frazy.
    if ($dodaj($pobierz('nazwisko LIKE ?', [$norm . '%']))) {
        return $wynik;
    }

    /*
     * 4. Gdziekolwiek w nazwie. Porównujemy bez ogonków, więc
     *    "malecki" znajdzie "Małecki".
     */
    $dodaj($pobierz("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
                       LOWER(nazwa),'ą','a'),'ć','c'),'ę','e'),'ł','l'),'ń','n'),'ó','o'),'ś','s'),'ź','z'),'ż','z')
                     LIKE ?", ['%' . $norm . '%']));

    return $wynik;
}

/* ---------------- alerty cenowe ---------------- */

/**
 * Powiadomienia o spadku ceny.
 *
 * Jedyna funkcja dająca powód do POWROTU. Dziś człowiek wchodzi,
 * sprawdza cenę i znika bez śladu. Alert sprawia, że wracasz do niego
 * sam — w chwili, gdy jest gotowy kupić.
 *
 * Bez kont i haseł: adres, książka, próg. Potwierdzenie przez odnośnik
 * w pierwszej wiadomości, bo bez zgody nie wolno wysyłać.
 */
function lk_alerty_schema(PDO $db): void
{
    $db->exec("
        CREATE TABLE IF NOT EXISTS alerty (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            email      TEXT NOT NULL,
            book_id    INTEGER NOT NULL,
            slug       TEXT NOT NULL DEFAULT '',
            prog       REAL NOT NULL DEFAULT 0,
            cena_przy  REAL NOT NULL DEFAULT 0,
            klucz      TEXT NOT NULL,
            /*
             * Format, którego dotyczy alert.
             *
             * Bez tego pilnowalibyśmy najniższej ceny ze WSZYSTKICH
             * formatów - ktoś czekający na papierową książkę dostawałby
             * powiadomienie o przecenie audiobooka.
             */
            format     TEXT NOT NULL DEFAULT 'paper',
            stan       TEXT NOT NULL DEFAULT 'nowy',
            utworzony  INTEGER NOT NULL,
            wyslany    INTEGER NOT NULL DEFAULT 0
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_alerty_ksiazka ON alerty(book_id, stan)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_alerty_klucz ON alerty(klucz)");
    try { $db->exec("ALTER TABLE alerty ADD COLUMN format TEXT NOT NULL DEFAULT 'paper'"); }
    catch (Throwable $e) { /* kolumna już jest */ }

    /*
     * Ten sam adres może śledzić RÓŻNE formaty tej samej książki.
     *
     * Stary indeks obejmował tylko parę adres-książka. Polecenie
     * tworzące nie zmienia istniejącego indeksu o tej samej nazwie,
     * więc trzeba go najpierw usunąć — inaczej ON CONFLICT nie ma
     * do czego się odnieść i zapis alertu kończy się błędem.
     */
    $trzeba = true;
    try {
        $st = $db->query("SELECT sql FROM sqlite_master
                          WHERE type = 'index' AND name = 'idx_alerty_para'");
        $def = (string) ($st->fetchColumn() ?: '');
        $st->closeCursor();
        $trzeba = $def !== '' && strpos($def, 'format') === false;
    } catch (Throwable $e) { $trzeba = false; }

    if ($trzeba) {
        try { $db->exec('DROP INDEX IF EXISTS idx_alerty_para'); }
        catch (Throwable $e) { /* nic */ }
    }

    $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_alerty_para
               ON alerty(email, book_id, format)");
}

/** Prosty, ale wystarczający sprawdzian adresu. */
function lk_email_ok(string $e): bool
{
    $e = trim($e);
    return $e !== '' && mb_strlen($e, 'UTF-8') <= 120
           && filter_var($e, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Zapisuje alert i zwraca klucz do potwierdzenia.
 * Zwraca null, gdy adres jest zły albo limit przekroczony.
 */
function lk_alert_dodaj(PDO $db, array $cfg, string $email, array $ksiazka,
                        float $prog, string $format = 'paper'): ?string
{
    $dozwolone = ['paper', 'ebook', 'audiobook', 'used'];
    if (!in_array($format, $dozwolone, true)) { $format = 'paper'; }

    if (!lk_email_ok($email)) {
        return null;
    }

    $email = mb_strtolower(trim($email), 'UTF-8');

    /*
     * Limit na adres — żeby nikt nie zapisał tysiąca alertów naraz.
     * Człowiek śledzący ceny ma ich kilkanaście, nie setki.
     */
    $limit = max(5, (int) ($cfg['alerty_limit'] ?? 40));
    $st = $db->prepare('SELECT COUNT(*) FROM alerty WHERE email = ?');
    $st->execute([$email]);
    $ile = (int) $st->fetchColumn();
    $st->closeCursor();

    if ($ile >= $limit) {
        return null;
    }

    $klucz = bin2hex(random_bytes(16));

    // Ten sam adres i ta sama książka — odświeżamy zamiast dublować.
    $db->prepare('INSERT INTO alerty (email, book_id, slug, prog, cena_przy, klucz,
                                     format, stan, utworzony)
                  VALUES (?,?,?,?,?,?,?,?,?)
                  ON CONFLICT(email, book_id, format) DO UPDATE SET
                    prog = excluded.prog, klucz = excluded.klucz,
                    stan = CASE WHEN alerty.stan = ' . "'potwierdzony'" . '
                                THEN ' . "'potwierdzony'" . ' ELSE ' . "'nowy'" . ' END,
                    utworzony = excluded.utworzony, wyslany = 0')
       ->execute([
           $email,
           (int) $ksiazka['id'],
           (string) $ksiazka['slug'],
           $prog,
           (float) ($ksiazka['min_price'] ?? 0),
           $klucz,
           $format,
           'nowy',
           time(),
       ]);

    return $klucz;
}

/** Potwierdza alert kluczem z wiadomości. */
function lk_alert_potwierdz(PDO $db, string $klucz): ?array
{
    $st = $db->prepare('SELECT * FROM alerty WHERE klucz = ? LIMIT 1');
    $st->execute([$klucz]);
    $a = $st->fetch();
    $st->closeCursor();

    if (!$a) {
        return null;
    }

    $db->prepare("UPDATE alerty SET stan = 'potwierdzony' WHERE id = ?")
       ->execute([(int) $a['id']]);

    return $a;
}

/** Usuwa alert — odnośnik do rezygnacji jest w każdej wiadomości. */
function lk_alert_usun(PDO $db, string $klucz): bool
{
    $st = $db->prepare('DELETE FROM alerty WHERE klucz = ?');
    $st->execute([$klucz]);
    return $st->rowCount() > 0;
}

/**
 * Alerty czekające na wysyłkę dla danej książki.
 *
 * Sprawdzane po każdym odświeżeniu ceny, więc bez dodatkowych zapytań
 * do partnera.
 */
function lk_alerty_do_wyslania(PDO $db, int $bookId, float $cena): array
{
    if ($cena <= 0) {
        return [];
    }

    $st = $db->prepare("SELECT * FROM alerty
                        WHERE book_id = ? AND stan = 'potwierdzony'
                          AND wyslany = 0 AND prog >= ?");
    $st->execute([$bookId, $cena]);
    $w = $st->fetchAll();
    $st->closeCursor();
    return $w;
}

/** Oznacza alert jako wysłany. */
function lk_alert_wyslany(PDO $db, int $id): void
{
    $db->prepare('UPDATE alerty SET wyslany = ? WHERE id = ?')
       ->execute([time(), $id]);
}

/** Ile alertów czeka na daną książkę — do wyświetlenia na stronie. */
function lk_alerty_ile(PDO $db, int $bookId): int
{
    try {
        $st = $db->prepare("SELECT COUNT(*) FROM alerty
                            WHERE book_id = ? AND stan = 'potwierdzony'");
        $st->execute([$bookId]);
        $n = (int) $st->fetchColumn();
        $st->closeCursor();
        return $n;
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Wysyłka wiadomości.
 *
 * Nagłówki mają znaczenie: bez poprawnego nadawcy i identyfikatora
 * wiadomości część serwerów wrzuca list do spamu, niezależnie od treści.
 *
 * Adres zwrotny ustawiony na skrzynkę kontaktową — ktoś, kto odpisze
 * na alert, trafi tam, gdzie faktycznie czytasz.
 */
function lk_mail(array $cfg, string $do, string $temat, string $tresc, string $odnosnikWypis = ''): bool
{
    $nadawca = (string) ($cfg['mail_from'] ?? 'alerty@lowcaksiazek.pl');
    $nazwa   = (string) ($cfg['mail_name'] ?? 'Łowca Książek');
    $odpowiedz = (string) ($cfg['mail_reply'] ?? 'kontakt@lowcaksiazek.pl');

    $naglowki = [
        'From: =?UTF-8?B?' . base64_encode($nazwa) . '?= <' . $nadawca . '>',
        'Reply-To: ' . $odpowiedz,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'X-Mailer: LowcaKsiazek',
    ];

    /*
     * Nagłówek List-Unsubscribe.
     *
     * Programy pocztowe pokazują dzięki niemu przycisk rezygnacji obok
     * tematu. To znacząco zmniejsza szansę, że ktoś zamiast wypisać się
     * zgłosi wiadomość jako spam — a jedno takie zgłoszenie szkodzi
     * bardziej niż stu wypisanych.
     */
    if ($odnosnikWypis !== '') {
        $naglowki[] = 'List-Unsubscribe: <' . $odnosnikWypis . '>';
        $naglowki[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
    }

    $temat = '=?UTF-8?B?' . base64_encode($temat) . '?=';

    return @mail($do, $temat, $tresc, implode("\r\n", $naglowki), '-f' . $nadawca);
}

/** Treść wiadomości z prośbą o potwierdzenie. */
function lk_alert_mail_potwierdz(array $cfg, array $ksiazka, float $prog, string $klucz,
                                 string $format = 'paper'): string
{
    $baza = rtrim((string) ($cfg['base_url'] ?? 'https://lowcaksiazek.pl'), '/');

    /*
     * Dwa różne alerty, dwie różne treści.
     *
     * Przy zapowiedzi bez ofert próg jest sztucznie wysoki — pilnujemy
     * PIERWSZEJ oferty, nie obniżki. Pisanie wtedy "napiszę, gdy cena
     * spadnie poniżej 9999 zł" brzmi absurdalnie.
     */
    $zapowiedz = $prog >= 9000;

    if ($zapowiedz) {
        return "Cześć,\n\n"
             . "ktoś (mam nadzieję, że Ty) poprosił o powiadomienie,\n"
             . "gdy ta książka pojawi się w sprzedaży:\n\n"
             . '„' . $ksiazka['title'] . "”\n"
             . $ksiazka['author'] . "\n\n"
             . "Napiszę, gdy pojawi się pierwsza oferta.\n\n"
             . "Potwierdź, klikając w ten odnośnik:\n"
             . $baza . '/alert/potwierdz/' . $klucz . "\n\n"
             . "Jeśli to nie Ty, po prostu zignoruj tę wiadomość -\n"
             . "bez potwierdzenia nic nie wyślę.\n\n"
             . "--\n"
             . "Łowca Książek\n"
             . $baza . "\n";
    }

    return "Cześć,\n\n"
         . "ktoś (mam nadzieję, że Ty) poprosił o powiadomienie, gdy stanieje:\n\n"
         . '„' . $ksiazka['title'] . "”\n"
         . $ksiazka['author'] . "\n"
         . 'Format: ' . lk_format_nazwa($format) . "\n\n"
         . 'Napiszę, gdy cena spadnie poniżej ' . number_format($prog, 2, ',', ' ') . " zł.\n\n"
         . "Potwierdź, klikając w ten odnośnik:\n"
         . $baza . '/alert/potwierdz/' . $klucz . "\n\n"
         . "Jeśli to nie Ty, po prostu zignoruj tę wiadomość -\n"
         . "bez potwierdzenia nic nie wyślę.\n\n"
         . "--\n"
         . "Łowca Książek\n"
         . $baza . "\n";
}

/** Treść wiadomości o spadku ceny. */
function lk_alert_mail_spadek(array $cfg, array $ksiazka, array $alert, float $cena): string
{
    $baza = rtrim((string) ($cfg['base_url'] ?? 'https://lowcaksiazek.pl'), '/');
    $bylo = (float) ($alert['cena_przy'] ?? 0);

    // Zapowiedź: pierwsza oferta, nie obniżka.
    $zapowiedz = (float) ($alert['prog'] ?? 0) >= 9000;

    if ($zapowiedz) {
        $t = 'Jest w sprzedaży!' . "\n\n"
           . '„' . $ksiazka['title'] . "”\n"
           . $ksiazka['author'] . "\n\n"
           . 'Pierwsza oferta: ' . number_format($cena, 2, ',', ' ') . " zł\n";
    } else {
        $t = 'Cena spadła!' . "\n\n"
           . '„' . $ksiazka['title'] . "”\n"
           . $ksiazka['author'] . "\n"
           . 'Format: ' . lk_format_nazwa((string) ($alert['format'] ?? 'paper')) . "\n\n"
           . 'Teraz: ' . number_format($cena, 2, ',', ' ') . " zł\n";
    }

    if (!$zapowiedz && $bylo > $cena) {
        $t .= 'Gdy zakładałeś alert: ' . number_format($bylo, 2, ',', ' ') . " zł\n"
            . 'Oszczędzasz: ' . number_format($bylo - $cena, 2, ',', ' ') . " zł\n";
    }

    $t .= "\n" . ($zapowiedz ? 'Zobacz ofertę:' : 'Zobacz wszystkie oferty:') . "\n"
        . $baza . '/ksiazka/' . $ksiazka['slug'] . "\n\n"
        . "--\n"
        . ($zapowiedz
           ? "To była jednorazowa wiadomość - nic więcej nie wyślę.\n"
             . "Możesz też usunąć powiadomienie:\n"
           : "Nie chcesz więcej powiadomień o tej książce?\n")
        . $baza . '/alert/wypisz/' . $alert['klucz'] . "\n";

    return $t;
}

/**
 * Najniższa dzisiejsza cena danego formatu.
 *
 * Kolumna min_price w tabeli książek trzyma najniższą cenę ze WSZYSTKICH
 * formatów, więc nie nadaje się do alertów — ktoś czekający na papier
 * dostałby powiadomienie o taniejącym audiobooku.
 *
 * Historia cen ma format przy każdym zapisie, więc bierzemy stamtąd.
 */
function lk_cena_formatu(PDO $db, int $bookId, string $format): ?float
{
    $st = $db->prepare('SELECT min_price FROM prices
                        WHERE book_id = ? AND format = ?
                        ORDER BY day DESC LIMIT 1');
    $st->execute([$bookId, $format]);
    $c = $st->fetchColumn();
    $st->closeCursor();

    return $c === false ? null : (float) $c;
}

/** Polska nazwa formatu — do wiadomości i formularza. */
function lk_format_nazwa(string $f): string
{
    $n = [
        'paper'     => 'książka papierowa',
        'ebook'     => 'ebook',
        'audiobook' => 'audiobook',
        'used'      => 'oferta giełdowa',
    ];
    return $n[$f] ?? $f;
}

/**
 * Ile promocji przypada na format i na kategorię.
 *
 * Pokazujemy TYLKO te, w których coś faktycznie jest — filtr prowadzący
 * do pustej listy bardziej frustruje, niż pomaga.
 */
function lk_promocje_rozklad(PDO $db, array $cfg = []): array
{
    $minProc = (float) ($cfg['promo_min_proc'] ?? 5);
    $maxProc = (float) ($cfg['promo_max_proc'] ?? 80);
    $minZl   = (float) ($cfg['promo_min_zl'] ?? 2);
    $minDni  = (int)   ($cfg['promo_min_dni'] ?? 5);
    $okno    = (int)   ($cfg['promo_dni'] ?? 7);

    $dzis = (string) $db->query('SELECT MAX(day) FROM prices')->fetchColumn();
    if ($dzis === '') { return ['formaty' => [], 'kategorie' => []]; }
    $odKiedy = gmdate('Y-m-d', strtotime($dzis) - $okno * 86400);

    $wspolne = "
    WITH teraz AS (
        SELECT book_id, format, min_price AS cena FROM prices WHERE day = :dzis1
    ),
    wczesniej AS (
        SELECT book_id, format, MIN(min_price) AS bylo, COUNT(DISTINCT day) AS dni
        FROM prices WHERE day >= :odkiedy AND day < :dzis2
        GROUP BY book_id, format
    )";

    $warunki = "
    WHERE b.priced = 1 AND b.offers > 0 AND b.indexable = 1
      AND w.dni >= CAST(:mindni AS INTEGER)
      AND t.cena > 0 AND w.bylo > t.cena
      AND (w.bylo - t.cena) >= CAST(:minzl AS REAL)
      AND ((w.bylo - t.cena) / w.bylo * 100) >= CAST(:minproc AS REAL)
      AND ((w.bylo - t.cena) / w.bylo * 100) <= CAST(:maxproc AS REAL)";

    $arg = [
        ':dzis1' => $dzis, ':dzis2' => $dzis, ':odkiedy' => $odKiedy,
        ':mindni' => $minDni, ':minzl' => $minZl,
        ':minproc' => $minProc, ':maxproc' => $maxProc,
    ];

    $st = $db->prepare($wspolne . "
        SELECT t.format AS k, COUNT(*) AS ile
        FROM teraz t
        JOIN wczesniej w ON w.book_id = t.book_id AND w.format = t.format
        JOIN books b ON b.id = t.book_id" . $warunki . "
        GROUP BY t.format ORDER BY ile DESC");
    $st->execute($arg);
    $formaty = [];
    foreach ($st->fetchAll() as $r) { $formaty[(string) $r['k']] = (int) $r['ile']; }
    $st->closeCursor();

    /*
     * Kategoria to ścieżka w rodzaju "Książki / Kryminał / Thriller".
     * Bierzemy DRUGI człon — pierwszy jest zawsze ten sam i nic nie wnosi.
     */
    $st = $db->prepare($wspolne . "
        SELECT b.category AS k, COUNT(*) AS ile
        FROM teraz t
        JOIN wczesniej w ON w.book_id = t.book_id AND w.format = t.format
        JOIN books b ON b.id = t.book_id" . $warunki . "
          AND b.category != ''
        GROUP BY b.category");
    $st->execute($arg);

    $kategorie = [];
    foreach ($st->fetchAll() as $r) {
        $czlony = array_map('trim', explode('/', (string) $r['k']));
        $nazwa = $czlony[1] ?? ($czlony[0] ?? '');
        if ($nazwa === '') { continue; }
        $kategorie[$nazwa] = ($kategorie[$nazwa] ?? 0) + (int) $r['ile'];
    }
    $st->closeCursor();

    arsort($kategorie);
    $kategorie = array_slice($kategorie, 0, 12, true);

    return ['formaty' => $formaty, 'kategorie' => $kategorie];
}

/* ---------------- gotowa lista promocji ---------------- */

/**
 * Promocje liczone RAZ i zapisywane.
 *
 * Zapytanie musi przejść cały tydzień historii cen, żeby policzyć minima
 * — to koszt nieusuwalny, około 1450 ms. Strona wykonywała je cztery razy
 * przy każdym wejściu, co dawało ponad cztery sekundy.
 *
 * Promocje zmieniają się najwyżej raz na przebieg crona, więc liczymy je
 * raz i czytamy z gotowej tabeli. Odczyt jest natychmiastowy.
 *
 * Przy okazji zapisujemy DZIAŁ jako osobną kolumnę. Filtrowanie po nim
 * przez porównywanie tekstu nie działało, bo SQLite nie radzi sobie
 * z polskimi znakami — a tu porównujemy wartości wprost.
 */
function lk_promo_cache_schema(PDO $db): void
{
    $db->exec("
        CREATE TABLE IF NOT EXISTS promo_lista (
            book_id  INTEGER NOT NULL,
            format   TEXT NOT NULL,
            cena     REAL NOT NULL,
            bylo     REAL NOT NULL,
            roznica  REAL NOT NULL,
            proc     REAL NOT NULL,
            dni      INTEGER NOT NULL DEFAULT 0,
            dzial    TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (book_id, format)
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_promo_roznica ON promo_lista(roznica DESC)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_promo_format ON promo_lista(format, roznica DESC)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_promo_dzial ON promo_lista(dzial, roznica DESC)");
}

/** Przelicza listę promocji. Wywoływane z crona, nie przy wyświetlaniu. */
function lk_promo_przelicz(PDO $db, array $cfg = []): int
{
    $minProc = (float) ($cfg['promo_min_proc'] ?? 5);
    $maxProc = (float) ($cfg['promo_max_proc'] ?? 80);
    $minZl   = (float) ($cfg['promo_min_zl'] ?? 2);
    $minDni  = (int)   ($cfg['promo_min_dni'] ?? 5);
    $okno    = (int)   ($cfg['promo_dni'] ?? 7);

    $dzis = (string) $db->query('SELECT MAX(day) FROM prices')->fetchColumn();
    if ($dzis === '') { return 0; }
    $odKiedy = gmdate('Y-m-d', strtotime($dzis) - $okno * 86400);

    $st = $db->prepare("
    WITH teraz AS (
        SELECT book_id, format, min_price AS cena FROM prices WHERE day = :dzis1
    ),
    wczesniej AS (
        SELECT book_id, format, MIN(min_price) AS bylo, COUNT(DISTINCT day) AS dni
        FROM prices WHERE day >= :odkiedy AND day < :dzis2
        GROUP BY book_id, format
    )
    SELECT t.book_id, t.format, t.cena, w.bylo, w.dni, b.category
    FROM teraz t
    JOIN wczesniej w ON w.book_id = t.book_id AND w.format = t.format
    JOIN books b ON b.id = t.book_id
    WHERE b.priced = 1 AND b.offers > 0 AND b.indexable = 1
      AND w.dni >= CAST(:mindni AS INTEGER)
      AND t.cena > 0 AND w.bylo > t.cena
      AND (w.bylo - t.cena) >= CAST(:minzl AS REAL)
      AND ((w.bylo - t.cena) / w.bylo * 100) >= CAST(:minproc AS REAL)
      AND ((w.bylo - t.cena) / w.bylo * 100) <= CAST(:maxproc AS REAL)");

    $st->execute([
        ':dzis1' => $dzis, ':dzis2' => $dzis, ':odkiedy' => $odKiedy,
        ':mindni' => $minDni, ':minzl' => $minZl,
        ':minproc' => $minProc, ':maxproc' => $maxProc,
    ]);
    $wiersze = $st->fetchAll();
    $st->closeCursor();

    $db->beginTransaction();
    $db->exec('DELETE FROM promo_lista');

    $wstaw = $db->prepare('INSERT OR REPLACE INTO promo_lista
                           (book_id, format, cena, bylo, roznica, proc, dni, dzial)
                           VALUES (?,?,?,?,?,?,?,?)');

    foreach ($wiersze as $r) {
        // Dział to drugi człon ścieżki — pierwszy jest zawsze ten sam.
        $czlony = array_map('trim', explode('/', (string) $r['category']));
        $dzial = $czlony[1] ?? '';

        $cena = (float) $r['cena'];
        $bylo = (float) $r['bylo'];

        $wstaw->execute([
            (int) $r['book_id'], (string) $r['format'],
            $cena, $bylo, $bylo - $cena,
            $bylo > 0 ? ($bylo - $cena) / $bylo * 100 : 0,
            (int) $r['dni'], $dzial,
        ]);
    }

    $db->commit();
    lk_meta_set($db, 'promo_ts', (string) time());

    return count($wiersze);
}

/** Lista promocji z gotowej tabeli — odczyt natychmiastowy. */
function lk_promo_lista(PDO $db, int $limit = 60, int $od = 0,
                        string $format = '', string $dzial = ''): array
{
    $war = [];
    $arg = [];

    if (in_array($format, ['paper', 'ebook', 'audiobook', 'used'], true)) {
        $war[] = 'p.format = ?';
        $arg[] = $format;
    }
    if ($dzial !== '') {
        // Porównanie wprost, bez LIKE — polskie znaki działają poprawnie.
        $war[] = 'p.dzial = ?';
        $arg[] = $dzial;
    }

    $gdzie = $war ? ' WHERE ' . implode(' AND ', $war) : '';

    $st = $db->prepare("SELECT b.*, p.cena AS promo_cena, p.format AS promo_format,
                               p.bylo AS promo_bylo, p.roznica AS promo_roznica,
                               p.proc AS promo_proc, p.dni AS promo_dni
                        FROM promo_lista p
                        JOIN books b ON b.id = p.book_id
                        $gdzie
                        ORDER BY p.roznica DESC
                        LIMIT ? OFFSET ?");
    $st->execute(array_merge($arg, [$limit, $od]));
    $w = $st->fetchAll();
    $st->closeCursor();
    return $w;
}

/** Ile promocji przy danych filtrach. */
function lk_promo_ile(PDO $db, string $format = '', string $dzial = ''): int
{
    $war = [];
    $arg = [];

    if (in_array($format, ['paper', 'ebook', 'audiobook', 'used'], true)) {
        $war[] = 'format = ?';
        $arg[] = $format;
    }
    if ($dzial !== '') {
        $war[] = 'dzial = ?';
        $arg[] = $dzial;
    }

    $gdzie = $war ? ' WHERE ' . implode(' AND ', $war) : '';

    $st = $db->prepare("SELECT COUNT(*) FROM promo_lista" . $gdzie);
    $st->execute($arg);
    $n = (int) $st->fetchColumn();
    $st->closeCursor();
    return $n;
}

/**
 * Rozkład promocji na formaty i działy.
 *
 * Liczby MUSZĄ uwzględniać drugi filtr. Przy wybranych audiobookach
 * pokazywanie "Kryminał 22" wprowadza w błąd, bo tyle jest wszystkich
 * kryminałów, a audiobooków kryminalnych może nie być wcale.
 *
 * Każdy pasek liczy więc przy założeniu, że drugi filtr jest aktywny.
 */
function lk_promo_rozklad(PDO $db, string $format = '', string $dzial = ''): array
{
    // Formaty liczone przy WYBRANYM dziale.
    $warF = $dzial !== '' ? ' WHERE dzial = ?' : '';
    $argF = $dzial !== '' ? [$dzial] : [];

    $st = $db->prepare('SELECT format, COUNT(*) AS ile FROM promo_lista'
                       . $warF . ' GROUP BY format ORDER BY ile DESC');
    $st->execute($argF);
    $formaty = [];
    foreach ($st->fetchAll() as $r) {
        $formaty[(string) $r['format']] = (int) $r['ile'];
    }
    $st->closeCursor();

    // Działy liczone przy WYBRANYM formacie.
    $warD = "WHERE dzial != ''";
    $argD = [];
    if (in_array($format, ['paper', 'ebook', 'audiobook', 'used'], true)) {
        $warD .= ' AND format = ?';
        $argD[] = $format;
    }

    $st = $db->prepare('SELECT dzial, COUNT(*) AS ile FROM promo_lista '
                       . $warD . ' GROUP BY dzial ORDER BY ile DESC LIMIT 12');
    $st->execute($argD);
    $dzialy = [];
    foreach ($st->fetchAll() as $r) {
        $dzialy[(string) $r['dzial']] = (int) $r['ile'];
    }
    $st->closeCursor();

    return ['formaty' => $formaty, 'kategorie' => $dzialy];
}

/**
 * Zapowiedzi bez ofert.
 *
 * Książki zapowiedziane przez księgarnie, dla których BUY.BOX nie zna
 * jeszcze żadnej oferty. Empik wystawia przedsprzedaż na tygodnie przed
 * premierą, reszta dołącza później.
 *
 * Czytamy z tabeli 'misses', nie z katalogu — pozycje bez ofert nigdy
 * nie trafiają do 'books'. Wcześniej brałem je stamtąd i lista pokazywała
 * co innego: obcojęzyczne książki, których partner po prostu nie zna.
 *
 * Ograniczamy do świeżych, bo to ma być lista tytułów, na które WARTO
 * czekać — a nie pozycji bez szans na oferty.
 */
function lk_zapowiedzi(PDO $db, int $limit = 60, int $od = 0, int $dni = 21): array
{
    $odKiedy = gmdate('Y-m-d', time() - $dni * 86400);

    /*
     * Pomijamy te, które trafiły już do katalogu.
     *
     * Wpis w tabeli zapowiedzi zostaje po znalezieniu pierwszej oferty,
     * więc "Narzeczona nazisty" widniała jednocześnie jako zapowiedź
     * i jako książka z 24 księgarniami.
     *
     * Porównujemy po znormalizowanym tytule, bo tabela zapowiedzi nie
     * ma numerów ISBN, a adresy bywają różne przy tej samej książce.
     */
    $st = $db->prepare("SELECT m.* FROM misses m
                        WHERE m.title != '' AND m.source != ''
                          AND m.first_try >= ?
                          AND NOT EXISTS (
                              SELECT 1 FROM books b
                              WHERE b.priced = 1 AND b.offers > 0
                                AND b.title_norm = lower(m.title)
                          )
                          AND NOT EXISTS (
                              SELECT 1 FROM books b2
                              WHERE b2.priced = 1 AND b2.offers > 0
                                AND b2.slug = m.slug
                          )
                        ORDER BY m.first_try DESC, m.id DESC
                        LIMIT ? OFFSET ?");
    $st->execute([$odKiedy, $limit, $od]);
    $w = $st->fetchAll();
    $st->closeCursor();
    return $w;
}

/** Ile zapowiedzi czeka na pierwszą ofertę. */
function lk_zapowiedzi_ile(PDO $db, int $dni = 21): int
{
    try {
        $odKiedy = gmdate('Y-m-d', time() - $dni * 86400);
        $st = $db->prepare("SELECT COUNT(*) FROM misses m
                            WHERE m.title != '' AND m.source != '' AND m.first_try >= ?
                              AND NOT EXISTS (
                                  SELECT 1 FROM books b
                                  WHERE b.priced = 1 AND b.offers > 0
                                    AND b.title_norm = lower(m.title)
                              )
                              AND NOT EXISTS (
                                  SELECT 1 FROM books b2
                                  WHERE b2.priced = 1 AND b2.offers > 0
                                    AND b2.slug = m.slug
                              )");
        $st->execute([$odKiedy]);
        $n = (int) $st->fetchColumn();
        $st->closeCursor();
        return $n;
    } catch (Throwable $e) {
        return 0;
    }
}

/* ---------------- czego szukają, a nie znajdują ---------------- */

/**
 * Zapisuje nieudane wyszukiwanie.
 *
 * To najcenniejsza informacja zwrotna, jaką daje serwis: mówi wprost,
 * czego brakuje w katalogu. Przy porównywarce cen każde takie zapytanie
 * to ktoś, kto chciał kupić książkę i odszedł z niczym.
 *
 * Zliczamy powtórzenia zamiast zapisywać każde osobno — dziesięć osób
 * szukających tego samego tytułu to mocniejszy sygnał niż dziesięć
 * różnych zapytań.
 */
function lk_szukane_schema(PDO $db): void
{
    $db->exec("
        CREATE TABLE IF NOT EXISTS szukane (
            klucz     TEXT PRIMARY KEY,
            tytul     TEXT NOT NULL,
            autor     TEXT NOT NULL DEFAULT '',
            ile       INTEGER NOT NULL DEFAULT 1,
            alertow   INTEGER NOT NULL DEFAULT 0,
            pierwszy  INTEGER NOT NULL,
            ostatni   INTEGER NOT NULL,
            znaleziona INTEGER NOT NULL DEFAULT 0
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_szukane_ile ON szukane(ile DESC)");
}

/** Odnotowuje, że ktoś szukał i nie znalazł. */
function lk_szukane_zapisz(PDO $db, string $tytul, string $autor = ''): void
{
    $tytul = trim($tytul);

    // Za krótkie i same cyfry pomijamy — to literówki, nie zapytania.
    if (mb_strlen($tytul, 'UTF-8') < 3 || preg_match('~^\d+$~', $tytul)) {
        return;
    }

    $klucz = mb_strtolower(lk_bez_ogonkow($tytul . '|' . trim($autor)), 'UTF-8');
    $klucz = preg_replace('~[^a-z0-9|]+~', '', $klucz) ?? '';
    if ($klucz === '') { return; }

    try {
        $db->prepare("INSERT INTO szukane (klucz, tytul, autor, ile, pierwszy, ostatni)
                      VALUES (?,?,?,1,?,?)
                      ON CONFLICT(klucz) DO UPDATE SET
                        ile = ile + 1, ostatni = excluded.ostatni")
           ->execute([$klucz, $tytul, trim($autor), time(), time()]);
    } catch (Throwable $e) {
        // Statystyka nie może przeszkodzić w wyświetleniu strony.
    }
}

/* ---------------- skróty adresów ---------------- */

/**
 * Nazwy zastrzeżone dla skrótów.
 *
 * Skrót o nazwie "promocje" przesłoniłby prawdziwą stronę — reguły
 * serwera sprawdzają je wcześniej, więc skrót byłby martwy, ale lepiej
 * nie dopuścić do zamieszania w ogóle.
 *
 * Dokładamy nazwy plików i katalogów, żeby skrót nie próbował udawać
 * zasobu serwera.
 */
function lk_skroty_zastrzezone(): array
{
    return [
        'ksiazka', 'ksiazki', 'autor', 'autorzy', 'wydawnictwo', 'wydawnictwa',
        'kategoria', 'kategorie', 'bestsellery', 'nowosci', 'zapowiedzi',
        'promocje', 'format', 'alert', 'okladka', 'sitemap', 'robots',
        'panel', 'admin', 'api', 'dane', 'cache', 'index', 'favicon',
        'assets', 'static', 'img', 'css', 'js', 'go', 'out', 'link',
    ];
}

/** Sprawdza i porządkuje nazwę skrótu. Zwraca pusty ciąg, gdy zła. */
function lk_skrot_nazwa(string $s): string
{
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = preg_replace('~[^a-z0-9-]+~', '', lk_bez_ogonkow($s)) ?? '';
    $s = trim($s, '-');

    if (mb_strlen($s, 'UTF-8') < 2 || mb_strlen($s, 'UTF-8') > 40) {
        return '';
    }
    if (in_array($s, lk_skroty_zastrzezone(), true)) {
        return '';
    }
    return $s;
}

/** Odnajduje cel skrótu i zlicza kliknięcie. */
function lk_skrot_cel(PDO $db, string $slug): ?string
{
    try {
        $st = $db->prepare('SELECT cel FROM skroty WHERE slug = ? LIMIT 1');
        $st->execute([$slug]);
        $cel = $st->fetchColumn();
        $st->closeCursor();

        if ($cel === false) {
            return null;
        }

        // Licznik nie może przeszkodzić w przekierowaniu.
        try {
            $db->prepare('UPDATE skroty SET klikniec = klikniec + 1, ostatnie = ?
                          WHERE slug = ?')->execute([time(), $slug]);
        } catch (Throwable $e) { /* nic */ }

        return (string) $cel;
    } catch (Throwable $e) {
        return null;
    }
}

/* ============================== OKŁADKI ============================== */

/**
 * Lokalny cache okładek.
 *
 * Okładki ładują się z siedmiu obcych domen — Allegro, Legimi, statiki.pl,
 * Woblink, Publio. Każda wymaga osobnego DNS, TCP i TLS, a rozmiary bywają
 * po 40-60 kB, bo sklepy podają je w pełnej rozdzielczości.
 *
 * Tutaj pobieramy je raz, przeskalowujemy do rozmiaru, w jakim faktycznie
 * je pokazujemy, i zapisujemy jako WebP. Efekt: jedna domena zamiast
 * siedmiu i pliki po kilka kilobajtów zamiast kilkudziesięciu.
 *
 * Pobieranie jest LENIWE — okładka trafia na dysk dopiero przy pierwszym
 * wyświetleniu danej książki. Przy 54 tys. tytułów pobranie wszystkiego
 * z góry oznaczałoby 54 tys. żądań do serwerów księgarni i kilka gigabajtów
 * plików, z których większości nikt nigdy nie zobaczy.
 */

/** Katalog na okładki. */
function lk_okl_katalog(array $cfg): string
{
    return dirname($cfg['db_file']) . '/okladki';
}

/**
 * Nazwa pliku wyliczana z adresu źródłowego.
 *
 * Rozpraszamy je po podkatalogach dwuznakowych — kilkadziesiąt tysięcy
 * plików w jednym katalogu spowalnia system plików na hostingach
 * współdzielonych.
 */
function lk_okl_sciezka(array $cfg, string $url, int $szer): array
{
    $hash = sha1($url . '|' . $szer);
    $pod  = substr($hash, 0, 2);
    $kat  = lk_okl_katalog($cfg) . '/' . $pod;
    return [$kat, $kat . '/' . substr($hash, 2) . '.webp', $pod . '/' . substr($hash, 2)];
}

/**
 * Adres okładki do wstawienia w stronę.
 *
 * Jeśli plik jest już na dysku — zwraca lokalny adres. Jeśli nie —
 * zwraca adres pośrednika, który pobierze go przy pierwszym żądaniu
 * i od razu odeśle użytkownikowi.
 */
function lk_okl_url(array $cfg, string $zrodlo, int $szer = 200): string
{
    if ($zrodlo === '' || !preg_match('~^https?://~i', $zrodlo)) {
        return $zrodlo;
    }
    if (empty($cfg['okladki_lokalnie'])) {
        return $zrodlo;
    }

    [$kat, $plik, $wzgledna] = lk_okl_sciezka($cfg, $zrodlo, $szer);

    if (is_file($plik)) {
        return '/okladka/' . $wzgledna . '.webp';
    }

    /*
     * Wcześniejsza nieudana próba — nie zawracamy głowy pośrednikowi.
     *
     * Bez tego niedostępny obrazek (np. z serwera blokującego pobrania)
     * był pobierany od nowa przy KAŻDYM wyświetleniu strony i blokował
     * ładowanie do wyczerpania limitu czasu. Przez dobę po porażce
     * odsyłamy wprost do oryginału.
     */
    $znacznik = $kat . '/' . basename($plik, '.webp') . '.nieudane';
    if (is_file($znacznik) && (time() - filemtime($znacznik)) < 86400) {
        return $zrodlo;
    }

    /*
     * Jeszcze nie pobrana — pośrednik zrobi to przy pierwszym żądaniu.
     *
     * Adres jest PODPISANY kluczem znanym tylko serwerowi. Wcześniej
     * pośrednik miał listę dozwolonych domen, ale BUY.BOX zwraca okładki
     * z kilkudziesięciu sklepów, każdy z własnego serwera obrazków —
     * lista zawsze była niekompletna i cicho odrzucała poprawne okładki.
     *
     * Podpis rozwiązuje to lepiej: przyjmujemy dowolny adres, ale tylko
     * taki, który wygenerowała nasza własna strona. Pośrednik nie może
     * więc zostać użyty do pobierania czegokolwiek z internetu.
     */
    return '/okladka.php?u=' . rawurlencode(lk_go_encode($zrodlo))
         . '&w=' . $szer . '&s=' . lk_okl_podpis($zrodlo, $szer, $cfg);
}

/**
 * Pobiera, przeskalowuje i zapisuje okładkę. Zwraca ścieżkę albo null.
 */
function lk_okl_pobierz(array $cfg, string $zrodlo, int $szer = 200): ?string
{
    [$kat, $plik] = lk_okl_sciezka($cfg, $zrodlo, $szer);

    if (is_file($plik)) {
        return $plik;
    }
    if (!is_dir($kat) && !@mkdir($kat, 0755, true) && !is_dir($kat)) {
        return null;
    }
    lk_okl_odblokuj($cfg);

    $dane = lk_http_get($zrodlo, 10);
    if ($dane === null || strlen($dane) < 500) {
        return null;
    }

    $obraz = @imagecreatefromstring($dane);
    if (!$obraz) {
        return null;
    }

    $w = imagesx($obraz);
    $h = imagesy($obraz);
    if ($w < 1 || $h < 1) {
        imagedestroy($obraz);
        return null;
    }

    // Nie powiększamy — okładka mniejsza niż docelowa zostaje jak jest.
    if ($w > $szer) {
        $nowaW = $szer;
        $nowaH = (int) round($h * ($szer / $w));
        $maly  = imagecreatetruecolor($nowaW, $nowaH);
        imagecopyresampled($maly, $obraz, 0, 0, 0, 0, $nowaW, $nowaH, $w, $h);
        imagedestroy($obraz);
        $obraz = $maly;
    }

    $ok = @imagewebp($obraz, $plik, 82);
    imagedestroy($obraz);

    return $ok && is_file($plik) ? $plik : null;
}

/** Statystyka cache okładek. */
function lk_okl_stan(array $cfg): array
{
    $kat = lk_okl_katalog($cfg);
    if (!is_dir($kat)) {
        return ['plikow' => 0, 'MB' => 0];
    }
    $ile = 0;
    $baj = 0;
    foreach (glob($kat . '/*/*.webp') ?: [] as $f) {
        $ile++;
        $baj += (int) @filesize($f);
    }
    return ['plikow' => $ile, 'MB' => round($baj / 1048576, 1)];
}

/**
 * Odblokowuje katalog okładek.
 *
 * lk_db() zakłada w katalogu dane/ plik .htaccess z regułą "Deny from all",
 * żeby nikt nie pobrał bazy SQLite. Ta reguła dziedziczy się na podkatalogi
 * i zablokowałaby też okładki — dlatego w samym katalogu okładek kładziemy
 * plik, który ją znosi. Baza pozostaje niedostępna.
 */
function lk_okl_odblokuj(array $cfg): void
{
    $kat  = lk_okl_katalog($cfg);
    $plik = $kat . '/.htaccess';

    if (!is_dir($kat) || is_file($plik)) {
        return;
    }

    @file_put_contents($plik,
        "# Znosi blokade z katalogu nadrzednego - tu leza tylko obrazki.\n" .
        "Allow from all\n" .
        "<IfModule mod_authz_core.c>\n    Require all granted\n</IfModule>\n" .
        "<FilesMatch \"\\.(sqlite|xml|log|php)$\">\n    Require all denied\n</FilesMatch>\n");
}

/**
 * Podpis adresu okładki.
 *
 * Krótki skrót HMAC z klucza crona — ten sam sekret, który chroni
 * wywołania crona, nie trzeba więc wprowadzać kolejnego. Szesnaście
 * znaków szesnastkowych w zupełności wystarczy, bo podpis chroni przed
 * użyciem pośrednika do obcych adresów, a nie przed kryptoanalizą.
 */
function lk_okl_podpis(string $url, int $szer, array $cfg): string
{
    $klucz = (string) ($cfg['cron_key'] ?? '');
    if ($klucz === '') {
        return '';
    }
    return substr(hash_hmac('sha256', $url . '|' . $szer, $klucz), 0, 16);
}

/* ============================ STATYSTYKI ============================= */

/**
 * Statystyki po stronie serwera — bez zgody na ciasteczka.
 *
 * ZASADA: zbieramy wyłącznie dane zagregowane, których nie da się
 * powiązać z konkretną osobą. Żadnego identyfikatora sesji, żadnego
 * ciasteczka, adres IP obcięty przed zapisem.
 *
 * Dzięki temu działa dla WSZYSTKICH odwiedzających, także tych, którzy
 * odrzucili ciasteczka — bo to nie jest śledzenie, tylko licznik ruchu.
 *
 * Granica jest prosta: możemy wiedzieć, że dziś było 400 wyświetleń
 * i 30 kliknięć w oferty. Nie możemy wiedzieć, że ktoś obejrzał pięć
 * książek i wrócił jutro.
 */

/** Struktura tabel statystyk. */
function lk_stat_schema(PDO $db): void
{
    // Dzienne liczniki zdarzeń. Klucz złożony zamiast osobnych wierszy
    // na każde wejście — przy większym ruchu tabela nie urośnie ponad miarę.
    $db->exec("
        CREATE TABLE IF NOT EXISTS stat_dzien (
            dzien    TEXT NOT NULL,
            typ      TEXT NOT NULL,
            klucz    TEXT NOT NULL DEFAULT '',
            ile      INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (dzien, typ, klucz)
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_stat_typ ON stat_dzien(typ, dzien DESC, ile DESC)");

    // Godzinowy rozkład ruchu — do wykresu aktywności.
    $db->exec("
        CREATE TABLE IF NOT EXISTS stat_godzina (
            dzien   TEXT NOT NULL,
            godzina INTEGER NOT NULL,
            ile     INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (dzien, godzina)
        )");
}

/**
 * Obcina adres IP do postaci nieidentyfikującej.
 *
 * IPv4: ostatni człon na zero (192.168.1.77 -> 192.168.1.0)
 * IPv6: zostaje pierwsze 48 bitów
 *
 * Tak obcięty adres wskazuje najwyżej dostawcę i region, a nie osobę.
 * Nigdzie go zresztą nie zapisujemy — służy wyłącznie do ustalenia kraju.
 */
function lk_stat_ip_obetnij(string $ip): string
{
    if (strpos($ip, ':') !== false) {
        $cz = explode(':', $ip);
        return implode(':', array_slice($cz, 0, 3)) . '::';
    }
    $cz = explode('.', $ip);
    if (count($cz) === 4) {
        $cz[3] = '0';
        return implode('.', $cz);
    }
    return '0.0.0.0';
}

/** Adres odwiedzającego, z uwzględnieniem pośredników. */
function lk_stat_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $k) {
        $v = (string) ($_SERVER[$k] ?? '');
        if ($v !== '') {
            $v = trim(explode(',', $v)[0]);
            if (filter_var($v, FILTER_VALIDATE_IP)) {
                return $v;
            }
        }
    }
    return '';
}

/**
 * Kraj odwiedzającego.
 *
 * Najpierw nagłówek od Cloudflare albo hostingu, jeśli jest — to
 * najtańsze i najpewniejsze. Bez niego zostaje "nieznany"; nie
 * odpytujemy żadnej zewnętrznej usługi, bo to oznaczałoby wysyłanie
 * adresów IP użytkowników do obcego podmiotu.
 */
function lk_stat_kraj(): string
{
    foreach (['HTTP_CF_IPCOUNTRY', 'GEOIP_COUNTRY_CODE', 'HTTP_X_COUNTRY_CODE'] as $k) {
        $v = strtoupper(trim((string) ($_SERVER[$k] ?? '')));
        if (preg_match('~^[A-Z]{2}$~', $v)) {
            return $v;
        }
    }
    return '??';
}

/** Rodzaj urządzenia — z deklaracji przeglądarki, bez odcisku. */
function lk_stat_urzadzenie(): string
{
    $ua = mb_strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'UTF-8');
    if ($ua === '') {
        return 'nieznane';
    }
    if (preg_match('~ipad|tablet|playbook|silk~', $ua)) {
        return 'tablet';
    }
    if (preg_match('~mobi|android|iphone|ipod|phone~', $ua)) {
        return 'telefon';
    }
    return 'komputer';
}

/** Przeglądarka — sama nazwa, bez wersji i szczegółów. */
function lk_stat_przegladarka(): string
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    foreach ([
        'Edg'     => 'Edge',
        'OPR'     => 'Opera',
        'Chrome'  => 'Chrome',
        'Firefox' => 'Firefox',
        'Safari'  => 'Safari',
    ] as $wzor => $nazwa) {
        if (strpos($ua, $wzor) !== false) {
            return $nazwa;
        }
    }
    return 'inna';
}

/**
 * Skąd przyszedł ruch.
 *
 * Sam adres domeny, bez pełnego adresu strony — pełny bywa nośnikiem
 * danych osobowych, np. gdy ktoś trafia z prywatnej grupy albo
 * z wewnętrznego systemu.
 */
function lk_stat_zrodlo(string $wlasnaDomena): string
{
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    if ($ref === '') {
        return 'bezposrednio';
    }

    $host = parse_url($ref, PHP_URL_HOST);
    if (!$host) {
        return 'bezposrednio';
    }

    $host = preg_replace('~^www\.~', '', mb_strtolower($host, 'UTF-8'));
    if ($host === '' || strpos($wlasnaDomena, (string) $host) !== false) {
        return 'wlasna strona';
    }

    // Grupujemy wyszukiwarki, żeby nie rozpraszać na wersje krajowe.
    if (preg_match('~google\.~', (string) $host))    { return 'Google'; }
    if (preg_match('~bing\.~', (string) $host))      { return 'Bing'; }
    if (preg_match('~duckduckgo~', (string) $host))  { return 'DuckDuckGo'; }
    if (preg_match('~facebook|fb\.~', (string) $host)) { return 'Facebook'; }

    return (string) $host;
}

/** Zwiększa licznik danego zdarzenia. */
function lk_stat_licz(PDO $db, string $typ, string $klucz = '', int $o = 1): void
{
    $db->prepare('INSERT INTO stat_dzien (dzien, typ, klucz, ile) VALUES (?,?,?,?)
                  ON CONFLICT(dzien, typ, klucz) DO UPDATE SET ile = ile + ?')
       ->execute([gmdate('Y-m-d'), $typ, mb_substr($klucz, 0, 200, 'UTF-8'), $o, $o]);
}

/**
 * Odnotowuje odsłonę strony.
 *
 * Wywoływane raz na wyświetlenie, tylko dla ludzi — roboty pominięte,
 * bo przy 112 tys. podstron Googlebot zafałszowałby cały obraz.
 */
function lk_stat_odslona(PDO $db, array $cfg, string $rodzaj, string $szczegol = ''): void
{
    if (empty($cfg['statystyki']) || lk_czy_robot()) {
        return;
    }

    /*
     * Ograniczenie tempa.
     *
     * Człowiek nie ogląda kilkudziesięciu stron w minutę. Roboty
     * podszywające się pod przeglądarkę tak — 68 odsłon z iPhone'a
     * z systemem 13.2.3 (wersja z 2019 roku) i 49 z Chrome w wersji,
     * która nie istnieje.
     *
     * To pewniejsze niż zgadywanie po nazwie przeglądarki, bo mierzy
     * zachowanie, a nie deklarację. Prawdziwy użytkownik nigdy nie
     * przekroczy tego progu.
     */
    if (!empty($cfg['statystyki_limit'])) {
        $limit = max(3, (int) $cfg['statystyki_limit']);
        try {
            $odcisk = lk_zywo_odcisk($cfg);
            $st = $db->prepare('SELECT ile, ts FROM stat_tempo WHERE odcisk = ?');
            $st->execute([$odcisk]);
            $w = $st->fetch();
            $st->closeCursor();

            $teraz = time();
            if ($w && ($teraz - (int) $w['ts']) < 60) {
                if ((int) $w['ile'] >= $limit) {
                    return;   // za szybko jak na człowieka — nie liczymy
                }
                $db->prepare('UPDATE stat_tempo SET ile = ile + 1 WHERE odcisk = ?')
                   ->execute([$odcisk]);
            } else {
                $db->prepare('INSERT INTO stat_tempo (odcisk, ts, ile) VALUES (?,?,1)
                              ON CONFLICT(odcisk) DO UPDATE SET ts = excluded.ts, ile = 1')
                   ->execute([$odcisk, $teraz]);
            }
        } catch (Throwable $e) {
            // Brak tabeli albo inny problem — liczymy normalnie.
        }
    }

    /*
     * Wszystkie liczniki w JEDNEJ transakcji.
     *
     * Osobno to osiem zapisów, każdy z własnym zatwierdzeniem na dysk —
     * pomiar pokazał 14,6 ms wobec 3,2 ms przy jednej transakcji,
     * a na hostingu współdzielonym różnica jest większa. To narzut
     * przy KAŻDYM wyświetleniu strony, więc warto go zebrać razem.
     */
    $wlasna = !$db->inTransaction();

    try {
        if ($wlasna) {
            $db->beginTransaction();
        }

        lk_stat_licz($db, 'odslony');
        lk_stat_licz($db, 'rodzaj', $rodzaj);
        lk_stat_licz($db, 'kraj', lk_stat_kraj());
        lk_stat_licz($db, 'urzadzenie', lk_stat_urzadzenie());
        lk_stat_licz($db, 'przegladarka', lk_stat_przegladarka());
        lk_stat_licz($db, 'zrodlo', lk_stat_zrodlo((string) ($cfg['domena'] ?? 'lowcaksiazek.pl')));
        lk_stat_ua($db, $cfg);

        if ($szczegol !== '') {
            lk_stat_licz($db, 'strona:' . $rodzaj, $szczegol);
        }

        $db->prepare('INSERT INTO stat_godzina (dzien, godzina, ile) VALUES (?,?,1)
                      ON CONFLICT(dzien, godzina) DO UPDATE SET ile = ile + 1')
           ->execute([gmdate('Y-m-d'), (int) gmdate('G')]);

        if ($wlasna) {
            $db->commit();
        }
    } catch (Throwable $e) {
        // Statystyki nigdy nie mogą wywalić strony.
        if ($wlasna && $db->inTransaction()) {
            try { $db->rollBack(); } catch (Throwable $e2) { }
        }
    }
}

/** Odnotowuje kliknięcie w ofertę — to najważniejsza liczba w serwisie. */
function lk_stat_klikniecie(PDO $db, array $cfg, string $sklep, string $format = ''): void
{
    if (empty($cfg['statystyki']) || lk_czy_robot()) {
        return;
    }
    try {
        lk_stat_licz($db, 'klikniecia');
        if ($sklep !== '')  { lk_stat_licz($db, 'sklep', $sklep); }
        if ($format !== '') { lk_stat_licz($db, 'format', $format); }
    } catch (Throwable $e) {
        // cisza
    }
}

/* ---------------- odczyt ---------------- */

/** Sumy dzienne danego typu za ostatnie N dni. */
function lk_stat_dziennie(PDO $db, string $typ, int $dni = 30): array
{
    $od = gmdate('Y-m-d', time() - $dni * 86400);
    $st = $db->prepare('SELECT dzien, SUM(ile) AS ile FROM stat_dzien
                        WHERE typ = ? AND dzien >= ?
                        GROUP BY dzien ORDER BY dzien');
    $st->execute([$typ, $od]);
    return $st->fetchAll();
}

/**
 * Najczęstsze wartości danego typu.
 *
 * $dzien pozwala obejrzeć KONKRETNĄ datę zamiast okresu wstecz —
 * bez tego przy dłuższym zbieraniu wszystko zlewa się w jedną sumę
 * i nie widać, co działo się danego dnia.
 */
function lk_stat_top(PDO $db, string $typ, int $dni = 30, int $limit = 20, string $dzien = ''): array
{
    if ($dzien !== '') {
        $st = $db->prepare('SELECT klucz, SUM(ile) AS ile FROM stat_dzien
                            WHERE typ = ? AND dzien = ? AND klucz != ""
                            GROUP BY klucz ORDER BY ile DESC LIMIT ?');
        $st->execute([$typ, $dzien, $limit]);
        return $st->fetchAll();
    }

    $od = gmdate('Y-m-d', time() - $dni * 86400);
    $st = $db->prepare('SELECT klucz, SUM(ile) AS ile FROM stat_dzien
                        WHERE typ = ? AND dzien >= ? AND klucz != ""
                        GROUP BY klucz ORDER BY ile DESC LIMIT ?');
    $st->execute([$typ, $od, $limit]);
    return $st->fetchAll();
}

/** Suma zdarzeń danego typu — w okresie albo w konkretnym dniu. */
function lk_stat_suma(PDO $db, string $typ, int $dni = 30, string $dzien = ''): int
{
    if ($dzien !== '') {
        $st = $db->prepare('SELECT COALESCE(SUM(ile),0) FROM stat_dzien WHERE typ = ? AND dzien = ?');
        $st->execute([$typ, $dzien]);
        return (int) $st->fetchColumn();
    }
    $od = gmdate('Y-m-d', time() - $dni * 86400);
    $st = $db->prepare('SELECT COALESCE(SUM(ile),0) FROM stat_dzien WHERE typ = ? AND dzien >= ?');
    $st->execute([$typ, $od]);
    return (int) $st->fetchColumn();
}

/** Rozkład godzinowy — kiedy ludzie odwiedzają stronę. */
function lk_stat_godziny(PDO $db, int $dni = 7): array
{
    $od = gmdate('Y-m-d', time() - $dni * 86400);
    $st = $db->prepare('SELECT godzina, SUM(ile) AS ile FROM stat_godzina
                        WHERE dzien >= ? GROUP BY godzina ORDER BY godzina');
    $st->execute([$od]);
    return $st->fetchAll();
}

/** Sprzątanie starych danych — statystyki nie muszą rosnąć bez końca. */
function lk_stat_sprzatanie(PDO $db, int $dni = 400): int
{
    $od = gmdate('Y-m-d', time() - $dni * 86400);
    $st = $db->prepare('DELETE FROM stat_dzien WHERE dzien < ?');
    $st->execute([$od]);
    $n = $st->rowCount();
    $db->prepare('DELETE FROM stat_godzina WHERE dzien < ?')->execute([$od]);
    return $n;
}

/* ---------------- panel ---------------- */

/** Prosty wykres słupkowy w SVG — bez bibliotek zewnętrznych. */
function lk_stat_wykres(array $dane, string $klucz = 'dzien', int $wys = 120): string
{
    if (!$dane) {
        return '<p class="adm__pusto">Brak danych.</p>';
    }

    $max = 1;
    foreach ($dane as $d) {
        $max = max($max, (int) $d['ile']);
    }

    $n = count($dane);
    $W = 900;
    $szer = max(2, ($W - 40) / $n - 2);

    $svg = '<svg class="adm__svg" viewBox="0 0 ' . $W . ' ' . ($wys + 34) . '" role="img">';

    foreach ($dane as $i => $d) {
        $h = (int) round(((int) $d['ile'] / $max) * $wys);
        $x = 20 + $i * (($W - 40) / $n);
        $y = $wys - $h + 6;

        $svg .= '<rect x="' . round($x, 1) . '" y="' . $y . '" width="' . round($szer, 1)
              . '" height="' . max(1, $h) . '" fill="#1E4736" rx="1">'
              . '<title>' . lk_e((string) $d[$klucz]) . ': ' . (int) $d['ile'] . '</title></rect>';
    }

    // Podpisy: pierwszy, środkowy i ostatni — więcej się nie mieści.
    foreach ([0, intdiv($n - 1, 2), $n - 1] as $i) {
        if (!isset($dane[$i])) { continue; }
        $x = 20 + $i * (($W - 40) / $n) + $szer / 2;
        $kotwica = $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle');
        $etykieta = (string) $dane[$i][$klucz];
        if ($klucz === 'dzien') {
            $etykieta = substr($etykieta, 5);   // MM-DD
        }
        $svg .= '<text x="' . round($x, 1) . '" y="' . ($wys + 24) . '" text-anchor="' . $kotwica . '"'
              . ' font-family="IBM Plex Mono, monospace" font-size="11" fill="#6B7A72">'
              . lk_e($etykieta) . '</text>';
    }

    $svg .= '<text x="20" y="' . ($wys + 24) . '" font-family="IBM Plex Mono, monospace"'
          . ' font-size="11" fill="#6B7A72" opacity="0"></text>';

    return $svg . '</svg><p class="adm__max">szczyt: ' . $max . '</p>';
}

/** Tabelka najczęstszych wartości z paskiem udziału. */
function lk_stat_tabela(array $dane, string $naglowek): string
{
    if (!$dane) {
        return '<div class="adm__blok"><h3>' . lk_e($naglowek) . '</h3>'
             . '<p class="adm__pusto">Brak danych.</p></div>';
    }

    $suma = 0;
    foreach ($dane as $d) { $suma += (int) $d['ile']; }
    $suma = max(1, $suma);

    $h = '<div class="adm__blok"><h3>' . lk_e($naglowek) . '</h3><table class="adm__tab">';
    foreach ($dane as $d) {
        $proc = round((int) $d['ile'] / $suma * 100, 1);
        $h .= '<tr><td class="adm__nazwa">' . lk_e((string) $d['klucz']) . '</td>'
            . '<td class="adm__pasek"><span style="width:' . $proc . '%"></span></td>'
            . '<td class="adm__ile">' . (int) $d['ile'] . '</td>'
            . '<td class="adm__proc">' . $proc . '%</td></tr>';
    }
    return $h . '</table></div>';
}

/* ---------------- podgląd na żywo ---------------- */

/**
 * Tabela bieżącego ruchu.
 *
 * Wpisy żyją kilkanaście minut i są kasowane — nie powstaje historia,
 * tylko migawka tego, co dzieje się teraz.
 */
function lk_zywo_schema(PDO $db): void
{
    $db->exec("
        CREATE TABLE IF NOT EXISTS stat_zywo (
            odcisk    TEXT NOT NULL,
            ts        INTEGER NOT NULL,
            strona    TEXT NOT NULL DEFAULT '',
            rodzaj    TEXT NOT NULL DEFAULT '',
            kraj      TEXT NOT NULL DEFAULT '',
            urzadzenie TEXT NOT NULL DEFAULT '',
            zrodlo    TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (odcisk)
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_zywo_ts ON stat_zywo(ts DESC)");

    // Licznik tempa — do odsiewania ruchu nieludzko szybkiego.
    $db->exec("
        CREATE TABLE IF NOT EXISTS stat_tempo (
            odcisk TEXT PRIMARY KEY,
            ts     INTEGER NOT NULL,
            ile    INTEGER NOT NULL DEFAULT 0
        )");
}

/**
 * Odcisk odwiedzającego — nieodwracalny i krótkotrwały.
 *
 * Skrót z obciętego adresu IP i przeglądarki, wymieszany z sekretem,
 * który zmienia się CO DOBĘ. Dzięki temu:
 *   - dwie odsłony w ciągu kilku minut wiadomo, że są od tej samej osoby
 *   - jutro ta sama osoba ma już inny odcisk, więc nie da się jej śledzić
 *   - z odcisku nie da się odtworzyć adresu IP
 *
 * To ten sam model, którego używa Plausible — statystyka, nie profilowanie.
 */
function lk_zywo_odcisk(array $cfg): string
{
    $ip = lk_stat_ip_obetnij(lk_stat_ip());
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');

    // Sekret dnia: klucz z konfiguracji + dzisiejsza data.
    $ziarno = (string) ($cfg['cron_key'] ?? 'lowca') . '|' . gmdate('Y-m-d');

    return substr(hash_hmac('sha256', $ip . '|' . $ua, $ziarno), 0, 16);
}

/** Odnotowuje obecność. Nadpisuje poprzedni wpis tej samej osoby. */
function lk_zywo_zapisz(PDO $db, array $cfg, string $rodzaj, string $strona = ''): void
{
    if (empty($cfg['statystyki']) || empty($cfg['statystyki_zywo']) || lk_czy_robot()) {
        return;
    }

    try {
        $db->prepare('INSERT INTO stat_zywo (odcisk, ts, strona, rodzaj, kraj, urzadzenie, zrodlo)
                      VALUES (?,?,?,?,?,?,?)
                      ON CONFLICT(odcisk) DO UPDATE SET
                        ts = excluded.ts, strona = excluded.strona, rodzaj = excluded.rodzaj')
           ->execute([
               lk_zywo_odcisk($cfg), time(),
               mb_substr($strona, 0, 120, 'UTF-8'), $rodzaj,
               lk_stat_kraj(), lk_stat_urzadzenie(),
               lk_stat_zrodlo((string) ($cfg['domena'] ?? 'lowcaksiazek.pl')),
           ]);

        /*
         * Sprzątanie rzadziej — co pięćdziesiąte wejście.
         *
         * To dodatkowy zapis do bazy, a wpisy i tak są odfiltrowywane
         * przy odczycie po znaczniku czasu. Częste kasowanie niczego
         * nie poprawia, a dokłada narzutu przy wyświetlaniu strony.
         */
        if (random_int(1, 50) === 1) {
            lk_zywo_sprzataj($db);
        }
    } catch (Throwable $e) {
        // Statystyki nigdy nie mogą wywalić strony.
    }
}

/** Kasuje wpisy starsze niż 15 minut. */
function lk_zywo_sprzataj(PDO $db): int
{
    $st = $db->prepare('DELETE FROM stat_zywo WHERE ts < ?');
    $st->execute([time() - 900]);
    try {
        $db->prepare('DELETE FROM stat_tempo WHERE ts < ?')->execute([time() - 300]);
    } catch (Throwable $e) { }
    return $st->rowCount();
}

/** Kto jest teraz na stronie. Domyślnie ostatnie 5 minut. */
function lk_zywo_teraz(PDO $db, int $sekund = 300): array
{
    $st = $db->prepare('SELECT * FROM stat_zywo WHERE ts >= ? ORDER BY ts DESC');
    $st->execute([time() - $sekund]);
    return $st->fetchAll();
}

/** Ilu odwiedzających w danym oknie czasu. */
function lk_zywo_ilu(PDO $db, int $sekund = 300): int
{
    $st = $db->prepare('SELECT COUNT(*) FROM stat_zywo WHERE ts >= ?');
    $st->execute([time() - $sekund]);
    return (int) $st->fetchColumn();
}


/**
 * Rejestr odrzuconych — do sprawdzenia, co przechodzi przez filtr.
 *
 * Zapisujemy skrócony opis przeglądarki przy KAŻDEJ odsłonie zaliczonej
 * jako człowiek. Bez tego nie da się ocenić, czy filtr robotów działa —
 * 76 odsłon z jednego kraju w kilka minut to sygnał, że nie działa.
 */
function lk_stat_ua(PDO $db, array $cfg): void
{
    if (empty($cfg['statystyki'])) {
        return;
    }
    try {
        $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'brak'), 0, 160, 'UTF-8');
        lk_stat_licz($db, 'ua', $ua);
    } catch (Throwable $e) {
        // cisza
    }
}

/**
 * Suma zdarzeń danego typu w KONKRETNYM dniu.
 *
 * lk_stat_suma() liczy "od N dni wstecz", więc dla N=1 obejmuje także
 * wczoraj — kafel podpisany "dzisiaj" pokazywał przez to wczorajsze
 * kliknięcia. Tutaj dzień znaczy dzień.
 */
function lk_stat_suma_dnia(PDO $db, string $typ, ?string $dzien = null): int
{
    $dzien = $dzien ?? gmdate('Y-m-d');
    $st = $db->prepare('SELECT COALESCE(SUM(ile),0) FROM stat_dzien WHERE typ = ? AND dzien = ?');
    $st->execute([$typ, $dzien]);
    return (int) $st->fetchColumn();
}

/* ---------------- dziennik zdarzeń ---------------- */

/**
 * Dziennik pojedynczych zdarzeń — bez łączenia w ścieżki.
 *
 * Zapisujemy każdą odsłonę i każde kliknięcie z dokładnością do sekundy,
 * ale CELOWO bez identyfikatora odwiedzającego. Dzięki temu widać, co się
 * dzieje na stronie, a nie da się odtworzyć, że ta sama osoba obejrzała
 * pięć książek i kliknęła w szóstą.
 *
 * To granica między statystyką a profilowaniem: pierwsze nie wymaga zgody
 * na ciasteczka, drugie wymaga — a baner obiecuje wyłącznie anonimowe
 * statystyki odwiedzin.
 */
function lk_dziennik_schema(PDO $db): void
{
    $db->exec("
        CREATE TABLE IF NOT EXISTS zdarzenia (
            id      INTEGER PRIMARY KEY AUTOINCREMENT,
            ts      INTEGER NOT NULL,
            dzien   TEXT    NOT NULL,
            typ     TEXT    NOT NULL,
            strona  TEXT    NOT NULL DEFAULT '',
            tytul   TEXT    NOT NULL DEFAULT '',
            sklep   TEXT    NOT NULL DEFAULT '',
            format  TEXT    NOT NULL DEFAULT '',
            kraj    TEXT    NOT NULL DEFAULT '',
            urzadz  TEXT    NOT NULL DEFAULT '',
            zrodlo  TEXT    NOT NULL DEFAULT ''
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_zdarz_dzien ON zdarzenia(dzien, ts DESC)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_zdarz_typ ON zdarzenia(typ, ts DESC)");
}

/** Dopisuje zdarzenie do dziennika. */
function lk_dziennik(PDO $db, array $cfg, string $typ, array $d = []): void
{
    if (empty($cfg['dziennik']) || lk_czy_robot()) {
        return;
    }

    try {
        $db->prepare('INSERT INTO zdarzenia
            (ts, dzien, typ, strona, tytul, sklep, format, kraj, urzadz, zrodlo)
            VALUES (?,?,?,?,?,?,?,?,?,?)')
           ->execute([
               time(), gmdate('Y-m-d'), $typ,
               mb_substr((string) ($d['strona'] ?? ''), 0, 120, 'UTF-8'),
               mb_substr((string) ($d['tytul']  ?? ''), 0, 120, 'UTF-8'),
               mb_substr((string) ($d['sklep']  ?? ''), 0, 40, 'UTF-8'),
               (string) ($d['format'] ?? ''),
               lk_stat_kraj(),
               lk_stat_urzadzenie(),
               lk_stat_zrodlo((string) ($cfg['domena'] ?? 'lowcaksiazek.pl')),
           ]);

        // Sprzątanie rzadko — dziennik trzymamy 90 dni.
        if (random_int(1, 200) === 1) {
            $db->prepare('DELETE FROM zdarzenia WHERE ts < ?')
               ->execute([time() - 90 * 86400]);
        }
    } catch (Throwable $e) {
        // Dziennik nigdy nie może wywalić strony.
    }
}

/** Zdarzenia z danego dnia, od najnowszych. */
function lk_dziennik_dzien(PDO $db, string $dzien, int $limit = 500, int $od = 0, string $typ = ''): array
{
    $war = 'dzien = ?';
    $arg = [$dzien];
    if ($typ !== '') {
        $war .= ' AND typ = ?';
        $arg[] = $typ;
    }
    $st = $db->prepare("SELECT * FROM zdarzenia WHERE $war ORDER BY ts DESC, id DESC LIMIT ? OFFSET ?");
    $st->execute(array_merge($arg, [$limit, $od]));
    return $st->fetchAll();
}

/** Ile zdarzeń danego dnia. */
function lk_dziennik_ile(PDO $db, string $dzien, string $typ = ''): int
{
    $war = 'dzien = ?';
    $arg = [$dzien];
    if ($typ !== '') {
        $war .= ' AND typ = ?';
        $arg[] = $typ;
    }
    $st = $db->prepare("SELECT COUNT(*) FROM zdarzenia WHERE $war");
    $st->execute($arg);
    return (int) $st->fetchColumn();
}

/** Dni z zapisanymi zdarzeniami — do nawigacji. */
function lk_dziennik_dni(PDO $db, int $limit = 60): array
{
    $st = $db->prepare("SELECT dzien,
                               COUNT(*) AS ile,
                               SUM(CASE WHEN typ = 'klik' THEN 1 ELSE 0 END) AS kliki
                        FROM zdarzenia GROUP BY dzien ORDER BY dzien DESC LIMIT ?");
    $st->execute([$limit]);
    return $st->fetchAll();
}

/** Dni, dla których są jakiekolwiek dane — do listy wyboru. */
function lk_stat_dostepne_dni(PDO $db, int $limit = 60): array
{
    $st = $db->prepare('SELECT dzien, SUM(CASE WHEN typ = "odslony" THEN ile ELSE 0 END) AS odslony
                        FROM stat_dzien GROUP BY dzien ORDER BY dzien DESC LIMIT ?');
    $st->execute([$limit]);
    return $st->fetchAll();
}

/* ============================== WIDGET =============================== */

/**
 * Widget dla blogerów.
 *
 * ZAŁOŻENIE, które zdecydowało o wszystkim: widget jest GOŚCIEM na cudzej
 * stronie. Nie może krzyczeć ani wyglądać jak baner reklamowy — ma sprawiać
 * wrażenie, jakby bloger sam go zaprojektował. Stąd możliwość dziedziczenia
 * kroju pisma z bloga i styl bez ramki, udający zwykły cytat.
 *
 * DWIE ZASADY TECHNICZNE:
 *
 * 1. Dane pochodzą z NASZEJ BAZY, nie z zapytania do partnera. Inaczej
 *    każde wyświetlenie strony blogera zużywałoby limit zapytań.
 *
 * 2. Odsyłacz prowadzi do strony książki u nas, nie prosto do sklepu.
 *    Bloger dostaje użyteczny element, my ruch i odnośnik, a linki
 *    partnerskie zostają tam, gdzie mamy nad nimi kontrolę.
 */

/** Dane książki do widgetu — wyłącznie to, co potrzebne. */
function lk_widget_dane(PDO $db, string $slug, array $cfg): ?array
{
    $b = lk_book_by_slug($db, $slug);
    if (!$b || (int) $b['offers'] < 1) {
        return null;
    }

    $mn = $b['min_price'] !== null ? (float) $b['min_price'] : null;
    $mx = !empty($b['max_price']) ? (float) $b['max_price'] : null;

    $proc = null;
    if ($mn !== null && $mx !== null && $mx > $mn && $mn > 0) {
        $p = (int) round((1 - $mn / $mx) * 100);
        if ($p >= 15 && ($mx - $mn) >= 3.0) {
            $proc = $p;
        }
    }

    $okl = lk_okl_url($cfg, (string) $b['cover'], 200);
    if ($okl !== '' && strpos($okl, 'http') !== 0) {
        $okl = 'https://lowcaksiazek.pl' . $okl;
    }

    return [
        'slug'      => (string) $b['slug'],
        'tytul'     => (string) $b['title'],
        'autor'     => (string) $b['author'],
        'okladka'   => $okl,
        'cena'      => $mn,
        'najdrozej' => $mx,
        'procent'   => $proc,
        'ksiegarni' => max(1, (int) $b['shops']),
        'url'       => 'https://lowcaksiazek.pl/ksiazka/' . $b['slug'],
    ];
}

/** Sprowadza ustawienia z adresu do bezpiecznych wartości. */
function lk_widget_opcje(array $q): array
{
    $akcent = strtoupper(preg_replace('~[^0-9A-Fa-f]~', '', (string) ($q['akcent'] ?? '')) ?? '');
    if (strlen($akcent) !== 6) {
        $akcent = 'B07E0C';
    }

    return [
        'akcent_css' => 'var(--lkw-akcent,#' . $akcent . ')',
        'styl'    => in_array($q['styl'] ?? '', ['karta', 'pasek', 'cytat'], true)
                     ? (string) $q['styl'] : 'karta',
        'motyw'   => in_array($q['motyw'] ?? '', ['jasny', 'ciemny', 'przezroczysty', 'dopasuj'], true)
                     ? (string) $q['motyw'] : 'jasny',
        'akcent'  => '#' . $akcent,
        'okladka' => ($q['okladka'] ?? '1') !== '0',
        'font'    => ($q['font'] ?? 'wlasny') === 'dziedzicz' ? 'dziedzicz' : 'wlasny',
        'rozp'    => ($q['rozp'] ?? '1') !== '0',

        /*
         * Wielkość widgetu.
         *
         * Szerokość treści na blogach bywa bardzo różna — od 700 pikseli
         * po pełny ekran. Kafelek stałej wielkości jest gdzieś za mały,
         * a gdzieś zgubiony.
         *
         * Skalujemy wszystko jedną liczbą: rozmiary czcionek, okładkę
         * i odstępy. "Pełna" rozciąga się na szerokość rodzica.
         */
        'rozmiar' => in_array($q['rozmiar'] ?? '', ['maly', 'sredni', 'duzy', 'pelny'], true)
                     ? (string) $q['rozmiar'] : 'sredni',
    ];
}

/**
 * Mnożnik i szerokość dla wybranej wielkości.
 *
 * Jedna liczba skaluje cały widget, więc proporcje zostają zachowane
 * i nie trzeba utrzymywać czterech wersji szablonu.
 */
function lk_widget_skala(string $rozmiar): array
{
    $skale = [
        'maly'   => ['x' => 0.82, 'szer' => '340px'],
        'sredni' => ['x' => 1.0,  'szer' => '440px'],
        'duzy'   => ['x' => 1.18, 'szer' => '560px'],
        'pelny'  => ['x' => 1.1,  'szer' => '100%'],
    ];
    return $skale[$rozmiar] ?? $skale['sredni'];
}

/**
 * Czy na tym kolorze czytelniejszy jest biały tekst, czy ciemny.
 *
 * Ochra jeszcze przechodzi z białym, ale gdyby ktoś wybrał jaśniejszy
 * odcień, białe litery byłyby nieczytelne. Liczymy jasność wzorem
 * uwzględniającym, że oko inaczej odbiera składowe barw — zielona
 * rozjaśnia najmocniej, niebieska najsłabiej.
 */
function lk_widget_tekst_na(string $hex): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) !== 6) { return '#FFFFFF'; }

    $r = (int) hexdec(substr($hex, 0, 2));
    $g = (int) hexdec(substr($hex, 2, 2));
    $b = (int) hexdec(substr($hex, 4, 2));

    $jasnosc = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

    return $jasnosc > 0.62 ? '#1A1A1A' : '#FFFFFF';
}

/** Zaokrąglony rozmiar w pikselach po przeskalowaniu. */
function lk_widget_px(float $bazowy, float $x): string
{
    return (string) (int) round($bazowy * $x) . 'px';
}

/**
 * Barwy zależne od motywu.
 *
 * Każda wartość opakowana w zmienną CSS z wartością zapasową. Dzięki temu
 * przy motywie "dopasuj" skrypt podmienia same zmienne, a widget nie musi
 * być rysowany dwa razy — nie ma migotania i nie ma dwóch kopii szablonu
 * do utrzymania.
 *
 * Bez skryptu albo przy zwykłym motywie działa wartość zapasowa.
 */
function lk_widget_barwy(string $motyw): array
{
    if ($motyw === 'ciemny') {
        $b = ['tlo' => '#1A1D1B', 'tekst' => '#F0EFEA', 'cichy' => '#9AA5A0',
              'linia' => '#323835', 'linia2' => '#262B28'];
    } elseif ($motyw === 'przezroczysty' || $motyw === 'dopasuj') {
        $b = ['tlo' => 'transparent', 'tekst' => 'inherit', 'cichy' => '#7A8580',
              'linia' => 'rgba(128,128,128,.28)', 'linia2' => 'rgba(128,128,128,.16)'];
    } else {
        $b = ['tlo' => '#FFFFFF', 'tekst' => '#14201A', 'cichy' => '#6B7A72',
              'linia' => '#D9D7CE', 'linia2' => '#EFEDE6'];
    }

    $w = [];
    foreach ($b as $k => $v) {
        $w[$k] = 'var(--lkw-' . $k . ',' . $v . ')';
    }
    return $w;
}

/**
 * Pasek rozpiętości cen — element, którego nie ma nikt inny.
 *
 * Pokazuje wprost, ile dzieli najtańszą ofertę od najdroższej. To jedyna
 * informacja w widgecie, której konkurencja nie może skopiować, bo wymaga
 * zbierania historii cen.
 */
function lk_widget_rozpietosc(array $d, array $o, array $c): string
{
    if ($d['cena'] === null || $d['najdrozej'] === null || $d['najdrozej'] <= $d['cena']) {
        return '';
    }

    $h = '<span style="display:block;margin-top:10px">';
    $h .= '<span style="display:block;position:relative;height:3px;border-radius:2px;'
        . 'background:linear-gradient(90deg,' . $o['akcent_css'] . ' 0%,' . $c['linia'] . ' 100%)">'
        . '</span>';

    $h .= '<span style="display:flex;justify-content:space-between;margin-top:5px;'
        . 'font-size:11px;color:' . $c['cichy'] . '">';
    $h .= '<span style="color:' . $o['akcent_css'] . ';font-weight:600">'
        . lk_e(lk_zl((float) $d['cena'])) . '</span>';
    $h .= '<span>' . lk_e(lk_zl((float) $d['najdrozej'])) . '</span>';
    $h .= '</span></span>';

    return $h;
}

/** Stopka z oznaczeniem źródła. */
function lk_widget_stopka(array $c, string $margines = '12px'): string
{
    return '<span style="display:block;margin-top:' . $margines . ';padding-top:8px;'
         . 'border-top:1px solid ' . $c['linia2'] . ';font-size:11px;color:' . $c['cichy'] . ';'
         . 'letter-spacing:.02em">Ceny z Łowcy Książek · odświeżane codziennie</span>';
}

/** Kod HTML widgetu. */
function lk_widget_html(array $d, array $o = []): string
{
    $o = $o ?: lk_widget_opcje([]);
    $c = lk_widget_barwy($o['motyw']);

    // Dziedziczenie kroju pisma sprawia, że widget wygląda jak część bloga,
    // a nie jak wklejka z obcego serwisu.
    $font = $o['font'] === 'dziedzicz'
        ? 'font:inherit;'
        : 'font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;';

    $cena = $d['cena'] !== null ? lk_zl((float) $d['cena']) : 'sprawdź';

    if ($o['styl'] === 'pasek') {
        return lk_widget_pasek($d, $o, $c, $font, $cena);
    }
    if ($o['styl'] === 'cytat') {
        return lk_widget_cytat($d, $o, $c, $font, $cena);
    }
    return lk_widget_karta($d, $o, $c, $font, $cena);
}

/** Styl "karta" — pełna, z okładką. */
function lk_widget_karta(array $d, array $o, array $c, string $font, string $cena): string
{
    $sk = lk_widget_skala((string) ($o['rozmiar'] ?? 'sredni'));
    $x  = $sk['x'];

    $ramka = 'display:block;max-width:' . $sk['szer'] . ';margin:1.6em 0;'
           . 'padding:' . lk_widget_px(16, $x) . ' ' . lk_widget_px(18, $x) . ';'
           . 'border:1px solid ' . $c['linia'] . ';border-radius:10px;'
           . 'background:' . $c['tlo'] . ';color:' . $c['tekst'] . ';'
           . 'text-decoration:none;box-sizing:border-box;' . $font;

    $h = '<a href="' . lk_e($d['url']) . '" target="_blank" rel="noopener" style="' . $ramka . '">';
    $h .= '<span style="display:flex;gap:' . lk_widget_px(16, $x) . ';align-items:flex-start">';

    if ($o['okladka'] && $d['okladka'] !== '') {
        $szerO = (int) round(64 * $x);
        $wysO  = (int) round(96 * $x);
        $h .= '<img src="' . lk_e($d['okladka']) . '" alt=""'
            . ' width="' . $szerO . '" height="' . $wysO . '" loading="lazy"'
            . ' style="width:' . $szerO . 'px;height:' . $wysO . 'px;object-fit:cover;'
            . 'border-radius:4px;flex:0 0 auto;box-shadow:0 1px 6px rgba(0,0,0,.12)">';
    }

    $h .= '<span style="flex:1;min-width:0">';

    $h .= '<span style="display:block;font-size:' . lk_widget_px(10, $x)
        . ';letter-spacing:.14em;text-transform:uppercase;'
        . 'color:' . $c['cichy'] . ';margin-bottom:' . lk_widget_px(6, $x)
        . '">Najtaniej dziś</span>';

    $h .= '<span style="display:flex;align-items:baseline;gap:' . lk_widget_px(9, $x)
        . ';flex-wrap:wrap;margin-bottom:' . lk_widget_px(8, $x) . '">';
    $h .= '<span style="font-size:' . lk_widget_px(26, $x)
        . ';font-weight:700;letter-spacing:-.02em;line-height:1;'
        . 'color:' . $o['akcent_css'] . '">' . lk_e($cena) . '</span>';
    if ($d['procent'] !== null) {
        $h .= '<span style="font-size:' . lk_widget_px(11, $x)
            . ';font-weight:700;color:' . $o['akcent_css'] . ';'
            . 'border:1px solid ' . $o['akcent_css'] . ';padding:1px 5px;border-radius:3px">−'
            . (int) $d['procent'] . '%</span>';
    }
    $h .= '</span>';

    $h .= '<span style="display:block;font-weight:600;font-size:' . lk_widget_px(15, $x)
        . ';line-height:1.35">' . lk_e($d['tytul']) . '</span>';
    if ($d['autor'] !== '') {
        $h .= '<span style="display:block;color:' . $c['cichy'] . ';font-size:'
            . lk_widget_px(13, $x) . ';margin-top:1px">' . lk_e($d['autor']) . '</span>';
    }

    if ($o['rozp']) {
        $h .= lk_widget_rozpietosc($d, $o, $c);
    }

    $h .= '</span></span>';

    /*
     * PRZYCISK pod całą treścią.
     *
     * Sam tekst ze strzałką nie wyglądał na klikalny — a widget na blogu
     * konkuruje o uwagę z treścią wpisu i musi być oczywisty od razu.
     * Na telefonie nie ma reakcji na najechanie, więc zostaje sam wygląd.
     *
     * Cena zostaje w tym samym kolorze: duży tekst bez tła i wypełniony
     * prostokąt to na tyle różne formy, że oko ich nie myli.
     */
    $naPrzycisku = lk_widget_tekst_na($o['akcent']);

    $h .= '<span style="display:block;margin-top:' . lk_widget_px(14, $x) . ';'
        . 'text-align:center;font-size:' . lk_widget_px(14, $x) . ';font-weight:600;'
        . 'color:' . $naPrzycisku . ';background:' . $o['akcent_css'] . ';'
        . 'border-radius:6px;padding:' . lk_widget_px(11, $x) . ' ' . lk_widget_px(14, $x) . '">'
        . 'Porównaj ceny w ' . (int) $d['ksiegarni'] . ' księgarniach</span>';

    $h .= lk_widget_stopka($c);

    return $h . '</a>';
}

/** Styl "pasek" — jedna linia, do wstawienia w tekst. */
function lk_widget_pasek(array $d, array $o, array $c, string $font, string $cena): string
{
    $sk = lk_widget_skala((string) ($o['rozmiar'] ?? 'sredni'));
    $szerP = $sk['szer'] === '100%' ? '100%'
           : (string) (int) round(520 * $sk['x']) . 'px';

    $ramka = 'display:flex;align-items:center;gap:12px;max-width:' . $szerP . ';margin:1.2em 0;'
           . 'padding:10px 14px;border:1px solid ' . $c['linia'] . ';border-radius:8px;'
           . 'background:' . $c['tlo'] . ';color:' . $c['tekst'] . ';'
           . 'text-decoration:none;box-sizing:border-box;' . $font;

    $h = '<a href="' . lk_e($d['url']) . '" target="_blank" rel="noopener" style="' . $ramka . '">';

    if ($o['okladka'] && $d['okladka'] !== '') {
        $h .= '<img src="' . lk_e($d['okladka']) . '" alt="" width="28" height="42" loading="lazy"'
            . ' style="width:28px;height:42px;object-fit:cover;border-radius:2px;flex:0 0 auto">';
    }

    $h .= '<span style="flex:1;min-width:0;overflow:hidden">';
    $h .= '<span style="display:block;font-weight:600;font-size:14px;white-space:nowrap;'
        . 'overflow:hidden;text-overflow:ellipsis">' . lk_e($d['tytul']) . '</span>';
    $h .= '<span style="display:block;font-size:11px;color:' . $c['cichy'] . '">'
        . lk_e($d['autor'] !== '' ? $d['autor'] : 'Łowca Książek') . '</span>';
    $h .= '</span>';

    $h .= '<span style="flex:0 0 auto;text-align:right">';
    $h .= '<span style="display:block;font-size:17px;font-weight:700;line-height:1.1;'
        . 'color:' . $o['akcent_css'] . '">' . lk_e($cena) . '</span>';
    $h .= '<span style="display:block;font-size:10px;color:' . $c['cichy'] . '">'
        . (int) $d['ksiegarni'] . ' księgarni →</span>';
    $h .= '</span>';

    return $h . '</a>';
}

/**
 * Styl "cytat" — bez ramki, kreska z lewej.
 *
 * Udaje blockquote, który każdy blog ma już ostylowany, więc wtapia się
 * w tekst zamiast wyglądać jak wklejka.
 */
function lk_widget_cytat(array $d, array $o, array $c, string $font, string $cena): string
{
    $sk = lk_widget_skala((string) ($o['rozmiar'] ?? 'sredni'));
    $szerC = $sk['szer'] === '100%' ? '100%'
           : (string) (int) round(480 * $sk['x']) . 'px';

    $ramka = 'display:block;max-width:' . $szerC . ';margin:1.8em 0;padding:2px 0 2px 18px;'
           . 'border-left:3px solid ' . $o['akcent_css'] . ';'
           . 'background:' . ($o['motyw'] === 'przezroczysty' ? 'transparent' : $c['tlo']) . ';'
           . 'color:' . $c['tekst'] . ';text-decoration:none;box-sizing:border-box;' . $font;

    $h = '<a href="' . lk_e($d['url']) . '" target="_blank" rel="noopener" style="' . $ramka . '">';

    $h .= '<span style="display:block;font-size:10px;letter-spacing:.14em;text-transform:uppercase;'
        . 'color:' . $c['cichy'] . ';margin-bottom:4px">Najtaniej dziś</span>';

    $h .= '<span style="display:flex;align-items:baseline;gap:9px;flex-wrap:wrap">';
    $h .= '<span style="font-size:28px;font-weight:700;letter-spacing:-.02em;line-height:1.05;'
        . 'color:' . $o['akcent_css'] . '">' . lk_e($cena) . '</span>';
    if ($d['procent'] !== null) {
        $h .= '<span style="font-size:12px;font-weight:600;color:' . $c['cichy'] . '">'
            . 'taniej o ' . (int) $d['procent'] . '%</span>';
    }
    $h .= '</span>';

    $h .= '<span style="display:block;margin-top:6px;font-size:14px">';
    $h .= '<span style="font-weight:600">' . lk_e($d['tytul']) . '</span>';
    if ($d['autor'] !== '') {
        $h .= '<span style="color:' . $c['cichy'] . '"> · ' . lk_e($d['autor']) . '</span>';
    }
    $h .= '</span>';

    if ($o['rozp']) {
        $h .= '<span style="display:block;max-width:260px">'
            . lk_widget_rozpietosc($d, $o, $c) . '</span>';
    }

    $h .= '<span style="display:block;margin-top:8px;font-size:12px;color:' . $c['cichy'] . '">'
        . 'Porównaj ' . (int) $d['ksiegarni'] . ' księgarni w Łowcy Książek →</span>';

    return $h . '</a>';
}

/* ============================== IMPORT =============================== */

/**
 * Import nowości i zapowiedzi z empik-watch.
 *
 * Źródła (publiczne repozytorium na GitHubie):
 *   state.json     — Empik, 565 pozycji, tytuł w formacie "Tytuł - Autor"
 *   state-tk.json  — TaniaKsiazka, 647 pozycji, SAM TYTUŁ bez autora,
 *                    za to kategoria przy każdym wpisie
 *
 * Tryb próbny (dryrun) odpytuje BUY.BOX i raportuje skuteczność
 * dopasowania, niczego nie zapisując. Zawsze uruchamiaj go najpierw —
 * import kilkuset chybionych tytułów zaśmieci katalog na stałe.
 */



function lk_import_zrodla(): array
{
    $b = 'https://raw.githubusercontent.com/wolominiak/empik-watch/main/';
    return [
        'empik' => ['url' => $b . 'state.json',    'parser' => 'lk_parse_empik'],
        'tk'    => ['url' => $b . 'state-tk.json', 'parser' => 'lk_parse_tk'],
    ];
}

/**
 * "Ciężar korony - Sophie Lark" -> tytuł + autor
 *
 * Rozbijamy na OSTATNIM " - ", bo myślnik częściej rozdziela tytuł od
 * autora niż występuje wewnątrz samego tytułu. Gdy członów jest więcej,
 * autorem jest ostatni.
 */
function lk_parse_empik(array $json): array
{
    $out = [];
    foreach (($json['seen'] ?? []) as $id => $v) {
        $t = trim((string) ($v['title'] ?? ''));
        if ($t === '') {
            continue;
        }

        $tytul = $t;
        $autor = '';
        $poz = mb_strrpos($t, ' - ', 0, 'UTF-8');
        if ($poz !== false) {
            $tytul = trim(mb_substr($t, 0, $poz, 'UTF-8'));
            $autor = trim(mb_substr($t, $poz + 3, null, 'UTF-8'));
        }
        if ($tytul === '') {
            continue;
        }

        $out[] = [
            'zrodlo'    => 'empik',
            'id'        => (string) $id,
            'tytul'     => $tytul,
            'autor'     => $autor,
            'kategoria' => (string) ($v['category'] ?? ''),
            'widziano'  => (string) ($v['firstSeen'] ?? ''),
        ];
    }
    return $out;
}

/** TaniaKsiazka: tytuł bez autora, za to zawsze z kategorią. */
function lk_parse_tk(array $json): array
{
    $out = [];
    foreach (($json['seen'] ?? []) as $id => $v) {
        $t = trim((string) ($v['title'] ?? ''));
        if ($t === '') {
            continue;
        }
        $out[] = [
            'zrodlo'    => 'tk',
            'id'        => (string) $id,
            'tytul'     => $t,
            'autor'     => '',
            'kategoria' => (string) ($v['category'] ?? ''),
            'widziano'  => (string) ($v['firstSeen'] ?? ''),
        ];
    }
    return $out;
}

/**
 * Czy tytuł nadaje się do wyszukania bez autora?
 * "Osobowość" trafi w setkę przypadkowych książek, "Bezprawie. Joanna
 * Chyłka. Tom 20" jest już wystarczająco charakterystyczne.
 */
function lk_tytul_wystarczajacy(string $tytul, string $autor): bool
{
    if ($autor !== '') {
        return true;
    }
    $slowa = preg_split('/\s+/u', trim($tytul)) ?: [];
    return count($slowa) >= 3 || mb_strlen($tytul, 'UTF-8') >= 18;
}

/**
 * Import. $dryrun = true tylko raportuje, nic nie zapisuje.
 * Zwraca podsumowanie do wyświetlenia.
 */
function lk_import_run(PDO $db, array $cfg, string $zrodlo, int $limit, bool $dryrun, ?float $deadline = null): array
{
    $zr = lk_import_zrodla();
    if (!isset($zr[$zrodlo])) {
        return ['blad' => 'nieznane zrodlo: ' . $zrodlo];
    }

    $raw = lk_http_get($zr[$zrodlo]['url'], 20);
    if ($raw === null) {
        return ['blad' => 'nie udalo sie pobrac ' . $zr[$zrodlo]['url']];
    }
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        return ['blad' => 'niepoprawny JSON'];
    }

    $poz = call_user_func($zr[$zrodlo]['parser'], $json);

    // Najnowsze najpierw — to one są "nowościami".
    usort($poz, function ($a, $b) { return strcmp($b['widziano'], $a['widziano']); });

    $stat = [
        'zrodlo' => $zrodlo, 'wszystkich' => count($poz), 'sprawdzonych' => 0,
        'pominietych_krotki_tytul' => 0, 'juz_w_katalogu' => 0, 'w_poczekalni' => 0,
        'trafionych' => 0, 'pustych' => 0, 'zapisanych' => 0,
        'przyklady_trafione' => [], 'przyklady_puste' => [],
    ];

    $start = microtime(true);
    if ($deadline === null) {
        $deadline = $start + 240;
    }

    foreach ($poz as $p) {
        if ($stat['sprawdzonych'] >= $limit) {
            break;
        }
        if (!lk_tytul_wystarczajacy($p['tytul'], $p['autor'])) {
            $stat['pominietych_krotki_tytul']++;
            continue;
        }

        // Najpierw po identyfikatorze ze źródła — jednoznaczny.
        if (lk_book_by_source($db, $p['zrodlo'], $p['id'])) {
            $stat['juz_w_katalogu']++;
            continue;
        }
        $slug = lk_slug($p['tytul'], $p['autor']);
        if (lk_book_by_slug($db, $slug)) {
            $stat['juz_w_katalogu']++;
            continue;
        }
        // Zapowiedź sprawdzana niedawno i bez ofert — odczekujemy.
        if (!$dryrun && lk_miss_pomijac($db, $slug)) {
            $stat['w_poczekalni']++;
            continue;
        }

        $stat['sprawdzonych']++;
        $r = lk_search($p['tytul'], $p['autor'], $cfg);

        if (!empty($r['groups'])) {
            $stat['trafionych']++;
            if (count($stat['przyklady_trafione']) < 8) {
                $stat['przyklady_trafione'][] = sprintf(
                    '%s | %s -> "%s" (%d ofert, od %s)',
                    $p['tytul'], $p['autor'] ?: '-',
                    $r['book']['title'], (int) $r['total'], lk_zl((float) lk_lowest($r['groups']))
                );
            }
            if (!$dryrun) {
                $id = lk_book_save($db, $r, $cfg);
                if ($id) {
                    lk_price_snapshot($db, $id, $r['groups']);
                    lk_book_meta($db, $id, $p);   // zapisuje source i source_id
                    lk_miss_usun($db, $slug);     // zapowiedź weszła do sprzedaży
                    $stat['zapisanych']++;
                }
            }
        } else {
            $stat['pustych']++;
            if (!$dryrun) {
                lk_miss_zapisz($db, $slug, $p);
            }
            if (count($stat['przyklady_puste']) < 8) {
                $stat['przyklady_puste'][] = $p['tytul'] . ' | ' . ($p['autor'] ?: '-');
            }
        }

        if (microtime(true) >= $deadline) {
            $stat['przerwano_czas'] = true;
            break;
        }
    }

    $stat['czas_s'] = round(microtime(true) - $start, 1);
    $stat['skutecznosc'] = $stat['sprawdzonych'] > 0
        ? round(100 * $stat['trafionych'] / $stat['sprawdzonych']) . '%'
        : '-';
    $stat['tryb'] = $dryrun ? 'PROBNY (nic nie zapisano)' : 'zapis do katalogu';

    return $stat;
}

/** Dopisuje pochodzenie i kategorię do rekordu w katalogu. */
function lk_book_meta(PDO $db, int $id, array $p): void
{
    try {
        $db->prepare('UPDATE books SET source=?, source_id=?, category=?, first_seen=? WHERE id=?')
           ->execute([$p['zrodlo'], $p['id'], $p['kategoria'], substr($p['widziano'], 0, 10), $id]);
    } catch (Throwable $e) {
        // Kolumny mogą jeszcze nie istnieć w starej bazie — nieistotne.
    }
}

/* ===================== feed produktowy ===================== */

/**
 * Pobiera POCZĄTEK pliku, nie całość.
 *
 * Feed ma kilkadziesiąt megabajtów. Do rozpoznania struktury wystarczy
 * kilka kilobajtów, a wczytywanie całości tylko po to, żeby zobaczyć
 * nazwy pól, byłoby marnotrawstwem po obu stronach.
 */
function lk_feed_probe(string $url, int $bajtow = 6000): array
{
    $ctx = stream_context_create(['http' => [
        'timeout' => 20,
        'header'  => "User-Agent: LowcaKsiazek/2.0\r\n",
    ]]);

    $fh = @fopen($url, 'rb', false, $ctx);
    if (!$fh) {
        return ['blad' => 'nie udalo sie otworzyc feedu'];
    }

    $buf = '';
    while (!feof($fh) && strlen($buf) < $bajtow) {
        $kawalek = fread($fh, 8192);
        if ($kawalek === false) {
            break;
        }
        $buf .= $kawalek;
    }

    // Rozmiar całości, jeśli serwer go podaje.
    $rozmiar = null;
    foreach ($http_response_header ?? [] as $h) {
        if (stripos($h, 'Content-Length:') === 0) {
            $rozmiar = (int) trim(substr($h, 15));
        }
    }
    fclose($fh);

    return ['tresc' => $buf, 'rozmiar' => $rozmiar];
}

/** Wyciąga nazwy pól z pierwszego powtarzalnego węzła. */
function lk_feed_pola(string $xml): array
{
    // Pierwszy element powtarzalny: szukamy drugiego wystąpienia tego samego tagu.
    if (!preg_match_all('/<([a-zA-Z_][\w:-]*)[\s>]/', $xml, $m)) {
        return [];
    }
    $licz = array_count_values($m[1]);
    arsort($licz);

    $pola = [];
    foreach ($licz as $tag => $ile) {
        $pola[] = $tag . ' x' . $ile;
        if (count($pola) >= 25) {
            break;
        }
    }
    return $pola;
}

/**
 * Pobiera feed na dysk. 200 MB, więc strumieniowo — bez wczytywania
 * całości do pamięci. Zapis do pliku tymczasowego i podmiana na końcu,
 * żeby przerwane pobieranie nie uszkodziło poprzedniej kopii.
 */
function lk_feed_download(array $cfg): array
{
    $cel = dirname($cfg['db_file']) . '/feed.xml';
    $tmp = $cel . '.tmp';
    $kat = dirname($cel);
    if (!is_dir($kat)) {
        @mkdir($kat, 0755, true);
    }
    lk_zabezpiecz_katalog($kat);

    $we = @fopen($cfg['feed_url'], 'rb');
    if (!$we) {
        return ['blad' => 'nie udalo sie otworzyc feedu'];
    }
    $wy = @fopen($tmp, 'wb');
    if (!$wy) {
        fclose($we);
        return ['blad' => 'brak prawa zapisu w ' . $kat];
    }

    $start = microtime(true);
    $bajty = 0;
    while (!feof($we)) {
        $k = fread($we, 262144);
        if ($k === false) {
            break;
        }
        $bajty += strlen($k);
        fwrite($wy, $k);
    }
    fclose($we);
    fclose($wy);

    if ($bajty < 1000000) {
        @unlink($tmp);
        return ['blad' => 'pobrano tylko ' . $bajty . ' bajtow - przerwane?'];
    }
    @rename($tmp, $cel);

    return [
        'plik'  => $cel,
        'MB'    => round($bajty / 1048576, 1),
        'czas_s'=> round(microtime(true) - $start, 1),
    ];
}

/** Kategoria wskazuje na książkę, a nie na zabawkę czy artykuł papierniczy. */
function lk_feed_ksiazka(string $cat): bool
{
    return stripos($cat, 'Książki') === 0 || stripos($cat, 'Ebooki') === 0
        || stripos($cat, 'Audiobooki') === 0;
}

/**
 * Import porcji z lokalnego pliku feedu.
 *
 * XMLReader czyta strumieniowo — pamięć nie rośnie niezależnie od tego,
 * czy plik ma 200 MB czy 2 GB. $od to liczba pozycji do pominięcia,
 * dzięki czemu kolejne przebiegi crona podejmują pracę tam, gdzie skończył
 * poprzedni.
 */
function lk_feed_import(PDO $db, array $cfg, int $od, int $ile, ?float $deadline = null): array
{
    $plik = dirname($cfg['db_file']) . '/feed.xml';
    if (!is_readable($plik)) {
        return ['blad' => 'brak pliku feed.xml - uruchom najpierw pobieranie'];
    }

    $r = new XMLReader();
    if (!@$r->open($plik)) {
        return ['blad' => 'nie udalo sie otworzyc feed.xml'];
    }

    $stat = ['pominietych' => 0, 'przejrzanych' => 0, 'dodanych' => 0,
             'nie_ksiazka' => 0, 'bez_isbn' => 0, 'juz_bylo' => 0, 'koniec_pliku' => false];
    $start = microtime(true);
    if ($deadline === null) {
        $deadline = $start + 60;
    }

    $licznik = 0;
    $db->beginTransaction();

    while ($r->read()) {
        if ($r->nodeType !== XMLReader::ELEMENT || $r->name !== 'o') {
            continue;
        }
        $licznik++;
        if ($licznik <= $od) {
            $stat['pominietych']++;
            continue;
        }
        if ($stat['przejrzanych'] >= $ile || microtime(true) >= $deadline) {
            break;
        }
        $stat['przejrzanych']++;

        $xml = $r->readOuterXML();
        $o = @simplexml_load_string($xml);
        if (!$o) {
            continue;
        }

        $cat = (string) $o->cat;
        if (!lk_feed_ksiazka($cat)) {
            $stat['nie_ksiazka']++;
            continue;
        }

        $attr = [];
        foreach ($o->attrs->a ?? [] as $a) {
            $attr[(string) $a['name']] = trim((string) $a);
        }

        $isbn = $attr['ISBN'] ?? ($attr['EAN'] ?? '');
        if ($isbn === '') {
            $stat['bez_isbn']++;
            continue;
        }

        // Autorzy bywają rozdzieleni pionową kreską. Do wyszukiwania
        // bierzemy pierwszego — BUY.BOX i tak dopasowuje po tytule.
        $autorzy = array_values(array_filter(array_map('trim', explode('|', $attr['Autor'] ?? ''))));
        $autor   = $autorzy[0] ?? '';

        $tytul = trim((string) $o->name);
        if ($tytul === '') {
            continue;
        }

        $dodano = lk_feed_insert($db, [
            'tytul'       => $tytul,
            'autor'       => $autor,
            'isbn'        => $isbn,
            'okladka'     => (string) ($o->imgs->main['url'] ?? ''),
            'kategoria'   => $cat,
            'wydawnictwo' => $attr['Wydawnictwo'] ?? '',
            /*
             * Rok wydania sprowadzony do sensownego zakresu.
             *
             * W feedach trafiają się śmieci: "29026", "246143", "2300023",
             * a nawet "978" — fragment ISBN-u, który wpadł do złego pola.
             * Bez tego reguła poziomów porównuje takie wartości z bieżącym
             * rokiem i książka z rokiem 2300023 ląduje na poziomie pierwszym.
             */
            'rok'         => lk_rok_sensowny($attr['Rok_wydania'] ?? ''),
            'stron'       => $attr['Ilosc_stron'] ?? 0,
            'oprawa'      => $attr['Oprawa'] ?? '',
            'cena'        => (float) ($o['price'] ?? 0) ?: null,
            'bestseller'  => (($attr['Bestseller'] ?? '') === 'true'),
        ]);

        $stat['dodanych'] += $dodano;
        $stat['juz_bylo'] += $dodano ? 0 : 1;
    }

    $db->commit();
    $stat['koniec_pliku'] = !$r->read() && $stat['przejrzanych'] < $ile;
    $r->close();

    $stat['pozycja']  = $licznik;
    $stat['czas_s']   = round(microtime(true) - $start, 1);
    return $stat;
}

/**
 * Skanuje pobrany feed i wypisuje WSZYSTKIE nazwy atrybutów z licznikami
 * i przykładami wartości.
 *
 * Importer czyta tylko pola, które zna — reszta przepada bez śladu.
 * Ten podgląd pokazuje, co jeszcze siedzi w pliku.
 */
function lk_feed_atrybuty(array $cfg, int $ile = 30000): array
{
    $plik = dirname($cfg['db_file']) . '/feed.xml';
    if (!is_readable($plik)) {
        return ['blad' => 'brak feed.xml'];
    }

    $r = new XMLReader();
    if (!@$r->open($plik)) {
        return ['blad' => 'nie udalo sie otworzyc feed.xml'];
    }

    $pola = [];
    $n = 0;

    while ($r->read() && $n < $ile) {
        if ($r->nodeType !== XMLReader::ELEMENT || $r->name !== 'o') {
            continue;
        }
        $n++;
        $o = @simplexml_load_string($r->readOuterXML());
        if (!$o) {
            continue;
        }
        foreach ($o->attrs->a ?? [] as $a) {
            $nazwa = (string) $a['name'];
            $wart  = trim((string) $a);
            if (!isset($pola[$nazwa])) {
                $pola[$nazwa] = ['ile' => 0, 'wartosci' => []];
            }
            $pola[$nazwa]['ile']++;
            if ($wart !== '' && count($pola[$nazwa]['wartosci']) < 6
                && !in_array($wart, $pola[$nazwa]['wartosci'], true)) {
                $pola[$nazwa]['wartosci'][] = mb_substr($wart, 0, 40, 'UTF-8');
            }
        }
    }
    $r->close();

    uasort($pola, function ($a, $b) { return $b['ile'] <=> $a['ile']; });
    return ['przejrzanych' => $n, 'pola' => $pola];
}


/* ===================== oferty z feedów sklepowych ===================== */

/**
 * Odczyt atrybutów niezależnie od układu feedu.
 *
 * TaniaKsiazka:  <attrs><a name="ISBN">..</a><a name="Autor">..</a></attrs>
 * Woblink:       <attr><a name="ISBN">..</a></attr> + <a name="Autor"> luzem
 *
 * Bez tego Woblink przechodziłby przez import bez autora i bez ISBN-u,
 * czyli w praktyce byłby cicho pomijany.
 */
function lk_feed_attrs(SimpleXMLElement $o): array
{
    $attr = [];

    // Warianty kontenera: attrs (TK) i attr (Woblink).
    foreach (['attrs', 'attr'] as $kontener) {
        if (isset($o->$kontener)) {
            foreach ($o->$kontener->a ?? [] as $a) {
                $nazwa = trim((string) $a['name']);
                if ($nazwa !== '') {
                    $attr[$nazwa] = trim((string) $a);
                }
            }
        }
    }

    // Atrybuty leżące bezpośrednio w <o> — tak ads4books podaje autora.
    foreach ($o->a ?? [] as $a) {
        $nazwa = trim((string) $a['name']);
        if ($nazwa !== '' && !isset($attr[$nazwa])) {
            $attr[$nazwa] = trim((string) $a);
        }
    }

    /*
     * Osobny znacznik <authors> — tak robi Woblink w generic_book
     * i generic_audiobook, choć w ads4books ten sam sklep używa
     * <a name="Autor">. Bez tej gałęzi dwa z trzech feedów Woblinka
     * zapisywałyby książki bez autora, po cichu i bez błędu.
     */
    if (empty($attr['Autor']) && isset($o->authors)) {
        $lista = [];
        // Wariant zagnieżdżony: <authors><author>X</author></authors>
        foreach ($o->authors->author ?? [] as $aut) {
            $t = trim((string) $aut);
            if ($t !== '') { $lista[] = $t; }
        }
        // Wariant płaski: <authors>X, Y</authors>
        if (!$lista) {
            $t = trim((string) $o->authors);
            if ($t !== '') { $lista[] = $t; }
        }
        if ($lista) {
            $attr['Autor'] = implode('|', $lista);
        }
    }

    return $attr;
}

/**
 * Rozpoznanie formatu na podstawie tego, co feed faktycznie podaje.
 * Kolejność ma znaczenie: audiobook sprawdzamy przed ebookiem, bo
 * "Format: MP3" bywa obok kategorii zawierającej słowo ebook.
 */
function lk_feed_format(string $url, string $cat, array $attr): string
{
    $wszystko = mb_strtolower($url . ' ' . $cat . ' ' . ($attr['Format'] ?? ''), 'UTF-8');

    if (strpos($wszystko, 'audiobook') !== false || strpos($wszystko, 'mp3') !== false) {
        return 'audiobook';
    }
    if (strpos($wszystko, 'ebook') !== false || strpos($wszystko, 'epub') !== false
        || strpos($wszystko, 'mobi') !== false) {
        return 'ebook';
    }
    if (!empty($attr['Oprawa'])) {
        return 'paper';
    }
    return 'paper';
}

/**
 * Sprowadza rok wydania do sensownego zakresu.
 *
 * Zwraca 0, gdy wartość nie wygląda na rok — lepiej brak informacji
 * niż liczba, która psuje reguły oparte na porównaniu z bieżącym rokiem.
 */
function lk_rok_sensowny($wartosc): int
{
    $r = (int) preg_replace('~[^0-9]~', '', (string) $wartosc);

    // Zakres: od wynalezienia druku do dwóch lat naprzód (zapowiedzi).
    if ($r >= 1450 && $r <= (int) date('Y') + 2) {
        return $r;
    }
    return 0;
}

/* ---------------- opisy z zaczytajsie.pl ---------------- */

/**
 * Pobiera opisy książek z zaczytajsie.pl.
 *
 * Serwis udostępnia dane przez publiczny odczyt z Supabase — nie ma
 * potrzeby wyciągania treści z kodu strony, więc nic się nie zepsuje
 * przy zmianie wyglądu tamtej witryny.
 *
 * Dopasowujemy PO ISBN. Porównywanie tytułów zawodzi — widzieliśmy to
 * przy "Skazie", gdzie dwie różne książki mają ten sam tytuł.
 *
 * Opisy zapisujemy jako 'surowy' i NIE pokazujemy. Kopia opisu wydawcy
 * konkurowałaby z zaczytajsie.pl w wynikach wyszukiwania, czyli
 * z własną stroną. Dopiero przepisany opis trafia na stronę.
 */
function lk_zaczytajsie_pobierz(array $cfg, string $tryb = 'wszystkie', int $od = 0): array
{
    $klucz = (string) ($cfg['zaczytajsie_klucz'] ?? '');
    $baza  = rtrim((string) ($cfg['zaczytajsie_url']
             ?? 'https://auth.zaczytajsie.pl/rest/v1/announcements'), '/');

    if ($klucz === '') {
        return ['blad' => 'brak klucza w konfiguracji', 'ksiazki' => []];
    }

    $pola = 'title,author,description,cover_url,genre,isbn,release_date,slug';
    $q = '?select=' . $pola . '&enabled=eq.true';

    $dzis = gmdate('Y-m-d');
    if ($tryb === 'zapowiedzi') {
        $q .= '&release_date=gte.' . $dzis . '&order=release_date.asc';
    } elseif ($tryb === 'nowosci') {
        $q .= '&release_date=lt.' . $dzis
            . '&release_date=gte.' . gmdate('Y-m-d', time() - 60 * 86400)
            . '&order=release_date.desc';
    } else {
        $q .= '&order=release_date.desc';
    }

    $ch = curl_init($baza . $q);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_HTTPHEADER     => [
            'apikey: ' . $klucz,
            'Authorization: Bearer ' . $klucz,
            // Supabase oddaje najwyżej 1000 wierszy naraz.
            'Range: 0-999',
        ],
    ]);
    $tresc = curl_exec($ch);
    $kod   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $blad  = curl_error($ch);
    curl_close($ch);

    if ($tresc === false || $kod >= 400) {
        return ['blad' => 'HTTP ' . $kod . ' ' . $blad, 'ksiazki' => []];
    }

    $j = json_decode((string) $tresc, true);
    if (!is_array($j)) {
        return ['blad' => 'zla odpowiedz', 'ksiazki' => []];
    }

    return ['blad' => '', 'ksiazki' => $j];
}

/**
 * Zapisuje pobrane opisy przy pasujących książkach.
 *
 * Dopasowanie po ISBN — jedyne pewne. Bez niego ryzykowalibyśmy
 * przypisanie opisu do innej książki o tym samym tytule.
 */
/**
 * Odkodowuje encje HTML z danych zaczytajsie.
 *
 * W tamtej bazie siedzą zapisy w rodzaju "&#34," zamiast cudzysłowu
 * i "&hellip;" zamiast wielokropka — ślad po wcześniejszym przetwarzaniu.
 * Bez odkodowania trafiłyby wprost na stronę.
 *
 * Uwaga na "&#34," z PRZECINKIEM zamiast średnika. To nietypowy zapis,
 * którego zwykłe odkodowanie nie rozpozna, więc poprawiamy go osobno.
 */
function lk_odkoduj_encje(string $t): string
{
    // Przecinek zamiast średnika — poprawiamy przed odkodowaniem.
    $t = preg_replace('~&(#\d{2,5}|[a-z]{2,8}),~i', '&$1;', $t) ?? $t;

    // Podwójne kodowanie zdarza się, gdy tekst przeszedł przez dwa systemy.
    for ($i = 0; $i < 3; $i++) {
        $nowy = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($nowy === $t) { break; }
        $t = $nowy;
    }

    // Znaczniki HTML w opisie nam niepotrzebne — akapity zostają jako puste linie.
    $t = preg_replace('~<\s*br\s*/?>~i', "\n", $t) ?? $t;
    $t = preg_replace('~</\s*p\s*>~i', "\n\n", $t) ?? $t;
    $t = strip_tags($t);

    // Porządki: spacja nierozdzielająca, myślniki, odstępy i puste linie.
    $t = str_replace("\xC2\xA0", ' ', $t);

    // Długie myślniki na krótkie — jak w reszcie serwisu.
    $t = str_replace(["\xE2\x80\x94", "\xE2\x80\x93"], '-', $t);
    $t = preg_replace('~[ \t]+~', ' ', $t) ?? $t;
    $t = preg_replace('~\n{3,}~', "\n\n", $t) ?? $t;

    return trim($t);
}

function lk_zaczytajsie_zapisz(PDO $db, array $ksiazki, bool $probny = true): array
{
    $stat = ['przejrzanych' => 0, 'bez_isbn' => 0, 'bez_opisu' => 0,
             'nie_w_katalogu' => 0, 'juz_maja' => 0, 'zapisanych' => 0,
             'do_magazynu' => 0, 'przyklady' => []];

    $db->exec("
        CREATE TABLE IF NOT EXISTS opisy_zewnetrzne (
            isbn     TEXT PRIMARY KEY,
            opis     TEXT NOT NULL,
            zrodlo   TEXT NOT NULL DEFAULT '',
            tytul    TEXT NOT NULL DEFAULT '',
            pobrany  INTEGER NOT NULL DEFAULT 0
        )");


    $szukaj = $db->prepare("SELECT id, slug, title, opis_stan FROM books
                            WHERE isbn = ? LIMIT 1");
    $zapisz = $db->prepare("UPDATE books
                            SET opis = ?, opis_stan = 'surowy', opis_zrodlo = ?
                            WHERE id = ?");

    /*
     * KAŻDY opis trafia do magazynu, także dla książek spoza katalogu.
     *
     * Ponad połowa dotyczy zapowiedzi, których partner jeszcze nie zna.
     * Gdy książka dostanie oferty, opis przypisze się sam — bez ponownego
     * pobierania z zaczytajsie.
     */
    /*
     * Tabela 'opisy' jest już zajęta przez wewnętrzny mechanizm
     * dopasowywania — ma klucz po identyfikatorze książki. Nasza trzyma
     * opisy po ISBN, więc musi być osobna.
     */
$doMagazynu = $db->prepare("INSERT INTO opisy_zewnetrzne
                                  (isbn, opis, zrodlo, tytul, pobrany)
                                VALUES (?,?,?,?,?)
                                ON CONFLICT(isbn) DO UPDATE SET
                                  opis = excluded.opis,
                                  zrodlo = excluded.zrodlo,
                                  pobrany = excluded.pobrany");

    /*
     * JEDNA transakcja na wszystko.
     *
     * Bez niej SQLite zapisuje każdy wiersz osobno na dysk — przy 800
     * pozycjach serwer przerywał żądanie po przekroczeniu czasu.
     * W transakcji to ułamek sekundy.
     */
    if (!$probny) {
        $db->beginTransaction();
    }

    foreach ($ksiazki as $k) {
        $stat['przejrzanych']++;

        $isbn = preg_replace('~[^0-9X]~i', '', (string) ($k['isbn'] ?? '')) ?? '';
        if (strlen($isbn) !== 13 && strlen($isbn) !== 10) {
            $stat['bez_isbn']++;
            continue;
        }

        $opis = lk_odkoduj_encje((string) ($k['description'] ?? ''));
        if (mb_strlen($opis, 'UTF-8') < 80) {
            $stat['bez_opisu']++;
            continue;
        }

        // Do magazynu zawsze — niezależnie od tego, czy książka już jest.
        if (!$probny) {
            $doMagazynu->execute([
                $isbn, $opis,
                'zaczytajsie:' . (string) ($k['slug'] ?? ''),
                lk_odkoduj_encje((string) ($k['title'] ?? '')),
                time(),
            ]);
        }
        $stat['do_magazynu']++;

        $szukaj->execute([$isbn]);
        $rek = $szukaj->fetch();
        $szukaj->closeCursor();

        if (!$rek) {
            $stat['nie_w_katalogu']++;
            continue;
        }

        // Nie nadpisujemy opisu już przepisanego na własny.
        if ((string) $rek['opis_stan'] === 'wlasny') {
            $stat['juz_maja']++;
            continue;
        }

        if (!$probny) {
            $zapisz->execute([
                $opis,
                'zaczytajsie:' . (string) ($k['slug'] ?? ''),
                (int) $rek['id'],
            ]);
        }

        $stat['zapisanych']++;
        if (count($stat['przyklady']) < 12) {
            $stat['przyklady'][] = [
                'tytul' => lk_odkoduj_encje((string) $rek['title']),
                'poczatek' => mb_substr($opis, 0, 90, 'UTF-8'),
                'slug'  => (string) $rek['slug'],
                'znaki' => mb_strlen($opis, 'UTF-8'),
            ];
        }
    }

    if (!$probny && $db->inTransaction()) {
        $db->commit();
    }

    return $stat;
}

/**
 * Przypisuje opisy z magazynu do książek, które właśnie się pojawiły.
 *
 * Ponad połowa opisów z zaczytajsie dotyczy zapowiedzi bez ofert — te
 * nie mają wpisu w katalogu. Gdy książka dostanie pierwszą ofertę,
 * opis przypisuje się sam, bez ponownego pobierania.
 */
function lk_opisy_zew_przypisz(PDO $db): int
{
    $st = $db->prepare("
        UPDATE books
        SET opis = (SELECT o.opis FROM opisy_zewnetrzne o WHERE o.isbn = books.isbn),
            opis_stan = 'surowy',
            opis_zrodlo = (SELECT o.zrodlo FROM opisy_zewnetrzne o WHERE o.isbn = books.isbn)
        WHERE opis = '' AND isbn != '' AND priced = 1
          AND EXISTS (SELECT 1 FROM opisy_zewnetrzne o WHERE o.isbn = books.isbn)");
    $st->execute();
    return $st->rowCount();
}

/** Ile opisów czeka w magazynie na książkę. */
function lk_opisy_zew_czekaja(PDO $db): int
{
    try {
        return (int) $db->query("
            SELECT COUNT(*) FROM opisy_zewnetrzne o
            WHERE NOT EXISTS (SELECT 1 FROM books b
                              WHERE b.isbn = o.isbn AND b.opis != '')")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/* ========================== FEEDY SKLEPOWE =========================== */

/**
 * Mapowanie feedów sklepowych.
 *
 * Każdy sklep buduje swój XML inaczej. Zamiast rozbudowywać parser
 * o kolejne gałęzie warunkowe — co przy dwudziestu sklepach zamieniłoby
 * go w plątaninę wyjątków — opisujemy tutaj, GDZIE w danym pliku leży
 * każda potrzebna informacja.
 *
 * Dodanie sklepu = jeden wpis poniżej. Bez dotykania kodu.
 *
 * Zaobserwowane warianty (stan na 30.07.2026), każdy potwierdzony
 * na prawdziwym rekordzie:
 *
 *   Woblink ads4books      <a name="Autor"> luzem w <o>, kontener <attr>
 *   Woblink generic_*      <authors>, kontener <attr>
 *   TaniaKsiazka           kontener <attrs>, EAN + ISBN, Oprawa, Bestseller
 *   Świat Książki          kontener <attrs>, BRAK autora, cena 33.500000
 *   Audioteka              ISBN jako ATRYBUT <o>, pola Lektor i Długość
 *
 * Klucze wpisu:
 *   url      — adres pliku
 *   sklep    — nazwa wyświetlana użytkownikowi
 *   format   — paper | ebook | audiobook | auto (rozpoznanie z danych)
 *   rekord   — nazwa znacznika pojedynczej oferty (domyślnie "o")
 *   isbn     — skąd wziąć ISBN: 'pole:ISBN', 'pole:EAN', 'atrybut:ISBN'
 *   autor    — 'pole:Autor', 'tag:authors', 'brak'
 *   cena     — domyślnie 'atrybut:price'
 */

function lk_feedy_sklepow(): array
{
    return [

        'woblink-ebook' => [
            'url'    => 'https://woblink.com/ads4books.xml',
            'sklep'  => 'Woblink.com',
            'format' => 'ebook',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'pole:Autor',
        ],

        'woblink-audiobook' => [
            'url'    => 'https://woblink.com/generic_audiobook.xml',
            'sklep'  => 'Woblink.com',
            'format' => 'audiobook',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'tag:authors',
        ],

        'woblink-ksiazka' => [
            'url'    => 'https://woblink.com/generic_book.xml',
            'sklep'  => 'Woblink.com',
            'format' => 'paper',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'tag:authors',
        ],

        'taniaksiazka' => [
            'url'    => 'https://cf-tk.statiki.pl/images/integracje/ads4books.xml',
            'sklep'  => 'TaniaKsiazka.pl',
            'format' => 'auto',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'pole:Autor',
        ],

        'swiatksiazki-ksiazka' => [
            'url'    => 'https://www.swiatksiazki.pl/media/sample/a732b918/bb/bb-ksiazka.xml',
            'sklep'  => 'swiatksiazki.pl',
            'format' => 'paper',
            'isbn'   => 'pole:ISBN',
            // Ten feed NIE zawiera autora — pole "Producent" to wydawnictwo.
            // Autora dobieramy po ISBN-ie z innych źródeł.
            'autor'  => 'brak',
        ],

        'swiatksiazki-ebook' => [
            'url'    => 'https://www.swiatksiazki.pl/media/sample/a732b918/bb/bb-ebook.xml',
            'sklep'  => 'swiatksiazki.pl',
            'format' => 'ebook',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'brak',
        ],


        /* --- sklepy dodane 30.07, struktura potwierdzona na rekordach --- */

        'dadada' => [
            'url'    => 'https://dadada.pl/BuyBox/products-vpbtzF9S.xml',
            'sklep'  => 'dadada.pl',
            'format' => 'auto',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'pole:Autor',
        ],

        'ebookpoint-ebook' => [
            'url'    => 'https://ebookpoint.pl/plugins/new/xml/external/imbiria_ebook_ebookpoint.xml',
            'sklep'  => 'Ebookpoint.pl',
            'format' => 'ebook',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'pole:Autor',
        ],

        'ebookpoint-audiobook' => [
            'url'    => 'https://ebookpoint.pl/plugins/new/xml/external/imbiria_mp3_ebookpoint.xml',
            'sklep'  => 'Ebookpoint.pl',
            'format' => 'audiobook',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'pole:Autor',
        ],

        'ebookpoint-ksiazka' => [
            'url'    => 'https://ebookpoint.pl/plugins/new/xml/external/imbiria_druk_ebookpoint.xml',
            'sklep'  => 'Ebookpoint.pl',
            'format' => 'paper',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'pole:Autor',
        ],

        // Mimo nazwy "ceneo" struktura jest taka sama jak w feedach BUY.BOX.
        'virtualo-ebook' => [
            'url'    => 'https://virtualo.pl/data/ceneo_ebooks.xml',
            'sklep'  => 'Virtualo',
            'format' => 'ebook',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'pole:Autor',
        ],

        'virtualo-audiobook' => [
            'url'    => 'https://virtualo.pl/data/ceneo_audio.xml',
            'sklep'  => 'Virtualo',
            'format' => 'audiobook',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'pole:Autor',
        ],

        // Ten sam dostawca co TaniaKsiazka (statiki.pl) i ten sam format —
        // ma nawet flagę Bestseller. Dwa firmowe adresy gandalf.com.pl
        // nie odpowiadały, ten działa.
        'gandalf' => [
            'url'    => 'https://cf-gd.statiki.pl/images/integracje/ads4books.xml',
            'sklep'  => 'Gandalf.com.pl',
            'format' => 'auto',
            'isbn'   => 'pole:ISBN',
            'autor'  => 'pole:Autor',
        ],

        /*
         * Publio — INNY STANDARD niż pozostałe feedy.
         * Rekord to <product>, a wszystkie wartości są osobnymi
         * znacznikami zamiast atrybutów i pól <a name="...">.
         */
        'publio' => [
            'url'    => 'https://publio.pl/files/xml/comparator.xml',
            'sklep'  => 'Publio.pl',
            'format' => 'auto',
            'rekord' => 'product',
            'isbn'   => 'znacznik:isbns',
            'autor'  => 'znacznik:authors',
            'cena'   => 'znacznik:price',
            'tytul'  => 'znacznik:title',
            'url_p'  => 'znacznik:productUrl',
            'okladka'=> 'znacznik:imageUrl',
            'fmt_z'  => 'znacznik:formats',
        ],

        'audioteka' => [
            'url'    => 'https://static.audioteka.com/pl/integration/Catalog_buybox.xml',
            'sklep'  => 'audioteka.com',
            'format' => 'audiobook',
            // UWAGA: Audioteka trzyma ISBN jako atrybut <o>, nie jako pole.
            // Bez tego wpisu cały sklep byłby po cichu pomijany.
            'isbn'   => 'atrybut:ISBN',
            'autor'  => 'pole:Autor',
        ],
    ];
}

/**
 * Wyciąga wartość według opisu z mapowania.
 * $gdzie: 'pole:NAZWA' | 'atrybut:NAZWA' | 'tag:NAZWA' | 'brak'
 */
function lk_feed_pobierz(SimpleXMLElement $o, array $attr, string $gdzie): string
{
    if ($gdzie === '' || $gdzie === 'brak') {
        return '';
    }

    [$typ, $nazwa] = array_pad(explode(':', $gdzie, 2), 2, '');

    if ($typ === 'pole') {
        return trim((string) ($attr[$nazwa] ?? ''));
    }

    if ($typ === 'atrybut') {
        return trim((string) ($o[$nazwa] ?? ''));
    }

    /*
     * 'znacznik:NAZWA' — wartość jako bezpośredni element potomny.
     * Tak zbudowane jest Publio: <price>7.10</price>, <title>...</title>.
     * Różni się od 'tag' tym, że bierze wartość samego elementu,
     * a nie listę jego dzieci.
     */
    if ($typ === 'znacznik') {
        return isset($o->$nazwa) ? trim((string) $o->$nazwa) : '';
    }

    if ($typ === 'tag') {
        if (!isset($o->$nazwa)) {
            return '';
        }
        $lista = [];
        // Wariant zagnieżdżony: <authors><author>X</author></authors>
        foreach ($o->$nazwa->children() as $dziecko) {
            $t = trim((string) $dziecko);
            if ($t !== '') { $lista[] = $t; }
        }
        // Wariant płaski: <authors>X</authors>
        if (!$lista) {
            $t = trim((string) $o->$nazwa);
            if ($t !== '') { $lista[] = $t; }
        }
        return implode('|', $lista);
    }

    return '';
}

/**
 * Import jednego feedu sklepowego, porcjami.
 *
 * Feedy mają po 100–200 MB, więc XMLReader czyta strumieniowo, a pozycja
 * jest zapamiętywana w bazie — kolejne wywołanie podejmuje pracę tam,
 * gdzie skończyło poprzednie. Nic nie trzeba przepisywać ręcznie.
 */
function lk_feed_sklep_import(PDO $db, array $cfg, string $klucz, int $ile, ?float $deadline = null): array
{
    $feedy = lk_feedy_sklepow();
    if (!isset($feedy[$klucz])) {
        return ['blad' => 'nieznany feed: ' . $klucz];
    }
    $f = $feedy[$klucz];

    $plik = dirname($cfg['db_file']) . '/feed-' . preg_replace('~[^a-z0-9-]~i', '', $klucz) . '.xml';
    if (!is_readable($plik)) {
        return ['blad' => 'brak pliku ' . basename($plik) . ' - pobierz go najpierw'];
    }

    $r = new XMLReader();
    if (!@$r->open($plik)) {
        return ['blad' => 'nie udalo sie otworzyc ' . basename($plik)];
    }

    $rekord = $f['rekord'] ?? 'o';
    $od     = (int) lk_meta_get($db, 'feedpos:' . $klucz, '0');
    $start  = microtime(true);
    if ($deadline === null) {
        $deadline = $start + 60;
    }

    $stat = ['zrodlo' => $klucz, 'sklep' => $f['sklep'], 'pominietych' => 0,
             'przejrzanych' => 0, 'zapisanych' => 0, 'bez_isbn' => 0, 'bez_ceny' => 0];

    $licznik = 0;
    $db->beginTransaction();

    while ($r->read()) {
        if ($r->nodeType !== XMLReader::ELEMENT || $r->name !== $rekord) {
            continue;
        }
        $licznik++;
        if ($licznik <= $od) {
            $stat['pominietych']++;
            continue;
        }
        if ($stat['przejrzanych'] >= $ile || microtime(true) >= $deadline) {
            break;
        }
        $stat['przejrzanych']++;

        $o = @simplexml_load_string($r->readOuterXML());
        if (!$o) {
            continue;
        }

        $attr = lk_feed_attrs($o);
        $surowy = lk_feed_pobierz($o, $attr, $f['isbn'] ?? 'pole:ISBN');

        // Pole bywa listą (Publio: <isbns>), więc rozbijamy i bierzemy
        // pierwszy fragment wyglądający na poprawny numer.
        $isbn = '';
        foreach (preg_split('~[,;\s|]+~', $surowy) ?: [] as $kandydat) {
            $czysty = preg_replace('~[^0-9Xx]~', '', $kandydat);
            if ($czysty !== null && strlen($czysty) >= 10) {
                $isbn = $czysty;
                break;
            }
        }

        if ($isbn === '' || strlen($isbn) < 10) {
            $stat['bez_isbn']++;
            continue;
        }

        // Cena: domyślnie atrybut price, ale feedy pokroju Publio trzymają
        // ją w osobnym znaczniku — wtedy mapowanie wskazuje gdzie.
        $cena = !empty($f['cena'])
            ? (float) str_replace(',', '.', lk_feed_pobierz($o, $attr, $f['cena']))
            : (float) str_replace(',', '.', (string) ($o['price'] ?? 0));

        if ($cena <= 0) {
            $stat['bez_ceny']++;
            continue;
        }

        $url = !empty($f['url_p'])
            ? lk_feed_pobierz($o, $attr, $f['url_p'])
            : (string) ($o['url'] ?? '');

        $cat = (string) ($o->cat ?? '');

        // Format bywa w osobnym znaczniku (Publio: <formats>mp3</formats>).
        $wskazowka = !empty($f['fmt_z']) ? lk_feed_pobierz($o, $attr, $f['fmt_z']) : '';

        $format = ($f['format'] ?? 'auto') === 'auto'
            ? lk_feed_format($url, $cat . ' ' . $wskazowka, $attr)
            : $f['format'];

        // Autorzy bywają rozdzieleni kreską — bierzemy pierwszego.
        $autor = lk_feed_pobierz($o, $attr, $f['autor'] ?? 'brak');
        if ($autor !== '') {
            $czesci = array_values(array_filter(array_map('trim', explode('|', $autor))));
            $autor  = $czesci[0] ?? '';
        }

        lk_oferta_zapisz($db, [
            'isbn'     => $isbn,
            'sklep'    => $f['sklep'],
            'format'   => $format,
            'cena'     => round($cena, 2),
            'cena_baz' => isset($o['price_base']) ? round((float) $o['price_base'], 2) : null,
            'url'      => $url,
            'tytul'    => lk_tytul_oczysc(!empty($f['tytul'])
                              ? lk_feed_pobierz($o, $attr, $f['tytul'])
                              : (string) ($o->name ?? '')),
            'autor'    => $autor,
            'okladka'  => !empty($f['okladka'])
                              ? lk_feed_pobierz($o, $attr, $f['okladka'])
                              : (string) ($o->imgs->main['url'] ?? ''),
            'zrodlo'   => $klucz,
            'opis'     => lk_opis_oczysc((string) ($o->desc ?? '')),
        ]);
        $stat['zapisanych']++;
    }

    $db->commit();

    $koniec = $stat['przejrzanych'] < $ile;
    lk_meta_set($db, 'feedpos:' . $klucz, $koniec ? '0' : (string) $licznik);

    $r->close();
    $stat['pozycja'] = $licznik;
    $stat['koniec']  = $koniec;
    $stat['czas_s']  = round(microtime(true) - $start, 1);
    return $stat;
}

/** Pobiera feed sklepu na dysk, pod nazwą zależną od klucza. */
function lk_feed_sklep_pobierz(array $cfg, string $klucz): array
{
    $feedy = lk_feedy_sklepow();
    if (!isset($feedy[$klucz])) {
        return ['blad' => 'nieznany feed: ' . $klucz];
    }

    $cel = dirname($cfg['db_file']) . '/feed-' . preg_replace('~[^a-z0-9-]~i', '', $klucz) . '.xml';
    $tmp = $cel . '.tmp';
    lk_zabezpiecz_katalog(dirname($cel));

    $we = @fopen($feedy[$klucz]['url'], 'rb');
    if (!$we) {
        return ['blad' => 'nie udalo sie otworzyc ' . $feedy[$klucz]['url']];
    }
    $wy = @fopen($tmp, 'wb');
    if (!$wy) {
        fclose($we);
        return ['blad' => 'brak prawa zapisu'];
    }

    $start = microtime(true);
    $bajty = 0;
    while (!feof($we)) {
        $k = fread($we, 262144);
        if ($k === false) { break; }
        $bajty += strlen($k);
        fwrite($wy, $k);
    }
    fclose($we);
    fclose($wy);

    if ($bajty < 100000) {
        @unlink($tmp);
        return ['blad' => 'pobrano tylko ' . $bajty . ' bajtow - przerwane?'];
    }
    @rename($tmp, $cel);

    return ['MB' => round($bajty / 1048576, 1), 'czas_s' => round(microtime(true) - $start, 1)];
}


/**
 * Czyszczenie tytułu z dopisków marketingowych.
 *
 * WĄSKO I CELOWO. Podgląd na 530 tys. ofert pokazał, że pionowa kreska
 * w 99% przypadków jest częścią prawdziwego tytułu:
 *   "20 poemes | 20 wierszy"
 *   "Kazusy | Diagramy | Testy"
 *   "PRL i skok do neoliberalizmu I JARUZELSKI | SOLIDARNOŚĆ | ZDRADA ELIT"
 *
 * Wycinanie wszystkiego po kresce okaleczyłoby setki poprawnych tytułów.
 * Zaśmiecenie pochodzi wyłącznie z feedu Świata Książki i ma jedną,
 * powtarzalną postać — i tylko ją usuwamy.
 *
 * Nawiasów NIE ruszamy: prawie zawsze niosą numer tomu albo nazwę serii.
 */
function lk_tytul_oczysc(string $t): string
{
    $t = trim($t);
    if ($t === '') {
        return $t;
    }

    // Encje HTML w danych źródłowych (&ndash; itp.)
    $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    // Dopisek Świata Książki: "| Odbiór w księgarni za 0 zł lub wysyłka..."
    // Wymagamy kreski ORAZ słowa "odbiór/odbior" tuż za nią — sama kreska
    // to za mało, bo bywa częścią tytułu.
    $t = (string) preg_replace('~\s*\|\s*Odbi[oó]r\s+w\s+ksi[eę]garni.*$~ui', '', $t);

    // Ten sam dopisek bywa też bez kreski, po myślniku.
    $t = (string) preg_replace('~\s*[-–—]\s*Odbi[oó]r\s+w\s+ksi[eę]garni.*$~ui', '', $t);

    // Zbędne białe znaki i osierocone separatory na końcu.
    $t = (string) preg_replace('~\s+~u', ' ', $t);
    $t = trim($t, " \t\n\r|-–—,;");

    return trim($t);
}


/* ===================== linki partnerskie ===================== */

/**
 * Dopasowanie nazwy sklepu z feedu do nazwy zwracanej przez BUY.BOX.
 *
 * W feedach mamy m.in. "swiatksiazki.pl", "Woblink.com", "audioteka.com".
 * BUY.BOX zwraca własne zapisy tych samych sklepów. Porównujemy po
 * uproszczonej postaci: małe litery, bez domeny i znaków niealfanumerycznych.
 * "Świat Książki" i "swiatksiazki.pl" sprowadzą się do "swiatksiazki".
 */
function lk_sklep_klucz(string $nazwa): string
{
    $n = mb_strtolower(trim($nazwa), 'UTF-8');
    $n = str_replace(
        ['ą','ć','ę','ł','ń','ó','ś','ź','ż'],
        ['a','c','e','l','n','o','s','z','z'],
        $n
    );
    // Odcinamy końcówki domenowe i wszystko poza literami i cyframi.
    $n = preg_replace('~\.(pl|com|com\.pl|eu|net)$~', '', $n);
    $n = preg_replace('~[^a-z0-9]~', '', (string) $n);
    return (string) $n;
}

/**
 * Buduje link partnerski dla konkretnej oferty.
 *
 * Ceny mamy z feedów, ale linki muszą iść przez BUY.BOX — inaczej nie ma
 * prowizji. Pytamy więc o tytuł i autora dopiero w chwili kliknięcia
 * i wybieramy z odpowiedzi ofertę tego samego sklepu i formatu.
 *
 * Zwraca adres docelowy albo null, gdy nie udało się dopasować.
 */
function lk_link_partnerski(array $cfg, string $tytul, string $autor,
                            string $sklep, string $format, ?array &$diag = null): ?string
{
    if (trim($tytul) === '') {
        return null;
    }

    $params = ['name' => $tytul];
    if (trim($autor) !== '') {
        $params['info'] = $autor;
    }

    $res = lk_buybox_fetch($params, $cfg, $diag);
    if (empty($res['offers'])) {
        return null;
    }

    $szukany = lk_sklep_klucz($sklep);

    // Najpierw ten sam sklep ORAZ ten sam format — najwierniejsze trafienie.
    foreach ($res['offers'] as $o) {
        if (lk_sklep_klucz($o['shop']) === $szukany && $o['format'] === $format) {
            return $o['url'];
        }
    }

    // Potem sam sklep, bez względu na format: lepiej trafić do właściwej
    // księgarni w innym wydaniu niż nie trafić wcale.
    foreach ($res['offers'] as $o) {
        if (lk_sklep_klucz($o['shop']) === $szukany) {
            return $o['url'];
        }
    }

    return null;
}

/**
 * Oczyszcza opis wydawcy z feedu.
 *
 * <desc> zawiera HTML przygotowany przez sklep — akapity, pogrubienia,
 * czasem całe bloki marketingowe. Wpuszczenie tego wprost na stronę
 * oznaczałoby cudze znaczniki w naszym układzie i ryzyko wstrzyknięcia
 * skryptu, więc zostawiamy wyłącznie akapity i proste wyróżnienia.
 */
function lk_opis_oczysc(string $html): string
{
    $t = trim($html);
    if ($t === '') {
        return '';
    }

    // Wycinamy to, co nigdy nie powinno trafić na stronę.
    $t = preg_replace('~<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\\1>~is', '', $t);
    $t = preg_replace('~<[^>]*\son\w+\s*=~i', '<span ', (string) $t);

    // Zostają tylko znaczniki niosące strukturę tekstu.
    $t = strip_tags((string) $t, '<p><br><b><strong><i><em><ul><ol><li>');

    // Atrybuty są zbędne — style i klasy sklepu psułyby nasz układ.
    $t = preg_replace('~<([a-z]+)[^>]*>~i', '<$1>', (string) $t);

    // Puste akapity i nadmiar odstępów.
    $t = preg_replace('~<p>\s*(<br>\s*)*</p>~i', '', (string) $t);
    $t = preg_replace('~(<br>\s*){3,}~i', '<br><br>', (string) $t);
    $t = preg_replace('~\s{2,}~', ' ', (string) $t);

    $t = trim((string) $t);

    // Bardzo krótkie opisy to zwykle śmieci w rodzaju "Brak opisu".
    if (mb_strlen(strip_tags($t), 'UTF-8') < 40) {
        return '';
    }

    return $t;
}

/**
 * Automatyczny cykl feedów, sterowany z crona.
 *
 * Piętnaście feedów po 100-300 MB nie zmieści się w jednym przebiegu,
 * więc pracujemy jednym na raz i zapamiętujemy, gdzie skończyliśmy.
 * Stan trzymamy w tabeli meta:
 *
 *   feedcykl:aktywny  — klucz feedu obecnie przetwarzanego
 *   feedcykl:etap     — 'pobieranie' albo 'import'
 *   feedcykl:runda    — znacznik czasu ostatniego pełnego obiegu
 *
 * Pełny obieg przez wszystkie sklepy zajmie kilka godzin i powtórzy się
 * raz na dobę. Ceny w feedach i tak nie zmieniają się częściej.
 */
function lk_feedy_cykl(PDO $db, array $cfg, float $deadline): array
{
    $feedy  = array_keys(lk_feedy_sklepow());
    $odstep = max(3600, (int) ($cfg['feed_odstep'] ?? 86400));

    $aktywny = lk_meta_get($db, 'feedcykl:aktywny', '');
    $etap    = lk_meta_get($db, 'feedcykl:etap', 'pobieranie');

    // Nic w toku — sprawdzamy, czy pora na nowy obieg.
    if ($aktywny === '' || !in_array($aktywny, $feedy, true)) {
        $ostatnia = (int) lk_meta_get($db, 'feedcykl:runda', '0');
        if ($ostatnia > time() - $odstep) {
            return ['stan' => 'czeka', 'do_nastepnej_h' => round(($ostatnia + $odstep - time()) / 3600, 1)];
        }
        $aktywny = $feedy[0];
        $etap    = 'pobieranie';
        lk_meta_set($db, 'feedcykl:aktywny', $aktywny);
        lk_meta_set($db, 'feedcykl:etap', $etap);
    }

    if ($etap === 'pobieranie') {
        $w = lk_feed_sklep_pobierz($cfg, $aktywny);
        if (!empty($w['blad'])) {
            // Nie blokujemy całego cyklu jednym niedziałającym feedem.
            lk_feedy_cykl_dalej($db, $feedy, $aktywny);
            return ['stan' => 'blad_pobierania', 'feed' => $aktywny, 'blad' => $w['blad']];
        }
        lk_meta_set($db, 'feedcykl:etap', 'import');
        lk_meta_set($db, 'feedpos:' . $aktywny, '0');
        return ['stan' => 'pobrano', 'feed' => $aktywny, 'MB' => $w['MB'], 'czas_s' => $w['czas_s']];
    }

    // Etap importu — porcjami, aż do końca pliku.
    $i = lk_feed_sklep_import($db, $cfg, $aktywny, 200000, $deadline);
    if (!empty($i['blad'])) {
        lk_feedy_cykl_dalej($db, $feedy, $aktywny);
        return ['stan' => 'blad_importu', 'feed' => $aktywny, 'blad' => $i['blad']];
    }

    if (!empty($i['koniec'])) {
        // Plik przerobiony — kasujemy go i przechodzimy do następnego sklepu.
        @unlink(dirname($cfg['db_file']) . '/feed-' . preg_replace('~[^a-z0-9-]~i', '', $aktywny) . '.xml');
        lk_feedy_cykl_dalej($db, $feedy, $aktywny);
        return ['stan' => 'skonczony', 'feed' => $aktywny,
                'zapisanych' => $i['zapisanych'], 'przejrzanych' => $i['przejrzanych']];
    }

    return ['stan' => 'w_toku', 'feed' => $aktywny,
            'zapisanych' => $i['zapisanych'], 'pozycja' => $i['pozycja']];
}

/** Przechodzi do kolejnego feedu, a po ostatnim zamyka obieg. */
function lk_feedy_cykl_dalej(PDO $db, array $feedy, string $aktywny): void
{
    $i = array_search($aktywny, $feedy, true);
    $nastepny = ($i === false || $i + 1 >= count($feedy)) ? '' : $feedy[$i + 1];

    lk_meta_set($db, 'feedcykl:aktywny', $nastepny);
    lk_meta_set($db, 'feedcykl:etap', 'pobieranie');

    if ($nastepny === '') {
        // Obieg zamknięty — kolejny dopiero po upływie odstępu.
        lk_meta_set($db, 'feedcykl:runda', (string) time());
    }
}

/* ---------------- oferty używane z feedów ---------------- */

/**
 * Oferty używanych egzemplarzy — własne źródło, obok BUY.BOX.
 *
 * Dlaczego osobno: BUY.BOX podaje jedną cenę na sklep i nie rozróżnia
 * stanu egzemplarza. Bookseller ma w feedzie 46 tys. używanych książek
 * z opisanym stopniem zużycia ("bardzo dobry", "lekkie ślady używania")
 * oraz numerami ISBN — czyli dokładnie to, czego brakuje.
 *
 * Przekierowanie idzie przez BUY.BOX, bo tylko wtedy nalicza się
 * prowizja. Sprawdzone: adres docelowy dostaje parametry abpid,
 * abpcid i bbclid.
 */
function lk_uzywane_schema(PDO $db): void
{
    $db->exec("
        CREATE TABLE IF NOT EXISTS uzywane (
            isbn      TEXT NOT NULL,
            sklep     TEXT NOT NULL,
            id_sklepu TEXT NOT NULL DEFAULT '',
            stan      TEXT NOT NULL DEFAULT '',
            cena      REAL NOT NULL DEFAULT 0,
            url       TEXT NOT NULL DEFAULT '',
            tytul     TEXT NOT NULL DEFAULT '',
            dostepna  INTEGER NOT NULL DEFAULT 1,
            updated   TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (isbn, sklep, id_sklepu)
        )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_uzywane_isbn ON uzywane(isbn, cena)");
}

/**
 * Rozpoznaje stan egzemplarza z etykiety sklepu.
 *
 * Pole g:condition jest bezużyteczne — wszystkie 158 tys. pozycji ma
 * tam "new". Prawdziwy stan siedzi w custom_label_0.
 */
function lk_uzywana_stan(string $etykieta): ?string
{
    $e = mb_strtolower(trim($etykieta), 'UTF-8');

    if ($e === '' || $e === 'nowy' || $e === 'nowa' || $e === 'new') {
        return null;   // nowa — nie interesuje nas tutaj
    }
    if (strpos($e, 'bardzo dobry') !== false || strpos($e, 'bardzo dobra') !== false) {
        return 'bardzo dobry';
    }
    if (strpos($e, 'lekkie') !== false) {
        return 'lekkie ślady używania';
    }
    if (strpos($e, 'wyraźne') !== false || strpos($e, 'wyrazne') !== false) {
        return 'wyraźne ślady używania';
    }
    if (strpos($e, 'używan') !== false || strpos($e, 'uzywan') !== false) {
        return 'używana';
    }
    return null;
}

/** Buduje odnośnik przez BUY.BOX — bez niego prowizja się nie nalicza. */
function lk_uzywana_link(string $url, array $cfg, string $idSklepu): string
{
    // Feed dopisuje cudze oznaczenie źródła — usuwamy je.
    $url = preg_replace('~[?&]from=google~', '', $url) ?? $url;

    return 'https://go.buybox.click/linkclick_'
         . rawurlencode((string) ($cfg['buybox_space'] ?? '10172'))
         . '_' . rawurlencode($idSklepu)
         . '?&url=' . rawurlencode($url);
}

/**
 * Importuje używane z feedu w formacie Google Merchant.
 *
 * Czyta strumieniowo, bo plik ma 273 MB. Zapisuje tylko pozycje
 * z ISBN-em i rozpoznanym stanem — nowe pomijamy, bo te mamy z BUY.BOX.
 */
function lk_uzywane_import(PDO $db, array $cfg, string $klucz, ?string &$log = null): array
{
    $sklepy = $cfg['feedy_uzywane'] ?? [];
    if (!isset($sklepy[$klucz])) {
        return ['blad' => 'nieznany sklep'];
    }

    $s = $sklepy[$klucz];
    $plik = dirname((string) $cfg['db_file']) . '/uzywane-' . $klucz . '.tmp';

    // Pobranie, gdy pliku brak albo jest stary.
    if (!is_file($plik) || filesize($plik) < 1000
        || filemtime($plik) < time() - 20 * 3600) {
        $fp = @fopen($plik, 'w');
        if (!$fp) { return ['blad' => 'brak zapisu do dane/']; }

        // Nagłówki przeglądarki — część serwerów feedów odrzuca
        // żądania przedstawiające się jako skrypt (403).
        $ch = curl_init($s['url']);
        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 900,
            CURLOPT_ENCODING       => '',
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) '
                                    . 'AppleWebKit/537.36 (KHTML, like Gecko) '
                                    . 'Chrome/126.0 Safari/537.36',
            CURLOPT_HTTPHEADER     => [
                'Accept: application/xml,text/xml,application/rss+xml,*/*;q=0.8',
                'Accept-Language: pl-PL,pl;q=0.9',
            ],
        ]);
        curl_exec($ch);
        $kod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($kod !== 200) {
            return ['blad' => 'pobieranie: HTTP ' . $kod];
        }
    }

    $r = new XMLReader();
    if (!@$r->open($plik)) {
        return ['blad' => 'nie moge otworzyc pliku'];
    }

    $teraz = gmdate('Y-m-d H:i:s');
    $wstaw = $db->prepare('INSERT INTO uzywane
                           (isbn, sklep, id_sklepu, stan, cena, url, tytul, dostepna, updated)
                           VALUES (?,?,?,?,?,?,?,?,?)
                           ON CONFLICT(isbn, sklep, id_sklepu) DO UPDATE SET
                             stan = excluded.stan, cena = excluded.cena,
                             url = excluded.url, dostepna = excluded.dostepna,
                             updated = excluded.updated');

    $stat = ['wszystkich' => 0, 'uzywanych' => 0, 'bez_isbn' => 0, 'zapisanych' => 0];
    $db->beginTransaction();
    $wPaczce = 0;

    while ($r->read()) {
        if ($r->nodeType !== XMLReader::ELEMENT || mb_strtolower($r->name, 'UTF-8') !== 'item') {
            continue;
        }

        $xml = (string) $r->readOuterXML();
        $stat['wszystkich']++;

        $pole = function (string $n) use ($xml): string {
            if (preg_match('~<' . $n . '[^>]*>(?:<!\[CDATA\[)?(.*?)(?:\]\]>)?</' . $n . '>~si',
                           $xml, $m)) {
                return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            return '';
        };

        $stan = lk_uzywana_stan($pole('g:custom_label_0'));
        if ($stan === null) {
            continue;   // nowa
        }
        $stat['uzywanych']++;

        $isbn = preg_replace('~[^0-9Xx]~', '', $pole('g:gtin')) ?? '';
        if (strlen($isbn) !== 13 && strlen($isbn) !== 10) {
            $stat['bez_isbn']++;
            continue;
        }

        $cenaTxt = $pole('g:sale_price') !== '' ? $pole('g:sale_price') : $pole('g:price');
        $cena = (float) str_replace(',', '.', preg_replace('~[^0-9.,]~', '', $cenaTxt) ?? '0');
        if ($cena <= 0) {
            continue;
        }

        $wstaw->execute([
            strtoupper($isbn),
            (string) $s['nazwa'],
            mb_substr($pole('g:id'), 0, 40, 'UTF-8'),
            $stan,
            $cena,
            mb_substr($pole('link'), 0, 400, 'UTF-8'),
            mb_substr($pole('title'), 0, 200, 'UTF-8'),
            stripos($pole('g:availability'), 'in stock') !== false ? 1 : 0,
            $teraz,
        ]);
        $stat['zapisanych']++;

        if (++$wPaczce >= 2000) {
            $db->commit();
            $db->beginTransaction();
            $wPaczce = 0;
        }
    }

    $db->commit();
    $r->close();

    // Pozycje, których w feedzie już nie ma — znikają.
    $db->prepare('DELETE FROM uzywane WHERE sklep = ? AND updated < ?')
       ->execute([(string) $s['nazwa'], $teraz]);

    return $stat;
}

/** Oferty używane dla danego ISBN-u, od najtańszej. */
function lk_uzywane_dla(PDO $db, string $isbn, array $cfg): array
{
    $isbn = preg_replace('~[^0-9Xx]~', '', $isbn) ?? '';
    if ($isbn === '') {
        return [];
    }

    $st = $db->prepare('SELECT * FROM uzywane
                        WHERE isbn = ? AND dostepna = 1
                        ORDER BY cena ASC LIMIT 12');
    $st->execute([strtoupper($isbn)]);

    $sklepy = $cfg['feedy_uzywane'] ?? [];
    $out = [];

    foreach ($st->fetchAll() as $r) {
        $idSklepu = '765';
        foreach ($sklepy as $s) {
            if ($s['nazwa'] === $r['sklep']) {
                $idSklepu = (string) ($s['buybox_shop'] ?? '765');
            }
        }

        $out[] = [
            'shop'         => (string) $r['sklep'],
            'price'        => (float) $r['cena'],
            'stan'         => (string) $r['stan'],
            'format'       => 'used',
            'url'          => lk_uzywana_link((string) $r['url'], $cfg, $idSklepu),
            'icon'         => '',
            'logo'         => '',
            'shopId'       => '',
            'currency'     => 'PLN',
            'prefix'       => '',
            'subscription' => false,
        ];
    }

    return $out;
}

/* ========================= PRZEKIEROWANIE ============================ */

// Przed jakimkolwiek wyjściem – wysyła nagłówek Location.
lk_handle_go($cfg);

// Który plik faktycznie leży na serwerze — bez zgadywania.
if (isset($_GET['wersja'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "wersja pliku : " . LK_WERSJA . "\n";
    echo "PHP          : " . PHP_VERSION . "\n";
    exit;
}

/* =============================== API ================================= */

if (isset($_GET['api'])) {
/**
 * Endpoint JSON. Od czasu wprowadzenia renderowania serwerowego strona
 * z niego nie korzysta — zostaje dla integracji zewnętrznych i diagnostyki.
 *
 *   ?q=Chłopki&a=Joanna+Kuciel-Frydryszak
 *   ?q=chlopki&debug=1
 *   ?selftest=1
 */

while (ob_get_level() > 0) { @ob_end_clean(); }
ob_start();
@ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');






register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        echo json_encode([
            'error' => 'php_fatal', 'message' => $e['message'],
            'file' => basename((string) $e['file']), 'line' => $e['line'],
        ], JSON_UNESCAPED_UNICODE);
    }
});

function lk_out(array $data): void
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    while (ob_get_level() > 0) { @ob_end_clean(); }
    echo $json === false ? '{"error":"json_encode"}' : $json;
    exit;
}

$debug = !empty($_GET['debug']) && !empty($cfg['debug_enabled']);

/* Diagnostyka środowiska */
if (!empty($_GET['selftest'])) {
    $d = [];
    $probe = 'https://buybox.click/' . rawurlencode((string) $cfg['buybox_id'])
           . '/buybox.json?' . http_build_query(['name' => 'Potop', 'info' => 'Henryk Sienkiewicz']);
    $raw = lk_http_get($probe, (int) $cfg['http_timeout'], $d);

    lk_out([
        'php'             => PHP_VERSION,
        'curl'            => function_exists('curl_init'),
        'mbstring'        => extension_loaded('mbstring'),
        'allow_url_fopen' => (bool) ini_get('allow_url_fopen'),
        'cache_dir'       => $cfg['cache_dir'],
        'cache_istnieje'  => is_dir($cfg['cache_dir']),
        'cache_zapis'     => is_dir($cfg['cache_dir']) && is_writable($cfg['cache_dir']),
        'buybox_zapytanie'=> $d,
        'buybox_poczatek' => $raw === null ? null : substr($raw, 0, 400),

        // Możliwości składowania danych — potrzebne pod katalog książek
        // i historię cen.
        'pdo'             => class_exists('PDO'),
        'pdo_sterowniki'  => class_exists('PDO') ? PDO::getAvailableDrivers() : [],
        'sqlite3'         => class_exists('SQLite3'),
        'katalog_zapis'   => is_writable(__DIR__ . '/..'),
        'wolne_miejsce_MB'=> (int) (@disk_free_space(__DIR__ . '/..') / 1048576),
        'max_wykonania_s' => (int) ini_get('max_execution_time'),
        'limit_pamieci'   => ini_get('memory_limit'),
        'gzip'            => function_exists('gzencode'),

        // Potrzebne do lokalnego cache okładek
        'gd'              => extension_loaded('gd'),
        'gd_webp'         => function_exists('imagewebp'),
        'gd_jpeg'         => function_exists('imagejpeg'),
        'imagick'         => extension_loaded('imagick'),
        'wolne_MB'        => (int) (@disk_free_space(__DIR__ . '/..') / 1048576),
        'uzyte_dane_MB'   => (int) (@array_sum(array_map('filesize',
                                glob(__DIR__ . '/../dane/*') ?: [])) / 1048576),
    ]);
}

$diag = [];

// Ten sam zestaw rozpoznanych cen planów, co na stronie — inaczej
// diagnostyka pokazywałaby co innego niż widzi użytkownik.
$dbA   = lk_db($cfg);
$plany = $dbA ? lk_plany($dbA, $cfg) : [];

$r = lk_search((string) ($_GET['q'] ?? ''), (string) ($_GET['a'] ?? ''), $cfg, $debug, $diag, $plany);

if ($debug) {
    $r['diag']  = $diag;
    $r['plany'] = $plany;   // co system uznaje za ceny planów
}

lk_out($r);

    // Bez tego wykonanie poleciałoby dalej i dokleiło stronę HTML do JSON-a.
    exit;
}

/* =============================== STRONA ============================== */

/*
 * Samodiagnoza błędów krytycznych.
 *
 * Przy błędzie 500 hosting pokazuje pustą stronę, a bez komunikatu
 * szukanie przyczyny to zgadywanie — dziś kosztowało to kilka godzin.
 * Ten blok zapisuje szczegóły do pliku, który potem odczytujemy pod
 * adresem z kluczem. Nic nie wypisuje i nie zmienia działania strony.
 */
register_shutdown_function(function () {
    $e = error_get_last();
    if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }
    @file_put_contents(__DIR__ . '/dane/blad.log', sprintf(
        "[%s] %s\n  plik: %s, linia %d\n  adres: %s\n\n",
        gmdate('Y-m-d H:i:s'), $e['message'],
        basename((string) $e['file']), (int) $e['line'],
        (string) ($_SERVER['REQUEST_URI'] ?? '?')
    ), FILE_APPEND | LOCK_EX);
});








/*
 * Sekrety spoza katalogu publicznego.
 *
 * Plik lowca-sekrety.php leży o poziom wyżej niż public_html, więc nie da
 * się go pobrać przez przeglądarkę — nawet gdyby PHP przestało działać
 * i serwer zaczął podawać skrypty jako zwykły tekst.
 */
$sekrety = dirname((string) ($_SERVER['DOCUMENT_ROOT'] ?? __DIR__)) . '/lowca-sekrety.php';
if (is_readable($sekrety)) {
    $wczytane = require $sekrety;
    if (is_array($wczytane)) {
        $cfg = array_merge($cfg, $wczytane);
    }
}

$db   = !empty($cfg['catalog_enabled']) ? lk_db($cfg) : null;

$base = 'https://lowcaksiazek.pl/';

/* ===================== cron: odświeżanie cen ===================== */

if (isset($_GET['cron'])) {
    header('Content-Type: text/plain; charset=utf-8');
    if ($cfg['cron_key'] === '') {
        http_response_code(403);
        exit("403 cron wylaczony - brak pliku lowca-sekrety.php\n");
    }
    if (!hash_equals((string) $cfg['cron_key'], (string) $_GET['cron'])) {
        http_response_code(403);
        exit("403 zly klucz\n");
    }
    if (!$db) {
        exit("brak bazy\n");
    }

    @set_time_limit(0);
    @ignore_user_abort(true);

    /*
     * Odpowiadamy NATYCHMIAST i dopiero potem pracujemy.
     *
     * cron-job.org czeka najwyżej 30 sekund, a przebieg trwa dłużej.
     * Bez tego usługa oznaczałaby zadanie jako nieudane i po serii takich
     * wyników sama by je wyłączyła. Klient dostaje więc krótkie
     * potwierdzenie, połączenie się zamyka, a PHP pracuje dalej w tle.
     *
     * Podgląd wyniku:  ?cron=KLUCZ&log=1
     * Praca na żywo:   ?cron=KLUCZ&sync=1
     */
    $logPlik  = dirname($cfg['db_file']) . '/cron.log';
    $lockPlik = dirname($cfg['db_file']) . '/cron.lock';

    if (!empty($_GET['log'])) {
        echo is_readable($logPlik) ? file_get_contents($logPlik) : "brak logu\n";
        exit;
    }

    /*
     * Blokada nakładających się przebiegów.
     *
     * Przy cronie co 5 minut margines jest wąski: gdyby przebieg się
     * przeciągnął, kolejny wystartowałby na tej samej kolejce i oba
     * wyceniałyby te same tytuły, marnując limit zapytań.
     *
     * flock zwalnia się sam po zakończeniu skryptu, także przy awarii.
     */
    $lock = @fopen($lockPlik, 'c');
    if ($lock && !@flock($lock, LOCK_EX | LOCK_NB)) {
        echo "poprzedni przebieg jeszcze trwa - pomijam\n";
        exit;
    }

    $wTle = empty($_GET['sync']);
    if ($wTle) {
        echo "przyjeto " . gmdate('Y-m-d H:i:s') . " - praca w tle, wynik: ?cron=KLUCZ&log=1\n";
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        } else {
            @header('Connection: close');
            @header('Content-Length: ' . ob_get_length());
            while (ob_get_level() > 0) { @ob_end_flush(); }
            @flush();
        }
        ob_start();
    }

    $diagC    = null;
    $planyC   = lk_plany($db, $cfg);
    $start    = microtime(true);
    $budzet   = max(20, (int) ($cfg['cron_seconds'] ?? 70));
    $naImport = max(0, (int) ($cfg['cron_import_seconds'] ?? 25));
    $deadline = $start + $budzet;
    /*
     * Podział budżetu z REZERWACJĄ z góry.
     *
     * Wcześniej feedy i opisy dostawały to, co zostanie po odświeżaniu
     * i wycenie — a te potrafią wykorzystać cały czas, więc nowe fazy
     * nigdy się nie uruchamiały. Teraz każda ma swój przydział.
     */
    $naFeedy = !empty($cfg['cron_feedy']) ? max(0, (int) ($cfg['cron_feedy_seconds'] ?? 60)) : 0;
    $naOpisy = !empty($cfg['cron_opisy']) ? 10 : 0;
    $naPrace = max(30, $budzet - $naImport - $naFeedy - $naOpisy - 5);

    /*
     * Podział czasu między odświeżanie a wycenę zależy od tego,
     * ile zostało do wyceny.
     *
     * Gdy kolejka wyceny jest prawie pusta (a tak jest po nadrobieniu
     * katalogu), trzymanie dla niej 65% czasu to marnotrawstwo —
     * wycena i tak kończy z zerowym wynikiem, a odświeżanie nie nadąża
     * z poziomem zerowym, który wymaga 4920 pozycji na godzinę.
     */
    $wKolejce = (int) $db->query('SELECT COUNT(*) FROM books
                                  WHERE priced = 0 AND offers IS NOT 0')->fetchColumn();

    /*
     * Import zapowiedzi idzie PIERWSZY.
     *
     * Wcześniej dostawał czas na końcu i przy pełnym odświeżaniu wypadał
     * całkowicie — w logu pojawiało się "brak czasu, dokonczy w kolejnym
     * przebiegu", ale kolejny przebieg wyglądał tak samo. Nowości
     * przestawały dochodzić.
     *
     * Zajmuje kilka sekund, więc oddanie mu pierwszeństwa nic nie kosztuje.
     */
    $doImportu = $start + $naImport;

    // Gdy nie ma czego wyceniać, całe okno idzie na odświeżanie.
    $udzialOdsw = $wKolejce === 0 ? 1.0
                : ($wKolejce < 5000 ? 0.80 : ($wKolejce < 20000 ? 0.55 : 0.35));
    /*
     * ZADANIA UTRZYMANIOWE IDĄ PIERWSZE.
     *
     * Odświeżanie cen zjada cały budżet co do sekundy — 246 z 250.
     * Wszystko, co miało warunek "jeśli został czas", nigdy się nie
     * uruchamiało: promocje, alerty, opisy i indeks autorów czekały
     * bezczynnie tygodniami.
     *
     * Te zadania są tanie (ułamki sekundy do kilku sekund), więc
     * odświeżanie traci niewiele, a reszta serwisu wreszcie żyje.
     *
     * Mają jednak WŁASNE OKNO — bez niego pobieranie opisów zajęło
     * 23 sekundy i wypchnęło import poza budżet, a cały przebieg
     * przekroczył limit o trzy sekundy.
     */
    $koniecPrac = microtime(true) + max(5, (int) ($cfg['okno_prac'] ?? 12));
    /*
     * Indeks autorów — dopisywanie nowych książek.
     *
     * Do tej pory przebudowa działa się WYŁĄCZNIE ręcznie, więc nowe
     * pozycje nigdy nie trafiały na strony autorów. Książka "Nie moja
     * wina" była w katalogu, ale u autora jej nie było.
     *
     * Funkcja zapamiętuje pozycję i idzie dalej po identyfikatorach,
     * więc każdy przebieg dopisuje tylko to, co doszło. Po dojściu
     * do końca wraca na początek — koszt jest wtedy znikomy, bo nie
     * ma czego dopisywać.
     */
    if (function_exists('lk_autorzy_przebuduj') && microtime(true) < $koniecPrac) {
        try {
            $tA = microtime(true);
            $wA = lk_autorzy_przebuduj($db, (int) ($cfg['autorzy_batch'] ?? 1500), false);

            if ((int) ($wA['przetworzonych'] ?? 0) > 0) {
                printf("autorzy    : dopisano %d ksiazek, %d powiazan (%.1fs)\n",
                       (int) $wA['przetworzonych'], (int) ($wA['powiazan'] ?? 0),
                       microtime(true) - $tA);

                // Licznik książek przy autorze przeliczamy po dojściu do końca.
                if (!empty($wA['koniec'])) {
                    lk_autorzy_przelicz($db);
                }
            }
        } catch (Throwable $e) {
            echo "autorzy    : blad - " . $e->getMessage() . "\n";
        }
    }

    /*
     * Pobieranie opisów z zaczytajsie — raz na dobę.
     *
     * Jedno zapytanie do Supabase i zapis w transakcji, więc koszt
     * niewielki. Bierzemy porcję, żeby nie przedłużać przebiegu —
     * przy 800 pozycjach zejdzie w kilka dni, a nowe dochodzą powoli.
     */
    if (!empty($cfg['zaczytajsie_klucz']) && function_exists('lk_zaczytajsie_pobierz')) {
        $ostatniZ = (int) lk_meta_get($db, 'zaczytajsie_ts', '0');
        $odstepZ  = max(3600, (int) ($cfg['zaczytajsie_co_godzin'] ?? 24) * 3600);

        if ($ostatniZ < time() - $odstepZ && microtime(true) < $koniecPrac) {
            try {
                $tZ = microtime(true);
                $rZ = lk_zaczytajsie_pobierz($cfg, 'wszystkie', 0);

                if ($rZ['blad'] === '') {
                    /*
                     * Pozycja w liście zapamiętana, żeby kolejne przebiegi
                     * brały dalsze porcje zamiast wciąż tych samych.
                     */
                    $odZ = (int) lk_meta_get($db, 'zaczytajsie_od', '0');
                    $ileZ = count($rZ['ksiazki']);
                    if ($odZ >= $ileZ) { $odZ = 0; }

                    /*
                     * Mniejsza porcja.
                     *
                     * 250 pozycji zajmowało 23 sekundy i wypychało import
                     * poza budżet. Przy 60 schodzi do kilku sekund, a całą
                     * listę i tak przerobimy w ciągu kilkunastu przebiegów.
                     */
                    $porcjaZ = max(20, (int) ($cfg['zaczytajsie_porcja'] ?? 60));
                    $rZ['ksiazki'] = array_slice($rZ['ksiazki'], $odZ, $porcjaZ);

                    $stZ = lk_zaczytajsie_zapisz($db, $rZ['ksiazki'], false);

                    $nastZ = $odZ + $porcjaZ;
                    lk_meta_set($db, 'zaczytajsie_od', (string) ($nastZ >= $ileZ ? 0 : $nastZ));

                    // Pełne przejście dopiero zamyka dobowy odstęp.
                    if ($nastZ >= $ileZ) {
                        lk_meta_set($db, 'zaczytajsie_ts', (string) time());
                    }

                    printf("opisy zew  : %d pobranych, %d do magazynu, %d przypisanych (%.1fs)\n",
                           $stZ['przejrzanych'], $stZ['do_magazynu'],
                           $stZ['zapisanych'], microtime(true) - $tZ);
                } else {
                    echo "opisy zew  : blad - " . $rZ['blad'] . "\n";
                }
            } catch (Throwable $e) {
                echo "opisy zew  : blad - " . $e->getMessage() . "\n";
            }
        }
    }

    /*
     * Sprzątanie zapowiedzi, które już mają oferty.
     *
     * Wpis zostaje w tabeli po pierwszym trafieniu, więc bez tego
     * rosłaby w nieskończoność, a książki widniały jednocześnie
     * jako zapowiedzi i jako pozycje z cenami.
     */
    try {
        $usZ = $db->exec("DELETE FROM misses
                          WHERE EXISTS (
                              SELECT 1 FROM books b
                              WHERE b.priced = 1 AND b.offers > 0
                                AND (b.slug = misses.slug
                                     OR b.title_norm = lower(misses.title))
                          )");
        if ($usZ > 0) {
            printf("zapowiedzi : usunieto %d (maja juz oferty)\n", $usZ);
        }
    } catch (Throwable $e) {
        // Sprzątanie nie może przerywać przebiegu.
    }

    /*
     * Opisy czekające na książkę.
     *
     * Zapowiedzi bez ofert nie mają wpisu w katalogu, więc ich opisy
     * leżą w magazynie. Gdy książka dostanie pierwszą ofertę, opis
     * przypisuje się sam — jedno zapytanie, koszt znikomy.
     */
    if (function_exists('lk_opisy_zew_przypisz')) {
        try {
            $ileOp = lk_opisy_zew_przypisz($db);
            if ($ileOp > 0) {
                printf("opisy      : przypisano %d (czeka jeszcze %d)\n",
                       $ileOp, lk_opisy_zew_czekaja($db));
            }
        } catch (Throwable $e) {
            // Nie krytyczne — spróbujemy w kolejnym przebiegu.
        }
    }

    /*
     * Promocje przeliczane raz na dobę.
     *
     * Zapytanie musi przejść cały tydzień historii cen — około 1450 ms.
     * Liczenie go przy każdym wejściu na stronę dawało ponad cztery
     * sekundy oczekiwania, bo strona wykonywała je czterokrotnie.
     */
    if (function_exists('lk_promo_przelicz')) {
        $ostatniP = (int) lk_meta_get($db, 'promo_ts', '0');
        $odstepP  = max(3600, (int) ($cfg['promo_co_godzin'] ?? 6) * 3600);

        if ($ostatniP < time() - $odstepP && microtime(true) < $koniecPrac) {
            try {
                $tP = microtime(true);
                $ileP = lk_promo_przelicz($db, $cfg);
                printf("promocje   : %d pozycji (%.1fs)\n", $ileP, microtime(true) - $tP);
            } catch (Throwable $e) {
                echo "promocje   : blad - " . $e->getMessage() . "\n";
            }
        }
    }

    /*
     * Alerty cenowe — sprawdzane po odświeżeniu cen.
     *
     * Zero dodatkowych zapytań do partnera: korzystamy z tego, co cron
     * i tak właśnie pobrał. Wysyłamy tylko do potwierdzonych adresów
     * i tylko raz na alert.
     */
    if (!empty($cfg['alerty'])) {
        try {
            /*
             * Porównujemy cenę WYBRANEGO FORMATU, nie najniższą ze wszystkich.
             *
             * Historia cen ma format przy każdym zapisie, więc bierzemy
             * najświeższy wpis dla tej pary książka-format.
             */
            $doWys = $db->query("SELECT a.*, b.title, b.author, b.slug AS bslug,
                                        (SELECT p.min_price FROM prices p
                                         WHERE p.book_id = a.book_id AND p.format = a.format
                                         ORDER BY p.day DESC LIMIT 1) AS cena_fmt
                                 FROM alerty a
                                 JOIN books b ON b.id = a.book_id
                                 WHERE a.stan = 'potwierdzony' AND a.wyslany = 0
                                 LIMIT 200")->fetchAll();

            /*
             * Alerty na zapowiedzi mają pusty identyfikator — książki
             * nie było w katalogu przy zapisie. Dopasowujemy po adresie
             * i uzupełniamy identyfikator, gdy się pojawi.
             */
            try {
                $zapAl = $db->query("SELECT a.id, a.slug FROM alerty a
                                     WHERE a.book_id = 0 AND a.stan = 'potwierdzony'
                                       AND a.wyslany = 0 LIMIT 100")->fetchAll();

                $szukajK = $db->prepare('SELECT id FROM books
                                         WHERE slug = ? AND priced = 1 AND offers > 0 LIMIT 1');
                $ustaw = $db->prepare('UPDATE alerty SET book_id = ? WHERE id = ?');

                foreach ($zapAl as $za) {
                    $szukajK->execute([(string) $za['slug']]);
                    $idK = $szukajK->fetchColumn();
                    $szukajK->closeCursor();
                    if ($idK) {
                        $ustaw->execute([(int) $idK, (int) $za['id']]);
                    }
                }
            } catch (Throwable $e) {
                // Nie krytyczne — spróbujemy w kolejnym przebiegu.
            }

            // Odsiewamy te, które progu jeszcze nie przebiły.
            $doWys = array_values(array_filter($doWys, function ($x) {
                $c = $x['cena_fmt'] ?? null;
                return $c !== null && (float) $c > 0 && (float) $c <= (float) $x['prog'];
            }));

            $wyslano = 0;
            foreach ($doWys as $al) {
                $ks = ['title' => $al['title'], 'author' => $al['author'],
                       'slug'  => $al['bslug']];

                $wypis = rtrim((string) ($cfg['base_url'] ?? ''), '/')
                       . '/alert/wypisz/' . $al['klucz'];

                $ok = lk_mail($cfg, (string) $al['email'],
                              /*
                               * Temat zależy od rodzaju alertu.
                               * Przy zapowiedzi książka nie stanieje —
                               * ona się dopiero pojawia w sprzedaży.
                               */
                              ((float) $al['prog'] >= 9000
                                  ? 'Jest w sprzedaży: '
                                  : 'Staniało: ') . $al['title'],
                              lk_alert_mail_spadek($cfg, $ks, $al, (float) $al['cena_fmt']),
                              $wypis);

                if ($ok) {
                    lk_alert_wyslany($db, (int) $al['id']);
                    $wyslano++;
                }
            }

            if ($doWys) {
                printf("alerty     : wyslano %d z %d oczekujacych\n", $wyslano, count($doWys));
            }
        } catch (Throwable $e) {
            echo "alerty     : blad - " . $e->getMessage() . "\n";
        }
    }

    if (!empty($cfg['feedy_uzywane']) && function_exists('lk_uzywane_import')) {
        $ostatni = (int) lk_meta_get($db, 'uzywane_ts', '0');
        $odstep  = max(3600, (int) ($cfg['uzywane_co_godzin'] ?? 24) * 3600);

        if ($ostatni < time() - $odstep && microtime(true) < $deadline - 30) {
            $tU = microtime(true);
            foreach (array_keys((array) $cfg['feedy_uzywane']) as $kluczU) {
                if (microtime(true) > $deadline - 20) {
                    echo "uzywane    : brak czasu, dokonczy w kolejnym przebiegu\n";
                    break;
                }
                $wU = lk_uzywane_import($db, $cfg, (string) $kluczU);
                if (!empty($wU['blad'])) {
                    printf("uzywane %-10s BLAD: %s\n", $kluczU, $wU['blad']);
                } else {
                    printf("uzywane %-10s zapisanych=%d z %d uzywanych (%.1fs)\n",
                           $kluczU, (int) $wU['zapisanych'], (int) $wU['uzywanych'],
                           microtime(true) - $tU);
                }
            }
            lk_meta_set($db, 'uzywane_ts', (string) time());
        }
  
    $doOdswiezania = $start + $naImport + max(10, (int) round($naPrace * $udzialOdsw));
    $rown = max(1, (int) ($cfg['rownolegle'] ?? 1));
    // Nowe zapowiedzi z empik-watch. Plik odświeża się cztery razy dziennie,
    // więc katalog nadąża sam — bez ręcznego klikania kolejnych limitów.
    if (!empty($cfg['cron_import'])) {


        // Naprzemiennie. Przy stałej kolejności pierwsze źródło zjadałoby
        // całe okno czasowe i drugie nigdy by nie ruszyło.
        $kolejnosc = ((int) lk_meta_get($db, 'import_tura', '0') % 2 === 0)
            ? ['empik', 'tk']
            : ['tk', 'empik'];
        lk_meta_set($db, 'import_tura', (string) (((int) lk_meta_get($db, 'import_tura', '0')) + 1));

        foreach ($kolejnosc as $zr) {
            if (microtime(true) >= $doImportu) {
                echo "import: brak czasu, dokonczy w kolejnym przebiegu\n";
                break;
            }
            $tImp = microtime(true);
            $i = lk_import_run($db, $cfg, $zr, (int) ($cfg['import_limit'] ?? 1000), false, $doImportu);
            if (!empty($i['blad'])) {
                echo "import {$zr}: BLAD {$i['blad']}\n";
                continue;
            }
            printf("import %-5s: nowych=%d sprawdzonych=%d bez_ofert=%d juz_bylo=%d poczekalnia=%d pominietych=%d (%.1fs)\n",
                   $zr, $i['zapisanych'], $i['sprawdzonych'], $i['pustych'],
                   $i['juz_w_katalogu'], $i['w_poczekalni'], $i['pominietych_krotki_tytul'],
                   microtime(true) - $tImp);
            $sprawdzonychImport += (int) $i['sprawdzonych'];
        }
    }

    $lista = lk_books_due($db, (int) $cfg['cron_batch'], $cfg);
    $ok = 0; $puste = 0;

    /*
     * Odświeżanie równoległe — tym samym mechanizmem co wycena.
     *
     * Wcześniej ta pętla szła pojedynczo: jedno zapytanie, czekanie,
     * następne. Dawało to ~1,0s na książkę, podczas gdy wycena obok
     * robiła 0,84s na cięższej pracy właśnie dzięki paczkom po cztery.
     * Podnoszenie cron_batch nic nie dawało, bo wąskim gardłem był
     * sposób odpytywania, nie limit ilościowy.
     */
    $poz = 0;
    $lacznie = count($lista);

    while ($poz < $lacznie && microtime(true) < $doOdswiezania) {
        $paczka = array_slice($lista, $poz, $rown * 10);
        if (!$paczka) {
            break;
        }
        $poz += count($paczka);

        $zadania = [];
        foreach ($paczka as $b) {
            /*
                                             * Puste pola zapytania uzupełniamy
                                             * z katalogu — inaczej BUY.BOX dostaje
                                             * sam tytuł i trafia w przypadkowe wydanie.
                                             */
                                            $zt = trim((string) $b['q_title']);
                                            $za = trim((string) $b['q_author']);
                                            if ($zt === '') { $zt = (string) $b['title']; }
                                            if ($za === '') { $za = (string) $b['author']; }

                                            $zadania[(int) $b['id']] = ['title' => $zt, 'author' => $za,
                                            'isbn' => (string) ($b['isbn'] ?? ''),
                                            'oid'  => (string) ($b['bb_oid'] ?? '')];
        }

        // fresh=true omija cache — cron ma pobrać aktualne ceny
        $wyn = lk_search_batch($zadania, $cfg, $planyC, $rown, true);

        $db->beginTransaction();
        foreach ($paczka as $b) {
            $r = $wyn[(int) $b['id']] ?? null;
            if ($r && !empty($r['groups'])) {
                lk_book_save($db, $r, $cfg);
                lk_price_snapshot($db, (int) $b['id'], $r['groups']);
                lk_prefix_obserwuj($db, (int) $b['id'], $r['groups']);
                $ok++;
            } else {
                $db->prepare('UPDATE books SET checked_at=?, offers=0 WHERE id=?')
                   ->execute([gmdate('Y-m-d H:i:s'), $b['id']]);
                $puste++;
            }
        }
        $db->commit();
    }

    $tOdswiez = microtime(true) - $start;
    printf("odswiezanie : %d ok, %d bez ofert, z %d w kolejce (%.1fs)\n",
           $ok, $puste, count($lista), $tOdswiez);
    // Jawny zapis planu vs rzeczywistości — poprzednio liczyłem to tylko
    // "na papierze" i wzór nie zgadzał się z obserwacją, bez śladu dlaczego.
    printf("             budzet=%ds plan_odswiezania=%.1fs (udzial %d%%, w_kolejce_wyceny=%d)"
           . " limit_batch=%d dostepnych=%d\n",
           $budzet, $doOdswiezania - $start, (int) round($udzialOdsw * 100), $wKolejce,
           (int) $cfg['cron_batch'], count($lista));

    // Faza druga: wycena nowych pozycji z feedu. Kolejność: bestsellery,
    // potem nowsze roczniki. Dopiero po wycenie tytuł dostaje stronę
    // i wpis w sitemapie.
    // Zostawiamy 5 s zapasu — pojedyncza wycena trwa do sekundy i bez tego
    // ostatnia iteracja wypycha przebieg ponad budżet.
    /*
     * Wycena pomijana, gdy nie ma czego wyceniać.
     *
     * Przy pustej kolejce faza i tak próbowała 40 pozycji z poczekalni —
     * książek bez ofert, które przy każdym przebiegu dawały ten sam
     * zerowy wynik. Kosztowało to 83 sekundy, które lepiej oddać
     * odświeżaniu.
     */
    $doWyceny = $wKolejce > 0
        ? $start + $naImport + max(10, $naPrace)
        : 0;
    $nowe = 0; $bezOfert = 0; $duplikaty = 0; $sprawdzonychImport = 0;

    // Wycena jako domknięcie — wywoływana dwukrotnie. Import często kończy
    // się wcześniej, niż dostał czasu, a wtedy reszta okna wraca tutaj
    // zamiast stać bezczynnie. Przy kolejce liczonej w setkach tysięcy
    // każda odzyskana sekunda skraca czas dojścia do końca.
    $wycen = function (float $doKiedy) use ($db, $cfg, $planyC, &$nowe, &$bezOfert, &$duplikaty, $rown) {
        // Tempo mierzone na bieżąco — paczka jest dobierana tak, żeby
        // zmieściła się w pozostałym czasie. Bez tego ostatnia paczka
        // wypychała przebieg poza budżet.
        $naTytul = 0.6;

        while (true) {
            $zostalo = $doKiedy - microtime(true);
            if ($zostalo < 3) {
                return;
            }

            // Większe paczki = rzadsze odpytywanie kolejki, które przy
            // 131 tys. wierszy samo w sobie kosztuje.
            $ile = (int) min($rown * 10, max($rown, floor($zostalo / $naTytul)));

            $paczka = lk_books_niewycenione($db, $ile);
            if (!$paczka) {
                return;
            }

            $zadania = [];
            foreach ($paczka as $b) {
                /*
                                             * Puste pola zapytania uzupełniamy
                                             * z katalogu — inaczej BUY.BOX dostaje
                                             * sam tytuł i trafia w przypadkowe wydanie.
                                             */
                                            $zt = trim((string) $b['q_title']);
                                            $za = trim((string) $b['q_author']);
                                            if ($zt === '') { $zt = (string) $b['title']; }
                                            if ($za === '') { $za = (string) $b['author']; }

                                            $zadania[(int) $b['id']] = ['title' => $zt, 'author' => $za,
                                            'isbn' => (string) ($b['isbn'] ?? ''),
                                            'oid'  => (string) ($b['bb_oid'] ?? '')];
            }

            $t0  = microtime(true);
            $wyn = lk_search_batch($zadania, $cfg, $planyC, $rown);

            // Zapisy w jednej transakcji — przy SQLite każdy osobny zapis
            // to własny fsync, co przy setce tytułów robi realną różnicę.
            $db->beginTransaction();
            foreach ($paczka as $b) {
                $rr = $wyn[(int) $b['id']] ?? null;
                if ($rr && !empty($rr['groups'])) {
                    $id = lk_book_save($db, $rr, $cfg);
                    if ($id) {
                        lk_price_snapshot($db, $id, $rr['groups']);
                        lk_prefix_obserwuj($db, $id, $rr['groups']);

                        // Zapis trafił w INNY wiersz niż ten z kolejki —
                        // BUY.BOX odesłał tytuł z autorem, więc slug wyszedł
                        // inny. Wiersz źródłowy trzeba zamknąć, inaczej
                        // wróci w następnej paczce i tak w nieskończoność.
                        if ($id !== (int) $b['id']) {
                            lk_book_duplikat($db, (int) $b['id'], $id);
                            $duplikaty++;
                        } else {
                            $nowe++;
                        }
                    } else {
                        lk_book_bez_ofert($db, (int) $b['id']);
                        $bezOfert++;
                    }
                } else {
                    lk_book_bez_ofert($db, (int) $b['id']);
                    $bezOfert++;
                }
            }
            $db->commit();

            $czas = microtime(true) - $t0;
            if (count($paczka) > 0 && $czas > 0) {
                // Średnia krocząca, żeby jeden wolny przebieg nie rozchwiał oceny.
                $naTytul = ($naTytul + $czas / count($paczka)) / 2;
            }
        }
    };

    $tWycena = microtime(true);
    if ($doWyceny > 0) {
        $wycen($doWyceny);
    }
    $tW = microtime(true) - $tWycena;
    printf("wycena      : %d nowych, %d bez ofert, %d duplikatow (%.1fs, %.2fs/tytul)\n",
           $nowe, $bezOfert, $duplikaty, $tW,
           $nowe + $bezOfert > 0 ? $tW / ($nowe + $bezOfert) : 0);


    /*
     * Import skończył wcześniej — dobieramy z kolejki, ile się zmieści.
     *
     * ALE tylko do granicy rezerwacji dla feedów i opisów. Wcześniej ta
     * faza szła do samego końca budżetu i zjadała ich czas, przez co
     * feedy nie uruchamiały się ani razu — w logu brakowało całej linijki,
     * co łatwo było przeoczyć.
     */
    $granicaDoboru = $deadline - $naFeedy - $naOpisy - 3;

    if (microtime(true) < $granicaDoboru - 3) {
        $przed = $nowe;
        $tDobor = microtime(true);
        $wycen($granicaDoboru);
        if ($nowe > $przed) {
            printf("dobor       : +%d wycenionych z niewykorzystanego czasu (%.1fs)\n",
                   $nowe - $przed, microtime(true) - $tDobor);
        }
    }

    /*
     * Feedy sklepowe i opisy — automatycznie, jeden feed na przebieg.
     * Wcześniej wymagało to ręcznego klikania kilkunastu adresów,
     * co przy odświeżaniu raz na dobę było nie do utrzymania.
     */
    /*
     * Odświeżanie ofert używanych — raz na dobę.
     *
     * Antykwariat ma każdy egzemplarz w jednej sztuce, więc wyprzedane
     * pozycje muszą znikać. Import trwa ~6 s przy 273 MB feedu, bo
     * czytamy strumieniowo i zapisujemy tylko używane z ISBN-em.
     *
     * Znacznik czasu w meta, żeby nie powtarzać w każdym przebiegu.
     */
  }

    if (!empty($cfg['cron_feedy']) && $naFeedy > 0) {

        // Czas zarezerwowany na starcie, nie resztka po innych fazach.
        $doFeedow = min($deadline - $naOpisy - 2, microtime(true) + $naFeedy);

        if (microtime(true) >= $doFeedow) {
            // Cisza w logu była myląca — lepiej powiedzieć wprost.
            printf("feedy       : POMINIETE, zabraklo czasu (zostalo %.0fs)\n",
                   $doFeedow - microtime(true));
        } else {
            $tF = microtime(true);
            $f = lk_feedy_cykl($db, $cfg, $doFeedow);
            $opisF = '';
            foreach (['MB', 'zapisanych', 'przejrzanych', 'pozycja', 'do_nastepnej_h', 'blad'] as $k) {
                if (isset($f[$k])) { $opisF .= " $k={$f[$k]}"; }
            }
            printf("feedy       : %s%s%s (%.1fs)\n",
                   $f['stan'], isset($f['feed']) ? ' ' . $f['feed'] : '', $opisF,
                   microtime(true) - $tF);
        }
    }

    if (!empty($cfg['cron_opisy']) && microtime(true) < $deadline - 1) {
        $tO = microtime(true);
        $so = lk_opisy_przypisz($db, 400, $cfg);
        $suma = $so['po_isbn'] + $so['po_tytule_autorze'] + $so['po_tytule'];
        if ($suma > 0 || $so['bez_opisu'] > 0) {
            printf("opisy       : +%d (isbn=%d tytul+autor=%d tytul=%d, bez=%d) (%.1fs)\n",
                   $suma, $so['po_isbn'], $so['po_tytule_autorze'], $so['po_tytule'],
                   $so['bez_opisu'], microtime(true) - $tO);
        }
    }

    $pula = lk_bestsellery_pula($db);
    printf("bestsellery : %d wycenionych, w tym %d z ostatnich 3 lat (pula rotacji)\n",
           $pula['wszystkie'], $pula['swieze']);
    $tStat = microtime(true);
    $tt = lk_tier_stan($db);
    printf("poziomy: co_godzine=%d codziennie=%d tygodniowo=%d miesiecznie=%d\n",
           (int) ($tt['t0'] ?? 0), (int) $tt['t1'], (int) $tt['t2'], (int) $tt['t3']);
    $st = lk_books_stan($db);
    printf("statystyki  : %.1fs\n", microtime(true) - $tStat);
    printf("katalog=%d wycenionych=%d w_kolejce=%d (bestsellery: %d) poczekalnia=%d duplikaty=%d\n",
           (int) $st['razem'], (int) $st['wycenione'], (int) $st['w_kolejce'],
           (int) $st['bestsellery_w_kolejce'], lk_miss_licznik($db),
           lk_duplikaty_licznik($db));
    $ms = lk_multi_stat();
    if ($ms['fal'] > 0) {
        printf("rownolegle  : %d fal po ~%d zapytan, srednio %.2fs na fale (najdluzsza %.2fs)\n",
               $ms['fal'], (int) round($ms['zapytan'] / $ms['fal']),
               $ms['czas'] / $ms['fal'], $ms['najdluzsza']);
        printf("             czas w falach: %.1fs z calego przebiegu\n", $ms['czas']);
    }

    $lz = lk_licznik();
    printf("zapytania   : %d do BUY.BOX, %d do innych zrodel\n", $lz['buybox'], $lz['inne']);
    printf("             (sprawdzonych pozycji lacznie: %d - roznica to trafienia w cache)\n",
           $ok + $puste + $nowe + $bezOfert + $sprawdzonychImport);
    printf("             przy cronie co 10 min daje to ~%d dziennie do BUY.BOX\n", $lz['buybox'] * 144);
    printf("RAZEM       : %.1fs z budzetu %ds\n", microtime(true) - $start, $budzet);

    if ($wTle) {
        $tresc = "=== " . gmdate('Y-m-d H:i:s') . " ===\n" . ob_get_clean();
        @file_put_contents($logPlik, $tresc);
    }
    exit;
}

/* ===================== import z empik-watch ===================== */

if (isset($_GET['import'])) {
    header('Content-Type: text/plain; charset=utf-8');

    if ($cfg['cron_key'] === '' || !hash_equals((string) $cfg['cron_key'], (string) $_GET['import'])) {
        http_response_code(403);
        exit("403 zly klucz\n");
    }
    if (!$db) {
        exit("brak bazy\n");
    }

    @set_time_limit(0);

    // Diagnostyka odświeżania — fakty z bazy zamiast zgadywania
    if (!empty($_GET['diag_odswiezanie']) && $db) {
        $x = lk_diag_odswiezanie($db, $cfg);
        printf("czas serwera SQL : %s\n", $x['teraz_sql']);
        printf("progi (dni)      : tier0=%.3f (%.1f h) tier1=%.2f tier2=%d tier3=%d\n",
               $x['progi'][0] ?? 0.042, ($x['progi'][0] ?? 0.042) * 24,
               $x['progi'][1], $x['progi'][2], $x['progi'][3]);

        // Ile poziom 0 wymaga na godzinę i czy się to mieści.
        $ileT0 = 0;
        foreach ($x['rozklad'] as $rr) {
            if ((int) $rr['tier'] === 0) { $ileT0 = (int) $rr['ile']; }
        }
        $naGodz = $ileT0 / max(0.001, ($x['progi'][0] ?? 0.042) * 24);
        printf("poziom 0         : %d ksiazek = %.0f zapytan/h%s\n\n",
               $ileT0, $naGodz,
               $naGodz > 2500 ? '   <<< ZA DUZO, uruchom &poziomy=1' : '   (miesci sie)');
        printf("naleznych_teraz  : %d  (tyle powinno wejsc do odswiezania w tym przebiegu)\n\n",
               $x['naleznych_teraz']);
        echo "ROZKLAD PO POZIOMACH:\n";
        foreach ($x['rozklad'] as $r) {
            printf("  tier=%s  ile=%-8d  bez_daty=%-6d  najstarszy=%s  najnowszy=%s\n",
                   $r['tier'], $r['ile'], $r['bez_daty'], $r['najstarszy'], $r['najnowszy']);
        }
        echo "\n5 NAJSTARSZYCH WPISOW (powinny być pierwsze w kolejce):\n";
        foreach ($x['probka_najstarszych'] as $p) {
            printf("  id=%-8d tier=%s  checked_at=%s  dni_temu=%.3f\n",
                   $p['id'], $p['tier'], $p['checked_at'], $p['dni_temu']);
        }
        exit;
    }

    // Podgląd atrybutów w feedzie
    if (!empty($_GET['atrybuty'])) {
        $a = lk_feed_atrybuty($cfg);
        if (!empty($a['blad'])) {
            exit('BLAD: ' . $a['blad'] . "\n");
        }
        printf("ATRYBUTY W FEEDZIE (przejrzano %d pozycji)\n\n", $a['przejrzanych']);
        foreach ($a['pola'] as $nazwa => $d) {
            printf("%-22s %6d  %s\n", $nazwa, $d['ile'], implode(' | ', $d['wartosci']));
        }
        exit;
    }

    // Diagnostyka kolejki odświeżania
    if (!empty($_GET['kolejka'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(lk_diag_kolejka($db, $cfg), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    // Podgląd kategorii w katalogu
    if (!empty($_GET['kategorie'])) {
        $tylkoB = ($_GET['kategorie'] !== 'wszystkie');
        echo $tylkoB
            ? "KATEGORIE WSROD WYCENIONYCH BESTSELLEROW\n(dopisz &kategorie=wszystkie dla calego katalogu)\n\n"
            : "KATEGORIE W CALYM WYCENIONYM KATALOGU\n\n";
        /*
         * Podsumowanie PRZED listą — to ono rozstrzyga, czy da się
         * zbudować przeglądanie katalogu. Sama lista pierwszych 60
         * kategorii nie mówi, ile książek zostaje poza drzewem.
         */
        $war = $tylkoB ? 'AND bestseller = 1' : '';
        $razem = (int) $db->query("SELECT COUNT(*) FROM books
                                   WHERE priced = 1 AND offers > 0 $war")->fetchColumn();
        $zKat  = (int) $db->query("SELECT COUNT(*) FROM books
                                   WHERE priced = 1 AND offers > 0 AND category != '' $war")->fetchColumn();
        $ileKat = (int) $db->query("SELECT COUNT(*) FROM (SELECT category FROM books
                                    WHERE priced = 1 AND offers > 0 AND category != '' $war
                                    GROUP BY category)")->fetchColumn();

        printf("ksiazek razem        : %d\n", $razem);
        printf("z kategoria          : %d  (%.1f%%)\n", $zKat, $razem ? 100 * $zKat / $razem : 0);
        printf("BEZ kategorii        : %d  (%.1f%%)\n", $razem - $zKat,
               $razem ? 100 * ($razem - $zKat) / $razem : 0);
        printf("roznych kategorii    : %d\n", $ileKat);

        // Ile na pierwszym poziomie drzewa — tyle byłoby stron działów.
        $poziom1 = $db->query("SELECT COUNT(*) FROM (
                                 SELECT DISTINCT TRIM(SUBSTR(category, 1, INSTR(category || '/', '/') - 1))
                                 FROM books WHERE priced = 1 AND offers > 0 AND category != '' $war)")->fetchColumn();
        printf("dzialow (1. poziom)  : %d\n\n", (int) $poziom1);

        echo "PIERWSZE 60 KATEGORII:\n";
        foreach (lk_kategorie($db, $tylkoB) as $k) {
            printf("%5d  %s\n", $k['ile'], $k['category']);
        }
        exit;
    }

    // Pobranie feedu na dysk
    if (($_GET['feed'] ?? '') === 'pobierz') {
        @ignore_user_abort(true);
        $w = lk_feed_download($cfg);
        echo !empty($w['blad'])
            ? 'BLAD: ' . $w['blad'] . "\n"
            : "pobrano {$w['MB']} MB w {$w['czas_s']}s do {$w['plik']}\n";
        exit;
    }

    // Import porcji z pobranego feedu.
    // Pozycja zapamiętuje się sama — wystarczy klikać ten sam adres.
    if (($_GET['feed'] ?? '') === 'import') {
        @ignore_user_abort(true);

        $od = isset($_GET['od'])
            ? max(0, (int) $_GET['od'])
            : (int) lk_meta_get($db, 'feed_pos', '0');
        $ile = max(1, min(100000, (int) ($_GET['ile'] ?? 50000)));

        $i = lk_feed_import($db, $cfg, $od, $ile, microtime(true) + 60);
        if (!empty($i['blad'])) {
            exit('BLAD: ' . $i['blad'] . "\n");
        }

        $koniec = $i['przejrzanych'] < $ile;
        lk_meta_set($db, 'feed_pos', $koniec ? '0' : (string) $i['pozycja']);

        printf("dodanych=%d przejrzanych=%d juz_bylo=%d nie_ksiazka=%d bez_isbn=%d czas=%.1fs\n",
               $i['dodanych'], $i['przejrzanych'], $i['juz_bylo'],
               $i['nie_ksiazka'], $i['bez_isbn'], $i['czas_s']);

        echo $koniec
            ? "\nKONIEC FEEDU - caly plik przerobiony, pozycja wyzerowana.\n"
            : "\nzatrzymano na pozycji {$i['pozycja']} - kliknij TEN SAM adres jeszcze raz.\n";

        $st = lk_books_stan($db);
        printf("katalog=%d wycenionych=%d w_kolejce=%d (bestsellery: %d)\n",
               (int) $st['razem'], (int) $st['wycenione'], (int) $st['w_kolejce'],
               (int) $st['bestsellery_w_kolejce']);
        exit;
    }

    // Feedy sklepowe: pobieranie i import
    // ?sklepy=lista | ?sklep=klucz&pobierz=1 | ?sklep=klucz&importuj=1
    if (!empty($_GET['sklepy']) || !empty($_GET['sklep'])) {

        @ignore_user_abort(true);
        @set_time_limit(0);

        $feedy = lk_feedy_sklepow();

        if (!empty($_GET['sklepy'])) {
            printf("%-24s %-18s %-10s %s\n", 'KLUCZ', 'SKLEP', 'FORMAT', 'ADRES');
            foreach ($feedy as $k => $f) {
                printf("%-24s %-18s %-10s %s\n", $k, $f['sklep'], $f['format'], $f['url']);
            }
            echo "\n--- STAN OFERT W BAZIE ---\n";
            foreach (lk_oferty_stan($db) as $x) {
                printf("  %-24s %7d ofert, %6d tytulow, ostatnio %s\n",
                       $x['zrodlo'], $x['ile'], $x['tytulow'], $x['ostatnio']);
            }
            printf("\nRAZEM: %d ofert\n\n", lk_oferty_licznik($db));

            /*
             * Najważniejsza liczba w całej przebudowie.
             *
             * Porównywarka ma sens tylko wtedy, gdy ten sam ISBN występuje
             * u kilku sklepów. Jeśli każdy sklep numeruje po swojemu albo
             * podaje ISBN innego wydania, dostaniemy pół miliona osieroconych
             * wierszy zamiast porównania cen.
             */
            echo "--- CZY OFERTY SIE LACZA? ---\n";
            $r1 = $db->query('SELECT COUNT(*) FROM (SELECT isbn FROM oferty GROUP BY isbn)')->fetchColumn();
            $r2 = $db->query('SELECT COUNT(*) FROM (SELECT isbn FROM oferty
                              GROUP BY isbn HAVING COUNT(DISTINCT sklep) >= 2)')->fetchColumn();
            $r3 = $db->query('SELECT COUNT(*) FROM (SELECT isbn FROM oferty
                              GROUP BY isbn HAVING COUNT(DISTINCT sklep) >= 3)')->fetchColumn();
            printf("  unikalnych ISBN-ow      : %d\n", $r1);
            printf("  w 2+ sklepach           : %d  (%.1f%%)\n", $r2, $r1 ? 100*$r2/$r1 : 0);
            printf("  w 3+ sklepach           : %d  (%.1f%%)\n", $r3, $r1 ? 100*$r3/$r1 : 0);

            echo "\n--- PRZYKLADY POROWNAN (najwiecej sklepow) ---\n";
            $q = $db->query('SELECT isbn, COUNT(DISTINCT sklep) AS sklepow,
                                    MIN(cena) AS naj, MAX(cena) AS max,
                                    MAX(tytul) AS tytul
                             FROM oferty GROUP BY isbn
                             HAVING sklepow >= 2
                             ORDER BY sklepow DESC, naj ASC LIMIT 8');
            foreach ($q->fetchAll() as $x) {
                printf("  %-13s %d sklepow  %6.2f - %6.2f zl  %s\n",
                       $x['isbn'], $x['sklepow'], $x['naj'], $x['max'],
                       mb_substr((string) $x['tytul'], 0, 40, 'UTF-8'));
            }

            /*
             * Podgląd zaśmieceń w tytułach.
             *
             * Świat Książki dopisuje "| Odbiór w księgarni za 0 zł...".
             * Zanim zacznę cokolwiek wycinać, chcę zobaczyć PEŁNĄ listę
             * takich wzorców — inaczej naprawię jeden przypadek i przegapię
             * trzy inne, jak przy autorze Woblinka.
             */
            echo "\n--- ZASMIECENIA W TYTULACH ---\n";
            $wzorce = ['|', ' - ', '(', '[', 'Odbior', 'Odbiór', 'promocj', 'rabat', 'gratis', 'wysyłk'];
            foreach ($wzorce as $w) {
                $st = $db->prepare('SELECT COUNT(*) FROM oferty WHERE tytul LIKE ?');
                $st->execute(['%' . $w . '%']);
                $ile = (int) $st->fetchColumn();
                if ($ile > 0) {
                    printf("  %-12s %7d ofert\n", $w, $ile);
                }
            }

            echo "\n  przyklady tytulow ze znakiem | :\n";
            $q = $db->query("SELECT DISTINCT tytul, sklep FROM oferty
                             WHERE tytul LIKE '%|%' LIMIT 6");
            foreach ($q->fetchAll() as $x) {
                printf("    [%s] %s\n", $x['sklep'], mb_substr($x['tytul'], 0, 70, 'UTF-8'));
            }

            echo "\n--- BRAKI DANYCH ---\n";
            $bezAutora = $db->query("SELECT COUNT(*) FROM oferty WHERE autor = ''")->fetchColumn();
            $bezTytulu = $db->query("SELECT COUNT(*) FROM oferty WHERE tytul = ''")->fetchColumn();
            printf("  ofert bez autora        : %d\n", $bezAutora);
            printf("  ofert bez tytulu        : %d\n", $bezTytulu);
            exit;
        }

        // Naprawa powtarzających się okładek: &sklep=x&napraw_okladki=1
        if (!empty($_GET['napraw_okladki'])) {
            $ile = max(1, min(20000, (int) ($_GET['ile'] ?? 1000)));
            $st = lk_napraw_okladki($db, $ile);
            printf("sprawdzonych    : %d\n", $st['sprawdzonych']);
            printf("POPRAWIONYCH    : %d\n", $st['poprawionych']);
            printf("brak w feedach  : %d\n", $st['brak_w_feedach']);
            printf("taka sama       : %d\n", $st['taka_sama']);

            $poz = (int) $db->query("SELECT COUNT(*) FROM books b
                WHERE b.offers > 0 AND b.cover != '' AND b.isbn != ''
                  AND b.cover IN (SELECT cover FROM books WHERE offers > 0 AND cover != ''
                                  GROUP BY cover HAVING COUNT(*) > 1)
                  AND EXISTS (SELECT 1 FROM oferty o WHERE o.isbn = b.isbn AND o.okladka != '')")
                ->fetchColumn();
            printf("\nzostalo do naprawy: %d\n", $poz);
            echo "\n(powtarzaj, dziala porcjami)\n";
            exit;
        }

        // Wykrycie powtarzających się okładek: &sklep=x&duplikaty_okladek=1
        if (!empty($_GET['duplikaty_okladek'])) {
            /*
             * Ta sama okładka przy różnych książkach oznacza, że BUY.BOX
             * zwrócił obrazek innego tomu tej samej serii — szuka po tytule
             * i autorze, więc przy cyklach łatwo o pomyłkę.
             */
            $q = $db->query("SELECT cover, COUNT(*) AS ile,
                                    GROUP_CONCAT(title, ' | ') AS tytuly
                             FROM books
                             WHERE offers > 0 AND cover != ''
                             GROUP BY cover HAVING ile > 1
                             ORDER BY ile DESC LIMIT 40");
            $w = $q->fetchAll();

            $razem = (int) $db->query("SELECT COUNT(*) FROM books
                                       WHERE offers > 0 AND cover != ''")->fetchColumn();
            $unik  = (int) $db->query("SELECT COUNT(*) FROM (SELECT cover FROM books
                                       WHERE offers > 0 AND cover != '' GROUP BY cover)")->fetchColumn();

            printf("ksiazek z okladka   : %d\n", $razem);
            printf("unikalnych okladek  : %d\n", $unik);
            printf("powtorzonych        : %d  (%.1f%%)\n\n",
                   $razem - $unik, $razem ? 100 * ($razem - $unik) / $razem : 0);

            /*
             * Ile z powtórzonych da się naprawić?
             *
             * Okładka w tabeli 'oferty' jest przypisana do konkretnego
             * ISBN-u, więc tam tom 43 i tom 44 mają różne obrazki.
             * Ale część powtórzeń to placeholdery wydawnictw przy
             * zupełnie różnych książkach — tych nie naprawi nic.
             */
            $doNaprawy = (int) $db->query("SELECT COUNT(*) FROM books b
                WHERE b.offers > 0 AND b.cover != '' AND b.isbn != ''
                  AND b.cover IN (SELECT cover FROM books
                                  WHERE offers > 0 AND cover != ''
                                  GROUP BY cover HAVING COUNT(*) > 1)
                  AND EXISTS (SELECT 1 FROM oferty o
                              WHERE o.isbn = b.isbn AND o.okladka != '')")->fetchColumn();

            printf("z tego da sie naprawic z feedow: %d\n\n", $doNaprawy);

            echo "NAJCZESCIEJ POWTARZANE:\n";
            foreach ($w as $x) {
                printf("\n  %dx  %s\n", $x['ile'], mb_substr((string) $x['cover'], 0, 90, 'UTF-8'));
                foreach (array_slice(explode(' | ', (string) $x['tytuly']), 0, 6) as $t) {
                    echo "        - " . mb_substr($t, 0, 60, 'UTF-8') . "\n";
                }
            }
            exit;
        }

        // Uzupełnienie brakujących okładek w katalogu: &sklep=x&okladki=1
        if (!empty($_GET['okladki'])) {
            $ile = max(1, min(20000, (int) ($_GET['ile'] ?? 1000)));
            $st = lk_uzupelnij_okladki_katalogu($db, $ile);
            printf("uzupelniono po ISBN   : %d\n", $st['po_isbn']);
            printf("uzupelniono po tytule : %d\n", $st['po_tytule']);
            printf("nie znaleziono        : %d\n", $st['bez']);
            $bez = $db->query("SELECT COUNT(*) FROM books
                               WHERE offers > 0 AND (cover IS NULL OR cover = '')")->fetchColumn();
            printf("\nnadal bez okladki w katalogu: %d\n", $bez);
            echo "\n(powtarzaj, dziala porcjami)\n";
            exit;
        }

        /*
         * Odchudzenie bazy: &sklep=x&odchudz=1
         *
         * Tabela 'oferty' (1,28 mln wierszy) to większość z 796 MB pliku,
         * a strona jej nie używa, bo ceny pochodzą z API. Każde zapytanie
         * musi się przez ten plik przebijać, co na hostingu współdzielonym
         * kosztuje sekundy.
         *
         * Przenosimy ją do osobnego pliku — dane zostają, ale główna baza
         * chudnie kilkukrotnie. Powrót: ponowny import feedów.
         */
        // Samo sprzątanie, bez kopiowania: &sklep=x&tylko_vacuum=1
        if (!empty($_GET['tylko_vacuum'])) {
            @set_time_limit(0);
            @ignore_user_abort(true);

            $plikBazy = (string) $cfg['db_file'];
            printf("baza przed: %.1f MB\n", filesize($plikBazy) / 1048576);

            $stron = (int) $db->query('PRAGMA page_count')->fetchColumn();
            $rozm  = (int) $db->query('PRAGMA page_size')->fetchColumn();
            printf("  danych realnie  : %.1f MB (%d stron po %d B)\n",
                   $stron * $rozm / 1048576, $stron, $rozm);
            printf("  tryb dziennika  : %s\n", $db->query('PRAGMA journal_mode')->fetchColumn());

            foreach (['-wal', '-shm'] as $x) {
                if (is_file($plikBazy . $x)) {
                    printf("  plik %-5s      : %.1f MB\n", $x, filesize($plikBazy . $x) / 1048576);
                }
            }

            /*
             * Blokada crona.
             *
             * "database is locked" bierze się stąd, że cron chodzi co
             * 10 minut i pracuje 250 s — łatwo trafić w jego przebieg.
             * Przejmujemy tę samą blokadę, której on używa, i czekamy
             * na jego zakończenie zamiast walczyć o dostęp.
             */
            $lockPlik = dirname($plikBazy) . '/cron.lock';
            $lock = @fopen($lockPlik, 'c');
            $mam = false;

            if ($lock) {
                echo "\nczekam na zakonczenie crona";
                for ($i = 0; $i < 60; $i++) {
                    if (@flock($lock, LOCK_EX | LOCK_NB)) { $mam = true; break; }
                    echo '.';
                    sleep(5);
                }
                echo "\n";
            }

            if (!$mam) {
                exit("\nNie udalo sie przejac blokady w 5 minut.\n"
                   . "Sprobuj tuz PO zakonczeniu przebiegu crona,\n"
                   . "albo wylacz go na chwile w cron-job.org.\n");
            }

            echo "blokada przejeta\n";

            try {
                $w = $db->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetch();
                echo "checkpoint wykonany\n";
            } catch (Throwable $e) {
                echo "checkpoint nieudany: " . $e->getMessage() . "\n";
            }

            $t = microtime(true);
            try {
                $db->exec('VACUUM');
                printf("VACUUM wykonany w %.1fs\n", microtime(true) - $t);
            } catch (Throwable $e) {
                @flock($lock, LOCK_UN);
                exit("VACUUM NIE WYKONANY: " . $e->getMessage() . "\n");
            }

            @flock($lock, LOCK_UN);
            clearstatcache();
            printf("\nbaza po   : %.1f MB\n", filesize($plikBazy) / 1048576);
            exit;
        }

        if (!empty($_GET['odchudz'])) {
            @set_time_limit(0);
            $kat  = dirname((string) $cfg['db_file']);
            $kopia = $kat . '/oferty-kopia.sqlite';

            printf("baza przed: %.1f MB\n", filesize($cfg['db_file']) / 1048576);

            if (empty($_GET['potwierdzam'])) {
                $ile = (int) $db->query('SELECT COUNT(*) FROM oferty')->fetchColumn();
                printf("\nTabela 'oferty' ma %d wierszy.\n", $ile);
                echo "Zostanie zapisana do oferty-kopia.sqlite i usunieta z glownej bazy.\n";
                echo "Strona jej nie uzywa (ceny z API), wiec nic nie przestanie dzialac.\n";
                echo "\nDodaj &potwierdzam=1 zeby wykonac.\n";
                exit;
            }

            $t = microtime(true);
            @unlink($kopia);
            $db->exec("ATTACH DATABASE " . $db->quote($kopia) . " AS zapas");
            $db->exec("CREATE TABLE zapas.oferty AS SELECT * FROM oferty");
            $skopiowane = (int) $db->query('SELECT COUNT(*) FROM zapas.oferty')->fetchColumn();
            $db->exec("DETACH DATABASE zapas");
            printf("\nskopiowano do oferty-kopia.sqlite: %d wierszy (%.1fs)\n",
                   $skopiowane, microtime(true) - $t);

            if ($skopiowane < 1000) {
                exit("PRZERWANE: kopia wyglada na niepelna, nic nie usuwam.\n");
            }

            $db->exec('DROP TABLE oferty');

            /*
             * VACUUM przepisuje bazę od nowa, zwalniając miejsce po
             * usuniętej tabeli. Sam DROP tylko oznacza strony jako wolne —
             * plik zostaje tej samej wielkości.
             *
             * W trybie WAL trzeba najpierw domknąć dziennik, inaczej
             * VACUUM wykona się, a plik i tak nie schudnie.
             */
            echo "\nstan przed sprzataniem:\n";
            foreach (['page_count', 'freelist_count', 'page_size', 'journal_mode'] as $pr) {
                $v = $db->query("PRAGMA $pr")->fetchColumn();
                printf("  %-16s %s\n", $pr, $v);
            }

            try {
                $db->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            } catch (Throwable $e) {
                echo "  (checkpoint pominiety: " . $e->getMessage() . ")\n";
            }

            $t2 = microtime(true);
            try {
                $db->exec('VACUUM');
                printf("\nVACUUM wykonany w %.1fs\n", microtime(true) - $t2);
            } catch (Throwable $e) {
                echo "\nVACUUM NIE WYKONANY: " . $e->getMessage() . "\n";
                echo "Najczestsza przyczyna: brak miejsca na plik tymczasowy\n";
                echo "(VACUUM potrzebuje chwilowo tyle samo miejsca co baza).\n";
            }

            clearstatcache(true, (string) $cfg['db_file']);
            clearstatcache();

            printf("\nbaza po   : %.1f MB\n", filesize($cfg['db_file']) / 1048576);
            printf("kopia     : %.1f MB\n", filesize($kopia) / 1048576);

            foreach (['-wal', '-shm', '-journal'] as $x) {
                $f = $cfg['db_file'] . $x;
                if (is_file($f)) {
                    printf("  plik %-9s %.1f MB\n", $x, filesize($f) / 1048576);
                }
            }

            echo "\nJesli baza nadal jest duza, uruchom ten adres jeszcze raz\n";
            echo "z &tylko_vacuum=1 - tabela jest juz usunieta, wiec zostanie\n";
            echo "samo sprzatanie.\n";
            exit;
        }

        /*
         * Budowa indeksu autorów: &sklep=x&autorzy=1
         * Od nowa (kasuje poprzedni): &autorzy=1&odnowa=1
         */
        if (!empty($_GET['autorzy'])) {
            @set_time_limit(0);
            $ile = max(100, min(50000, (int) ($_GET['ile'] ?? 8000)));
            $w = lk_autorzy_przebuduj($db, $ile, !empty($_GET['odnowa']));

            printf("przetworzonych ksiazek : %d\n", $w['przetworzonych']);
            printf("powiazan autor-ksiazka : %d\n", $w['powiazan']);
            printf("odrzuconych wpisow     : %d  (praca zbiorowa, wydawnictwa)\n",
                   $w['odrzuconych']);

            if (!empty($w['koniec'])) {
                $n = lk_autorzy_przelicz($db);
                lk_meta_set($db, 'autlitery_ts', '0');   // odswiez bufor liter
                printf("\nKONIEC. Autorow w indeksie: %d\n", $n);

                echo "\nNAJPLODNIEJSI:\n";
                foreach ($db->query('SELECT nazwa, ksiazek FROM autorzy
                                     ORDER BY ksiazek DESC LIMIT 15') as $a) {
                    printf("  %4d  %s\n", $a['ksiazek'], $a['nazwa']);
                }
            } else {
                printf("\nzatrzymano na id=%d - kliknij TEN SAM adres jeszcze raz\n",
                       $w['pozycja']);
                printf("autorow do tej pory: %d\n",
                       (int) $db->query('SELECT COUNT(*) FROM autorzy')->fetchColumn());
            }
            exit;
        }

        // Budowa indeksu wydawnictw: &sklep=x&wydawnictwa=1
        if (!empty($_GET['wydawnictwa'])) {
            @set_time_limit(0);
            @ini_set('memory_limit', '512M');

            /*
             * Raportowanie krok po kroku.
             *
             * Ten punkt dwukrotnie kończył się błędem 500 bez śladu
             * w logu. Zamiast zgadywać — wypisujemy postęp i łapiemy
             * wyjątek, żeby zobaczyć, na czym dokładnie się wywala.
             */
            @ini_set('display_errors', '1');
            error_reporting(E_ALL);
            while (ob_get_level() > 0) { ob_end_flush(); }

            $t0 = microtime(true);
            $krok = function (string $co) use ($t0) {
                printf("[%6.2fs] %s\n", microtime(true) - $t0, $co);
                flush();
            };
            $krok('start');

            try {
                $w = lk_wydawnictwa_przebuduj($db, $krok);
            } catch (Throwable $e) {
                echo "\n>>> BLAD: " . get_class($e) . "\n";
                echo "    " . $e->getMessage() . "\n";
                echo "    plik: " . basename($e->getFile()) . ", linia " . $e->getLine() . "\n";
                exit;
            }
            printf("wydawnictw w indeksie: %d\n", $w['wydawnictw']);
            printf("ksiazek oznaczonych  : %d\n\n", $w['oznaczonych'] ?? 0);
            echo "NAJWIEKSZE:\n";
            foreach ($db->query('SELECT nazwa, ksiazek FROM wydawnictwa
                                 ORDER BY ksiazek DESC LIMIT 20') as $x) {
                printf("  %5d  %s\n", $x['ksiazek'], $x['nazwa']);
            }
            exit;
        }

        // Przeliczenie poziomów po zmianie reguł: &sklep=x&poziomy=1
        if (!empty($_GET['poziomy'])) {
            @set_time_limit(0);
            $w = lk_tier_przelicz($db, $cfg);
            printf("przeniesiono na poziom 0 (co godzine): %d\n", $w['poziom0']);
            printf("przeniesiono na poziom 1 (codziennie): %d\n", $w['poziom1']);

            $t = lk_tier_stan($db);
            printf("\nROZKLAD PO PRZELICZENIU:\n");
            printf("  co godzine  : %6d\n", (int) ($t['t0'] ?? 0));
            printf("  codziennie  : %6d\n", (int) ($t['t1'] ?? 0));
            printf("  tygodniowo  : %6d\n", (int) ($t['t2'] ?? 0));
            printf("  miesiecznie : %6d\n", (int) ($t['t3'] ?? 0));

            $naGodzine = (int) ($t['t0'] ?? 0);
            $limit = (int) round(1.4 * 3600);
            printf("\nPoziom 0 wymaga %d zapytan na godzine przy limicie ~%d.\n",
                   $naGodzine, $limit);
            echo $naGodzine <= $limit
                ? "  >>> MIESCI SIE w jednym adresie IP.\n"
                : "  >>> ZA DUZO - potrzeba " . (int) ceil($naGodzine / $limit)
                  . " adresow albo zawezenia puli.\n";
            exit;
        }

        // Co siedzi w kolejce wyceny: &sklep=x&kolejka=1
        if (!empty($_GET['kolejka'])) {
            $w = $db->query("SELECT
                    COUNT(*) AS razem,
                    SUM(CASE WHEN offers = 0 THEN 1 ELSE 0 END) AS bez_ofert,
                    SUM(CASE WHEN offers IS NULL THEN 1 ELSE 0 END) AS nigdy,
                    SUM(CASE WHEN offers > 0 THEN 1 ELSE 0 END) AS ma_oferty
                  FROM books WHERE priced = 0")->fetch();

            printf("W KOLEJCE (priced = 0): %d\n\n", (int) $w['razem']);
            printf("  sprawdzone, BRAK ofert : %6d  <- nie czekaja, po prostu ich nie ma\n",
                   (int) $w['bez_ofert']);
            printf("  jeszcze nie sprawdzone : %6d  <- te czekaja naprawde\n",
                   (int) $w['nigdy']);
            printf("  maja oferty, nie zapisane: %4d  <- to bylby blad\n",
                   (int) $w['ma_oferty']);

            echo "\nSKAD POCHODZA\n";
            foreach ($db->query("SELECT COALESCE(source,'feed') AS zr, COUNT(*) AS ile
                                 FROM books WHERE priced = 0
                                 GROUP BY zr ORDER BY ile DESC") as $r) {
                printf("  %-12s %6d\n", $r['zr'], $r['ile']);
            }

            echo "\nPRZYKLADY (10 losowych)\n";
            foreach ($db->query("SELECT title, author, isbn, offers, checked_at
                                 FROM books WHERE priced = 0 LIMIT 10") as $r) {
                printf("  ofert=%-4s %s / %s\n",
                       $r['offers'] === null ? 'NULL' : (string) $r['offers'],
                       mb_substr((string) $r['title'], 0, 44, 'UTF-8'),
                       mb_substr((string) $r['author'], 0, 22, 'UTF-8'));
            }

            $stare = (int) $db->query("SELECT COUNT(*) FROM books
                WHERE priced = 0 AND offers = 0
                  AND created_at < '" . gmdate('Y-m-d', time() - 7 * 86400) . "'")->fetchColumn();
            printf("\nBez ofert i starsze niz tydzien: %d\n", $stare);
            echo "Takie pozycje mozna usunac: &kolejka=1&sprzataj=1\n";

            if (!empty($_GET['sprzataj'])) {
                $st = $db->prepare("DELETE FROM books WHERE priced = 0 AND offers = 0
                                    AND created_at < ?");
                $st->execute([gmdate('Y-m-d', time() - 7 * 86400)]);
                printf("\nUSUNIETO: %d pozycji\n", $st->rowCount());
            }
            exit;
        }

        /*
         * Porównanie: szukanie po ISBN kontra po tytule.
         * &sklep=x&porownaj=SLUG-KSIAZKI
         *
         * Rozstrzyga wątpliwość: czy zapytanie po ISBN zwraca WSZYSTKIE
         * formaty, czy tylko wydanie papierowe? Ebooki i audiobooki mają
         * własne numery, więc może się okazać, że ISBN naprawia trafność
         * kosztem utraty formatów.
         */
        if (!empty($_GET['porownaj'])) {
            $rek = lk_book_by_slug($db, trim((string) $_GET['porownaj']));
            if (!$rek) { exit("Nie znaleziono ksiazki o takim adresie.\n"); }

            printf("KSIAZKA: %s / %s\n", $rek['title'], $rek['author']);
            printf("ISBN   : %s\n\n", $rek['isbn'] !== '' ? $rek['isbn'] : '(brak)');

            $pokaz = function (string $opis, array $params) use ($cfg) {
                $t = microtime(true);
                $url = lk_buybox_url($params, $cfg);
                $raw = lk_http_get($url, (int) ($cfg['http_timeout'] ?? 15));
                $res = lk_buybox_parse($raw === null ? null : json_decode($raw, true), $cfg);
                $of  = lk_dedupe($res['offers']);

                $fmt = [];
                foreach ($of as $o) {
                    $f = (string) ($o['format'] ?? '?');
                    $fmt[$f] = ($fmt[$f] ?? 0) + 1;
                }
                ksort($fmt);

                printf("%s\n", $opis);
                printf("  parametry : %s\n", http_build_query($params));

                /*
                 * Czym BUY.BOX sam nazywa znalezioną pozycję.
                 *
                 * To najważniejsza linijka w tej diagnostyce: jeśli
                 * pytamy o ISBN "Siostry Burzy", a partner odpowiada
                 * "Siedem sióstr / Jeff T Bowles", błąd jest u niego
                 * i żadna poprawka u nas tego nie naprawi.
                 */
                printf("  BUY.BOX mowi: \"%s\" / \"%s\"\n",
                       mb_substr((string) ($res['meta']['title'] ?? ''), 0, 60, 'UTF-8'),
                       mb_substr((string) ($res['meta']['author'] ?? ''), 0, 40, 'UTF-8'));
                printf("  okladka   : %s\n",
                       mb_substr((string) ($res['meta']['cover'] ?? '-'), 0, 80, 'UTF-8'));
                printf("  czas      : %.0f ms\n", (microtime(true) - $t) * 1000);
                printf("  ofert     : %d\n", count($of));
                printf("  formaty   : %s\n",
                       $fmt ? implode(', ', array_map(
                           function ($k, $v) { return $k . '=' . $v; },
                           array_keys($fmt), $fmt)) : '(brak)');

                $ceny = [];
                foreach ($of as $o) {
                    $ceny[] = sprintf('%s %.2f', $o['shop'], (float) $o['price']);
                }
                printf("  3 pierwsze: %s\n", implode(' | ', array_slice($ceny, 0, 3)) ?: '-');

                // Adresy przekierowań — do wklejenia w zgłoszeniu.
                echo "  linki do sprawdzenia:\n";
                foreach (array_slice($of, 0, 3) as $o) {
                    printf("    %-22s %s\n", $o['shop'],
                           mb_substr((string) ($o['url'] ?? '-'), 0, 62, 'UTF-8'));
                }
                echo "\n";
                return ['ofert' => count($of), 'formaty' => count($fmt)];
            };

            $a = ['ofert' => 0, 'formaty' => 0];
            $cyfry = preg_replace('/[^0-9Xx]/', '', (string) $rek['isbn']) ?? '';
            if (strlen($cyfry) === 13 || strlen($cyfry) === 10) {
                $a = $pokaz('PO ISBN', ['number' => strtoupper($cyfry)]);
            } else {
                echo "PO ISBN\n  (ksiazka nie ma poprawnego ISBN-u)\n\n";
            }

            /*
             * Te same uzupełnienia co na stronie książki — inaczej
             * diagnostyka pokazywałaby co innego niż serwis i nie dałoby
             * się sprawdzić, czy poprawka działa.
             */
            $dTytul = trim((string) $rek['q_title']);
            $dAutor = trim((string) $rek['q_author']);
            if ($dTytul === '') { $dTytul = (string) $rek['title']; }
            if ($dAutor === '') { $dAutor = (string) $rek['author']; }

            printf("POLA ZAPYTANIA\n  tytul: %s\n  autor: %s\n", $dTytul, $dAutor ?: '(brak)');
            if ($dAutor !== trim((string) $rek['q_author'])) {
                echo "  (autor uzupelniony z katalogu)\n";
            }
            echo "\n";

            $par = ['name' => $dTytul];
            if ($dAutor !== '') { $par['info'] = $dAutor; }
            $b = $pokaz('PO TYTULE I AUTORZE', $par);

            echo "WNIOSEK\n";
            if ($a['ofert'] === 0) {
                echo "  ISBN nic nie zwraca - zostajemy przy tytule.\n";
            } elseif ($a['formaty'] < $b['formaty']) {
                printf("  ISBN gubi formaty (%d zamiast %d) - NIE wlaczac.\n",
                       $a['formaty'], $b['formaty']);
            } elseif ($a['formaty'] >= $b['formaty'] && $a['ofert'] >= $b['ofert'] * 0.7) {
                echo "  ISBN daje komplet formatow i porownywalna liczbe ofert.\n";
                echo "  Mozna wlaczyc: 'szukaj_po_isbn' => true w lowca-sekrety.php\n";
            } else {
                echo "  Wyniki rozne - sprawdz jeszcze kilka tytulow.\n";
            }
            exit;
        }

        /*
         * Skąd wziął się dany wpis w katalogu: &sklep=x&skad=SLUG
         *
         * Rozstrzyga, czy uszkodzone pary tytuł-autor powstają
         * w feedzie sklepowym, czy u nas przy imporcie.
         */
        if (!empty($_GET['skad'])) {
            $rek = lk_book_by_slug($db, trim((string) $_GET['skad']));
            if (!$rek) { exit("Nie znaleziono takiego adresu.\n"); }

            echo "WPIS W KATALOGU\n";
            foreach (['id','slug','title','author','q_title','q_author','isbn','publisher',
                      'year','source','source_id','bb_oid','cover','offers','min_price','priced',
                      'first_seen','created_at','checked_at'] as $k) {
                printf("  %-12s : %s\n", $k,
                       $rek[$k] === null ? 'NULL' : mb_substr((string) $rek[$k], 0, 90, 'UTF-8'));
            }

            echo "\nINNE WPISY O TYM SAMYM TYTULE\n";
            $st = $db->prepare("SELECT id, slug, author, source, offers, created_at
                                FROM books WHERE title = ? ORDER BY id");
            $st->execute([(string) $rek['title']]);
            foreach ($st->fetchAll() as $r) {
                printf("  id=%-7d %-34s autor=%-24s zrodlo=%-6s ofert=%s\n",
                       $r['id'], mb_substr((string) $r['slug'], 0, 34, 'UTF-8'),
                       mb_substr((string) $r['author'], 0, 24, 'UTF-8'),
                       (string) $r['source'], (string) $r['offers']);
            }

            echo "\nCZY TEN AUTOR MA INNE KSIAZKI\n";
            $st = $db->prepare("SELECT title, isbn, source FROM books
                                WHERE author = ? LIMIT 12");
            $st->execute([(string) $rek['author']]);
            $inne = $st->fetchAll();
            printf("  wpisow z tym autorem: %d\n", count($inne));
            foreach ($inne as $r) {
                printf("    %-52s isbn=%s\n",
                       mb_substr((string) $r['title'], 0, 52, 'UTF-8'), (string) $r['isbn']);
            }

            echo "\nCZY TABELA OFERT COS WIE\n";
            try {
                $n = (int) $db->query('SELECT COUNT(*) FROM oferty')->fetchColumn();
                printf("  wierszy w tabeli oferty: %d\n", $n);
                if ($n > 0 && $rek['isbn'] !== '') {
                    $st = $db->prepare("SELECT sklep, tytul, autor FROM oferty
                                        WHERE isbn = ? LIMIT 5");
                    $st->execute([(string) $rek['isbn']]);
                    foreach ($st->fetchAll() as $r) {
                        printf("    [%s] %s / %s\n", $r['sklep'],
                               mb_substr((string) $r['tytul'], 0, 44, 'UTF-8'),
                               mb_substr((string) $r['autor'], 0, 26, 'UTF-8'));
                    }
                } elseif ($n === 0) {
                    echo "  (tabela pusta - przeniesiona do oferty-kopia.sqlite\n";
                    echo "   przy odchudzaniu bazy)\n";
                }
            } catch (Throwable $e) {
                echo "  blad: " . $e->getMessage() . "\n";
            }

            echo "\nWNIOSEK\n";
            if ((string) $rek['source'] === 'feed' || (string) $rek['source'] === '') {
                echo "  Wpis pochodzi z feedu sklepowego. Jesli para tytul-autor\n";
                echo "  jest tam bledna, porownywanie z feedem nic nie da.\n";
            } else {
                printf("  Wpis pochodzi z '%s' (empik-watch). Warto sprawdzic,\n", $rek['source']);
                echo "  czy import nie miesza kolumn.\n";
            }
            exit;
        }

        /*
         * Sprzątanie wpisów utworzonych przez wyszukiwarkę: &sklep=x&smieci=1
         *
         * Wpisy bez ISBN-u, bez źródła i bez roku powstały z zapytań
         * użytkowników. Przy literówce w nazwisku BUY.BOX trafiał w cudzą
         * książkę, a my zapisywaliśmy jej autora i okładkę — tak powstało
         * "Siedem sióstr / Jeff T Bowles".
         *
         * Usuwamy tylko te, dla których istnieje POPRAWNY odpowiednik
         * o tym samym tytule, pochodzący z feedu.
         */
        if (!empty($_GET['smieci'])) {
            @set_time_limit(0);

            /*
             * Dwa kroki zamiast jednego zapytania z podzapytaniem.
             *
             * Wersja z EXISTS przeszukiwała całą tabelę dla KAŻDEGO
             * kandydata — przy 136 tys. wierszy to miliardy porównań
             * i strona się nie otwierała. Teraz najpierw wybieramy
             * kandydatów (jest ich niewiele), potem sprawdzamy każdego
             * osobno po indeksie.
             */
            $kandydaci = $db->query("SELECT id, slug, title, author, created_at
                                     FROM books
                                     WHERE isbn = '' AND (source IS NULL OR source = '')
                                     LIMIT 5000")->fetchAll();

            printf("wpisow bez ISBN i bez zrodla: %d\n", count($kandydaci));

            $ma = $db->prepare("SELECT 1 FROM books
                                WHERE title = ? AND id != ? AND isbn != '' LIMIT 1");

            $lista = [];
            foreach ($kandydaci as $r) {
                $ma->execute([(string) $r['title'], (int) $r['id']]);
                if ($ma->fetchColumn()) {
                    $lista[] = $r;
                }
            }
            printf("PODEJRZANE WPISY (z wyszukiwarki, majace poprawny odpowiednik): %d\n\n",
                   count($lista));

            foreach (array_slice($lista, 0, 40) as $r) {
                printf("  %-40s %s\n",
                       mb_substr((string) $r['slug'], 0, 40, 'UTF-8'),
                       mb_substr((string) $r['author'], 0, 30, 'UTF-8'));
            }
            if (count($lista) > 40) {
                printf("  ... i %d wiecej\n", count($lista) - 40);
            }

            if (!empty($_GET['usun'])) {
                $st = $db->prepare("DELETE FROM books WHERE id = ?");
                $n = 0;
                $db->beginTransaction();
                foreach ($lista as $r) {
                    $st->execute([(int) $r['id']]);
                    $n += $st->rowCount();
                }
                $db->commit();
                printf("\nUSUNIETO: %d wpisow\n", $n);
                echo "Przebuduj indeks autorow: &autorzy=1&odnowa=1\n";
            } else {
                echo "\nZeby usunac: dodaj &usun=1 do tego adresu.\n";
                echo "Katalog z feedu zostaje nietkniety.\n";
            }
            exit;
        }

        /*
         * Naprawa wpisów uszkodzonych złym dopasowaniem: &sklep=x&napraw=1
         *
         * Pola q_title i q_author pochodzą z feedu albo z zapytania
         * użytkownika i są wiarygodne. Pola title, author i cover
         * były do wczoraj nadpisywane danymi z BUY.BOX — przy złym
         * dopasowaniu wpisywała się tam obca książka.
         *
         * Objaw: "Siedem Sióstr. Tom 1" wyświetlało się jako
         * "Siedem sióstr / Jeff T Bowles" z okładką "Kuracji witaminą D3".
         *
         * Odtwarzamy title i author z pól zapytania, a okładkę zerujemy —
         * pobierze się na nowo przy najbliższym odświeżeniu.
         */
        if (!empty($_GET['napraw'])) {
            @set_time_limit(0);

            $lista = $db->query("SELECT id, slug, title, author, q_title, q_author
                                 FROM books
                                 WHERE q_title != '' AND q_author != ''
                                   AND (title != q_title OR author != q_author)
                                 LIMIT 3000")->fetchAll();

            printf("WPISY, GDZIE TYTUL/AUTOR ROZNI SIE OD ZAPYTANIA: %d\n\n", count($lista));

            foreach (array_slice($lista, 0, 25) as $r) {
                printf("  %-36s\n", mb_substr((string) $r['slug'], 0, 36, 'UTF-8'));
                printf("      teraz : %s / %s\n",
                       mb_substr((string) $r['title'], 0, 34, 'UTF-8'),
                       mb_substr((string) $r['author'], 0, 26, 'UTF-8'));
                printf("      bedzie: %s / %s\n",
                       mb_substr((string) $r['q_title'], 0, 34, 'UTF-8'),
                       mb_substr((string) $r['q_author'], 0, 26, 'UTF-8'));
            }
            if (count($lista) > 25) {
                printf("\n  ... i %d wiecej\n", count($lista) - 25);
            }

            if (!empty($_GET['zrob'])) {
                $up = $db->prepare("UPDATE books
                                    SET title = q_title, author = q_author,
                                        cover = '', title_norm = ?
                                    WHERE id = ?");
                $db->beginTransaction();
                $n = 0;
                foreach ($lista as $r) {
                    $up->execute([lk_title_norm((string) $r['q_title']), (int) $r['id']]);
                    $n++;
                }
                $db->commit();
                printf("\nNAPRAWIONO: %d wpisow\n", $n);
                echo "Okladki pobiora sie ponownie przy odswiezaniu.\n";
                echo "Przebuduj indeks autorow: &autorzy=1&odnowa=1\n";
            } else {
                echo "\nZeby naprawic: dodaj &zrob=1 do tego adresu.\n";
            }
            exit;
        }

        /*
         * Podgląd dowolnego feedu: &sklep=x&feed=ADRES
         *
         * Pytanie do rozstrzygnięcia: czy feed rozróżnia egzemplarze
         * nowe i używane? BUY.BOX tego nie podaje, więc gdyby sklep
         * miał pole "condition", dałoby się oznaczać oferty rzetelnie
         * zamiast zgadywać po nazwie sklepu.
         *
         * Ponowne pobranie: &feed=ADRES&odswiez=1
         */
        if (!empty($_GET['feed'])) {
            @set_time_limit(0);
            @ini_set('memory_limit', '512M');

            $url = (string) $_GET['feed'];
            if (!preg_match('~^https?://~i', $url)) {
                exit("Podaj pelny adres zaczynajacy sie od https://\n");
            }

            $plik = dirname((string) $cfg['db_file']) . '/feed-podglad.tmp';

            if (!is_file($plik) || filesize($plik) < 500 || !empty($_GET['odswiez'])) {
                echo "POBIERANIE\n  " . $url . "\n";
                $t = microtime(true);
                $fp = @fopen($plik, 'w');
                if (!$fp) { exit("\nNie moge zapisac do katalogu dane/\n"); }

                /*
                 * Nagłówki przeglądarki.
                 *
                 * Część serwerów feedów (Tezeusz, wcześniej Tantis)
                 * odrzuca żądania przedstawiające się jako skrypt —
                 * zwracają 403, choć ten sam adres otwiera się
                 * w przeglądarce bez problemu.
                 */
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_FILE           => $fp,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_TIMEOUT        => 600,
                    CURLOPT_ENCODING       => '',
                    CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) '
                                            . 'AppleWebKit/537.36 (KHTML, like Gecko) '
                                            . 'Chrome/126.0 Safari/537.36',
                    CURLOPT_HTTPHEADER     => [
                        'Accept: application/xml,text/xml,application/rss+xml,*/*;q=0.8',
                        'Accept-Language: pl-PL,pl;q=0.9',
                    ],
                ]);
                curl_exec($ch);
                $kod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err = curl_error($ch);
                curl_close($ch);
                fclose($fp);

                printf("  kod HTTP: %d, czas %.1fs\n", $kod, microtime(true) - $t);
                if ($err !== '') { echo "  blad: " . $err . "\n"; }
                if ($kod !== 200) { exit("\nNie udalo sie pobrac.\n"); }
            } else {
                echo "POBRANY WCZESNIEJ (dodaj &odswiez=1 zeby pobrac na nowo)\n";
            }

            clearstatcache();
            printf("  rozmiar : %.1f MB\n\n", filesize($plik) / 1048576);

            $fh = fopen($plik, 'r');
            $glowa = (string) fread($fh, 4000);
            fclose($fh);

            echo "POCZATEK PLIKU\n" . mb_substr($glowa, 0, 1200, 'UTF-8') . "\n\n";

            $pola = [];
            $ile = 0;

            if (strpos($glowa, '<?xml') !== false || strpos($glowa, '<rss') !== false
                || strpos($glowa, '<feed') !== false) {
                $r = new XMLReader();
                $r->open($plik);
                while ($r->read()) {
                    if ($r->nodeType !== XMLReader::ELEMENT) { continue; }
                    if (!in_array(mb_strtolower($r->name, 'UTF-8'),
                                  ['item', 'entry', 'product', 'o', 'offer'], true)) { continue; }
                    $xml = (string) $r->readOuterXML();
                    if ($ile === 0) {
                        echo "PIERWSZA POZYCJA\n" . mb_substr($xml, 0, 2600, 'UTF-8') . "\n\n";
                    }
                    if (preg_match_all('~<([a-zA-Z0-9_:-]+)~', $xml, $m)) {
                        foreach ($m[1] as $t2) { $pola[$t2] = ($pola[$t2] ?? 0) + 1; }
                    }
                    if (++$ile >= 200) { break; }
                }
                $r->close();
                printf("POLA (z %d pozycji)\n", $ile);
                arsort($pola);
                foreach ($pola as $k => $n) { printf("  %-34s %d\n", $k, $n); }
            } else {
                echo "(format nie jest XML - pokazuje sam poczatek powyzej)\n";
            }

            /*
             * Skan CAŁEGO pliku, nie próbki.
             *
             * Przy 273 MB używane egzemplarze mogą siedzieć daleko za
             * początkiem. Czytamy strumieniowo i tylko zliczamy wartości
             * dwóch pól — to szybkie i mieści się w pamięci.
             */
            echo "\nSKAN CALEGO PLIKU\n";
            $t3 = microtime(true);
            $fh = fopen($plik, 'r');
            $licz = ['condition' => [], 'label' => []];
            $poz = 0;
            $reszta = '';

            while (!feof($fh)) {
                $kawalek = $reszta . (string) fread($fh, 1048576);
                $reszta = '';

                if (preg_match_all('~<g:condition>([^<]{1,30})</g:condition>~i', $kawalek, $m)) {
                    foreach ($m[1] as $v) {
                        $v = trim($v);
                        $licz['condition'][$v] = ($licz['condition'][$v] ?? 0) + 1;
                    }
                }
                if (preg_match_all('~<g:custom_label_0><!\[CDATA\[([^\]]{1,40})\]\]></g:custom_label_0>~i',
                                   $kawalek, $m)) {
                    foreach ($m[1] as $v) {
                        $v = trim($v);
                        $licz['label'][$v] = ($licz['label'][$v] ?? 0) + 1;
                    }
                }
                $poz += substr_count($kawalek, '<item');

                // Ostatnie 2 kB przenosimy, żeby nie ciąć znacznika w pół.
                $reszta = mb_substr($kawalek, -2000);
            }
            fclose($fh);

            printf("  pozycji w feedzie : %d  (%.1fs)\n\n", $poz, microtime(true) - $t3);

            foreach (['condition' => 'g:condition', 'label' => 'g:custom_label_0'] as $k => $nazwa) {
                echo "  " . $nazwa . ":\n";
                if (!$licz[$k]) {
                    echo "    (brak)\n";
                    continue;
                }
                arsort($licz[$k]);
                foreach (array_slice($licz[$k], 0, 10, true) as $v => $c) {
                    printf("    %-24s %7d\n", $v, $c);
                }
                echo "\n";
            }

            $uzywanych = 0;
            foreach ($licz['label'] as $v => $c) {
                if (stripos($v, 'used') !== false || stripos($v, 'żywan') !== false
                    || stripos($v, 'zywan') !== false) {
                    $uzywanych += $c;
                }
            }
            foreach ($licz['condition'] as $v => $c) {
                if (stripos($v, 'used') !== false) { $uzywanych += $c; }
            }

            echo $uzywanych > 0
                ? "  >>> SA UZYWANE: " . $uzywanych . " pozycji. Da sie je oznaczyc po ISBN.\n"
                : "  >>> Feed zawiera WYLACZNIE nowe. Uzywane sa poza nim.\n";

            echo "\nCZY FEED ROZROZNIA STAN EGZEMPLARZA?\n";
            $szukane = ['condition', 'stan', 'used', 'uzywan', 'nowy', 'new'];
            $znal = [];
            foreach (array_keys($pola) as $k) {
                foreach ($szukane as $sz) {
                    if (stripos($k, $sz) !== false) { $znal[] = $k; break; }
                }
            }

            if ($znal) {
                echo "  ZNALEZIONE POLA: " . implode(', ', $znal) . "\n\n";
                echo "  Jakie maja wartosci:\n";
                $r = new XMLReader();
                $r->open($plik);
                $wart = [];
                $n2 = 0;
                while ($r->read() && $n2 < 400) {
                    if ($r->nodeType !== XMLReader::ELEMENT) { continue; }
                    if (!in_array(mb_strtolower($r->name, 'UTF-8'),
                                  ['item', 'entry', 'product', 'o', 'offer'], true)) { continue; }
                    $xml = (string) $r->readOuterXML();
                    foreach ($znal as $pole) {
                        if (preg_match('~<' . preg_quote($pole, '~') . '[^>]*>([^<]{1,40})<~i', $xml, $mm)) {
                            $v = trim($mm[1]);
                            $wart[$pole][$v] = ($wart[$pole][$v] ?? 0) + 1;
                        }
                    }
                    $n2++;
                }
                $r->close();
                foreach ($wart as $pole => $ww) {
                    arsort($ww);
                    printf("    %s: ", $pole);
                    $czesci = [];
                    foreach (array_slice($ww, 0, 6, true) as $v => $c) {
                        $czesci[] = $v . ' (' . $c . ')';
                    }
                    echo implode(', ', $czesci) . "\n";
                }
            } else {
                echo "  Brak takiego pola w nazwach - feed nie rozroznia stanu.\n";
            }
            exit;
        }

        /*
         * Import używanych z feedu: &sklep=x&uzywane=bookseller
         *
         * Plik ma 273 MB, więc czytamy strumieniowo. Zapisujemy tylko
         * pozycje z ISBN-em i rozpoznanym stanem — nowe mamy z BUY.BOX.
         */
        if (!empty($_GET['uzywane'])) {
            @set_time_limit(0);
            @ini_set('memory_limit', '512M');

            $t = microtime(true);
            $w = lk_uzywane_import($db, $cfg, (string) $_GET['uzywane']);

            if (!empty($w['blad'])) {
                exit("BLAD: " . $w['blad'] . "\n");
            }

            printf("pozycji w feedzie   : %d\n", $w['wszystkich']);
            printf("w tym uzywanych     : %d\n", $w['uzywanych']);
            printf("bez poprawnego ISBN : %d\n", $w['bez_isbn']);
            printf("ZAPISANYCH          : %d\n", $w['zapisanych']);
            printf("czas                : %.1fs\n", microtime(true) - $t);

            $razem = (int) $db->query('SELECT COUNT(*) FROM uzywane')->fetchColumn();
            printf("\nw tabeli lacznie    : %d\n", $razem);

            $pasuje = (int) $db->query("SELECT COUNT(DISTINCT u.isbn) FROM uzywane u
                                        JOIN books b ON b.isbn = u.isbn")->fetchColumn();
            printf("pasuje do katalogu  : %d ISBN-ow\n", $pasuje);

            echo "\nROZKLAD STANU\n";
            foreach ($db->query("SELECT stan, COUNT(*) AS ile FROM uzywane
                                 GROUP BY stan ORDER BY ile DESC") as $r) {
                printf("  %-26s %6d\n", $r['stan'], $r['ile']);
            }
            exit;
        }

        /*
         * Szukanie wpisu po fragmencie tytułu: &sklep=x&znajdz=FRAZA
         *
         * Adres buduje się z tytułu i autora, a zapis autora bywa różny
         * w różnych feedach. Zgadywanie adresu prowadzi donikąd —
         * łatwiej poszukać po samym tytule.
         */
        if (!empty($_GET['znajdz'])) {
            $fraza = trim((string) $_GET['znajdz']);
            printf("SZUKAM: %s\n\n", $fraza);

            $st = $db->prepare("SELECT id, slug, title, author, isbn, source, priced,
                                       offers, created_at, checked_at
                                FROM books
                                WHERE title LIKE ? OR title_norm LIKE ?
                                ORDER BY id DESC LIMIT 30");
            $st->execute(['%' . $fraza . '%', '%' . lk_title_norm($fraza) . '%']);
            $lista = $st->fetchAll();
            $st->closeCursor();

            printf("ZNALEZIONO: %d\n\n", count($lista));
            foreach ($lista as $r) {
                printf("  %-46s\n", mb_substr((string) $r['slug'], 0, 46, 'UTF-8'));
                printf("      %s / %s\n",
                       mb_substr((string) $r['title'], 0, 40, 'UTF-8'),
                       mb_substr((string) $r['author'], 0, 28, 'UTF-8'));
                printf("      zrodlo=%-6s wyceniona=%d ofert=%s dodana=%s\n\n",
                       (string) $r['source'], (int) $r['priced'],
                       (string) $r['offers'], (string) $r['created_at']);
            }

            if (!$lista) {
                echo "  Nie ma takiej pozycji w katalogu.\n\n";
                echo "  To znaczy, ze import jej nie wciagnal - mimo ze jest\n";
                echo "  w pliku zrodlowym. Sprawdz &sklep=empik&dryrun=1\n";
            }
            exit;
        }

        /*
         * Sprzątanie plików: &sklep=x&pliki=1
         *
         * Hosting liczy nie tylko miejsce, ale i LICZBĘ plików. Cache
         * z godzinnym czasem życia zostawia po sobie dziesiątki tysięcy
         * wpisów, które dawno wygasły i nigdy nie zostaną odczytane.
         *
         * Kasowanie: &pliki=1&sprzataj=1
         */
        if (!empty($_GET['pliki'])) {
            @set_time_limit(0);

            $katCache = (string) ($cfg['cache_dir'] ?? __DIR__ . '/cache');
            $katDane  = dirname((string) $cfg['db_file']);
            $ttl      = max(3600, (int) ($cfg['cache_ttl'] ?? 3600));

            // Wszystko starsze niż DWA razy czas życia to na pewno śmieć.
            $prog = time() - $ttl * 2;

            $policz = function (string $sciezka, ?int $starsze = null) {
                $ile = 0; $bajty = 0; $stare = 0;
                if (!is_dir($sciezka)) { return [0, 0, 0]; }
                $it = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($sciezka,
                            FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if (!$f->isFile()) { continue; }
                    $ile++;
                    $bajty += $f->getSize();
                    if ($starsze !== null && $f->getMTime() < $starsze) { $stare++; }
                }
                return [$ile, $bajty, $stare];
            };

            echo "CO ZAJMUJE MIEJSCE\n\n";

            [$cIle, $cB, $cStare] = $policz($katCache, $prog);
            printf("  cache        : %7d plikow, %6.1f MB, w tym przeterminowanych: %d\n",
                   $cIle, $cB / 1048576, $cStare);

            [$oIle, $oB, ] = $policz($katDane . '/okladki');
            printf("  okladki      : %7d plikow, %6.1f MB  (zostaja - przyspieszaja strone)\n",
                   $oIle, $oB / 1048576);

            $baza = @filesize((string) $cfg['db_file']);
            printf("  baza         : %7d plik,   %6.1f MB\n", 1, $baza / 1048576);

            printf("\n  RAZEM plikow : %d\n", $cIle + $oIle + 1);
            printf("  do skasowania: %d  (cache starszy niz %.0f h)\n",
                   $cStare, $ttl * 2 / 3600);

            if (!empty($_GET['sprzataj'])) {
                $usuniete = 0;
                $it = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($katCache,
                            FilesystemIterator::SKIP_DOTS),
                        RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($it as $f) {
                    if ($f->isFile() && $f->getMTime() < $prog) {
                        if (@unlink($f->getPathname())) { $usuniete++; }
                    }
                }
                // Puste katalogi też liczą się do limitu.
                $puste = 0;
                $it2 = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($katCache,
                            FilesystemIterator::SKIP_DOTS),
                        RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($it2 as $f) {
                    if ($f->isDir() && @rmdir($f->getPathname())) { $puste++; }
                }
                printf("\nUSUNIETO: %d plikow, %d pustych katalogow\n", $usuniete, $puste);
            } else {
                echo "\nZeby posprzatac: dodaj &sprzataj=1 do tego adresu.\n";
                echo "Okladki i baza zostaja nietkniete.\n";
            }
            exit;
        }

        /*
         * Czy API przyjmuje identyfikator produktu? &sklep=x&oid=NUMER
         *
         * Widget w panelu partnera używa data-bb-oid, czyli numeru
         * produktu w ICH bazie. Jeśli API przyjmuje ten sam parametr,
         * dałoby się pytać o konkretny produkt zamiast o tekst —
         * co usunęłoby całą klasę złych dopasowań.
         *
         * Sonda próbuje kilku nazw parametru, bo dokumentacja ich nie
         * wymienia. Ta, która zwróci komplet formatów, jest właściwa.
         */
        if (!empty($_GET['oid'])) {
            $oid = preg_replace('~[^0-9]~', '', (string) $_GET['oid']) ?? '';
            if ($oid === '') { exit("Podaj numer produktu.\n"); }

            printf("SZUKAM PRODUKTU: %s\n\n", $oid);

            $nazwy = ['oid', 'productId', 'product_id', 'id', 'pid', 'bb_oid', 'number'];

            foreach ($nazwy as $nazwa) {
                $url = lk_buybox_url([$nazwa => $oid], $cfg);
                $t = microtime(true);
                $raw = lk_http_get($url, (int) ($cfg['http_timeout'] ?? 15));
                $res = lk_buybox_parse($raw === null ? null : json_decode($raw, true), $cfg);
                $of  = lk_dedupe($res['offers']);

                $fmt = [];
                foreach ($of as $o) {
                    $f = (string) ($o['format'] ?? '?');
                    $fmt[$f] = ($fmt[$f] ?? 0) + 1;
                }
                ksort($fmt);

                printf("  %-14s ofert=%-4d formaty=%-34s %.0f ms\n",
                       $nazwa, count($of),
                       $fmt ? implode(', ', array_map(
                           function ($k, $v) { return $k . '=' . $v; },
                           array_keys($fmt), $fmt)) : '(brak)',
                       (microtime(true) - $t) * 1000);

                if ($of) {
                    printf("      BUY.BOX mowi: \"%s\" / \"%s\"\n",
                           mb_substr((string) ($res['meta']['title'] ?? ''), 0, 50, 'UTF-8'),
                           mb_substr((string) ($res['meta']['author'] ?? ''), 0, 34, 'UTF-8'));
                    $ceny = [];
                    foreach (array_slice($of, 0, 4) as $o) {
                        $ceny[] = sprintf('%s %.2f', $o['shop'], (float) $o['price']);
                    }
                    printf("      %s\n", implode(' | ', $ceny));
                }
            }

            /*
             * Najważniejsze pytanie: czy odpowiedź zawiera numer produktu?
             *
             * Jeśli tak, dałoby się go zapisywać przy pierwszym trafnym
             * dopasowaniu i potem pytać o konkret zamiast o tekst.
             * Bez tego parametr oid jest bezużyteczny przy 143 tys. książek.
             */
            echo "\n\nCZY ODPOWIEDZ ZAWIERA NUMER PRODUKTU?\n\n";

            $url = lk_buybox_url(['oid' => $oid], $cfg);
            $raw = lk_http_get($url, (int) ($cfg['http_timeout'] ?? 15));
            $j = json_decode((string) $raw, true);

            if (!is_array($j)) {
                echo "  (nie udalo sie odczytac odpowiedzi)\n";
                exit;
            }

            echo "  POLA POZA 'data':\n";
            foreach ($j as $k => $v) {
                if ($k === 'data') { continue; }
                printf("    %-22s = %s\n", $k,
                       is_scalar($v) ? mb_substr((string) $v, 0, 60, 'UTF-8') : gettype($v));
            }

            echo "\n  SZUKAM " . $oid . " W CALEJ ODPOWIEDZI:\n";
            $tekst = (string) $raw;
            if (strpos($tekst, $oid) !== false) {
                echo "    ZNALEZIONY. Fragmenty wokol:\n";
                $poz = 0; $ile = 0;
                while (($poz = strpos($tekst, $oid, $poz)) !== false && $ile < 4) {
                    printf("      ...%s...\n",
                           mb_substr(substr($tekst, max(0, $poz - 70), 150), 0, 150, 'UTF-8'));
                    $poz += strlen($oid); $ile++;
                }
            } else {
                echo "    BRAK. Numeru nie da sie odczytac z odpowiedzi.\n";
            }

            echo "\n  PIERWSZA OFERTA W CALOSCI:\n";
            $pierwsza = is_array($j['data'] ?? null) ? reset($j['data']) : null;
            if (is_array($pierwsza)) {
                foreach ($pierwsza as $k => $v) {
                    printf("    %-16s = %s\n", $k,
                           is_scalar($v) ? mb_substr((string) $v, 0, 60, 'UTF-8') : gettype($v));
                }
            }
            exit;
        }

        /*
         * Ręczne wpisanie numeru oferty: &sklep=x&przypnij=SLUG&oid_nowy=NUMER
         *
         * Gdy partner nie umie dopasować książki po tytule, można wskazać
         * mu produkt wprost. Numer bierze się z panelu BUY.BOX — generator
         * widżetu podaje go jako data-bb-oid.
         *
         * Od tej chwili wszystkie zapytania o tę książkę idą po numerze,
         * więc problem znika na stałe.
         */
        if (!empty($_GET['przypnij'])) {
            $slugP = trim((string) $_GET['przypnij']);
            if (preg_match('~/ksiazka/([a-z0-9-]+)~', $slugP, $mm)) { $slugP = $mm[1]; }

            $rekP = lk_book_by_slug($db, $slugP);
            if (!$rekP) { exit("Nie znaleziono takiej ksiazki.\n"); }

            printf("KSIAZKA: %s / %s\n", $rekP['title'], $rekP['author']);
            printf("teraz   : ofert=%s, numer=%s\n\n",
                   (string) $rekP['offers'],
                   ($rekP['bb_oid'] ?? '') !== '' ? (string) $rekP['bb_oid'] : '(brak)');

            $nowy = preg_replace('~[^0-9]~', '', (string) ($_GET['oid_nowy'] ?? '')) ?? '';
            if ($nowy === '') {
                echo "Podaj numer: &oid_nowy=NUMER\n\n";
                echo "Numer znajdziesz w panelu BUY.BOX, w generatorze widzetu -\n";
                echo "w kodzie do wklejenia, jako data-bb-oid.\n";
                exit;
            }

            // Zanim zapiszemy, sprawdzamy, co ten numer zwraca.
            $url = lk_buybox_url(['oid' => $nowy], $cfg);
            $raw = lk_http_get($url, (int) ($cfg['http_timeout'] ?? 15));
            $res = lk_buybox_parse($raw === null ? null : json_decode($raw, true), $cfg);
            $of  = lk_dedupe($res['offers']);

            $fmt = [];
            foreach ($of as $o) {
                $f = (string) ($o['format'] ?? '?');
                $fmt[$f] = ($fmt[$f] ?? 0) + 1;
            }
            ksort($fmt);

            printf("NUMER %s ZWRACA\n", $nowy);
            printf("  BUY.BOX mowi: \"%s\" / \"%s\"\n",
                   mb_substr((string) ($res['meta']['title'] ?? ''), 0, 50, 'UTF-8'),
                   mb_substr((string) ($res['meta']['author'] ?? ''), 0, 34, 'UTF-8'));
            printf("  ofert   : %d\n", count($of));
            printf("  formaty : %s\n\n",
                   $fmt ? implode(', ', array_map(
                       function ($k, $v) { return $k . '=' . $v; },
                       array_keys($fmt), $fmt)) : '(brak)');

            if (!$of) {
                exit("Ten numer nic nie zwraca - nie zapisuje.\n");
            }

            if (empty($_GET['zapisz'])) {
                echo "Zeby zapisac: dodaj &zapisz=1 do tego adresu.\n";
                exit;
            }

            $st = $db->prepare('UPDATE books SET bb_oid = ?, checked_at = ? WHERE id = ?');
            $st->execute([$nowy, gmdate('Y-m-d H:i:s', time() - 86400), (int) $rekP['id']]);

            printf("ZAPISANO. Odswiez strone ksiazki - pobierze pelne oferty.\n");
            printf("  /ksiazka/%s\n", $slugP);
            exit;
        }

        // Przeliczenie listy promocji: &sklep=x&promo=1
        if (!empty($_GET['promo'])) {
            @set_time_limit(0);
            $t = microtime(true);
            $ile = lk_promo_przelicz($db, $cfg);
            printf("przeliczono: %d promocji (%.1fs)\n\n", $ile, microtime(true) - $t);

            $r = lk_promo_rozklad($db);
            echo "FORMATY\n";
            foreach ($r['formaty'] as $f => $n) { printf("  %-12s %4d\n", $f, $n); }
            echo "\nDZIALY\n";
            foreach ($r['kategorie'] as $k => $n) { printf("  %-34s %4d\n", $k, $n); }
            exit;
        }

        /*
         * Wpisy z dopiskiem o wersji językowej: &sklep=x&wersje=1
         *
         * TaniaKsiążka oznacza tak importy: "Fourth Wing wer. angielska".
         * Ale BUY.BOX scala wersje w jedną pozycję, więc pod takim
         * tytułem pokazują się oferty wydania polskiego.
         *
         * Usunięcie dopisku: &wersje=1&popraw=1
         */
        if (!empty($_GET['wersje'])) {
            @set_time_limit(0);

            $wzory = ['wer. angielska', 'wer. ang.', 'wersja angielska',
                      'wer. niemiecka', 'wer. francuska', 'wer. hiszpanska'];

            $war = [];
            $arg = [];
            foreach ($wzory as $w) {
                $war[] = 'title LIKE ?';
                $arg[] = '%' . $w . '%';
            }

            $st = $db->prepare('SELECT id, slug, title, author, offers, min_price
                                FROM books
                                WHERE (' . implode(' OR ', $war) . ')
                                  AND priced = 1 AND offers > 0
                                ORDER BY offers DESC LIMIT 400');
            $st->execute($arg);
            $lista = $st->fetchAll();
            $st->closeCursor();

            printf("WPISY Z DOPISKIEM O WERSJI: %d\n\n", count($lista));

            /*
             * Kluczowe pytanie: czy po usunięciu dopisku powstanie
             * duplikat? Dwa wpisy o tym samym tytule dublują się
             * w listach i konkurują w wyszukiwarce.
             */
            $bliz = $db->prepare("SELECT id, slug FROM books
                                  WHERE title_norm = ? AND id != ? LIMIT 1");

            $zDuplikatem = 0;
            $bezDuplikatu = [];

            foreach ($lista as $r) {
                /*
                 * Wzorzec musi łapać też skróty: "wer. ang.", "wer. niem.".
                 * Kropka na końcu jest opcjonalna, a nazwa języka może być
                 * skrócona do kilku liter.
                 */
                /*
                 * TYLKO wersje językowe.
                 *
                 * Szerszy wzorzec obcinał też "Wydanie filmowe"
                 * i "Wydanie kolekcjonerskie", a to prawdziwe wydania,
                 * nie oznaczenia języka. Dlatego lista języków jest
                 * wypisana wprost.
                 */
                $czysty = trim(preg_replace(
                    '~[\s,;-]*wer(sja)?\.?\s+'
                    . '(ang(ielska|\.)?|niem(iecka|\.)?|franc(uska|\.)?'
                    . '|hiszp(anska|ańska|\.)?|wlo(ska)?|włoska|ros(yjska|\.)?'
                    . '|ukr(ainska|aińska|\.)?|czes(ka|\.)?|orygin(alna|alna|\.)?)'
                    . '\s*$~ui',
                    '', (string) $r['title']) ?? '');
                if ($czysty === '' || $czysty === $r['title']) { continue; }

                $bliz->execute([lk_title_norm($czysty), (int) $r['id']]);
                $ma = $bliz->fetchColumn();
                $bliz->closeCursor();

                if ($ma) {
                    $zDuplikatem++;
                } else {
                    $bezDuplikatu[] = [$r, $czysty];
                }
            }

            printf("  maja juz polski odpowiednik : %d  (NIE ruszamy - powstalby duplikat)\n",
                   $zDuplikatem);
            printf("  bez odpowiednika            : %d  (te mozna poprawic)\n\n",
                   count($bezDuplikatu));

            echo "PRZYKLADY DO POPRAWY\n\n";
            foreach (array_slice($bezDuplikatu, 0, 25) as [$r, $czysty]) {
                printf("  %-46s\n", mb_substr((string) $r['title'], 0, 46, 'UTF-8'));
                printf("      -> %-42s  %s ofert\n\n",
                       mb_substr($czysty, 0, 42, 'UTF-8'), (string) $r['offers']);
            }

            if (!empty($_GET['popraw'])) {
                $up = $db->prepare('UPDATE books SET title = ?, title_norm = ? WHERE id = ?');
                $db->beginTransaction();
                $n = 0;
                foreach ($bezDuplikatu as [$r, $czysty]) {
                    $up->execute([$czysty, lk_title_norm($czysty), (int) $r['id']]);
                    $n++;
                }
                $db->commit();
                printf("POPRAWIONO: %d tytulow\n", $n);
                echo "Adresy stron zostaja bez zmian - Google nie straci indeksu.\n";
            } else {
                echo "Zeby poprawic: dodaj &popraw=1 do tego adresu.\n";
                echo "Wpisy majace polski odpowiednik zostaja nietkniete.\n";
            }
            exit;
        }

        // Co siedzi w poczekalni: &sklep=x&poczekalnia=1
        if (!empty($_GET['poczekalnia'])) {
            $w = $db->query("SELECT
                    COUNT(*) AS razem,
                    SUM(CASE WHEN source != '' THEN 1 ELSE 0 END) AS ze_zrodlem,
                    SUM(CASE WHEN source = '' OR source IS NULL THEN 1 ELSE 0 END) AS bez_zrodla,
                    SUM(CASE WHEN title = '' THEN 1 ELSE 0 END) AS bez_tytulu
                  FROM books WHERE priced = 0 AND offers = 0")->fetch();

            printf("W POCZEKALNI (priced=0, offers=0): %d\n\n", (int) $w['razem']);
            printf("  ze zrodlem  : %3d  <- te trafiaja na strone zapowiedzi\n",
                   (int) $w['ze_zrodlem']);
            printf("  bez zrodla  : %3d  <- te WYPADAJA\n", (int) $w['bez_zrodla']);
            printf("  bez tytulu  : %3d\n\n", (int) $w['bez_tytulu']);

            echo "WSZYSTKIE POZYCJE\n\n";
            foreach ($db->query("SELECT slug, title, author, source, created_at
                                 FROM books WHERE priced = 0 AND offers = 0
                                 ORDER BY created_at DESC LIMIT 60") as $r) {
                printf("  %-6s %-38s %s\n",
                       (string) $r['source'] !== '' ? (string) $r['source'] : '(brak)',
                       mb_substr((string) $r['title'], 0, 38, 'UTF-8'),
                       mb_substr((string) $r['author'], 0, 24, 'UTF-8'));
            }
            exit;
        }

        /*
         * Opisy z zaczytajsie.pl: &sklep=x&opisy=1
         *
         * Tryb próbny. Zapis wymaga jawnego &zapisz=1.
         * Tryby: &tryb=zapowiedzi | nowosci | wszystkie
         */
        if (!empty($_GET['opisy'])) {
            @set_time_limit(0);

            $trybO = in_array($_GET['tryb'] ?? '', ['zapowiedzi', 'nowosci', 'wszystkie'], true)
                   ? (string) $_GET['tryb'] : 'wszystkie';
            $odO   = max(0, (int) ($_GET['od'] ?? 0));

            printf("POBIERAM Z ZACZYTAJSIE (%s, od %d)\n\n", $trybO, $odO);

            $r = lk_zaczytajsie_pobierz($cfg, $trybO, $odO);
            if ($r['blad'] !== '') {
                exit('BLAD: ' . $r['blad'] . "\n");
            }

            printf("  pobrano pozycji: %d\n\n", count($r['ksiazki']));

            /*
             * PORCJOWANIE.
             *
             * Zapis 800 opisów naraz przekraczał czas żądania. Bierzemy
             * po kilkaset, a adres do kolejnej porcji wypisujemy na końcu.
             */
            $porcja = max(50, min(400, (int) ($_GET['porcja'] ?? 200)));
            $ileWsz = count($r['ksiazki']);
            $r['ksiazki'] = array_slice($r['ksiazki'], $odO % 1000, $porcja);

            printf("  ta porcja      : %d (pozycje %d-%d)\n\n",
                   count($r['ksiazki']), $odO, $odO + count($r['ksiazki']) - 1);

            $probny = empty($_GET['zapisz']);
            $tZ = microtime(true);
            $st = lk_zaczytajsie_zapisz($db, $r['ksiazki'], $probny);
            printf("  czas zapisu    : %.1fs\n\n", microtime(true) - $tZ);

            printf("%s\n\n", $probny ? 'TRYB PROBNY (nic nie zapisano)' : 'ZAPISANO');
            printf("  przejrzanych   : %d\n", $st['przejrzanych']);
            printf("  bez ISBN       : %d  (nie da sie pewnie dopasowac)\n", $st['bez_isbn']);
            printf("  opis za krotki : %d\n", $st['bez_opisu']);
            printf("  do magazynu    : %d  (czekaja na ksiazke)\n", $st['do_magazynu']);
            printf("  nie w katalogu : %d  (zapowiedzi — opis czeka)\n", $st['nie_w_katalogu']);
            printf("  maja juz wlasny: %d  (nie nadpisujemy)\n", $st['juz_maja']);
            printf("  DO ZAPISU      : %d\n\n", $st['zapisanych']);

            if ($st['przyklady']) {
                echo "PRZYKLADY\n\n";
                foreach ($st['przyklady'] as $p) {
                    printf("  %-44s %5d znakow\n",
                           mb_substr($p['tytul'], 0, 44, 'UTF-8'), $p['znaki']);
                    printf("      %s...\n\n", $p['poczatek'] ?? '');
                }
                echo "\n";
            }

            if ($probny) {
                echo "Zeby zapisac: dodaj &zapisz=1\n";
                echo "Opisy trafia jako 'surowy' i NIE beda pokazywane —\n";
                echo "kopia opisu wydawcy konkurowalaby z zaczytajsie.pl.\n";
            } else {
                echo "Opisy zapisane jako 'surowy'. Nie pokazuja sie na stronie,\n";
                echo "dopoki nie zostana przepisane na wlasne.\n";
            }

            $nastepna = $odO + $porcja;
            if ($nastepna < $ileWsz) {
                printf("\nDALEJ: dodaj &od=%d %s\n", $nastepna,
                       $probny ? '' : '&zapisz=1');
                printf("Zostalo %d pozycji.\n", $ileWsz - $nastepna);
            } else {
                echo "\nKONIEC — wszystkie pozycje przetworzone.\n";
            }
            exit;
        }

        /*
         * Usunięcie pojedynczego wpisu: &sklep=x&usun_wpis=SLUG
         *
         * Do duplikatów, których nie da się rozpoznać automatycznie.
         * "Potęga umysłu" i "Potęga umysłu. Sekrety Hakera Umysłu" to
         * ta sama książka, ale "Kasacja" i "Kasacja. Tom 2" już nie —
         * żadna reguła nie odróżni tych przypadków, więc decyduje człowiek.
         */
        if (!empty($_GET['usun_wpis'])) {
            $slugU = trim((string) $_GET['usun_wpis']);
            if (preg_match('~/ksiazka/([a-z0-9-]+)~', $slugU, $mm)) { $slugU = $mm[1]; }

            $rekU = lk_book_by_slug($db, $slugU);
            if (!$rekU) { exit("Nie znaleziono takiego wpisu.\n"); }

            printf("WPIS DO USUNIECIA\n\n");
            printf("  tytul   : %s\n", (string) $rekU['title']);
            printf("  autor   : %s\n", (string) $rekU['author']);
            printf("  adres   : %s\n", (string) $rekU['slug']);
            printf("  zrodlo  : %s\n", (string) $rekU['source'] !== ''
                                        ? (string) $rekU['source'] : '(brak - z wyszukiwarki)');
            printf("  ISBN    : %s\n", (string) $rekU['isbn'] !== ''
                                        ? (string) $rekU['isbn'] : '(brak)');
            printf("  ofert   : %s\n", (string) $rekU['offers']);
            printf("  dodany  : %s\n\n", (string) $rekU['created_at']);

            // Pokazujemy, co jeszcze jest pod tym tytułem — żeby nie usunąć
            // jedynego wpisu o książce.
            $st = $db->prepare("SELECT slug, title, source, offers FROM books
                                WHERE title_norm LIKE ? AND id != ? LIMIT 8");
            $st->execute(['%' . lk_title_norm(mb_substr((string) $rekU['title'], 0, 20, 'UTF-8')) . '%',
                          (int) $rekU['id']]);
            $inne = $st->fetchAll();
            $st->closeCursor();

            printf("INNE WPISY O PODOBNYM TYTULE: %d\n\n", count($inne));
            foreach ($inne as $i2) {
                printf("  %-44s zrodlo=%-6s ofert=%s\n",
                       mb_substr((string) $i2['slug'], 0, 44, 'UTF-8'),
                       (string) $i2['source'] !== '' ? (string) $i2['source'] : '(brak)',
                       (string) $i2['offers']);
            }

            if (!$inne) {
                echo "\nUWAGA: to jedyny wpis o tej ksiazce. Usuniecie oznacza,\n";
                echo "ze zniknie z katalogu calkowicie.\n";
            }

            if (empty($_GET['potwierdz'])) {
                echo "\nZeby usunac: dodaj &potwierdz=1 do tego adresu.\n";
                echo "Zeby przy okazji przekierowac: &na=DOCELOWY-SLUG\n";
                exit;
            }

            /*
             * Przekierowanie po usunięciu: &na=SLUG
             *
             * Usunięcie duplikatu zostawiało po sobie martwy adres.
             * Jeśli ta sama książka żyje pod innym adresem, warto tam
             * skierować — odnośniki i wyniki w Google nie przepadną.
             */
            $naSlug = trim((string) ($_GET['na'] ?? ''));
            if (preg_match('~/ksiazka/([a-z0-9-]+)~', $naSlug, $mN)) { $naSlug = $mN[1]; }

            if ($naSlug !== '' && $naSlug !== $slugU) {
                $stN = $db->prepare('SELECT 1 FROM books WHERE slug = ? LIMIT 1');
                $stN->execute([$naSlug]);
                $istnieje = $stN->fetchColumn();
                $stN->closeCursor();

                if (!$istnieje) {
                    exit("BLAD: docelowy adres /ksiazka/$naSlug nie istnieje.\n");
                }

                $db->prepare('INSERT OR REPLACE INTO stare_adresy (stary, nowy, kiedy)
                              VALUES (?,?,?)')
                   ->execute([$slugU, $naSlug, time()]);
                printf("\nPRZEKIEROWANIE: /ksiazka/%s -> /ksiazka/%s\n", $slugU, $naSlug);
            }

            $id = (int) $rekU['id'];
            $db->beginTransaction();
            $db->prepare('DELETE FROM books WHERE id = ?')->execute([$id]);
            foreach (['prices', 'ksiazka_autor', 'clicks'] as $tab) {
                try { $db->prepare("DELETE FROM $tab WHERE book_id = ?")->execute([$id]); }
                catch (Throwable $e) { /* tabeli może nie być */ }
            }
            try { $db->prepare('DELETE FROM promo_lista WHERE book_id = ?')->execute([$id]); }
            catch (Throwable $e) { /* nic */ }
            $db->commit();

            printf("\nUSUNIETO wpis %s wraz z historia cen i powiazaniami.\n", $slugU);
            exit;
        }

        /*
         * Którędy idzie wyszukiwanie: &sklep=x&sciezka=TYTUŁ&autor=AUTOR
         *
         * Zapytanie "Cierń / Żarski" wciąż kończyło się na stronie
         * Kingfishera, mimo dwóch kontroli autora. Zamiast zgadywać,
         * pokazujemy każdy krok osobno.
         */
        if (!empty($_GET['sciezka'])) {
            $sqT = trim((string) $_GET['sciezka']);
            $sqA = trim((string) ($_GET['autor'] ?? ''));

            printf("SZUKAM: \"%s\" / autor: \"%s\"\n\n", $sqT, $sqA);

            // 1. Katalog
            echo "1. KATALOG\n";
            $norm = lk_title_norm($sqT);
            printf("   title_norm = %s\n", $norm);

            $czlony = $sqA !== '' ? preg_split('~\s+~u', $sqA) : [];
            $wzory = [];
            foreach ($czlony as $cz) {
                if (mb_strlen($cz, 'UTF-8') >= 3) { $wzory[] = '%' . $cz . '%'; }
            }
            printf("   wzory autora: %s\n", $wzory ? implode(', ', $wzory) : '(brak)');

            foreach ($wzory as $wz) {
                $st = $db->prepare("SELECT slug, title, author FROM books
                                    WHERE title_norm = ? AND author LIKE ?
                                      AND offers > 0 AND priced = 1 LIMIT 3");
                $st->execute([$norm, $wz]);
                $wyn = $st->fetchAll();
                $st->closeCursor();
                printf("   z autorem %s -> %d trafien\n", $wz, count($wyn));
                foreach ($wyn as $w2) {
                    printf("      %s (%s)\n", $w2['slug'], $w2['author']);
                }
            }

            $st = $db->prepare("SELECT slug, title, author FROM books
                                WHERE title_norm = ? AND offers > 0 AND priced = 1 LIMIT 3");
            $st->execute([$norm]);
            $wynB = $st->fetchAll();
            $st->closeCursor();
            printf("   BEZ autora -> %d trafien\n", count($wynB));
            foreach ($wynB as $w2) {
                printf("      %s (%s)\n", $w2['slug'], $w2['author']);
            }

            // 2. Partner
            echo "\n2. BUY.BOX\n";
            $diagS = [];
            $rS = lk_search($sqT, $sqA, $cfg, true, $diagS, []);
            printf("   ofert: %d\n", count($rS['groups'] ?? []) > 0
                   ? (int) $rS['total'] : 0);
            printf("   zwrocil: \"%s\" / \"%s\"\n",
                   (string) ($rS['book']['title'] ?? ''),
                   (string) ($rS['book']['author'] ?? '(pusty)'));

            if ($diagS) {
                echo "   odrzucone proby:\n";
                foreach ($diagS as $dS) {
                    if (isset($dS['odrzucony_autor'])) {
                        printf("      \"%s\" (pytalismy o \"%s\")\n",
                               $dS['odrzucony_autor'], $dS['pytalismy_o']);
                    }
                }
            }

            // 3. Po uzupelnieniu nazw z katalogu
            echo "\n3. PO UZUPELNIENIU NAZW\n";
            $rS2 = lk_popraw_nazwy($db, $rS);
            printf("   tytul: \"%s\"\n", (string) ($rS2['book']['title'] ?? ''));
            printf("   autor: \"%s\"\n", (string) ($rS2['book']['author'] ?? '(pusty)'));

            // 4. Werdykt drugiej kontroli
            echo "\n4. DRUGA KONTROLA AUTORA\n";
            $apo = (string) ($rS2['book']['author'] ?? '');
            if ($sqA === '') {
                echo "   pominieta (nie podano autora)\n";
            } elseif ($apo === '') {
                echo "   PRZEPUSZCZA (zwrocony autor pusty)\n";
            } else {
                printf("   %s\n", lk_wynik_pasuje($sqA, $apo)
                       ? 'PRZEPUSZCZA - autorzy pasuja'
                       : 'ODRZUCA - autorzy sie nie zgadzaja');
            }
            exit;
        }

        /*
         * Przekierowanie bez usuwania: &sklep=x&kieruj=STARY&na=NOWY
         *
         * Przydatne, gdy stary adres już zniknął z katalogu, a chcemy,
         * żeby prowadził do właściwej książki.
         */
        if (!empty($_GET['kieruj'])) {
            $stK = trim((string) $_GET['kieruj']);
            $naK = trim((string) ($_GET['na'] ?? ''));
            foreach ([[&$stK], [&$naK]] as $par) {
                if (preg_match('~/ksiazka/([a-z0-9-]+)~', $par[0], $mK)) { $par[0] = $mK[1]; }
            }

            if ($naK === '') { exit("Podaj docelowy adres: &na=SLUG\n"); }

            $stQ = $db->prepare('SELECT slug, title, author FROM books WHERE slug = ? LIMIT 1');
            $stQ->execute([$naK]);
            $cel = $stQ->fetch();
            $stQ->closeCursor();

            if (!$cel) { exit("BLAD: /ksiazka/$naK nie istnieje.\n"); }

            $db->prepare('INSERT OR REPLACE INTO stare_adresy (stary, nowy, kiedy)
                          VALUES (?,?,?)')
               ->execute([$stK, $naK, time()]);

            printf("ZAPISANO PRZEKIEROWANIE\n\n");
            printf("  /ksiazka/%s\n", $stK);
            printf("       -> /ksiazka/%s\n", $naK);
            printf("          (%s / %s)\n", $cel['title'], $cel['author']);
            exit;
        }

        /*
         * Sprzątanie zapowiedzi: &sklep=x&zapowiedzi_sprzataj=1
         *
         * Usuwa wpisy książek, które trafiły już do katalogu z ofertami.
         */
        if (!empty($_GET['zapowiedzi_sprzataj'])) {
            $st = $db->query("SELECT m.slug, m.title FROM misses m
                              WHERE EXISTS (
                                  SELECT 1 FROM books b
                                  WHERE b.priced = 1 AND b.offers > 0
                                    AND (b.slug = m.slug
                                         OR b.title_norm = lower(m.title))
                              ) LIMIT 40");
            $doUs = $st->fetchAll();
            $st->closeCursor();

            $ileWsz = (int) $db->query("SELECT COUNT(*) FROM misses m
                                        WHERE EXISTS (
                                            SELECT 1 FROM books b
                                            WHERE b.priced = 1 AND b.offers > 0
                                              AND (b.slug = m.slug
                                                   OR b.title_norm = lower(m.title))
                                        )")->fetchColumn();

            printf("ZAPOWIEDZI MAJACE JUZ OFERTY: %d\n\n", $ileWsz);
            foreach ($doUs as $d) {
                printf("  %-46s\n", mb_substr((string) $d['title'], 0, 46, 'UTF-8'));
            }

            if (!empty($_GET['usun'])) {
                $n = $db->exec("DELETE FROM misses
                                WHERE EXISTS (
                                    SELECT 1 FROM books b
                                    WHERE b.priced = 1 AND b.offers > 0
                                      AND (b.slug = misses.slug
                                           OR b.title_norm = lower(misses.title))
                                )");
                printf("\nUSUNIETO: %d\n", $n);
            } else {
                echo "\nZeby usunac: dodaj &usun=1\n";
            }
            exit;
        }

        // Uzupełnienie znormalizowanych tytułów: &sklep=x&tytuly=1
        if (!empty($_GET['tytuly'])) {
            @set_time_limit(0);
            $w = lk_title_norm_uzupelnij($db, 30000);
            printf("uzupelniono: %d\n", $w['zrobione']);
            if (!empty($w['koniec'])) {
                echo "\nKONIEC - wszystkie tytuly maja wersje do porownan.\n";
            } else {
                printf("zostalo: %d - kliknij TEN SAM adres jeszcze raz\n", $w['zostalo'] ?? 0);
            }
            exit;
        }

        // Rozkład prawdziwych wejść: &sklep=x&wejscia=1
        if (!empty($_GET['wejscia'])) {
            $w = lk_wejscia_rozklad($db);
            printf("wycenionych ksiazek : %d\n", $w['razem']);
            printf("suma wejsc uzytkownikow: %d\n\n", $w['suma_wejsc']);

            echo "ROZKLAD PRAWDZIWYCH WEJSC\n";
            foreach ([1, 2, 5, 10, 25] as $prog) {
                printf("  co najmniej %2d wejsc : %6d ksiazek\n", $prog, $w['od_' . $prog]);
            }

            $limit = (int) round(1.4 * 3600);
            printf("\nlimit BUY.BOX na godzine: %d zapytan\n", $limit);
            printf("ksiazek z wejsciami     : %d\n", $w['od_1']);
            echo $w['od_1'] > 0 && $w['od_1'] <= $limit
                ? "\n  >>> MIESCI SIE - da sie utrzymywac dla nich cieply cache.\n"
                : ($w['od_1'] === 0
                   ? "\n  (licznik dopiero zaczal zbierac - wroc za kilka dni)\n"
                   : "\n  >>> ZA DUZO - trzeba zawezic prog wejsc.\n");

            echo "\nNAJCZESCIEJ ODWIEDZANE\n";
            foreach ($db->query("SELECT title, wejscia, ostatnie_wejscie FROM books
                                 WHERE wejscia > 0 ORDER BY wejscia DESC LIMIT 15") as $r) {
                printf("  %4dx  %-44s  %s\n", $r['wejscia'],
                       mb_substr((string) $r['title'], 0, 44, 'UTF-8'),
                       (string) $r['ostatnie_wejscie']);
            }
            exit;
        }

        // Dlaczego opisy się nie dopasowują: &sklep=x&diag_opisy=1
        if (!empty($_GET['diag_opisy'])) {
            $ksiazek  = (int) $db->query('SELECT COUNT(*) FROM books WHERE offers > 0')->fetchColumn();
            $zIsbn    = (int) $db->query("SELECT COUNT(*) FROM books WHERE offers > 0 AND isbn != ''")->fetchColumn();
            $ofert    = (int) $db->query('SELECT COUNT(*) FROM oferty')->fetchColumn();
            $zOpisem  = (int) $db->query("SELECT COUNT(*) FROM oferty WHERE opis != ''")->fetchColumn();
            $isbnOfert= (int) $db->query("SELECT COUNT(DISTINCT isbn) FROM oferty WHERE opis != ''")->fetchColumn();
            $przypisz = (int) $db->query('SELECT COUNT(*) FROM opisy')->fetchColumn();

            printf("KATALOG\n");
            printf("  ksiazek z ofertami   : %d\n", $ksiazek);
            printf("  w tym z ISBN         : %d  (%.1f%%)\n", $zIsbn, $ksiazek ? 100*$zIsbn/$ksiazek : 0);
            printf("\nOFERTY Z FEEDOW\n");
            printf("  wierszy razem        : %d\n", $ofert);
            printf("  w tym Z OPISEM       : %d  (%.1f%%)\n", $zOpisem, $ofert ? 100*$zOpisem/$ofert : 0);
            printf("  unikalnych ISBN z op.: %d\n", $isbnOfert);
            printf("\nPRZYPISANE OPISY       : %d\n", $przypisz);

            /*
             * Czy ISBN-y w obu tabelach mają ten sam zapis?
             *
             * NA PRÓBCE, nie na całości. Poprzednia wersja łączyła 103 tys.
             * książek z 1,28 mln ofert, a druga wersja zapytania dodatkowo
             * przetwarzała każdy ISBN funkcją tekstową, przez co nie mogła
             * użyć indeksu — zapytanie nie kończyło się wcale.
             */
            echo "\nPOROWNANIE ZAPISU ISBN (probka 200 ksiazek)\n";

            $pb = $db->query("SELECT isbn FROM books WHERE offers > 0 AND isbn != '' LIMIT 5")->fetchAll();
            $po = $db->query("SELECT isbn FROM oferty WHERE opis != '' LIMIT 5")->fetchAll();
            echo "  books  : ";
            foreach ($pb as $x) { echo '[' . $x['isbn'] . '] '; }
            echo "\n  oferty : ";
            foreach ($po as $x) { echo '[' . $x['isbn'] . '] '; }
            echo "\n\n";

            // Próbka: 200 książek, każda sprawdzana osobno po indeksie.
            $probka = $db->query("SELECT isbn FROM books
                                  WHERE offers > 0 AND isbn != '' LIMIT 200")->fetchAll();
            $stDokl = $db->prepare("SELECT 1 FROM oferty WHERE isbn = ? AND opis != '' LIMIT 1");
            $stCzys = $db->prepare("SELECT 1 FROM oferty WHERE isbn = ? AND opis != '' LIMIT 1");

            $dokl = 0; $czys = 0;
            foreach ($probka as $x) {
                $raw = (string) $x['isbn'];
                $stDokl->execute([$raw]);
                if ($stDokl->fetchColumn()) { $dokl++; continue; }

                $oczyszczony = preg_replace('~[^0-9Xx]~', '', $raw);
                if ($oczyszczony !== $raw && $oczyszczony !== '') {
                    $stCzys->execute([$oczyszczony]);
                    if ($stCzys->fetchColumn()) { $czys++; }
                }
            }

            printf("  trafien dokladnych        : %d z 200\n", $dokl);
            printf("  dodatkowych po oczyszczeniu: %d\n", $czys);

            if ($czys > 0) {
                echo "\n  >>> ZAPIS SIE ROZNI - trzeba porownywac po oczyszczeniu.\n";
            } elseif ($dokl === 0) {
                echo "\n  >>> Brak trafien w probce. Opisy ma tylko " . $isbnOfert
                   . " ISBN-ow z 1,28 mln ofert (2,6%) - to po prostu za malo,\n";
                echo "      trzeba najpierw pobrac feedy z opisami.\n";
            }

            if ($zOpisem === 0) {
                echo "\n>>> Tabela ofert NIE MA opisow. Feedy trzeba pobrac ponownie -\n";
                echo "    opisy zaczely byc zapisywane dopiero po zmianie z 30.07 wieczorem.\n";
            }
            exit;
        }

        // Kasowanie przypisanych opisów: &sklep=x&kasuj_opisy=1
        // Opcjonalnie tylko jednym sposobem: &sposob=tytul+autor
        if (!empty($_GET['kasuj_opisy'])) {
            $sposob = isset($_GET['sposob']) ? (string) $_GET['sposob'] : '';

            echo "STAN PRZED:\n";
            foreach (lk_opisy_stan($db) as $x) {
                printf("  %-14s %d\n", $x['sposob'], $x['ile']);
            }

            if ($sposob !== '') {
                $st = $db->prepare('DELETE FROM opisy WHERE sposob = ?');
                $st->execute([$sposob]);
                printf("\nusunieto przypisan sposobem '%s': %d\n", $sposob, $st->rowCount());
            } else {
                $ile = (int) $db->query('SELECT COUNT(*) FROM opisy')->fetchColumn();
                $db->exec('DELETE FROM opisy');
                printf("\nusunieto WSZYSTKIE przypisania: %d\n", $ile);
            }

            echo "\nSTAN PO:\n";
            $po = lk_opisy_stan($db);
            if (!$po) {
                echo "  (brak - wszystkie usuniete)\n";
            }
            foreach ($po as $x) {
                printf("  %-14s %d\n", $x['sposob'], $x['ile']);
            }
            echo "\nKatalog, ceny i historia pozostaja nietkniete.\n";
            exit;
        }

        // Przypisanie opisów z feedów do książek: &sklep=x&opisy=1
        if (!empty($_GET['opisy'])) {
            $ile = max(1, min(5000, (int) ($_GET['ile'] ?? 500)));
            $st = lk_opisy_przypisz($db, $ile, $cfg);
            printf("po ISBN            : %d\n", $st['po_isbn']);
            printf("po tytule i autorze: %d\n", $st['po_tytule_autorze']);
            printf("po samym tytule    : %d\n", $st['po_tytule']);
            printf("bez opisu          : %d\n", $st['bez_opisu']);
            $razem = $db->query('SELECT COUNT(*) FROM opisy')->fetchColumn();
            $ksiazek = $db->query('SELECT COUNT(*) FROM books WHERE offers > 0')->fetchColumn();
            printf("\nopisow w bazie: %d z %d ksiazek\n", $razem, $ksiazek);
            echo "\n(powtarzaj, dziala porcjami)\n";
            exit;
        }

        // Uzupełnianie braków po ISBN-ie: &sklep=x&uzupelnij=1
        if (!empty($_GET['uzupelnij'])) {
            $a = lk_uzupelnij_autorow($db);
            $o = lk_uzupelnij_okladki($db);
            printf("uzupelniono autorow : %d\n", $a);
            printf("uzupelniono okladek : %d\n", $o);
            $bez = $db->query("SELECT COUNT(*) FROM oferty WHERE autor = ''")->fetchColumn();
            printf("nadal bez autora    : %d\n", $bez);
            echo "\n(powtarzaj, jesli liczby sa duze - dziala porcjami po 100 tys.)\n";
            exit;
        }

        $klucz = (string) $_GET['sklep'];
        if (!isset($feedy[$klucz])) {
            exit("BLAD: nieznany feed '$klucz'. Lista: ?sklepy=1\n");
        }

        if (!empty($_GET['pobierz'])) {
            $w = lk_feed_sklep_pobierz($cfg, $klucz);
            exit(!empty($w['blad'])
                ? 'BLAD: ' . $w['blad'] . "\n"
                : "pobrano {$w['MB']} MB w {$w['czas_s']}s\n");
        }

        if (!empty($_GET['importuj'])) {
            $ile = max(1, min(200000, (int) ($_GET['ile'] ?? 50000)));
            $i = lk_feed_sklep_import($db, $cfg, $klucz, $ile, microtime(true) + 120);
            if (!empty($i['blad'])) {
                exit('BLAD: ' . $i['blad'] . "\n");
            }
            printf("zrodlo=%s sklep=%s\n", $i['zrodlo'], $i['sklep']);
            printf("zapisanych=%d przejrzanych=%d bez_isbn=%d bez_ceny=%d czas=%.1fs\n",
                   $i['zapisanych'], $i['przejrzanych'], $i['bez_isbn'], $i['bez_ceny'], $i['czas_s']);
            echo $i['koniec']
                ? "\nKONIEC FEEDU - caly plik przerobiony.\n"
                : "\nzatrzymano na pozycji {$i['pozycja']} - kliknij TEN SAM adres jeszcze raz.\n";
            printf("ofert w bazie: %d\n", lk_oferty_licznik($db));
            exit;
        }

        exit("Uzycie: &sklep=$klucz&pobierz=1  albo  &sklep=$klucz&importuj=1\n");
    }

    // Porównanie struktury wielu feedów naraz: &feedy=url1,url2,url3
    // Przy kilkudziesięciu sklepach o różnych układach XML trzeba widzieć
    // różnice obok siebie, a nie odkrywać je pojedynczo przy imporcie.
    if (!empty($_GET['feedy'])) {

        foreach (array_filter(array_map('trim', explode(',', (string) $_GET['feedy']))) as $adres) {
            if (!preg_match('~^https://[a-z0-9.-]+/~i', $adres)) {
                echo "POMINIETO (nie https): $adres\n\n";
                continue;
            }
            // 250 kB zamiast 9 kB: opisy <desc> bywają ogromne i pierwszy
            // rekord potrafi się w 9 kB nie zmieścić. Wcześniejszy raport
            // pokazywał przez to "brak autora" tam, gdzie autor po prostu
            // był dalej w pliku.
            $pr = lk_feed_probe($adres, 250000);
            echo str_repeat('=', 70) . "\n$adres\n" . str_repeat('=', 70) . "\n";
            if (!empty($pr['blad'])) {
                echo "  BLAD: {$pr['blad']}\n\n";
                continue;
            }
            $t = $pr['tresc'];
            printf("  rozmiar : %s\n", $pr['rozmiar'] !== null
                ? round($pr['rozmiar'] / 1048576, 1) . ' MB' : 'nieznany');

            // Pierwszy KOMPLETNY rekord <o>...</o>
            if (preg_match('~<o[\s>].*?</o>~s', $t, $m)) {
                $rek = $m[0];
                printf("  rekord  : %d znakow\n", strlen($rek));

                // Atrybuty samego <o> — tu zwykle siedzi cena
                if (preg_match('~<o([^>]*)>~', $rek, $mo)) {
                    preg_match_all('~([a-zA-Z_:-]+)\s*=\s*"~', $mo[1], $ma);
                    echo "  atrybuty <o>: " . implode(', ', $ma[1]) . "\n";
                }
                printf("  CENA    : %s\n",
                    preg_match('~<o[^>]*\sprice\s*=\s*"([^"]*)"~', $rek, $mp)
                        ? $mp[1] . '  (atrybut price)' : 'BRAK w atrybutach <o>');

                // Wszystkie nazwy <a name="...">
                preg_match_all('~<a\s+name="([^"]+)"~i', $rek, $mn);
                $pola = array_values(array_unique($mn[1]));
                echo "  pola <a>: " . ($pola ? implode(', ', $pola) : 'brak') . "\n";

                // Znaczniki dzieci
                preg_match_all('~<([a-zA-Z_][\w-]*)[\s>/]~', $rek, $mt);
                echo "  znaczniki: " . implode(', ', array_values(array_unique($mt[1]))) . "\n";
            } else {
                /*
                 * Nie ma <o> — to inny standard. Zamiast odsyłać z niczym,
                 * pokazujemy, jakie znaczniki się powtarzają, żeby dało się
                 * rozpoznać nazwę rekordu i dopisać ją w mapowaniu.
                 */
                echo "  BRAK znacznika <o> - to inny standard feedu\n";
                preg_match_all('~<([a-zA-Z_][\w:-]*)[\s>/]~', $t, $mt);
                $licz = array_count_values($mt[1]);
                arsort($licz);
                echo "  najczestsze znaczniki (kandydat na rekord = ten powtarzalny):\n";
                $i = 0;
                foreach ($licz as $tag => $ile) {
                    printf("    %-22s x%d\n", $tag, $ile);
                    if (++$i >= 12) { break; }
                }
                echo "  poczatek pliku:\n    " . str_replace("\n", "\n    ", mb_substr($t, 0, 700, 'UTF-8')) . "\n";
            }
            echo "\n";
        }
        exit;
    }

    // Podgląd struktury feedu — pobiera tylko początek pliku.
    if (!empty($_GET['feed'])) {
        // Adres można podać z zewnątrz: &url=... — przydatne przy
        // sprawdzaniu feedów kolejnych księgarni bez zmiany konfiguracji.
        // Dopuszczamy wyłącznie https, żeby parametr nie stał się
        // narzędziem do odpytywania czegokolwiek z Twojego serwera.
        $adres = (string) $cfg['feed_url'];
        if (!empty($_GET['url'])) {
            $kandydat = (string) $_GET['url'];
            if (preg_match('~^https://[a-z0-9.-]+/~i', $kandydat)) {
                $adres = $kandydat;
            } else {
                exit("BLAD: adres musi zaczynac sie od https://\n");
            }
        }
        $pr = lk_feed_probe($adres);
        if (!empty($pr['blad'])) {
            exit('BLAD: ' . $pr['blad'] . "\n");
        }
        echo "adres    : {$adres}\n";
        echo 'rozmiar  : ' . ($pr['rozmiar'] !== null ? round($pr['rozmiar'] / 1048576, 1) . ' MB' : 'nieznany') . "\n";
        echo "pobrano  : " . strlen($pr['tresc']) . " bajtow\n\n";
        echo "--- NAJCZESTSZE ZNACZNIKI ---\n";
        foreach (lk_feed_pola($pr['tresc']) as $x) { echo "  $x\n"; }
        echo "\n--- POCZATEK PLIKU ---\n";
        echo $pr['tresc'];
        exit;
    }

    /*
     * Import zapowiedzi z empik-watch — WYMAGA jawnego &zrodlo=.
     *
     * Wcześniej domyślnie startował z 'empik', więc każde żądanie, które
     * nie trafiło w żaden wcześniejszy warunek, po cichu uruchamiało
     * zupełnie inny mechanizm niż ten, o który prosił użytkownik.
     * Literówka w nazwie sklepu kończyła się importem zapowiedzi
     * zamiast komunikatem o błędzie.
     */
    if (empty($_GET['zrodlo'])) {
        echo "Nie rozpoznano polecenia.\n\n";
        echo "Feedy sklepowe:\n";
        echo "  &sklepy=1                        lista feedow i stan bazy\n";
        echo "  &sklep=KLUCZ&pobierz=1           pobranie feedu na dysk\n";
        echo "  &sklep=KLUCZ&importuj=1          import do bazy\n";
        echo "  &sklep=KLUCZ&uzupelnij=1         uzupelnienie autorow i okladek\n\n";
        echo "Diagnostyka:\n";
        echo "  &feedy=URL1,URL2                 porownanie struktury feedow\n";
        echo "  &atrybuty=1                      atrybuty w pobranym feedzie\n";
        echo "  &kategorie=1                     kategorie w katalogu\n";
        echo "  &diag_odswiezanie=1              stan kolejki odswiezania\n\n";
        echo "Zapowiedzi z empik-watch (inny mechanizm):\n";
        echo "  &zrodlo=empik&limit=20           tryb probny\n";
        echo "  &zrodlo=tk&limit=20&zapisz=1     z zapisem\n";
        exit;
    }

    $zrodlo = (string) $_GET['zrodlo'];
    $limit  = isset($_GET['limit'])  ? max(1, min(500, (int) $_GET['limit'])) : 20;
    // Domyślnie TRYB PRÓBNY. Zapis wymaga jawnego &zapisz=1.
    $dryrun = empty($_GET['zapisz']);

    $s = lk_import_run($db, $cfg, $zrodlo, $limit, $dryrun);

    if (!empty($s['blad'])) {
        exit('BLAD: ' . $s['blad'] . "\n");
    }

    echo "tryb            : {$s['tryb']}\n";
    echo "zrodlo          : {$s['zrodlo']} ({$s['wszystkich']} pozycji w pliku)\n";
    echo "sprawdzonych    : {$s['sprawdzonych']}\n";
    echo "trafionych      : {$s['trafionych']}\n";
    echo "pustych         : {$s['pustych']}\n";
    echo "skutecznosc     : {$s['skutecznosc']}\n";
    echo "juz w katalogu  : {$s['juz_w_katalogu']}\n";
    echo "pominietych     : {$s['pominietych_krotki_tytul']} (tytul zbyt ogolny bez autora)\n";
    echo "zapisanych      : {$s['zapisanych']}\n";
    echo "czas            : {$s['czas_s']}s\n";

    $pr = lk_books_progi($db);
    if ($pr) {
        echo "\n--- KATALOG: co przeszloby ktory prog ---\n";
        echo "  wszystkich z ofertami        : {$pr['razem']}\n";
        echo "  min. 2 formaty               : {$pr['f2']}\n";
        echo "  min. 2 formaty i 8 ofert     : {$pr['f2o8']}\n";
        echo "  obecnie z wlasna strona      : {$pr['z_strona']}\n";
    }
    echo "\n--- TRAFIONE ---\n";
    foreach ($s['przyklady_trafione'] as $x) { echo "  $x\n"; }
    echo "\n--- BEZ OFERT ---\n";
    foreach ($s['przyklady_puste'] as $x) { echo "  $x\n"; }
    exit;
}

/* ===================== widget dla blogerów ===================== */

/*
 * Trzy punkty wejścia:
 *   ?widget=SLUG           — gotowy HTML do wklejenia (podgląd)
 *   ?widget-js=SLUG        — skrypt wstawiający widget
 *   ?widget-dane=SLUG      — dane w JSON, gdyby ktoś chciał własny wygląd
 *
 * Wszystkie czytają z NASZEJ bazy. Żadne nie odpytuje partnera —
 * przy popularnym blogu byłyby to tysiące zapytań dziennie z limitu,
 * na który się umawialiśmy.
 */
if (isset($_GET['widget-js']) || isset($_GET['widget-dane']) || isset($_GET['widget'])) {


    $wSlug = trim((string) ($_GET['widget-js'] ?? $_GET['widget-dane'] ?? $_GET['widget'] ?? ''));
    $wDane = ($wSlug !== '' && $db) ? lk_widget_dane($db, $wSlug, $cfg) : null;
    $wOpcje = lk_widget_opcje($_GET);

    // Widget ma działać na cudzych stronach, więc pozwalamy na dostęp
    // z dowolnej domeny. Dane są publiczne — te same, co na stronie książki.
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=3600');

    if (isset($_GET['widget-dane'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo $wDane
            ? json_encode($wDane, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : json_encode(['blad' => 'nie znaleziono'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (isset($_GET['widget-js'])) {
        header('Content-Type: application/javascript; charset=utf-8');
        if (!$wDane) {
            echo '/* Łowca Książek: nie znaleziono książki */';
            exit;
        }

        /*
         * Wstawianie przez insertBefore, NIE document.write.
         *
         * document.write przy skrypcie z atrybutem async wyczyściłoby
         * całą stronę blogera — a właśnie async zalecamy, żeby widget
         * nie opóźniał ładowania.
         *
         * Przy motywie "dopasuj" skrypt odczytuje barwy i krój pisma
         * z otoczenia i ustawia zmienne CSS. Sam widget przychodzi
         * gotowy z serwera, więc nic nie miga.
         */
        $html = lk_widget_html($wDane, $wOpcje);
        echo "(function(){\n"
           . "var s=document.currentScript;if(!s||!s.parentNode)return;\n"
           . "var d=document.createElement('div');\n"
           . "d.innerHTML=" . json_encode($html, JSON_UNESCAPED_UNICODE) . ";\n"
           . "var w=d.firstChild;if(!w)return;\n"
           . "s.parentNode.insertBefore(w,s);\n";

        if ($wOpcje['motyw'] === 'dopasuj') {
            echo <<<'JS'
try{
 var rodzic=w.parentElement||document.body;
 var st=getComputedStyle(rodzic);

 /* Tło: szukamy w górę pierwszego nieprzezroczystego. */
 var tlo='',el=rodzic;
 while(el&&el!==document.documentElement){
   var b=getComputedStyle(el).backgroundColor;
   if(b&&b!=='transparent'&&!/rgba\(0,\s*0,\s*0,\s*0\)/.test(b)){tlo=b;break;}
   el=el.parentElement;
 }
 if(!tlo)tlo=getComputedStyle(document.body).backgroundColor||'#fff';

 /* Jasność tła decyduje o odcieniach kresek i tekstu pomocniczego. */
 var m=tlo.match(/\d+/g)||[255,255,255];
 var jasnosc=(0.299*m[0]+0.587*m[1]+0.114*m[2])/255;
 var ciemne=jasnosc<0.5;

 /* Akcent: kolor odnośnika w tekście — najbliższy barwie strony. */
 var akcent='';
 var a=rodzic.querySelector('a:not([href*="lowcaksiazek"])')
     ||document.querySelector('article a, .entry-content a, main a, p a');
 if(a){
   var ka=getComputedStyle(a).color;
   if(ka&&ka!==st.color)akcent=ka;
 }
 if(!akcent)akcent=ciemne?'#E0B252':'#B07E0C';

 w.style.setProperty('--lkw-tlo','transparent');
 w.style.setProperty('--lkw-tekst','inherit');
 w.style.setProperty('--lkw-akcent',akcent);
 w.style.setProperty('--lkw-cichy',ciemne?'rgba(255,255,255,.55)':'rgba(0,0,0,.5)');
 w.style.setProperty('--lkw-linia',ciemne?'rgba(255,255,255,.22)':'rgba(0,0,0,.16)');
 w.style.setProperty('--lkw-linia2',ciemne?'rgba(255,255,255,.12)':'rgba(0,0,0,.08)');
}catch(e){}

JS;
        }

        echo "})();";
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    /*
     * Podgląd w ramce potrzebuje pełnego dokumentu z tłem — inaczej
     * przezroczysty motyw wyglądałby na biały i nie dałoby się ocenić,
     * jak wypadnie na ciemnym blogu.
     */
    if (!empty($_GET['pelna'])) {
        $tloP = $wOpcje['motyw'] === 'ciemny' ? '#141614' : '#FCFBF7';
        $tekstP = $wOpcje['motyw'] === 'ciemny' ? '#E8E6E0' : '#2A2A26';
        echo '<!doctype html><html lang="pl"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<title>Podgląd</title><style>'
           . 'body{margin:0;padding:18px;background:' . $tloP . ';color:' . $tekstP . ';'
           . 'font:16px/1.7 Georgia,"Times New Roman",serif}'
           . 'p{margin:0 0 1em;opacity:.75;font-size:14px}'
           . '</style></head><body>'
           . '<p>…tak widget wygląda w środku wpisu na blogu.</p>'
           . ($wDane ? lk_widget_html($wDane, $wOpcje) : '')
           . '<p>Tekst pod spodem układa się normalnie.</p>'
           . '</body></html>';
        exit;
    }

    echo $wDane ? lk_widget_html($wDane, $wOpcje) : '<!-- nie znaleziono ksiazki -->';
    exit;
}

/* ===================== skróty adresów ===================== */

if (isset($_GET['skrot']) && $db) {
    $sk = lk_skrot_nazwa((string) $_GET['skrot']);
    $cel = $sk !== '' ? lk_skrot_cel($db, $sk) : null;

    if ($cel !== null && $cel !== '') {
        /*
         * 302, nie 301 — cel skrótu bywa zmieniany, a przeglądarki
         * zapamiętują trwałe przekierowania i nie pytają ponownie.
         */
        header('Location: ' . $cel, true, 302);
        header('X-Robots-Tag: noindex, nofollow');
        exit;
    }

    // Nieznany skrót: strona główna zamiast błędu.
    header('Location: /', true, 302);
    exit;
}

/* ============ powiadomienie o brakującej książce ============ */

if (isset($_GET['szukam']) && $_SERVER['REQUEST_METHOD'] === 'POST' && $db
    && !empty($cfg['alerty'])) {
    $tytS = trim((string) ($_POST['tytul'] ?? ''));
    $mailS = trim((string) ($_POST['email'] ?? ''));

    $okS = false;
    if ($tytS !== '' && lk_email_ok($mailS)) {
        /*
         * Alert bez identyfikatora książki — tej pozycji nie ma jeszcze
         * w katalogu. Adres budujemy z frazy, żeby cron mógł go dopasować,
         * gdy książka się pojawi.
         */
        $slugS = lk_slug($tytS, '');
        $kluczS = bin2hex(random_bytes(16));

        try {
            $db->prepare('INSERT INTO alerty
                          (email, book_id, slug, prog, cena_przy, klucz,
                           format, stan, utworzony)
                          VALUES (?,0,?,9999,0,?,?,?,?)
                          ON CONFLICT(email, book_id, format) DO UPDATE SET
                            slug = excluded.slug, klucz = excluded.klucz,
                            utworzony = excluded.utworzony, wyslany = 0')
               ->execute([mb_strtolower($mailS, 'UTF-8'), $slugS, $kluczS,
                          'paper', 'nowy', time()]);

            // Liczymy alerty przy zapytaniu — widać, co budzi zainteresowanie.
            try {
                $klS = preg_replace('~[^a-z0-9|]+~', '',
                        mb_strtolower(lk_bez_ogonkow($tytS . '|'), 'UTF-8')) ?? '';
                $db->prepare('UPDATE szukane SET alertow = alertow + 1 WHERE klucz = ?')
                   ->execute([$klS]);
            } catch (Throwable $e) { /* statystyka, nie krytyczne */ }

            $ksS = ['title' => $tytS, 'author' => '', 'slug' => $slugS];
            $okS = lk_mail($cfg, $mailS,
                           'Potwierdź powiadomienie: ' . $tytS,
                           lk_alert_mail_potwierdz($cfg, $ksS, 9999, $kluczS));
        } catch (Throwable $e) {
            $okS = false;
        }
    }

    header('Location: /?q=' . rawurlencode($tytS)
         . '&alert_ok=' . ($okS ? '1' : '0'), true, 303);
    exit;
}

/* ===================== alerty cenowe ===================== */

if (isset($_GET['alert']) && $_SERVER['REQUEST_METHOD'] === 'POST' && $db
    && !empty($cfg['alerty'])) {
    $slugA = trim((string) ($_POST['slug'] ?? ''));
    $rekA  = $slugA !== '' ? lk_book_by_slug($db, $slugA) : null;
    $mail  = trim((string) ($_POST['email'] ?? ''));

    /*
     * Dwie możliwości: jakikolwiek spadek albo własny próg.
     *
     * Przy pierwszej bierzemy dzisiejszą cenę pomniejszoną o grosz —
     * wtedy powiadomienie pójdzie przy każdej obniżce, choćby drobnej.
     */
    $formatA = (string) ($_POST['format'] ?? 'paper');
    $kiedy = (string) ($_POST['kiedy'] ?? 'spadek');
    if ($kiedy === 'prog') {
        $prog = (float) str_replace(',', '.', (string) ($_POST['prog'] ?? '0'));
    } else {
        // Cena wybranego formatu, nie najniższa ze wszystkich.
        $teraz = $rekA ? lk_cena_formatu($db, (int) $rekA['id'], $formatA) : null;
        if ($teraz === null || $teraz <= 0) { $teraz = (float) ($rekA['min_price'] ?? 0); }
        $prog = max(0.01, round($teraz - 0.01, 2));
    }

    /*
     * Alert na ZAPOWIEDŹ — książki jeszcze nie ma w katalogu.
     *
     * Zapowiedzi siedzą w tabeli 'misses' i trafią do 'books' dopiero,
     * gdy pojawi się pierwsza oferta. Zapisujemy więc alert z pustym
     * identyfikatorem i samym adresem; cron dopasuje go po adresie,
     * gdy książka się pojawi.
     */
    if (!$rekA && $slugA !== '') {
        $st = $db->prepare('SELECT * FROM misses WHERE slug = ? LIMIT 1');
        $st->execute([$slugA]);
        $zap = $st->fetch();
        $st->closeCursor();

        if ($zap && lk_email_ok($mail)) {
            $klucz = bin2hex(random_bytes(16));
            try {
                $db->prepare('INSERT INTO alerty
                              (email, book_id, slug, prog, cena_przy, klucz,
                               format, stan, utworzony)
                              VALUES (?,0,?,9999,0,?,?,?,?)
                              ON CONFLICT(email, book_id, format) DO UPDATE SET
                                slug = excluded.slug, klucz = excluded.klucz,
                                utworzony = excluded.utworzony, wyslany = 0')
                   ->execute([mb_strtolower(trim($mail), 'UTF-8'), $slugA,
                              $klucz, 'paper', 'nowy', time()]);

                $ks = ['title' => $zap['title'], 'author' => $zap['author'],
                       'slug' => $slugA];
                $ok = lk_mail($cfg, $mail,
                              'Potwierdź powiadomienie: ' . $zap['title'],
                              lk_alert_mail_potwierdz($cfg, $ks, 9999, $klucz));
            } catch (Throwable $e) {
                $ok = false;
            }
        }

        header('Location: /zapowiedzi?alert_ok=' . (!empty($ok) ? '1' : '0'), true, 303);
        exit;
    }

    $ok = false;
    if ($rekA && $prog > 0 && lk_email_ok($mail)) {
        $klucz = lk_alert_dodaj($db, $cfg, $mail, $rekA, $prog, $formatA);
        if ($klucz !== null) {
            $ok = lk_mail($cfg, $mail,
                          'Potwierdź powiadomienie: ' . $rekA['title'],
                          lk_alert_mail_potwierdz($cfg, $rekA, $prog, $klucz, $formatA));
        }
    }

    $cel = $rekA ? '/ksiazka/' . rawurlencode((string) $rekA['slug']) : '/';
    header('Location: ' . $cel . '?alert_ok=' . ($ok ? '1' : '0'), true, 303);
    exit;
}

if ($db && !empty($cfg['alerty']) && preg_match('~^/alert/(potwierdz|wypisz)/([0-9a-f]{32})~',
        parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '', $mA)) {
    $co = $mA[1];
    $kl = $mA[2];

    if ($co === 'potwierdz') {
        $a = lk_alert_potwierdz($db, $kl);
        $tyt = $a ? 'Powiadomienie włączone' : 'Nie znalazłem takiego powiadomienia';

        /*
         * Dwa rodzaje alertów, dwa komunikaty.
         *
         * Przy zapowiedzi próg jest sztucznie wysoki — pilnujemy pierwszej
         * oferty, nie obniżki. "Napiszę, gdy cena spadnie poniżej 9999 zł"
         * brzmi wtedy absurdalnie.
         */
        $zapow = $a && (float) $a['prog'] >= 9000;

        if (!$a) {
            $tre = 'Odnośnik mógł wygasnąć albo powiadomienie zostało już usunięte.';
        } elseif ($zapow) {
            $tre = 'Napiszę, gdy ta książka pojawi się w sprzedaży.';
        } else {
            $tre = 'Napiszę, gdy cena spadnie poniżej '
                 . number_format((float) $a['prog'], 2, ',', ' ') . ' zł.';
        }

        // Zapowiedzi nie mają jeszcze strony książki — wracamy na listę.
        $wroc = $a
            ? ($zapow ? '/zapowiedzi' : '/ksiazka/' . rawurlencode((string) $a['slug']))
            : '/';
    } else {
        $byl = lk_alert_usun($db, $kl);
        $tyt = $byl ? 'Powiadomienie usunięte' : 'Nie znalazłem takiego powiadomienia';
        $tre = $byl
            ? 'Nie będę już pisać o tej książce.'
            : 'Mogło zostać usunięte wcześniej.';
        $wroc = '/';
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="pl"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex">'
       . '<title>' . lk_e($tyt) . ' | Łowca Książek</title>'
       . '<style>body{margin:0;background:#EAE8DF;color:#14201A;'
       . 'font:400 16px/1.7 system-ui,sans-serif;display:flex;align-items:center;'
       . 'justify-content:center;min-height:100vh;padding:1.5rem}'
       . '.k{max-width:34rem;background:#fff;border:1px solid #D5D3C8;'
       . 'border-left:3px solid #1E4736;border-radius:6px;padding:1.6rem 1.8rem}'
       . 'h1{font:700 1.4rem Georgia,serif;margin:0 0 .6rem}'
       . 'p{margin:0 0 1.2rem;color:#4A5A52}'
       . 'a{color:#1E4736}</style></head><body><div class="k">'
       . '<h1>' . lk_e($tyt) . '</h1><p>' . lk_e($tre) . '</p>'
       . '<p><a href="' . lk_e($wroc) . '">Wróć do serwisu</a></p>'
       . '</div></body></html>';
    exit;
}

/* ================== zgłoszenie błędu ================== */

if (isset($_GET['zglos']) && $_SERVER['REQUEST_METHOD'] === 'POST' && $db) {
    $slugZ = trim((string) ($_POST['slug'] ?? ''));

    $ok = lk_zgloszenie_zapisz($db, $cfg, [
        'slug'   => $slugZ,
        'tytul'  => (string) ($_POST['tytul'] ?? ''),
        'rodzaj' => (string) ($_POST['rodzaj'] ?? ''),
        'opis'   => (string) ($_POST['opis'] ?? ''),
        'sklep'  => (string) ($_POST['sklep'] ?? ''),
    ]);

    // Przekierowanie po zapisie — odświeżenie strony nie wyśle drugi raz.
    $cel = $slugZ !== '' ? '/ksiazka/' . rawurlencode($slugZ) : '/';
    header('Location: ' . $cel . '?dziekujemy=' . ($ok ? '1' : '0'), true, 303);
    exit;
}

/* ===================== log błędów ===================== */

if (isset($_GET['blad'])) {
    header('Content-Type: text/plain; charset=utf-8');
    if ($cfg['cron_key'] === '' || !hash_equals((string) $cfg['cron_key'], (string) $_GET['blad'])) {
        http_response_code(403);
        exit('Brak dostepu');
    }
    $log = dirname((string) $cfg['db_file']) . '/blad.log';
    if (!empty($_GET['wyczysc'])) {
        @unlink($log);
        exit("Log wyczyszczony.\n");
    }
    if (!is_readable($log)) {
        exit("Brak zapisanych bledow - od ostatniego czyszczenia nic sie nie wysypalo.\n");
    }
    echo "OSTATNIE BLEDY KRYTYCZNE\n";
    echo "(dodaj &wyczysc=1 zeby skasowac)\n\n";
    $t = (string) file_get_contents($log);
    echo mb_substr($t, max(0, mb_strlen($t, 'UTF-8') - 8000), 8000, 'UTF-8');
    exit;
}

/* ===================== panel statystyk ===================== */

/*
 * Chroniony tym samym kluczem co cron. Panel jest wyłącznie dla Ciebie —
 * pokazuje dane zagregowane, więc nie ma tu niczego, co pozwalałoby
 * zidentyfikować pojedynczą osobę.
 */
if (isset($_GET['panel'])) {
    if ($cfg['cron_key'] === '' || !hash_equals((string) $cfg['cron_key'], (string) $_GET['panel'])) {
        http_response_code(403);
        exit('Brak dostepu');
    }
    if (!$db) {
        exit('Baza wylaczona');
    }

    // Czyszczenie statystyk — przydatne po naprawie filtra robotów.
    if (!empty($_GET['wyczysc'])) {
        $ile = (int) $db->query('SELECT COUNT(*) FROM stat_dzien')->fetchColumn();
        $db->exec('DELETE FROM stat_dzien');
        $db->exec('DELETE FROM stat_godzina');
        $db->exec('DELETE FROM stat_zywo');
        header('Content-Type: text/plain; charset=utf-8');
        exit("Wyczyszczono $ile wpisow statystyk.\nKatalog, ceny i historia nietkniete.\n");
    }

    $dni  = max(1, min(365, (int) ($_GET['dni'] ?? 30)));

    /*
     * Wybór KONKRETNEGO dnia.
     *
     * Bez tego wszystko zlewa się w jedną sumę za okres i nie widać,
     * co działo się danego dnia — a przy rosnącym ruchu to właśnie
     * porównanie dzień do dnia jest najbardziej wymowne.
     */
    $dzien = (string) ($_GET['dzien'] ?? '');
    if ($dzien !== '' && !preg_match('~^\d{4}-\d{2}-\d{2}$~', $dzien)) {
        $dzien = '';
    }
    $okres = $dzien !== '' ? $dzien : ('ostatnie ' . $dni . ' dni');
    $zakl = in_array($_GET['zakladka'] ?? '',
                     ['zywo', 'dziennik', 'zgloszenia', 'obrazek', 'numer',
                      'alerty', 'zapowiedzi', 'szukane', 'skroty'], true)
          ? (string) $_GET['zakladka'] : 'ogolne';

    // Dodanie i usunięcie skrótu.
    if (!empty($_GET['skrot_zapisz']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $nz = lk_skrot_nazwa((string) ($_POST['slug'] ?? ''));
        $cel = trim((string) ($_POST['cel'] ?? ''));

        if ($nz !== '' && preg_match('~^https?://~i', $cel)) {
            $db->prepare('INSERT INTO skroty (slug, cel, opis, utworzony)
                          VALUES (?,?,?,?)
                          ON CONFLICT(slug) DO UPDATE SET
                            cel = excluded.cel, opis = excluded.opis')
               ->execute([$nz, $cel, trim((string) ($_POST['opis'] ?? '')), time()]);
        }

        header('Location: ?panel=' . rawurlencode((string) $cfg['cron_key'])
             . '&zakladka=skroty', true, 303);
        exit;
    }

    if (!empty($_GET['skrot_usun'])) {
        $db->prepare('DELETE FROM skroty WHERE slug = ?')
           ->execute([(string) $_GET['skrot_usun']]);
        header('Location: ?panel=' . rawurlencode((string) $cfg['cron_key'])
             . '&zakladka=skroty', true, 303);
        exit;
    }


    /*
     * Ręczna okładka przy książce z katalogu.
     *
     * Partner nie zawsze ją zwraca, a czasem podaje cudzą. Wpisana
     * ręcznie zostaje — mechanizm zapisu nie nadpisuje istniejącej
     * okładki pustą wartością.
     */
    if (!empty($_GET['okladka_zapisz']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $slugO = trim((string) ($_POST['slug'] ?? ''));
        $adrO  = trim((string) ($_POST['cover'] ?? ''));

        if ($slugO !== '') {
            /*
             * Flaga chroni przed nadpisaniem przez partnera.
             * Puste pole ją zdejmuje — wtedy okładka wróci do pobieranej.
             */
            $db->prepare('UPDATE books SET cover = ?, cover_reczna = ? WHERE slug = ?')
               ->execute([$adrO, $adrO !== '' ? 1 : 0, $slugO]);

            /*
             * Tytuł i autor też do poprawienia.
             *
             * Wpisy tworzone z wyszukiwarki biorą nazwy z tego, co ktoś
             * wpisał w pole — "Narzeczona / Moss" zamiast "Marcel Moss".
             * Poprawiamy też pola zapytania, żeby odświeżanie pytało
             * partnera pełnym nazwiskiem.
             */
            $tytO = trim((string) ($_POST['title'] ?? ''));
            $autO = trim((string) ($_POST['author'] ?? ''));

            if ($tytO !== '' || $autO !== '') {
                $db->prepare('UPDATE books SET
                              title = CASE WHEN ? != "" THEN ? ELSE title END,
                              author = CASE WHEN ? != "" THEN ? ELSE author END,
                              q_title = CASE WHEN ? != "" THEN ? ELSE q_title END,
                              q_author = CASE WHEN ? != "" THEN ? ELSE q_author END,
                              title_norm = CASE WHEN ? != "" THEN ? ELSE title_norm END
                              WHERE slug = ?')
                   ->execute([$tytO, $tytO, $autO, $autO, $tytO, $tytO, $autO, $autO,
                              $tytO, $tytO !== '' ? lk_title_norm($tytO) : '', $slugO]);

                /*
                 * Adres też do poprawienia — ale tylko na życzenie.
                 *
                 * Przy nowej książce warto, bo adres z niepełnym nazwiskiem
                 * zostanie na zawsze. Przy zaindeksowanej lepiej zostawić,
                 * żeby nie tracić pozycji w wyszukiwarce.
                 *
                 * Stary adres zapamiętujemy i przekierowujemy, więc nic,
                 * co do niego prowadziło, nie trafia na pustkę.
                 */
                if (!empty($_POST['zmien_adres'])) {
                    $st = $db->prepare('SELECT title, author FROM books WHERE slug = ?');
                    $st->execute([$slugO]);
                    $poZm = $st->fetch();
                    $st->closeCursor();

                    if ($poZm) {
                        $nowySlug = lk_slug((string) $poZm['title'], (string) $poZm['author']);

                        // Zajęty adres zostawiamy w spokoju — dwie książki
                        // nie mogą dzielić jednej strony.
                        $st = $db->prepare('SELECT 1 FROM books WHERE slug = ? LIMIT 1');
                        $st->execute([$nowySlug]);
                        $zajety = $st->fetchColumn();
                        $st->closeCursor();

                        if ($nowySlug !== '' && $nowySlug !== $slugO && !$zajety) {
                            $db->prepare('UPDATE books SET slug = ? WHERE slug = ?')
                               ->execute([$nowySlug, $slugO]);
                            $db->prepare('INSERT OR REPLACE INTO stare_adresy
                                          (stary, nowy, kiedy) VALUES (?,?,?)')
                               ->execute([$slugO, $nowySlug, time()]);
                            $slugO = $nowySlug;
                        }
                    }
                }
            }
        }

        header('Location: ?panel=' . rawurlencode((string) $cfg['cron_key'])
             . '&zakladka=numer&ksiazka=' . rawurlencode($slugO), true, 303);
        exit;
    }

    // Zapis poprawek zapowiedzi.
    if (!empty($_GET['zap_zapisz']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $db->prepare('UPDATE misses SET title = ?, author = ?, cover = ? WHERE id = ?')
           ->execute([
               trim((string) ($_POST['title'] ?? '')),
               trim((string) ($_POST['author'] ?? '')),
               trim((string) ($_POST['cover'] ?? '')),
               (int) $_POST['id'],
           ]);
        header('Location: ?panel=' . rawurlencode((string) $cfg['cron_key'])
             . '&zakladka=zapowiedzi', true, 303);
        exit;
    }

    // Usuwanie alertu z panelu.
    if (!empty($_GET['alert_usun'])) {
        $db->prepare('DELETE FROM alerty WHERE id = ?')
           ->execute([(int) $_GET['alert_usun']]);
        header('Location: ?panel=' . rawurlencode((string) $cfg['cron_key'])
             . '&zakladka=alerty', true, 303);
        exit;
    }

    /*
     * Poprawienie adresu i ponowna wysyłka potwierdzenia.
     *
     * Literówka w adresie oznacza, że wiadomość nigdy nie dotarła,
     * a alert zostaje w stanie "bez potwierdzenia" na zawsze.
     *
     * Zmiana adresu jest bezpieczna, bo alert i tak wymaga potwierdzenia:
     * jeśli poprawka trafi w zły adres, nikt jej nie kliknie i nic
     * nie zostanie wysłane.
     */
    if (!empty($_GET['alert_mail']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $idA   = (int) ($_POST['id'] ?? 0);
        $nowyA = trim((string) ($_POST['email'] ?? ''));
        $bladA = '';

        if ($idA > 0 && lk_email_ok($nowyA)) {
            $nowyA = mb_strtolower($nowyA, 'UTF-8');

            /*
             * Nowy klucz unieważnia stary odnośnik. Gdyby literówka
             * trafiła w czyjąś prawdziwą skrzynkę, ta osoba nie potwierdzi
             * już cudzego alertu.
             */
            try {
                $db->prepare("UPDATE alerty
                              SET email = ?, klucz = ?, stan = 'nowy', wyslany = 0
                              WHERE id = ?")
                   ->execute([$nowyA, bin2hex(random_bytes(16)), $idA]);
            } catch (Throwable $e) {
                // Ten adres ma już alert na tę samą książkę i format.
                $bladA = 'zajety';
            }
        } else {
            $bladA = 'zly_adres';
        }

        header('Location: ?panel=' . rawurlencode((string) $cfg['cron_key'])
             . '&zakladka=alerty' . ($bladA !== '' ? '&blad=' . $bladA : '&ok=mail'),
             true, 303);
        exit;
    }

    // Ponowna wysyłka wiadomości potwierdzającej.
    if (!empty($_GET['alert_ponow'])) {
        $idA = (int) $_GET['alert_ponow'];
        $wynA = 'brak';

        $st = $db->prepare('SELECT * FROM alerty WHERE id = ? LIMIT 1');
        $st->execute([$idA]);
        $alP = $st->fetch();
        $st->closeCursor();

        if ($alP) {
            /*
             * Tytuł bierzemy z katalogu, a przy zapowiedziach z tabeli
             * monitora — alert na książkę spoza katalogu ma book_id = 0.
             */
            $tytP = ''; $autP = '';

            if ((int) $alP['book_id'] > 0) {
                $st = $db->prepare('SELECT title, author FROM books WHERE id = ? LIMIT 1');
                $st->execute([(int) $alP['book_id']]);
                $kP = $st->fetch();
                $st->closeCursor();
                if ($kP) { $tytP = (string) $kP['title']; $autP = (string) $kP['author']; }
            }

            if ($tytP === '') {
                $st = $db->prepare('SELECT title, author FROM misses WHERE slug = ? LIMIT 1');
                $st->execute([(string) $alP['slug']]);
                $mP = $st->fetch();
                $st->closeCursor();
                if ($mP) { $tytP = (string) $mP['title']; $autP = (string) $mP['author']; }
            }

            if ($tytP === '') {
                $tytP = trim(str_replace('-', ' ', (string) $alP['slug']));
            }

            $ksP = ['title' => $tytP, 'author' => $autP, 'slug' => (string) $alP['slug']];

            $wynA = lk_mail($cfg, (string) $alP['email'],
                            'Potwierdź powiadomienie: ' . $tytP,
                            lk_alert_mail_potwierdz($cfg, $ksP, (float) $alP['prog'],
                                                    (string) $alP['klucz'],
                                                    (string) $alP['format']))
                  ? 'wyslano' : 'nieudane';
        }

        header('Location: ?panel=' . rawurlencode((string) $cfg['cron_key'])
             . '&zakladka=alerty&ok=' . $wynA, true, 303);
        exit;
    }

    /*
     * Obsługa zgłoszeń: oznaczenie jako załatwione, usunięcie
     * pojedynczego albo wyczyszczenie wszystkich załatwionych.
     *
     * Po każdej operacji przekierowanie — odświeżenie strony nie
     * powtórzy działania.
     */
    $powrot = '?panel=' . rawurlencode((string) $cfg['cron_key']) . '&zakladka=zgloszenia';

    if (!empty($_GET['zalatwione'])) {
        $db->prepare("UPDATE zgloszenia SET stan = 'zalatwione' WHERE id = ?")
           ->execute([(int) $_GET['zalatwione']]);
        header('Location: ' . $powrot, true, 303);
        exit;
    }

    if (!empty($_GET['zgl_usun'])) {
        $db->prepare('DELETE FROM zgloszenia WHERE id = ?')
           ->execute([(int) $_GET['zgl_usun']]);
        header('Location: ' . $powrot, true, 303);
        exit;
    }

    if (!empty($_GET['zgl_wyczysc'])) {
        $db->exec("DELETE FROM zgloszenia WHERE stan = 'zalatwione'");
        header('Location: ' . $powrot, true, 303);
        exit;
    }
    $kluczP = rawurlencode((string) $cfg['cron_key']);

    $odslony    = lk_stat_suma($db, 'odslony', $dni, $dzien);
    $klikniecia = lk_stat_suma($db, 'klikniecia', $dni, $dzien);
    $ctr = $odslony > 0 ? round($klikniecia / $odslony * 100, 1) : 0.0;

    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
?>
<!doctype html>
<html lang="pl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Statystyki - Łowca Książek</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<?php
/*
 * Kroje pisma — tylko odmiany faktycznie używane.
 *
 * Petrona 500 nie występuje nigdzie w arkuszu, a kosztowała dwa pliki
 * (osobne dla zestawu podstawowego i rozszerzonego). Zostaje 700,
 * czyli to, czym są składane nagłówki.
 *
 * Arkusz ładowany bez blokowania: przeglądarka rysuje stronę od razu,
 * a podmienia kroje, gdy dojdą. Wcześniej dwanaście plików opóźniało
 * pierwsze wyświetlenie o ponad sekundę.
 */
?>
<link rel="preload" as="style"
      href="https://fonts.googleapis.com/css2?family=Petrona:wght@700&family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@500;600&display=swap&subset=latin-ext"
      onload="this.onload=null;this.rel='stylesheet'">
<noscript>
  <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Petrona:wght@700&family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@500;600&display=swap&subset=latin-ext">
</noscript>
<style>
:root {
  --pine:#1E4736; --paper:#EAE8DF; --card:#fff; --line:#D5D3C8;
  --ink:#14201A; --muted:#6B7A72; --ochre:#B07E0C; --r:6px;
  --display:'Petrona',Georgia,serif; --body:'IBM Plex Sans',system-ui,sans-serif;
  --mono:'IBM Plex Mono',ui-monospace,monospace;
}
* { box-sizing: border-box; }
body { margin:0; background:var(--paper); color:var(--ink);
  font:400 15px/1.6 var(--body); }
a { color: var(--pine); }
.adm { max-width: 1400px; margin: 0 auto; padding: 2rem 1.5rem 4rem; }
.adm h1 { font-family: var(--display); font-size: 1.9rem; margin-bottom: .3rem; }
.adm__okres { display: flex; gap: .4rem; margin: 1rem 0 2rem; flex-wrap: wrap; }
.adm__okres a { padding: .35rem .8rem; font-size: .84rem; border: 1.5px solid var(--line);
  border-radius: 100px; text-decoration: none; color: var(--muted); background: var(--card);
  white-space: nowrap; }
.adm__sep { width: 1px; background: var(--line); margin: .2rem .5rem; align-self: stretch; }
.adm__okres a.on { background: var(--pine); border-color: var(--pine); color: #fff; }
.adm__kafle { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: .8rem; margin-bottom: 2rem; }
.adm__kafel { background: var(--card); border: 1px solid var(--line);
  border-radius: var(--r); padding: 1rem 1.1rem; }
.adm__kafel b { display: block; font-family: var(--mono); font-size: 1.7rem;
  font-weight: 600; color: var(--pine); line-height: 1.1; }
.adm__kafel span { font-size: .78rem; color: var(--muted); }
.adm__blok { background: var(--card); border: 1px solid var(--line);
  border-radius: var(--r); padding: 1.1rem 1.2rem; margin-bottom: 1rem; }
.adm__blok h3 { font-size: .95rem; font-weight: 600; margin-bottom: .8rem; }
.adm__tab td { font-size: .86rem; }

@media (max-width: 900px) {
  .adm__siatka { grid-template-columns: 1fr; }
  .adm__nazwa { max-width: 46vw; }
}
/* Dwie kolumny zamiast trzech wąskich - przy trzech nazwy książek
   i kategorii urywały się w połowie. */
.adm__siatka { display: grid; grid-template-columns: repeat(auto-fit, minmax(440px, 1fr)); gap: 1rem; }
.adm__tab { width: 100%; border-collapse: collapse; font-size: .84rem; }
.adm__tab td { padding: .28rem 0; vertical-align: middle; }
.adm__nazwa { max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.adm__pasek { width: 32%; padding: 0 .8rem !important; }
.adm__pasek span { display: block; height: 7px; background: var(--pine);
  border-radius: 2px; opacity: .55; min-width: 2px; }
.adm__ile { font-family: var(--mono); text-align: right; width: 60px; }
.adm__proc { font-family: var(--mono); text-align: right; width: 52px; color: var(--muted); font-size: .76rem; }
.adm__svg { width: 100%; height: auto; display: block; }
.adm__max { font-family: var(--mono); font-size: .72rem; color: var(--muted); text-align: right; margin-top: .2rem; }
.adm__pusto { color: var(--muted); font-size: .86rem; }
.adm__zakladki { display: flex; gap: .4rem; margin: 1.2rem 0 1.5rem;
  border-bottom: 1px solid var(--line); }
.adm__zakladki a { padding: .6rem 1.1rem; font-size: .9rem; font-weight: 500;
  color: var(--muted); text-decoration: none; border-bottom: 2px solid transparent;
  display: inline-flex; align-items: center; gap: .45rem; }
.adm__zakladki a.on { color: var(--ink); border-bottom-color: var(--ochre); font-weight: 600; }
.adm__licznik { font-family: var(--mono); font-size: .72rem; background: #2E9E5B;
  color: #fff; padding: .1rem .4rem; border-radius: 100px; min-width: 20px; text-align: center; }

.adm__kafel--zywo b { display: flex; align-items: center; gap: .5rem; }
.adm__kropka { width: 10px; height: 10px; border-radius: 50%; background: #2E9E5B;
  animation: puls 2s ease-in-out infinite; flex: 0 0 auto; }
@keyframes puls { 0%,100% { opacity: 1; } 50% { opacity: .25; } }

/* Przewijanie w poziomie - przy wąskim ekranie tabela z sześcioma
   kolumnami nie zmieści się, a łamanie tekstu w komórkach robiło
   z niej kaszę. */
.adm__przewin { overflow-x: auto; }
.adm__zywo-tab { width: 100%; border-collapse: collapse; font-size: .84rem;
  min-width: 720px; }
.adm__zywo-tab th { text-align: left; font-size: .7rem; text-transform: uppercase;
  letter-spacing: .06em; color: var(--muted); font-weight: 600; padding: 0 .8rem .5rem 0;
  border-bottom: 1px solid var(--line); white-space: nowrap; }
.adm__zywo-tab td { padding: .5rem .8rem .5rem 0; border-bottom: 1px solid #F0EEE6;
  white-space: nowrap; }
.adm__zywo-tab tr:last-child td { border-bottom: 0; }
.adm__czas { font-family: var(--mono); font-size: .78rem; color: var(--muted); width: 70px; }
.adm__strona { max-width: 330px; overflow: hidden; text-overflow: ellipsis;
  white-space: nowrap; font-weight: 500; }
.adm__typ { font-size: .76rem; color: var(--muted); }
.adm__kraj { font-family: var(--mono); font-size: .78rem; }
.adm__swiezy td { background: #F3F8F4; }
.adm__klik td { background: #FDF6E7; }
.adm__klik .adm__typ { color: var(--ochre); font-weight: 600; }
.adm__swiezy .adm__czas { color: #2E9E5B; font-weight: 600; }
.adm__uwaga { background: #F2EFE4; border: 1px solid var(--line); border-radius: var(--r);
  padding: .9rem 1.1rem; font-size: .82rem; color: var(--muted); margin-bottom: 1.5rem; line-height: 1.6; }

/* ---------- generator obrazka do postów ---------- */

.obr__form { display: flex; gap: .5rem; }
.obr__pole {
  flex: 1;
  font: 400 .88rem var(--body);
  padding: .55rem .8rem;
  border: 1px solid var(--line);
  border-radius: var(--r);
  background: var(--paper);
  color: var(--ink);
}
.obr__pole:focus { outline: 2px solid var(--pine); outline-offset: 1px; }
.obr__szukaj {
  font: 600 .86rem var(--body);
  padding: .55rem 1.2rem;
  border: 0; border-radius: var(--r);
  background: var(--pine); color: #fff; cursor: pointer;
}

.obr__pasek { display: flex; gap: .5rem; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; }
.obr__btn {
  font: 600 .84rem var(--body);
  padding: .5rem 1.1rem;
  border: 0; border-radius: 100px;
  background: var(--pine); color: #fff; cursor: pointer;
}
.obr__btn--alt { background: #6B7A72; }
.obr__info { font-size: .82rem; color: var(--muted); }

.obr__ramka { background: #2A2A2A; padding: 12px; border-radius: var(--r); overflow: auto; }

/* Dokładnie 1200x630 - tyle, ile oczekuje Facebook. */
.obr__plotno {
  width: 1200px; height: 630px;
  display: flex; align-items: center; gap: 60px; padding: 0 78px;
  background: radial-gradient(120% 140% at 78% 30%, #2E5445 0%, #16281F 70%);
  overflow: hidden;
}
.obr__okl {
  flex: 0 0 258px; height: 387px;
  border-radius: 3px; overflow: hidden; background: #1a1a1a;
  box-shadow: 0 22px 50px rgba(0,0,0,.55);
  display: flex; align-items: center; justify-content: center;
}
.obr__okl img { width: 100%; height: 100%; object-fit: cover; display: block; }
.obr__brak { color: #7A8F82; font: 500 15px var(--body); text-align: center; line-height: 1.6; padding: 1rem; }

.obr__tresc { flex: 1; min-width: 0; }
.obr__nad {
  font: 500 15px var(--body); letter-spacing: 2.6px; text-transform: uppercase;
  color: #9DBBA8; margin: 0 0 16px;
}
.obr__tyt {
  font-family: var(--display); font-size: 62px; font-weight: 700; color: #FBF7EE;
  line-height: 1.06; margin: 0 0 8px;
  display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.obr__aut {
  font-family: var(--display); font-style: italic; font-size: 26px;
  color: #9DBBA8; margin: 0 0 30px;
}
.obr__rzad { display: flex; align-items: baseline; gap: 14px; }
.obr__cena {
  font-family: var(--display); font-size: 104px; font-weight: 700;
  color: #E3A72F; line-height: .9; margin: 0;
}
.obr__zl { font-family: var(--display); font-size: 42px; font-weight: 600; color: #E3A72F; }
.obr__porown { font: 400 25px var(--body); color: #9DBBA8; margin: 20px 0 0; }
.obr__stara { text-decoration: line-through; color: #6E8C7A; }
.obr__osz { color: #FBF7EE; font-weight: 600; }
.obr__proc { color: #E3A72F; font-weight: 600; }

.txt { border: 1px solid var(--line); border-radius: var(--r); margin-bottom: .8rem; overflow: hidden; }
.txt__gora {
  display: flex; align-items: center; gap: .6rem;
  padding: .5rem .8rem; background: #F2EFE4; border-bottom: 1px solid var(--line);
}
.txt__et { font: 600 .82rem var(--body); color: var(--ink); flex: 1; }
.txt__kop {
  font: 600 .78rem var(--body); padding: .3rem .8rem;
  border: 0; border-radius: 100px; background: var(--pine); color: #fff; cursor: pointer;
}
/* Adres alertu do poprawienia na miejscu. */
.alm { display: flex; align-items: center; gap: .25rem; }
.alm__pole {
  flex: 1; min-width: 0;
  font: 400 .8rem var(--body);
  color: var(--ink);
  padding: .22rem .4rem;
  border: 1px solid transparent;
  border-radius: var(--r);
  background: transparent;
}
.alm__pole:hover { border-color: var(--line); background: var(--paper); }
.alm__pole:focus {
  border-color: var(--pine);
  background: var(--paper);
  outline: 2px solid var(--pine);
  outline-offset: 1px;
}
.alm__ok {
  flex: 0 0 auto;
  font: 600 .78rem var(--body);
  color: var(--pine);
  background: transparent;
  border: 0;
  padding: .2rem .35rem;
  cursor: pointer;
  opacity: .35;
}
.alm__ok:hover { opacity: 1; }

.alm__akcje { white-space: nowrap; }
.alm__ponow {
  font-size: .74rem;
  color: var(--pine);
  text-decoration: none;
  border-bottom: 1px solid var(--line);
  margin-right: .5rem;
}
.alm__ponow:hover { border-bottom-color: var(--pine); }
.alm__usun { font-size: .76rem; color: var(--muted); text-decoration: none; }
.alm__usun:hover { color: var(--ochre); }

.okl { display: flex; gap: 1rem; align-items: flex-start; }
.okl__podglad {
  flex: 0 0 84px; height: 126px;
  border-radius: 3px; overflow: hidden; background: #E6E3DA;
  display: flex; align-items: center; justify-content: center;
}
.okl__podglad img { width: 100%; height: 100%; object-fit: cover; display: block; }
.okl__brak { font-family: var(--display); font-size: 1.8rem; color: var(--muted); }
.okl__form { flex: 1; min-width: 0; }
.okl__etykieta {
  display: block; margin-bottom: .3rem;
  font: 500 .8rem var(--body); color: var(--muted);
}

.zapa {
  display: flex;
  gap: .9rem;
  padding: .9rem 0;
  border-bottom: 1px solid var(--line);
}
.zapa:last-child { border-bottom: 0; }
.zapa__okl {
  flex: 0 0 54px; height: 80px;
  border-radius: 3px; overflow: hidden; background: #E6E3DA;
  display: flex; align-items: center; justify-content: center;
}
.zapa__okl img { width: 100%; height: 100%; object-fit: cover; display: block; }
.zapa__ph { font-family: var(--display); font-size: 1.3rem; color: var(--muted); }

.zapa__form { flex: 1; min-width: 0; }
.zapa__gora { display: flex; align-items: center; gap: .5rem; margin-bottom: .4rem; }
.zapa__zrodlo {
  font: 600 .7rem var(--body); text-transform: uppercase; letter-spacing: .06em;
  color: var(--muted);
}
.zapa__czeka {
  font: 600 .72rem var(--body); color: #fff; background: var(--ochre);
  padding: .1rem .45rem; border-radius: 100px;
}
.zapa__data { font: 400 .72rem var(--mono); color: var(--muted); margin-left: auto; }

.zapa__pole {
  display: block; width: 100%;
  font: 400 .84rem var(--body); color: var(--ink);
  padding: .35rem .55rem; margin-bottom: .3rem;
  border: 1px solid var(--line); border-radius: var(--r); background: var(--paper);
}
.zapa__pole:focus { outline: 2px solid var(--pine); outline-offset: 1px; }

.zapa__btn {
  font: 600 .78rem var(--body); padding: .32rem .9rem;
  border: 0; border-radius: 100px; background: var(--pine); color: #fff; cursor: pointer;
  margin-top: .2rem;
}

.txt__body {
  margin: 0; padding: .8rem;
  font: 400 .88rem/1.65 var(--body); color: var(--ink);
  white-space: pre-wrap; word-break: break-word; background: var(--card);
}
</style></head><body>
<div class="adm">
  <h1>Statystyki</h1>
  <p style="color:var(--muted);font-size:.88rem">Dane własne, bez Google Analytics.</p>

  <nav class="adm__zakladki">
    <a class="<?= $zakl === 'ogolne' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&dni=<?= $dni ?>">Statystyki</a>
    <a class="<?= $zakl === 'zywo' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&zakladka=zywo">
       Na żywo <span class="adm__licznik"><?= lk_zywo_ilu($db, 300) ?></span></a>
    <a class="<?= $zakl === 'dziennik' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&zakladka=dziennik">Dziennik</a>
    <?php $nowych = lk_zgloszenia_nowe($db); ?>
    <a class="<?= $zakl === 'obrazek' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&zakladka=obrazek">Obrazek</a>
    <a class="<?= $zakl === 'numer' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&zakladka=numer">Numer oferty</a>
    <?php
      $iluAlertow = 0;
      try {
          $iluAlertow = (int) $db->query("SELECT COUNT(*) FROM alerty
                                          WHERE stan = 'potwierdzony'")->fetchColumn();
      } catch (Throwable $e) { /* tabeli może jeszcze nie być */ }
    ?>
    <a class="<?= $zakl === 'zapowiedzi' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&zakladka=zapowiedzi">Zapowiedzi</a>
    <a class="<?= $zakl === 'szukane' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&zakladka=szukane">Czego szukają</a>
    <a class="<?= $zakl === 'skroty' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&zakladka=skroty">Skróty</a>
    <a class="<?= $zakl === 'alerty' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&zakladka=alerty">Alerty<?php if ($iluAlertow): ?>
       <span class="adm__licznik"><?= $iluAlertow ?></span>
       <?php endif; ?></a>
    <a class="<?= $zakl === 'zgloszenia' ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&zakladka=zgloszenia">Zgłoszenia<?php if ($nowych): ?>
       <span class="adm__licznik" style="background:var(--ochre)"><?= $nowych ?></span>
       <?php endif; ?></a>
  </nav>

  <?php if ($zakl === 'ogolne'): ?>
  <div class="adm__okres">
    <?php foreach ([7 => '7 dni', 30 => '30 dni', 90 => '90 dni', 365 => 'rok'] as $d => $et): ?>
    <a class="<?= ($dzien === '' && $dni === $d) ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&dni=<?= $d ?>"><?= $et ?></a>
    <?php endforeach; ?>
    <span class="adm__sep"></span>
    <?php foreach (lk_stat_dostepne_dni($db, 14) as $dd): ?>
    <?php
      $data = (string) $dd['dzien'];
      $et = $data === gmdate('Y-m-d') ? 'dziś'
          : ($data === gmdate('Y-m-d', time() - 86400) ? 'wczoraj' : substr($data, 5));
    ?>
    <a class="<?= $dzien === $data ? 'on' : '' ?>"
       href="?panel=<?= $kluczP ?>&dzien=<?= lk_e($data) ?>"
       title="<?= lk_e($data) ?> - <?= (int) $dd['odslony'] ?> odsłon"><?= lk_e($et) ?></a>
    <?php endforeach; ?>
  </div>
  <p class="adm__pusto" style="margin:-.8rem 0 1.2rem">
    Pokazuję: <strong><?= lk_e($okres) ?></strong>
  </p>

  <p style="text-align:right;margin:-.5rem 0 1rem">
    <a href="?panel=<?= $kluczP ?>&wyczysc=1"
       onclick="return confirm('Skasować wszystkie statystyki? Katalog i ceny zostaną nietknięte.')"
       style="font-size:.78rem;color:var(--muted)">wyczyść statystyki</a>
  </p>

  <div class="adm__uwaga">
    Zbierane bez zgody na ciasteczka, bo bez profilowania: żadnego identyfikatora
    sesji, żadnego ciasteczka, adres IP obcinany i nigdzie niezapisywany.
    Roboty wyszukiwarek pominięte. Liczby obejmują <strong>wszystkich</strong>
    odwiedzających, także tych, którzy odrzucili ciasteczka - w odróżnieniu
    od Analytics.
  </div>

  <div class="adm__kafle">
    <div class="adm__kafel"><b><?= number_format($odslony, 0, ',', ' ') ?></b><span>odsłon</span></div>
    <div class="adm__kafel"><b><?= number_format($klikniecia, 0, ',', ' ') ?></b><span>kliknięć w oferty</span></div>
    <div class="adm__kafel"><b><?= $ctr ?>%</b><span>odsłon kończy się kliknięciem</span></div>
    <div class="adm__kafel"><b><?= $dni ?></b><span>dni w zestawieniu</span></div>
  </div>

  <div class="adm__blok">
    <h3>Odsłony dzień po dniu</h3>
    <?= lk_stat_wykres(lk_stat_dziennie($db, 'odslony', $dni)) ?>
  </div>

  <div class="adm__blok">
    <h3>Kliknięcia w oferty dzień po dniu</h3>
    <?= lk_stat_wykres(lk_stat_dziennie($db, 'klikniecia', $dni)) ?>
  </div>

  <div class="adm__blok">
    <h3>O której godzinie odwiedzają (ostatnie 7 dni, czas UTC)</h3>
    <?= lk_stat_wykres(lk_stat_godziny($db, 7), 'godzina') ?>
  </div>

  <div class="adm__siatka">
    <?= lk_stat_tabela(lk_stat_top($db, 'strona:ksiazka', $dni, 25, $dzien), 'Najczęściej oglądane książki') ?>
    <?= lk_stat_tabela(lk_stat_top($db, 'sklep', $dni, 25, $dzien), 'Sklepy, w które klikają') ?>
    <?= lk_stat_tabela(lk_stat_top($db, 'zrodlo', $dni, 20, $dzien), 'Skąd przychodzą') ?>
    <?= lk_stat_tabela(lk_stat_top($db, 'kraj', $dni, 20, $dzien), 'Kraje') ?>
    <?= lk_stat_tabela(lk_stat_top($db, 'strona:kategoria', $dni, 20, $dzien), 'Kategorie') ?>
    <?= lk_stat_tabela(lk_stat_top($db, 'strona:autor', $dni, 20, $dzien), 'Autorzy') ?>
    <?= lk_stat_tabela(lk_stat_top($db, 'rodzaj', $dni, 10, $dzien), 'Rodzaje stron') ?>
    <?= lk_stat_tabela(lk_stat_top($db, 'przegladarka', $dni, 10, $dzien), 'Przeglądarki') ?>
    <?= lk_stat_tabela(lk_stat_top($db, 'urzadzenie', $dni, 5, $dzien), 'Urządzenia') ?>
    <?= lk_stat_tabela(lk_stat_top($db, 'format', $dni, 5, $dzien), 'Formaty w kliknięciach') ?>
  </div>

  <div class="adm__blok">
    <h3>Kto wchodzi na linki do sklepów</h3>
    <p class="adm__pusto" style="margin-bottom:.7rem">
      Każde wejście na adres przekierowania, także zablokowane.
      Kolumna „decyzja”: <strong>przepuszczony</strong> = poszedł do sklepu
      i partner to zobaczył, <strong>robot</strong> / <strong>tempo</strong> = zatrzymany u nas.
    </p>
    <?php
    /*
     * Podział na dni — bez niego po dobie nie da się odróżnić
     * dzisiejszych wejść od wczorajszych.
     *
     * Dzień liczony w UTC, tak jak reszta statystyk w serwisie.
     */
    $goSa = false;
    $goDni = [];
    try {
        foreach ($db->query("SELECT DATE(ts, 'unixepoch') AS dzien, decyzja, COUNT(*) AS ile
                             FROM go_log GROUP BY dzien, decyzja
                             ORDER BY dzien DESC, ile DESC") as $r) {
            $goDni[(string) $r['dzien']][(string) $r['decyzja']] = (int) $r['ile'];
        }
        $goSa = true;
    } catch (Throwable $e) { $goDni = []; }
    ?>
    <?php if (!$goSa): ?>
    <p class="adm__pusto">Rejestr jeszcze nie działa - wgraj nowy index.php i kliknij w ofertę.</p>
    <?php else: ?>
    <div class="adm__przewin" style="margin-bottom:1.2rem">
      <table class="adm__zywo-tab">
        <thead>
          <tr><th>Dzień</th><th>Przepuszczonych</th><th>Roboty</th><th>Tempo</th><th>Razem</th></tr>
        </thead>
        <tbody>
        <?php foreach ($goDni as $dzien => $d): ?>
        <?php
          $p = (int) ($d['przepuszczony'] ?? 0);
          $r = (int) ($d['robot'] ?? 0);
          $t = (int) ($d['tempo'] ?? 0);
          $dzis = $dzien === gmdate('Y-m-d');
        ?>
        <tr<?= $dzis ? ' class="adm__swiezy"' : '' ?>>
          <td class="adm__czas"><?= lk_e($dzien) ?><?= $dzis ? ' (dziś)' : '' ?></td>
          <td class="adm__ile"><strong><?= $p ?></strong></td>
          <td class="adm__ile"><?= $r ?></td>
          <td class="adm__ile"><?= $t ?></td>
          <td class="adm__ile"><?= $p + $r + $t ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$goDni): ?>
        <tr><td colspan="5">Brak zapisanych wejść.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <p class="adm__pusto" style="margin:-.6rem 0 1rem">
      Kolumna „Przepuszczonych” to liczba, którą powinien pokazać panel BUY.BOX.
    </p>

    <div class="adm__przewin">
      <table class="adm__zywo-tab">
        <thead><tr><th>Kiedy</th><th>Decyzja</th><th>Sklep</th><th>Przeglądarka</th><th>Sieć</th></tr></thead>
        <tbody>
        <?php foreach ($db->query("SELECT * FROM go_log ORDER BY id DESC LIMIT 40") as $g): ?>
        <tr>
          <td class="adm__czas"><?= gmdate('m-d H:i', (int) $g['ts']) ?></td>
          <td class="adm__typ"><?= lk_e($g['decyzja']) ?></td>
          <td><?= lk_e($g['sklep'] !== '' ? $g['sklep'] : '-') ?></td>
          <td style="white-space:normal;max-width:340px"><?= lk_e(mb_substr((string) $g['ua'], 0, 90, 'UTF-8')) ?></td>
          <td class="adm__kraj"><?= lk_e($g['ip']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="adm__blok">
    <h3>Surowe liczniki z dzisiaj</h3>
    <p class="adm__pusto" style="margin-bottom:.7rem">
      Do sprawdzania, czy zapis w ogóle działa. Jeśli brakuje typu
      „klikniecia" albo „sklep", problem jest w zliczaniu, nie w wyświetlaniu.
    </p>
    <div class="adm__przewin">
      <table class="adm__zywo-tab">
        <thead><tr><th>Typ</th><th>Wartość</th><th>Ile</th></tr></thead>
        <tbody>
        <?php
        $st = $db->prepare("SELECT typ, klucz, ile FROM stat_dzien
                            WHERE dzien = ? ORDER BY typ, ile DESC LIMIT 60");
        $st->execute([gmdate('Y-m-d')]);
        $wiersze = $st->fetchAll();
        ?>
        <?php if (!$wiersze): ?>
        <tr><td colspan="3">Dzisiaj nic nie zapisano.</td></tr>
        <?php endif; ?>
        <?php foreach ($wiersze as $w): ?>
        <tr>
          <td class="adm__typ"><?= lk_e($w['typ']) ?></td>
          <td style="white-space:normal"><?= lk_e($w['klucz'] !== '' ? $w['klucz'] : '-') ?></td>
          <td class="adm__czas"><?= (int) $w['ile'] ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="adm__blok">
    <h3>Przeglądarki zaliczone jako ludzie</h3>
    <p class="adm__pusto" style="margin-bottom:.7rem">
      Jeśli widzisz tu coś, co wygląda na robota - powiedz, dopiszę do filtra.
    </p>
    <div class="adm__przewin">
      <table class="adm__zywo-tab">
        <thead><tr><th>Ile</th><th>Przedstawia się jako</th></tr></thead>
        <tbody>
        <?php foreach (lk_stat_top($db, 'ua', $dni, 30, $dzien) as $u): ?>
        <tr><td class="adm__czas"><?= (int) $u['ile'] ?></td>
            <td style="white-space:normal"><?= lk_e($u['klucz']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($zakl === 'dziennik'): ?>
  <?php
  $dzien = preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) ($_GET['dzien'] ?? ''))
         ? (string) $_GET['dzien'] : gmdate('Y-m-d');
  $filtr = in_array($_GET['typ'] ?? '', ['odslona', 'klik'], true) ? (string) $_GET['typ'] : '';
  $strD  = max(1, (int) ($_GET['s'] ?? 1));
  $naStr = 300;
  $ileZd = lk_dziennik_ile($db, $dzien, $filtr);
  $stronD = max(1, (int) ceil($ileZd / $naStr));
  $strD = min($strD, $stronD);
  $zdarz = lk_dziennik_dzien($db, $dzien, $naStr, ($strD - 1) * $naStr, $filtr);
  $dni = lk_dziennik_dni($db, 30);
  ?>

  <div class="adm__kafle">
    <div class="adm__kafel"><b><?= lk_dziennik_ile($db, $dzien) ?></b><span>zdarzeń tego dnia</span></div>
    <div class="adm__kafel"><b><?= lk_dziennik_ile($db, $dzien, 'odslona') ?></b><span>odsłon</span></div>
    <div class="adm__kafel"><b><?= lk_dziennik_ile($db, $dzien, 'klik') ?></b><span>kliknięć w oferty</span></div>
    <div class="adm__kafel"><b><?= lk_e(substr($dzien, 5)) ?></b><span>wybrany dzień</span></div>
  </div>

  <div class="adm__blok">
    <h3>Wybierz dzień</h3>
    <div class="adm__okres">
      <?php foreach ($dni as $d): ?>
      <a class="<?= $d['dzien'] === $dzien ? 'on' : '' ?>"
         href="?panel=<?= $kluczP ?>&zakladka=dziennik&dzien=<?= lk_e($d['dzien']) ?>">
        <?= lk_e(substr((string) $d['dzien'], 5)) ?>
        <span style="opacity:.6;font-size:.72rem">(<?= (int) $d['ile'] ?>)</span>
      </a>
      <?php endforeach; ?>
      <?php if (!$dni): ?><span class="adm__pusto">Dziennik dopiero zaczyna zbierać.</span><?php endif; ?>
    </div>
  </div>

  <div class="adm__blok">
    <h3>Zdarzenia - <?= lk_e($dzien) ?></h3>
    <div class="adm__okres" style="margin:0 0 1rem">
      <a class="<?= $filtr === '' ? 'on' : '' ?>"
         href="?panel=<?= $kluczP ?>&zakladka=dziennik&dzien=<?= lk_e($dzien) ?>">wszystko</a>
      <a class="<?= $filtr === 'odslona' ? 'on' : '' ?>"
         href="?panel=<?= $kluczP ?>&zakladka=dziennik&dzien=<?= lk_e($dzien) ?>&typ=odslona">odsłony</a>
      <a class="<?= $filtr === 'klik' ? 'on' : '' ?>"
         href="?panel=<?= $kluczP ?>&zakladka=dziennik&dzien=<?= lk_e($dzien) ?>&typ=klik">kliknięcia</a>
    </div>

    <?php if (!$zdarz): ?>
    <p class="adm__pusto">Brak zdarzeń tego dnia.</p>
    <?php else: ?>
    <div class="adm__przewin">
      <table class="adm__zywo-tab">
        <thead><tr>
          <th>Godzina</th><th>Co</th><th>Strona / tytuł</th>
          <th>Sklep</th><th>Skąd</th><th>Kraj</th><th>Urządzenie</th>
        </tr></thead>
        <tbody>
        <?php foreach ($zdarz as $z): ?>
        <tr<?= $z['typ'] === 'klik' ? ' class="adm__klik"' : '' ?>>
          <td class="adm__czas"><?= gmdate('H:i:s', (int) $z['ts']) ?></td>
          <td class="adm__typ"><?= $z['typ'] === 'klik' ? 'kliknięcie' : 'odsłona' ?></td>
          <td class="adm__strona"><?= lk_e($z['tytul'] !== '' ? $z['tytul'] : $z['strona']) ?></td>
          <td><?= lk_e($z['sklep'] !== '' ? $z['sklep'] . ($z['format'] !== '' ? ' · ' . $z['format'] : '') : '-') ?></td>
          <td><?= lk_e($z['zrodlo']) ?></td>
          <td class="adm__kraj"><?= lk_e($z['kraj']) ?></td>
          <td><?= lk_e($z['urzadz']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($stronD > 1): ?>
    <div class="adm__okres" style="margin-top:1rem">
      <?php for ($n = 1; $n <= min(20, $stronD); $n++): ?>
      <a class="<?= $n === $strD ? 'on' : '' ?>"
         href="?panel=<?= $kluczP ?>&zakladka=dziennik&dzien=<?= lk_e($dzien) ?><?= $filtr !== '' ? '&typ=' . lk_e($filtr) : '' ?>&s=<?= $n ?>"><?= $n ?></a>
      <?php endfor; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <p class="adm__max">
      Zdarzenia zapisywane bez identyfikatora odwiedzającego - widać, co się
      dzieje, ale nie da się odtworzyć ścieżki jednej osoby. Godziny w czasie UTC.
    </p>
  </div>
  <?php endif; ?>

  <?php if ($zakl === 'obrazek'): ?>
  <?php
  /*
   * Generator obrazka do postów.
   *
   * Wklejasz adres książki albo sam jej fragment, a strona składa
   * gotowy plik 1200x630 z okładką, ceną i porównaniem.
   *
   * Składanie dzieje się w przeglądarce, nie na serwerze — dzięki temu
   * wygląda dokładnie tak, jak w podglądzie, i nie trzeba walczyć
   * z polskimi znakami w bibliotekach graficznych PHP.
   */
  $obrSlug = trim((string) ($_GET['ksiazka'] ?? ''));
  if ($obrSlug !== '' && preg_match('~/ksiazka/([a-z0-9-]+)~', $obrSlug, $mm)) {
      $obrSlug = $mm[1];
  }
  $obrSlug = preg_replace('~[^a-z0-9-]~', '', mb_strtolower($obrSlug, 'UTF-8')) ?? '';

  $obr = null;
  if ($obrSlug !== '') {
      $obr = lk_book_by_slug($db, $obrSlug);

  }
  ?>

  <div class="adm__blok">
    <h3>Obrazek do posta</h3>
    <p class="adm__pusto" style="margin-bottom:1rem">
      Wklej adres strony książki albo sam jego koniec. Obrazek złoży się sam.
    </p>

    <form method="get" class="obr__form">
      <input type="hidden" name="panel" value="<?= $kluczP ?>">
      <input type="hidden" name="zakladka" value="obrazek">
      <input type="text" name="ksiazka" class="obr__pole"
             value="<?= lk_e($obrSlug) ?>"
             placeholder="lowcaksiazek.pl/ksiazka/oddzial-d-freida-mcfadden"
             autocomplete="off">
      <button type="submit" class="obr__szukaj">Pokaż</button>
    </form>

    <?php if ($obrSlug !== '' && !$obr): ?>
    <p class="adm__pusto" style="margin-top:1rem">Nie znalazłem takiej książki.</p>
    <?php endif; ?>
  </div>

  <?php if ($obr): ?>
  <?php
    // Ceny liczymy z bazy — te same, które widzi użytkownik.
    $obrMin = (float) ($obr['min_price'] ?? 0);
    $obrMax = (float) ($obr['max_price'] ?? 0);
    $obrOsz = $obrMax > $obrMin ? $obrMax - $obrMin : 0;
    $obrSkl = (int) ($obr['shops'] ?? 0);
    if ($obrSkl < 1) { $obrSkl = (int) ($obr['offers'] ?? 0); }
  ?>
  <div class="adm__blok">
    <div class="obr__pasek">
      <button type="button" class="obr__btn" id="obrPobierz">Pobierz obrazek</button>
      <button type="button" class="obr__btn obr__btn--alt" id="obrPlikBtn">Wklej okładkę z dysku</button>
      <input type="file" id="obrPlik" accept="image/*" hidden>
      <span class="obr__info" id="obrInfo"></span>
    </div>

    <div class="obr__ramka">
      <div class="obr__plotno" id="obrPlotno">
        <div class="obr__okl" id="obrOkl">
          <?php if (!empty($obr['cover'])): ?>
          <img id="obrObrazek" crossorigin="anonymous"
               src="<?= lk_e(lk_okl_url($cfg, (string) $obr['cover'], 400)) ?>" alt="">
          <?php else: ?>
          <div class="obr__brak">Brak okładki w bazie<br>wklej z dysku</div>
          <?php endif; ?>
        </div>
        <div class="obr__tresc">
          <p class="obr__nad">Najtaniej z <?= $obrSkl ?> księgarni</p>
          <p class="obr__tyt"><?= lk_e($obr['title']) ?></p>
          <p class="obr__aut"><?= lk_e($obr['author']) ?></p>
          <div class="obr__rzad">
            <p class="obr__cena"><?= number_format($obrMin, 2, ',', ' ') ?></p>
            <span class="obr__zl">zł</span>
          </div>
          <?php if ($obrOsz > 0.5): ?>
          <?php $obrProc = $obrMax > 0 ? (int) round($obrOsz / $obrMax * 100) : 0; ?>
          <p class="obr__porown">zamiast
            <span class="obr__stara"><?= number_format($obrMax, 2, ',', ' ') ?> zł</span>
            <span class="obr__osz">oszczędzasz <?= number_format($obrOsz, 2, ',', ' ') ?> zł</span>
            <?php if ($obrProc > 0): ?>
            <span class="obr__proc">(<?= $obrProc ?>%)</span>
            <?php endif; ?>
          </p>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <p class="adm__pusto" style="margin-top:.9rem">
      Jeśli okładka się nie wczyta, wklej ją z dysku - inaczej pojawi się puste miejsce.
    </p>
  </div>

  <?php
  /*
   * Treść posta — losowana z puli wzorów.
   *
   * Przy publikowaniu codziennie jeden wzór szybko się opatruje.
   * Pula jest na tyle duża, że przez długi czas nie zobaczysz
   * powtórki, a liczby i tak są za każdym razem inne.
   *
   * Wzory podzielone według tego, co mają pokazać: różnicę cen,
   * oszczędność, samą cenę albo zacząć rozmowę.
   */
  $zl = function ($x) { return number_format((float) $x, 2, ',', ' ') . ' zł'; };
  // Pełny adres — Facebook rozpoznaje odnośnik dopiero z przedrostkiem,
  // a bez niego wkleja się jako zwykły tekst.
  $adres  = 'https://lowcaksiazek.pl/ksiazka/' . $obrSlug;
  $tytul  = '„' . $obr['title'] . '”';
  $autor  = (string) $obr['author'];
  $tytAut = $tytul . ' ' . $autor;
  $proc   = $obrMax > 0 ? (int) round($obrOsz / $obrMax * 100) : 0;
  $roz    = round($obrOsz);

  // Wzory wymagające sensownej rozpiętości cen.
  $zRoznica = [
      $roz . ' złotych różnicy na tej samej książce.' . "\n\n"
      . $tytAut . '.' . "\n"
      . 'Najtaniej ' . $zl($obrMin) . ', najdrożej ' . $zl($obrMax) . '.' . "\n\n"
      . 'Sprawdziliśmy ' . $obrSkl . ' księgarni: ' . $adres,

      'Ta sama książka, ' . $proc . '% różnicy.' . "\n\n"
      . $tytAut . '.' . "\n"
      . 'Kupując w najtańszej księgarni oszczędzasz ' . $zl($obrOsz) . '.' . "\n\n"
      . 'Porównanie ' . $obrSkl . ' ofert: ' . $adres,

      'Za ' . $tytul . ' można zapłacić ' . $zl($obrMin) . ' albo ' . $zl($obrMax) . '.' . "\n\n"
      . $autor . '. Ta sama książka, ta sama okładka.' . "\n\n"
      . 'Gdzie taniej: ' . $adres,

      'Warto sprawdzić przed zakupem.' . "\n\n"
      . $tytAut . ' kosztuje od ' . $zl($obrMin) . ' do ' . $zl($obrMax) . '.' . "\n"
      . 'Różnica: ' . $zl($obrOsz) . '.' . "\n\n"
      . $adres,

      $tytul . ' od ' . $zl($obrMin) . '.' . "\n\n"
      . 'W najdroższej księgarni ta sama książka kosztuje ' . $zl($obrMax) . '. '
      . 'To ' . $proc . '% więcej.' . "\n\n"
      . $adres,

      'Sprawdziliśmy ' . $obrSkl . ' księgarni.' . "\n\n"
      . $tytAut . ': od ' . $zl($obrMin) . '.' . "\n"
      . 'Najdroższa oferta była o ' . $zl($obrOsz) . ' wyższa.' . "\n\n"
      . $adres,

      'Zanim kupisz ' . $tytul . ', porównaj ceny.' . "\n\n"
      . 'Rozpiętość między księgarniami to ' . $zl($obrOsz) . '.' . "\n\n"
      . $autor . ' - ' . $obrSkl . ' ofert: ' . $adres,

      $proc . '% różnicy między najtańszą a najdroższą ofertą.' . "\n\n"
      . $tytAut . '.' . "\n"
      . 'Najtaniej ' . $zl($obrMin) . '.' . "\n\n"
      . $adres,
  ];

  // Wzory działające niezależnie od rozpiętości.
  $zawsze = [
      $tytAut . ' od ' . $zl($obrMin) . '.' . "\n\n"
      . 'Ceny z ' . $obrSkl . ' księgarni, w podziale na papier, ebook i audiobook.' . "\n\n"
      . $adres,

      'Szukasz ' . $tytul . '?' . "\n\n"
      . $autor . '. Najtaniej ' . $zl($obrMin) . ' - sprawdziliśmy '
      . $obrSkl . ' księgarni.' . "\n\n"
      . $adres,

      'Sprawdzasz ceny przed zakupem książki?' . "\n\n"
      . 'Przy ' . $tytAut . ' różnica między ofertami to ' . $zl($obrOsz) . '.' . "\n\n"
      . $adres,

      $tytul . ' - ' . $autor . '.' . "\n\n"
      . 'Najniższa cena dziś: ' . $zl($obrMin) . '. Ceny odświeżamy co godzinę.' . "\n\n"
      . $adres,

      'Jedna książka, ' . $obrSkl . ' cen.' . "\n\n"
      . $tytAut . ' od ' . $zl($obrMin) . '.' . "\n\n"
      . $adres,

      'Dziś na półce: ' . $tytul . '.' . "\n\n"
      . $autor . '. Najtaniej ' . $zl($obrMin) . ' spośród '
      . $obrSkl . ' sprawdzonych ofert.' . "\n\n"
      . $adres,
  ];

  /*
   * Hasztagi dobierane z kategorii książki.
   *
   * Na Facebooku dają niewiele — działają znacznie słabiej niż na
   * Instagramie. Ale nie szkodzą, a przy okazji porządkują wpisy
   * na stronie. Dlatego skromnie: kilka trafnych zamiast listy.
   */
  $mapaTagow = [
      'kryminał'      => ['#kryminal', '#thriller'],
      'sensacja'      => ['#kryminal', '#sensacja'],
      'thriller'      => ['#thriller', '#kryminal'],
      'fantastyka'    => ['#fantastyka', '#fantasy'],
      'science'       => ['#fantastyka', '#scifi'],
      'romans'        => ['#romans', '#literaturaobyczajowa'],
      'obyczaj'       => ['#literaturaobyczajowa'],
      'historyczn'    => ['#powieschistoryczna', '#historia'],
      'biografi'      => ['#biografia', '#reportaz'],
      'reportaż'      => ['#reportaz', '#literaturafaktu'],
      'faktu'         => ['#literaturafaktu'],
      'dzieci'        => ['#ksiazkidladzieci'],
      'młodzież'      => ['#youngadult', '#ksiazkidlamlodziezy'],
      'poradnik'      => ['#poradnik', '#rozwojosobisty'],
      'rozwój'        => ['#rozwojosobisty'],
      'psycholog'     => ['#psychologia'],
      'kuchni'        => ['#ksiazkikucharskie'],
      'kucharsk'      => ['#ksiazkikucharskie'],
      'podróż'        => ['#literaturapodroznicza'],
      'nauk'          => ['#popularnonaukowe'],
      'komiks'        => ['#komiks'],
      'fantasy'       => ['#fantasy', '#fantastyka'],
      'horror'        => ['#horror', '#thriller'],
      'lektur'        => ['#lektury', '#lekturyszkolne'],
      'poezj'         => ['#poezja'],
      'religi'        => ['#ksiazkireligijne'],
      'sport'         => ['#ksiazkisportowe'],
      'biznes'        => ['#biznes'],
      'ekonomi'       => ['#ekonomia', '#biznes'],
  ];

  /*
   * Zamiana nazwy na hasztag.
   *
   * BEZ polskich znaków — Facebook przerywa hasztag na pierwszym
   * znaku diakrytycznym, więc "#remigiuszmróz" staje się "#remigiuszmr".
   * Zamiana na odpowiedniki bez ogonków daje działający hasztag.
   *
   * Usuwamy też wszystko poza literami i cyframi — spacje, kropki
   * i myślniki rozbiłyby hasztag na dwa.
   */
  $naTag = function (string $t): string {
      $t = mb_strtolower(lk_bez_ogonkow(trim($t)), 'UTF-8');
      $t = preg_replace('~[^a-z0-9]+~', '', $t) ?? '';
      return $t !== '' ? '#' . $t : '';
  };

  $tagi = [];

  /*
   * Autor NAJPIERW — to najtrafniejszy hasztag, bo ludzie śledzą
   * autorów, a nie kategorie. Bierzemy pierwsze nazwisko, gdy jest
   * ich kilka, i pomijamy zbitki typu "praca zbiorowa".
   */
  $autTag = trim((string) $obr['author']);
  if ($autTag !== '' && mb_stripos($autTag, 'zbiorow', 0, 'UTF-8') === false
      && mb_stripos($autTag, 'opracowanie', 0, 'UTF-8') === false) {
      $autTag = trim(preg_split('~[,;|/]~', $autTag)[0] ?? '');
      $t = $naTag($autTag);
      // Bardzo długie zlepki nie wyglądają jak hasztag.
      if ($t !== '' && mb_strlen($t, 'UTF-8') <= 26) {
          $tagi[$t] = true;
      }
  }

  /*
   * Tytuł tylko gdy KRÓTKI i jednoczłonowy — "Potop", "Lalka".
   * Przy "Kasacja. Seria z Joanną Chyłką. Tom 1" wyszedłby
   * nieczytelny ciąg znaków, którego nikt nie szuka.
   */
  $tytCzysty = trim(preg_split('~[.:]~u', (string) $obr['title'])[0] ?? '');
  if ($tytCzysty !== '' && !preg_match('~\s~u', $tytCzysty)
      && mb_strlen($tytCzysty, 'UTF-8') >= 4 && mb_strlen($tytCzysty, 'UTF-8') <= 18) {
      $t = $naTag($tytCzysty);
      if ($t !== '') { $tagi[$t] = true; }
  }

  $kat = mb_strtolower((string) ($obr['category'] ?? ''), 'UTF-8');
  foreach ($mapaTagow as $szukaj => $co) {
      if ($kat !== '' && mb_strpos($kat, $szukaj, 0, 'UTF-8') !== false) {
          foreach ($co as $t) { $tagi[$t] = true; }
      }
      if (count($tagi) >= 4) { break; }
  }

  // Stałe, zawsze pasujące do porównywarki cen.
  foreach (['#ksiazki', '#taniaksiazka', '#coczytac'] as $t) {
      if (count($tagi) >= 5) { break; }
      $tagi[$t] = true;
  }

  $liniaTagow = $tagi ? "\n\n" . implode(' ', array_keys($tagi)) : '';

  /*
   * Losujemy bez powtórzeń. Ziarno zależy od książki i godziny,
   * więc odświeżenie strony daje inny zestaw, ale w obrębie jednej
   * minuty wynik jest stabilny — nie zmienia się pod ręką.
   */
  $pula = $obrOsz > 3 ? array_merge($zRoznica, $zawsze) : $zawsze;
  mt_srand(crc32($obrSlug . gmdate('YmdHi')));

  $klucze = array_keys($pula);
  shuffle($klucze);
  mt_srand();

  $teksty = [];
  foreach (array_slice($klucze, 0, 4) as $nr => $k) {
      $teksty['Propozycja ' . ($nr + 1)] = $pula[$k] . $liniaTagow;
  }
  ?>

  <?php if ($teksty): ?>
  <div class="adm__blok">
    <h3>Treść posta</h3>
    <p class="adm__pusto" style="margin-bottom:1rem">
      Losowane z <?= count($pula) ?> wzorów. Odśwież stronę, żeby zobaczyć inne.
      Facebook przycina po dwóch linijkach, więc sedno jest na początku.
    </p>

    <?php foreach ($teksty as $etykieta => $tresc): ?>
    <div class="txt">
      <div class="txt__gora">
        <span class="txt__et"><?= lk_e($etykieta) ?></span>
        <button type="button" class="txt__kop"
                data-tekst="<?= lk_e($tresc) ?>">Kopiuj</button>
      </div>
      <pre class="txt__body"><?= lk_e($tresc) ?></pre>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
  <?php endif; ?>

  <?php if ($zakl === 'numer'): ?>
  <?php
  /*
   * Ręczne przypinanie numeru oferty.
   *
   * Gdy partner nie umie dopasować książki po tytule, wskazujemy mu
   * produkt wprost. Numer bierze się z generatora widżetu w panelu
   * BUY.BOX, jako data-bb-oid.
   *
   * Od przypięcia wszystkie zapytania o tę książkę idą po numerze,
   * więc złe dopasowania znikają na stałe.
   */
  $numSlug = trim((string) ($_GET['ksiazka'] ?? ''));
  if (preg_match('~/ksiazka/([a-z0-9-]+)~', $numSlug, $mm)) { $numSlug = $mm[1]; }
  $numSlug = preg_replace('~[^a-z0-9-]~', '', mb_strtolower($numSlug, 'UTF-8')) ?? '';

  $numRek = $numSlug !== '' ? lk_book_by_slug($db, $numSlug) : null;
  $numOid = preg_replace('~[^0-9]~', '', (string) ($_GET['oid'] ?? '')) ?? '';
  $numPodglad = null;
  $numZapisano = false;

  if ($numRek && $numOid !== '') {
      $url = lk_buybox_url(['oid' => $numOid], $cfg);
      $raw = lk_http_get($url, (int) ($cfg['http_timeout'] ?? 15));
      $res = lk_buybox_parse($raw === null ? null : json_decode($raw, true), $cfg);
      $of  = lk_dedupe($res['offers']);

      $fmt = [];
      foreach ($of as $o) {
          $f = (string) ($o['format'] ?? '?');
          $fmt[$f] = ($fmt[$f] ?? 0) + 1;
      }
      ksort($fmt);

      $numPodglad = ['ofert' => count($of), 'formaty' => $fmt, 'oferty' => $of,
                     'tytul' => (string) ($res['meta']['title'] ?? ''),
                     'autor' => (string) ($res['meta']['author'] ?? '')];

      if (!empty($_GET['zapisz']) && $of) {
          // Data sprawdzenia cofnięta, żeby cron potraktował książkę
          // jako wymagającą odświeżenia.
          $st = $db->prepare('UPDATE books SET bb_oid = ?, checked_at = ? WHERE id = ?');
          $st->execute([$numOid, gmdate('Y-m-d H:i:s', time() - 86400), (int) $numRek['id']]);
          $numZapisano = true;
          $numRek = lk_book_by_slug($db, $numSlug);
      }
  }
  ?>

  <div class="adm__blok">
    <h3>Przypnij numer oferty</h3>
    <p class="adm__pusto" style="margin-bottom:1rem">
      Numer znajdziesz w panelu BUY.BOX, w generatorze widżetu -
      w kodzie do wklejenia, jako <code>data-bb-oid</code>.
    </p>

    <form method="get" class="obr__form">
      <input type="hidden" name="panel" value="<?= $kluczP ?>">
      <input type="hidden" name="zakladka" value="numer">
      <input type="text" name="ksiazka" class="obr__pole"
             value="<?= lk_e($numSlug) ?>"
             placeholder="adres książki lub jego koniec" autocomplete="off">
      <input type="text" name="oid" class="obr__pole" style="max-width:200px"
             value="<?= lk_e($numOid) ?>"
             placeholder="numer oferty" autocomplete="off">
      <button type="submit" class="obr__szukaj">Sprawdź</button>
    </form>

    <?php if ($numSlug !== '' && !$numRek): ?>
    <p class="adm__pusto" style="margin-top:1rem">Nie znalazłem takiej książki.</p>
    <?php endif; ?>
  </div>

  <?php if ($numRek): ?>
  <div class="adm__blok">
    <h3><?= lk_e($numRek['title']) ?></h3>
    <p class="adm__pusto" style="margin-bottom:.8rem">
      <?= lk_e($numRek['author']) ?><br>
      Teraz: <strong><?= (int) $numRek['offers'] ?></strong> ofert,
      numer: <strong><?= ($numRek['bb_oid'] ?? '') !== ''
                         ? lk_e($numRek['bb_oid']) : 'nie przypięty' ?></strong>
    </p>
    <p style="margin:0 0 1.1rem">
      <a href="/ksiazka/<?= lk_e($numRek['slug']) ?>" target="_blank" rel="noopener"
         style="font-size:.84rem">otwórz stronę książki</a>
    </p>

    <?php
    /*
     * Okładka do poprawienia ręcznie.
     *
     * Partner czasem jej nie zwraca, a czasem podaje cudzą — tak
     * "Stalker" Magdy Stachuli dostał okładkę "Stalkerów" Paula Fincha.
     */
    ?>
    <div class="okl">
      <div class="okl__podglad">
        <?php if (!empty($numRek['cover'])): ?>
        <img src="<?= lk_e(lk_okl_url($cfg, (string) $numRek['cover'], 200)) ?>" alt="">
        <?php else: ?>
        <span class="okl__brak"><?= lk_e(lk_initial((string) $numRek['title'])) ?></span>
        <?php endif; ?>
      </div>

      <form method="post" class="okl__form"
            action="?panel=<?= $kluczP ?>&okladka_zapisz=1">
        <input type="hidden" name="slug" value="<?= lk_e($numRek['slug']) ?>">

        <label class="okl__etykieta">Tytuł</label>
        <input type="text" name="title" class="obr__pole"
               value="<?= lk_e($numRek['title']) ?>" style="margin-bottom:.4rem">

        <label class="okl__etykieta">Autor</label>
        <input type="text" name="author" class="obr__pole"
               value="<?= lk_e($numRek['author']) ?>" style="margin-bottom:.4rem">

        <label class="okl__etykieta">Adres okładki</label>
        <input type="url" name="cover" class="obr__pole"
               value="<?= lk_e($numRek['cover'] ?? '') ?>"
               placeholder="https://... (puste pole usuwa okładkę)">
        <label class="okl__etykieta" style="display:flex;align-items:center;gap:.4rem;
               margin:.5rem 0 0;font-weight:400">
          <input type="checkbox" name="zmien_adres" value="1" style="margin:0">
          <span>zmień też adres strony (tylko przy nowych książkach)</span>
        </label>

        <button type="submit" class="obr__szukaj" style="margin-top:.5rem">
          Zapisz</button>
        <p class="adm__pusto" style="margin:.6rem 0 0;font-size:.78rem">
          Adres musi wskazywać sam obrazek, nie stronę produktu.
          Prawym przyciskiem na okładce, „kopiuj adres obrazu”.
        </p>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($numZapisano): ?>
  <div class="adm__blok" style="border-left:3px solid var(--pine)">
    <p style="margin:0;font-size:.92rem">
      <strong>Zapisano.</strong> Otwórz stronę książki - pobierze pełne oferty.
    </p>
  </div>
  <?php endif; ?>

  <?php if ($numPodglad !== null): ?>
  <div class="adm__blok">
    <h3>Numer <?= lk_e($numOid) ?> zwraca</h3>

    <?php if ($numPodglad['ofert'] === 0): ?>
    <p class="adm__pusto">Nic nie zwraca. Sprawdź, czy numer jest poprawny.</p>
    <?php else: ?>
    <p class="adm__pusto" style="margin-bottom:1rem">
      BUY.BOX mówi: „<?= lk_e($numPodglad['tytul']) ?>”
      / <?= lk_e($numPodglad['autor']) ?><br>
      <strong><?= $numPodglad['ofert'] ?></strong> ofert:
      <?php
        $cz = [];
        foreach ($numPodglad['formaty'] as $f => $ile) { $cz[] = $f . ' ' . $ile; }
        echo lk_e(implode(', ', $cz));
      ?>
    </p>

    <div class="adm__przewin" style="margin-bottom:1rem">
      <table class="adm__zywo-tab">
        <thead><tr><th>Sklep</th><th>Format</th><th>Cena</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($numPodglad['oferty'], 0, 12) as $o): ?>
        <tr>
          <td class="adm__strona"><?= lk_e($o['shop']) ?></td>
          <td class="adm__typ"><?= lk_e($o['format']) ?></td>
          <td class="adm__ile"><?= number_format((float) $o['price'], 2, ',', ' ') ?> zł</td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if (!$numZapisano): ?>
    <a class="obr__btn" style="text-decoration:none;display:inline-block"
       href="?panel=<?= $kluczP ?>&zakladka=numer&ksiazka=<?= rawurlencode($numSlug) ?>&oid=<?= lk_e($numOid) ?>&zapisz=1">
      Zapisz ten numer przy książce</a>
    <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>

  <?php if ($zakl === 'zapowiedzi'): ?>
  <?php
  /*
   * Zapowiedzi do poprawienia ręcznego.
   *
   * Tabela 'misses' ma tylko tytuł i autora z monitora księgarń —
   * bez okładki, bo tę dostarcza partner dopiero z pierwszą ofertą.
   * Tu można wskazać adres obrazka i poprawić zapis, gdy import
   * przekręcił nazwisko albo uciął tytuł.
   *
   * Przy każdej pozycji liczba osób czekających na powiadomienie —
   * to najlepszy wskaźnik, którą warto uzupełnić najpierw.
   */
  $zapLista = [];
  try {
      /*
       * Panel pokazuje tylko te, które NAPRAWDĘ czekają na oferty.
       * Wpis zostaje w tabeli po znalezieniu pierwszej oferty, więc bez
       * tego warunku widniałyby tu książki dawno obecne w katalogu.
       */
      $zapLista = $db->query("SELECT m.*,
                                     (SELECT COUNT(*) FROM alerty a
                                      WHERE a.slug = m.slug AND a.stan = 'potwierdzony')
                                     AS czeka
                              FROM misses m
                              WHERE m.title != '' AND m.source != ''
                                AND NOT EXISTS (
                                    SELECT 1 FROM books b
                                    WHERE b.priced = 1 AND b.offers > 0
                                      AND b.title_norm = lower(m.title)
                                )
                                AND NOT EXISTS (
                                    SELECT 1 FROM books b2
                                    WHERE b2.priced = 1 AND b2.offers > 0
                                      AND b2.slug = m.slug
                                )
                              ORDER BY czeka DESC, m.first_try DESC
                              LIMIT 200")->fetchAll();
  } catch (Throwable $e) { $zapLista = []; }
  ?>

  <div class="adm__blok">
    <h3>Zapowiedzi bez ofert</h3>
    <p class="adm__pusto" style="margin-bottom:1rem">
      Okładka nie przychodzi z monitora księgarń - wskaż adres obrazka,
      na przykład ze strony wydawcy. Kolumna „czeka” mówi, ile osób
      poprosiło o powiadomienie.
    </p>

    <?php if (!$zapLista): ?>
    <p class="adm__pusto">Brak zapowiedzi bez ofert.</p>
    <?php else: ?>

    <?php foreach ($zapLista as $z): ?>
    <div class="zapa">
      <div class="zapa__okl">
        <?php if (!empty($z['cover'])): ?>
        <img src="<?= lk_e($z['cover']) ?>" alt="">
        <?php else: ?>
        <span class="zapa__ph"><?= lk_e(lk_initial((string) $z['title'])) ?></span>
        <?php endif; ?>
      </div>

      <form class="zapa__form" method="post"
            action="?panel=<?= $kluczP ?>&zap_zapisz=1">
        <input type="hidden" name="id" value="<?= (int) $z['id'] ?>">

        <div class="zapa__gora">
          <span class="zapa__zrodlo"><?= lk_e($z['source']) ?></span>
          <?php if ((int) $z['czeka'] > 0): ?>
          <span class="zapa__czeka"><?= (int) $z['czeka'] ?> czeka</span>
          <?php endif; ?>
          <span class="zapa__data"><?= lk_e(mb_substr((string) $z['first_try'], 0, 10, 'UTF-8')) ?></span>
        </div>

        <input class="zapa__pole" type="text" name="title"
               value="<?= lk_e($z['title']) ?>" placeholder="tytuł">
        <input class="zapa__pole" type="text" name="author"
               value="<?= lk_e($z['author']) ?>" placeholder="autor">
        <input class="zapa__pole" type="url" name="cover"
               value="<?= lk_e($z['cover'] ?? '') ?>"
               placeholder="adres okładki (https://...)">

        <button class="zapa__btn" type="submit">Zapisz</button>
      </form>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($zakl === 'szukane'): ?>
  <?php
  /*
   * Czego ludzie szukają, a nie znajdują.
   *
   * Najcenniejsza informacja zwrotna z całego serwisu: każde takie
   * zapytanie to ktoś, kto chciał kupić książkę i odszedł z niczym.
   *
   * Sortujemy po liczbie powtórzeń — dziesięć osób szukających tego
   * samego tytułu to mocniejszy sygnał niż dziesięć różnych zapytań.
   */
  $szTab = [];
  $szIle = 0;
  try {
      $szTab = $db->query("SELECT * FROM szukane
                           ORDER BY alertow DESC, ile DESC, ostatni DESC
                           LIMIT 200")->fetchAll();
      $szIle = (int) $db->query('SELECT COUNT(*) FROM szukane')->fetchColumn();
  } catch (Throwable $e) { $szTab = []; }

  // Ile z tych zapytań ma już odpowiednik w katalogu — te można odhaczyć.
  $maWKatalogu = $db->prepare("SELECT slug FROM books
                               WHERE title_norm = ? AND priced = 1 LIMIT 1");
  ?>

  <div class="adm__blok">
    <h3>Czego szukają, a nie znajdują</h3>
    <p class="adm__pusto" style="margin-bottom:1rem">
      <?= $szIle ?> różnych zapytań bez wyniku. Kolumna „alerty” mówi,
      ile osób poprosiło o powiadomienie — to najmocniejszy sygnał,
      że warto tę książkę mieć.
    </p>

    <?php if (!$szTab): ?>
    <p class="adm__pusto">Na razie nic. Każde wyszukiwanie bez wyniku trafi tutaj.</p>
    <?php else: ?>
    <div class="adm__przewin">
      <table class="adm__zywo-tab">
        <thead>
          <tr><th>Szukane</th><th>Autor</th><th>Razy</th><th>Alerty</th>
              <th>Ostatnio</th><th>Jest już?</th></tr>
        </thead>
        <tbody>
        <?php foreach ($szTab as $sz): ?>
        <?php
          $maWKatalogu->execute([lk_title_norm((string) $sz['tytul'])]);
          $juzJest = $maWKatalogu->fetchColumn();
          $maWKatalogu->closeCursor();
        ?>
        <tr<?= (int) $sz['alertow'] > 0 ? ' class="adm__swiezy"' : '' ?>>
          <td class="adm__strona"><?= lk_e($sz['tytul']) ?></td>
          <td class="adm__strona"><?= lk_e($sz['autor']) ?></td>
          <td class="adm__ile"><?= (int) $sz['ile'] ?></td>
          <td class="adm__ile">
            <?= (int) $sz['alertow'] > 0 ? (int) $sz['alertow'] : '' ?>
          </td>
          <td class="adm__czas"><?= gmdate('m-d H:i', (int) $sz['ostatni']) ?></td>
          <td class="adm__typ">
            <?php if ($juzJest): ?>
            <a href="/ksiazka/<?= lk_e($juzJest) ?>" target="_blank" rel="noopener">jest</a>
            <?php else: ?>
            <span style="color:var(--muted)">nie ma</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="adm__pusto" style="margin-top:.8rem">
      Zielone tło: ktoś poprosił o powiadomienie.
    </p>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($zakl === 'skroty'): ?>
  <?php
  /*
   * Skróty adresów.
   *
   * Długi odnośnik partnerski z parametrami wygląda podejrzanie
   * i nie da się go podyktować w filmiku. "lowcaksiazek.pl/empik"
   * da się.
   */
  $skTab = [];
  try {
      $skTab = $db->query('SELECT * FROM skroty
                           ORDER BY klikniec DESC, utworzony DESC
                           LIMIT 200')->fetchAll();
  } catch (Throwable $e) { $skTab = []; }

  $bazaSk = rtrim((string) ($cfg['base_url'] ?? 'https://lowcaksiazek.pl'), '/');
  ?>

  <div class="adm__blok">
    <h3>Nowy skrót</h3>

    <form method="post" action="?panel=<?= $kluczP ?>&skrot_zapisz=1">
      <label class="okl__etykieta">Nazwa skrótu</label>
      <div style="display:flex;align-items:center;gap:.3rem;margin-bottom:.5rem">
        <span style="font:400 .84rem var(--mono);color:var(--muted)">lowcaksiazek.pl/</span>
        <input type="text" name="slug" class="obr__pole" style="max-width:14rem"
               placeholder="empik" required>
      </div>

      <label class="okl__etykieta">Dokąd prowadzi</label>
      <input type="url" name="cel" class="obr__pole" required
             placeholder="https://go.buybox.click/..." style="margin-bottom:.5rem">

      <label class="okl__etykieta">Opis — dla Ciebie, do czego to</label>
      <input type="text" name="opis" class="obr__pole"
             placeholder="np. partnerski Empik, do filmików" style="margin-bottom:.6rem">

      <button type="submit" class="obr__szukaj">Zapisz skrót</button>
    </form>

    <p class="adm__pusto" style="margin-top:.9rem;font-size:.78rem">
      Nazwy zajęte przez strony serwisu (promocje, autorzy, zapowiedzi
      i podobne) są odrzucane. Ponowny zapis tej samej nazwy zmienia cel.
    </p>
  </div>

  <div class="adm__blok">
    <h3>Twoje skróty</h3>

    <?php if (!$skTab): ?>
    <p class="adm__pusto">Jeszcze żadnego nie ma.</p>
    <?php else: ?>
    <div class="adm__przewin">
      <table class="adm__zywo-tab">
        <thead>
          <tr><th>Skrót</th><th>Prowadzi do</th><th>Opis</th>
              <th>Kliknięć</th><th>Ostatnio</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($skTab as $sk): ?>
        <tr>
          <td class="adm__strona">
            <a href="<?= lk_e($bazaSk . '/' . $sk['slug']) ?>"
               target="_blank" rel="noopener nofollow">/<?= lk_e($sk['slug']) ?></a>
          </td>
          <td class="adm__strona" style="max-width:22rem">
            <span style="font-size:.76rem;color:var(--muted);word-break:break-all">
              <?= lk_e(mb_substr((string) $sk['cel'], 0, 60, 'UTF-8')) ?><?=
                mb_strlen((string) $sk['cel'], 'UTF-8') > 60 ? '…' : '' ?>
            </span>
          </td>
          <td class="adm__typ"><?= lk_e($sk['opis']) ?></td>
          <td class="adm__ile"><?= (int) $sk['klikniec'] ?></td>
          <td class="adm__czas">
            <?= (int) $sk['ostatnie'] > 0 ? gmdate('m-d H:i', (int) $sk['ostatnie']) : '-' ?>
          </td>
          <td>
            <a href="?panel=<?= $kluczP ?>&skrot_usun=<?= rawurlencode((string) $sk['slug']) ?>"
               onclick="return confirm('Usunąć skrót /<?= lk_e($sk['slug']) ?>?')"
               title="Usuń" style="font-size:.76rem;color:var(--muted)">✕</a>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($zakl === 'alerty'): ?>
  <?php
  /*
   * Alerty cenowe — kto na co czeka.
   *
   * Najważniejsza liczba w tym panelu: ile osób zostawiło adres.
   * To jedyna miara mówiąca, czy ktoś zamierza tu wrócić.
   */
  $alTab = [];
  $alPodsum = ['nowe' => 0, 'potwierdzone' => 0, 'wyslane' => 0, 'osob' => 0];

  try {
      $alTab = $db->query("SELECT a.*, b.title, b.author,
                                  (SELECT p.min_price FROM prices p
                                   WHERE p.book_id = a.book_id AND p.format = a.format
                                   ORDER BY p.day DESC LIMIT 1) AS cena_teraz
                           FROM alerty a
                           LEFT JOIN books b ON b.id = a.book_id
                           ORDER BY a.utworzony DESC LIMIT 200")->fetchAll();

      foreach ($alTab as $a) {
          if ((int) $a['wyslany'] > 0)                  { $alPodsum['wyslane']++; }
          elseif ((string) $a['stan'] === 'potwierdzony') { $alPodsum['potwierdzone']++; }
          else                                          { $alPodsum['nowe']++; }
      }

      $alPodsum['osob'] = (int) $db->query('SELECT COUNT(DISTINCT email) FROM alerty')
                                   ->fetchColumn();
  } catch (Throwable $e) {
      $alTab = [];
  }
  ?>

  <?php
  /* Komunikat po poprawieniu adresu albo ponownej wysyłce. */
  $komA = '';
  if (isset($_GET['ok'])) {
      $komA = [
          'mail'     => 'Adres poprawiony. Wyślij teraz wiadomość potwierdzającą.',
          'wyslano'  => 'Wiadomość potwierdzająca wysłana ponownie.',
          'nieudane' => 'Nie udało się wysłać — sprawdź ustawienia poczty.',
          'brak'     => 'Nie znalazłem takiego alertu.',
      ][(string) $_GET['ok']] ?? '';
  }
  if (isset($_GET['blad'])) {
      $komA = [
          'zly_adres' => 'To nie wygląda na poprawny adres e-mail.',
          'zajety'    => 'Ten adres ma już alert na tę samą książkę i format.',
      ][(string) $_GET['blad']] ?? '';
  }
  ?>
  <?php if ($komA !== ''): ?>
  <p class="zgl__dziekujemy"><?= lk_e($komA) ?></p>
  <?php endif; ?>

  <div class="adm__kafle">
    <div class="adm__kafel">
      <span class="adm__ile2"><?= $alPodsum['osob'] ?></span>
      <span class="adm__opis">osób zostawiło adres</span>
    </div>
    <div class="adm__kafel">
      <span class="adm__ile2"><?= $alPodsum['potwierdzone'] ?></span>
      <span class="adm__opis">alertów czeka</span>
    </div>
    <div class="adm__kafel">
      <span class="adm__ile2"><?= $alPodsum['nowe'] ?></span>
      <span class="adm__opis">niepotwierdzonych</span>
    </div>
    <div class="adm__kafel">
      <span class="adm__ile2"><?= $alPodsum['wyslane'] ?></span>
      <span class="adm__opis">powiadomień wysłano</span>
    </div>
  </div>

  <div class="adm__blok">
    <h3>Kto na co czeka</h3>
    <?php if (!$alTab): ?>
    <p class="adm__pusto">Nikt jeszcze nie ustawił alertu.</p>
    <?php else: ?>
    <div class="adm__przewin">
      <table class="adm__zywo-tab">
        <thead>
          <tr><th>Kiedy</th><th>Adres</th><th>Książka</th><th>Format</th>
              <th>Próg</th><th>Teraz</th><th>Stan</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($alTab as $a): ?>
        <?php
          $wyslany = (int) $a['wyslany'] > 0;
          $potw    = (string) $a['stan'] === 'potwierdzony';
          $cenaT   = $a['cena_teraz'] !== null ? (float) $a['cena_teraz'] : null;
          $blisko  = $cenaT !== null && $cenaT > 0
                     && $cenaT <= (float) $a['prog'] * 1.15 && !$wyslany;
        ?>
        <tr<?= $blisko ? ' class="adm__swiezy"' : '' ?>>
          <td class="adm__czas"><?= gmdate('m-d H:i', (int) $a['utworzony']) ?></td>
          <td class="adm__strona">
            <?php
            /*
             * Adres do poprawienia na miejscu.
             *
             * Literówka w adresie oznacza, że potwierdzenie nigdy nie
             * dotarło, a alert zostaje martwy. Zapis nadaje nowy klucz,
             * więc stary odnośnik przestaje działać.
             */
            ?>
            <form method="post" class="alm"
                  action="?panel=<?= $kluczP ?>&alert_mail=1">
              <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
              <input type="email" name="email" class="alm__pole"
                     value="<?= lk_e($a['email']) ?>" required>
              <button type="submit" class="alm__ok" title="Zapisz adres">✓</button>
            </form>
          </td>
          <td class="adm__strona">
            <?php if (!empty($a['title'])): ?>
            <a href="/ksiazka/<?= lk_e($a['slug']) ?>" target="_blank" rel="noopener"
               ><?= lk_e(mb_substr((string) $a['title'], 0, 34, 'UTF-8')) ?></a>
            <?php else: ?>
            <span style="color:var(--muted)">(usunięta)</span>
            <?php endif; ?>
          </td>
          <td class="adm__typ"><?= lk_e(lk_format_nazwa((string) $a['format'])) ?></td>
          <td class="adm__ile"><?= number_format((float) $a['prog'], 2, ',', ' ') ?></td>
          <td class="adm__ile">
            <?= $cenaT !== null ? number_format($cenaT, 2, ',', ' ') : '-' ?>
          </td>
          <td class="adm__typ">
            <?php if ($wyslany): ?>
            wysłany
            <?php elseif ($potw): ?>
            czeka
            <?php else: ?>
            <span style="color:var(--ochre)">bez potwierdzenia</span>
            <?php endif; ?>
          </td>
          <td class="alm__akcje">
            <?php if (!$wyslany): ?>
            <a href="?panel=<?= $kluczP ?>&alert_ponow=<?= (int) $a['id'] ?>"
               title="Wyślij potwierdzenie ponownie" class="alm__ponow">wyślij</a>
            <?php endif; ?>
            <a href="?panel=<?= $kluczP ?>&alert_usun=<?= (int) $a['id'] ?>"
               onclick="return confirm('Usunąć ten alert?')"
               title="Usuń" class="alm__usun">✕</a>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="adm__pusto" style="margin-top:.8rem">
      Zielone tło: cena zbliżyła się do progu na mniej niż 15%.
    </p>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($zakl === 'zgloszenia'): ?>
  <div class="adm__blok">
    <h3>Zgłoszenia od użytkowników</h3>
    <p class="adm__pusto" style="margin-bottom:.8rem">
      Tego nie da się wykryć maszynowo - dostajemy gotowe adresy
      przekierowań i nie widzimy, dokąd prowadzą.
    </p>
    <?php
    $zgl = lk_zgloszenia_lista($db, '', 150);
    $zalatwionych = 0;
    foreach ($zgl as $z) {
        if ((string) $z['stan'] === 'zalatwione') { $zalatwionych++; }
    }
    ?>
    <?php if ($zalatwionych): ?>
    <p style="text-align:right;margin:-.4rem 0 .8rem">
      <a href="?panel=<?= $kluczP ?>&zgl_wyczysc=1"
         onclick="return confirm('Usunąć <?= $zalatwionych ?> załatwionych zgłoszeń?')"
         style="font-size:.78rem;color:var(--muted)">usuń załatwione (<?= $zalatwionych ?>)</a>
    </p>
    <?php endif; ?>
    <?php if (!$zgl): ?>
    <p class="adm__pusto">Brak zgłoszeń.</p>
    <?php else: ?>
    <div class="adm__przewin">
      <table class="adm__zywo-tab">
        <thead><tr><th>Kiedy</th><th>Książka</th><th>Problem</th><th>Opis</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($zgl as $z): ?>
        <?php $nowe = (string) $z['stan'] === 'nowe'; ?>
        <tr<?= $nowe ? ' class="adm__swiezy"' : '' ?>>
          <td class="adm__czas"><?= gmdate('m-d H:i', (int) $z['ts']) ?></td>
          <td class="adm__strona">
            <a href="/ksiazka/<?= lk_e($z['slug']) ?>" target="_blank"
               rel="noopener"><?= lk_e(mb_substr((string) $z['tytul'], 0, 40, 'UTF-8')) ?></a>
          </td>
          <td class="adm__typ"><?= lk_e($z['rodzaj']) ?></td>
          <td style="white-space:normal;max-width:260px">
            <?= lk_e(mb_substr((string) $z['opis'], 0, 120, 'UTF-8')) ?: '-' ?>
          </td>
          <td style="white-space:nowrap">
            <?php if ($nowe): ?>
            <a href="?panel=<?= $kluczP ?>&zalatwione=<?= (int) $z['id'] ?>"
               style="font-size:.76rem">załatwione</a>
            <?php else: ?>
            <span style="color:var(--muted);font-size:.76rem">ok</span>
            <?php endif; ?>
            <a href="?panel=<?= $kluczP ?>&zgl_usun=<?= (int) $z['id'] ?>"
               onclick="return confirm('Usunąć to zgłoszenie?')"
               title="Usuń" aria-label="Usuń zgłoszenie"
               style="font-size:.76rem;color:var(--muted);margin-left:.6rem">✕</a>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($zakl === 'zywo'): ?>
  <?php
  $teraz5   = lk_zywo_ilu($db, 300);
  $teraz15  = lk_zywo_ilu($db, 900);
  $ktoTeraz = lk_zywo_teraz($db, 900);
  ?>
  <div class="adm__kafle">
    <div class="adm__kafel adm__kafel--zywo">
      <b><span class="adm__kropka"></span><?= $teraz5 ?></b><span>na stronie teraz</span>
    </div>
    <div class="adm__kafel"><b><?= $teraz15 ?></b><span>w ostatnich 15 minutach</span></div>
    <div class="adm__kafel"><b><?= lk_stat_suma_dnia($db, 'odslony') ?></b><span>odsłon dzisiaj</span></div>
    <div class="adm__kafel"><b><?= lk_stat_suma_dnia($db, 'klikniecia') ?></b><span>kliknięć dzisiaj</span></div>
  </div>

  <div class="adm__blok">
    <h3>Kto jest teraz na stronie</h3>
    <?php if (!$ktoTeraz): ?>
    <p class="adm__pusto">Nikogo w ostatnich 15 minutach. Odświeży się samo.</p>
    <?php else: ?>
    <div class="adm__przewin">
      <table class="adm__zywo-tab">
        <thead>
          <tr><th>Kiedy</th><th>Strona</th><th>Typ</th><th>Skąd</th><th>Kraj</th><th>Urządzenie</th></tr>
        </thead>
        <tbody>
        <?php foreach ($ktoTeraz as $z): ?>
        <?php
          $sek = max(0, time() - (int) $z['ts']);
          $kiedy = $sek < 60 ? $sek . ' s' : intdiv($sek, 60) . ' min';
          $swiezy = $sek < 60;
        ?>
        <tr<?= $swiezy ? ' class="adm__swiezy"' : '' ?>>
          <td class="adm__czas"><?= $kiedy ?></td>
          <td class="adm__strona"><?= lk_e($z['strona'] !== '' ? $z['strona'] : '-') ?></td>
          <td class="adm__typ"><?= lk_e($z['rodzaj']) ?></td>
          <td><?= lk_e($z['zrodlo']) ?></td>
          <td class="adm__kraj"><?= lk_e($z['kraj']) ?></td>
          <td><?= lk_e($z['urzadzenie']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <p class="adm__max">Odświeża się samo co 15 sekund. Wpisy znikają po 15 minutach.</p>
  <?php endif; ?>
</div>
<?php if ($zakl === 'zywo'): ?>
<script>
/* Odświeżanie tylko na zakładce "Na żywo" - statystyki ogólne zmieniają
   się wolno i przeładowywanie ich co 15 sekund nie miałoby sensu.
   location.reload() zachowuje adres, więc zakładka zostaje. */
setTimeout(function () { location.reload(); }, 15000);
</script>
<?php endif; ?>

<?php if ($zakl === 'obrazek' && $obr): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script>
/* Składanie obrazka w przeglądarce.
   Dzięki temu wygląda dokładnie tak jak podgląd, a serwer nie musi
   rysować cieni ani radzić sobie z polskimi znakami w bibliotekach. */
(function () {
  'use strict';
  var plotno = document.getElementById('obrPlotno');
  var info   = document.getElementById('obrInfo');
  if (!plotno) { return; }

  var nazwa = <?= json_encode($obrSlug . '-fb.png', JSON_UNESCAPED_UNICODE) ?>;

  document.getElementById('obrPlikBtn').addEventListener('click', function () {
    document.getElementById('obrPlik').click();
  });

  document.getElementById('obrPlik').addEventListener('change', function (e) {
    var f = e.target.files[0];
    if (!f) { return; }
    var r = new FileReader();
    r.onload = function () {
      document.getElementById('obrOkl').innerHTML = '<img src="' + r.result + '" alt="">';
      info.textContent = 'okładka wklejona';
    };
    r.readAsDataURL(f);
  });

  /* Kopiowanie treści posta do schowka. */
  document.querySelectorAll('.txt__kop').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = b.getAttribute('data-tekst') || '';
      var gotowe = function () {
        var stary = b.textContent;
        b.textContent = 'skopiowano';
        setTimeout(function () { b.textContent = stary; }, 1400);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(t).then(gotowe);
      } else {
        var p = document.createElement('textarea');
        p.value = t; document.body.appendChild(p); p.select();
        try { document.execCommand('copy'); gotowe(); } catch (e) {}
        document.body.removeChild(p);
      }
    });
  });

  document.getElementById('obrPobierz').addEventListener('click', function () {
    info.textContent = 'składam…';
    html2canvas(plotno, {
      width: 1200, height: 630, scale: 1,
      backgroundColor: null, useCORS: true, logging: false
    }).then(function (c) {
      var a = document.createElement('a');
      a.download = nazwa;
      a.href = c.toDataURL('image/png');
      a.click();
      info.textContent = 'pobrano';
    }).catch(function (err) {
      info.textContent = 'nie udało się - spróbuj wkleić okładkę z dysku';
      console.error(err);
    });
  });
})();
</script>
<?php endif; ?>
</body></html><?php
    exit;
}

/* ===================== mapa strony ===================== */

if (isset($_GET['sitemap'])) {
    header('Content-Type: application/xml; charset=utf-8');

    // Ciąg zamykający blok PHP rozbity na kawałki — zapisany w całości
    // kończyłby tu kod PHP, a reszta pliku poszłaby do przeglądarki
    // jako tekst. Klasyczna pułapka przy generowaniu XML z PHP.
    $XML = '<' . '?xml version="1.0" encoding="UTF-8"?' . '>';

    $czesc = (string) ($_GET['sitemap'] ?? '1');
    /*
     * 20 000 zamiast 40 000.
     *
     * Limit Google to 50 tys. adresów i 50 MB, więc technicznie zmieściłoby
     * się więcej. Ale mniejsze pliki generują się szybciej i mniejsze jest
     * ryzyko, że hosting przerwie odpowiedź w połowie — a wtedy Google
     * widzi uszkodzony plik i zgłasza "nie udało się pobrać".
     */
    $NA_PLIK = 20000;

    /*
     * Bez wskazanej części — plik nadrzędny wskazujący pozostałe.
     *
     * Google odrzuca mapy powyżej 50 tys. adresów, a katalog ma ich
     * ponad 136 tys. Dzielimy więc na części i podajemy ich spis.
     */
    if ($czesc === '1' || $czesc === 'index') {
        $ileKsiazek = $db ? (int) $db->query('SELECT COUNT(*) FROM books
                              WHERE offers > 0 AND indexable = 1')->fetchColumn() : 0;
        $czesciKsiazek = max(1, (int) ceil($ileKsiazek / $NA_PLIK));

        echo $XML . "\n";
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        echo "  <sitemap><loc>{$base}sitemap-strony.xml</loc></sitemap>\n";
        for ($n = 1; $n <= $czesciKsiazek; $n++) {
            echo "  <sitemap><loc>{$base}sitemap-ksiazki-{$n}.xml</loc></sitemap>\n";
        }
        echo '</sitemapindex>' . "\n";
        exit;
    }

    echo $XML . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    /* --- część "strony": główna, kategorie, autorzy --- */
    if ($czesc === 'strony') {
        echo "  <url><loc>{$base}</loc><changefreq>daily</changefreq><priority>1.0</priority></url>\n";

        if ($db) {
            echo "  <url><loc>{$base}autorzy</loc><changefreq>weekly</changefreq><priority>0.8</priority></url>\n";
            foreach (lk_autorzy_litery($db) as $l) {
                $stronL = max(1, (int) ceil($l['ile'] / 300));
                for ($n = 1; $n <= min(50, $stronL); $n++) {
                    echo '  <url><loc>' . $base . 'autorzy/' . lk_e(mb_strtolower($l['litera'], 'UTF-8'))
                       . ($n > 1 ? '?strona=' . $n : '')
                       . '</loc><changefreq>weekly</changefreq><priority>0.6</priority></url>' . "\n";
                }
            }
            foreach ($db->query('SELECT slug FROM autorzy WHERE ksiazek >= 2
                                 ORDER BY ksiazek DESC LIMIT 20000') as $a) {
                echo '  <url><loc>' . $base . 'autor/' . lk_e($a['slug'])
                   . '</loc><changefreq>weekly</changefreq><priority>0.6</priority></url>' . "\n";
            }

            /*
             * Promocje: treść zmienia się codziennie i odpowiada
             * na konkretne zapytanie, więc wysoki priorytet.
             */
            echo "  <url><loc>{$base}promocje</loc><changefreq>daily</changefreq><priority>0.9</priority></url>\n";
            echo "  <url><loc>{$base}zapowiedzi</loc><changefreq>daily</changefreq><priority>0.8</priority></url>\n";
            echo "  <url><loc>{$base}jak-to-dziala</loc><changefreq>monthly</changefreq><priority>0.5</priority></url>\n";
            echo "  <url><loc>{$base}bestsellery</loc><changefreq>daily</changefreq><priority>0.9</priority></url>\n";
            echo "  <url><loc>{$base}nowosci</loc><changefreq>daily</changefreq><priority>0.9</priority></url>\n";
            foreach (['papier', 'ebooki', 'audiobooki'] as $fs) {
                echo '  <url><loc>' . $base . 'format/' . $fs
                   . '</loc><changefreq>daily</changefreq><priority>0.8</priority></url>' . "\n";
            }

            echo "  <url><loc>{$base}wydawnictwa</loc><changefreq>weekly</changefreq><priority>0.7</priority></url>\n";
            foreach (lk_wydawnictwa_litery($db) as $l) {
                echo '  <url><loc>' . $base . 'wydawnictwa/' . lk_e(mb_strtolower($l['litera'], 'UTF-8'))
                   . '</loc><changefreq>weekly</changefreq><priority>0.5</priority></url>' . "\n";
            }
            foreach ($db->query('SELECT slug FROM wydawnictwa WHERE ksiazek >= 3
                                 ORDER BY ksiazek DESC LIMIT 4000') as $wd) {
                echo '  <url><loc>' . $base . 'wydawnictwo/' . lk_e($wd['slug'])
                   . '</loc><changefreq>weekly</changefreq><priority>0.6</priority></url>' . "\n";
            }

            echo "  <url><loc>{$base}kategorie</loc><changefreq>weekly</changefreq></url>\n";
            $maxStron = 20;
            foreach (lk_kat_dzialy($db) as $d) {
                $ileD = lk_kat_licznik($db, $d['nazwa']);
                $stronD = min($maxStron, max(1, (int) ceil($ileD / 60)));
                for ($n = 1; $n <= $stronD; $n++) {
                    echo '  <url><loc>' . $base . 'kategoria/' . lk_e($d['slug'])
                       . ($n > 1 ? '?strona=' . $n : '')
                       . '</loc><changefreq>daily</changefreq><priority>'
                       . ($n === 1 ? '0.8' : '0.5') . '</priority></url>' . "\n";
                }
                foreach ($d['pod'] as $pk) {
                    $ileP = lk_kat_licznik($db, $d['nazwa'], $pk['nazwa']);
                    $stronP = min($maxStron, max(1, (int) ceil($ileP / 60)));
                    for ($n = 1; $n <= $stronP; $n++) {
                        echo '  <url><loc>' . $base . 'kategoria/' . lk_e($d['slug']) . '/' . lk_e($pk['slug'])
                           . ($n > 1 ? '?strona=' . $n : '')
                           . '</loc><changefreq>daily</changefreq><priority>'
                           . ($n === 1 ? '0.7' : '0.4') . '</priority></url>' . "\n";
                    }
                }
            }
        }

        echo '</urlset>' . "\n";
        exit;
    }

    /* --- części z książkami --- */
    if (preg_match('~^ksiazki-(\d+)$~', $czesc, $mCz) && $db) {
        /*
         * Mapy z książkami mają po 40 tys. adresów, czyli ~5,4 MB.
         * Bez tych ustawień generowanie potrafi przerwać się w połowie:
         * skrypt wpada w limit czasu albo bufor wyjścia przepełnia się
         * przy dużej odpowiedzi. Google widzi wtedy uciętą odpowiedź
         * i zgłasza "nie udało się pobrać".
         */
        @set_time_limit(120);
        @ini_set('memory_limit', '256M');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        $nr = max(1, (int) $mCz[1]);
        $od = ($nr - 1) * $NA_PLIK;

        $st = $db->prepare('SELECT slug, checked_at FROM books
                            WHERE offers > 0 AND indexable = 1
                            ORDER BY id LIMIT ? OFFSET ?');
        $st->execute([$NA_PLIK, $od]);

        // Wiersz po wierszu zamiast fetchAll — 40 tys. rekordów naraz
        // w pamięci to zbędne obciążenie, a przy wolniejszym hostingu
        // może przekroczyć limit.
        while ($b = $st->fetch()) {
            $lm = $b['checked_at'] ? substr((string) $b['checked_at'], 0, 10) : gmdate('Y-m-d');
            echo '  <url><loc>' . $base . 'ksiazka/' . lk_e($b['slug'])
               . '</loc><lastmod>' . $lm . '</lastmod>'
               . '<changefreq>weekly</changefreq></url>' . "\n";
        }
    }

    echo '</urlset>' . "\n";
    exit;
}

/* ===================== routing strony ===================== */

// Rozpoznane ceny planów — potrzebne już przy wyznaczaniu najtańszej oferty.
$plany = $db ? lk_plany($db, $cfg) : [];

$katStrona = max(1, min(500, (int) ($_GET['strona'] ?? 1)));
$katDzial = isset($_GET['kat'])  ? trim((string) $_GET['kat'])  : '';
$katPod   = isset($_GET['podkat']) ? trim((string) $_GET['podkat']) : '';
$slug = isset($_GET['ksiazka']) ? trim((string) $_GET['ksiazka']) : '';
$diagN = null;
$q    = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$a    = isset($_GET['a']) ? trim((string) $_GET['a']) : '';

$r      = null;
$rekord = null;
$hist   = [];
$tryb   = 'start';

if ($katDzial !== '' && $db) {
    // Strona kategorii — most między stroną główną a książkami.
    $kat = lk_kat_znajdz($db, $katDzial, $katPod);
    if (!$kat) {
        http_response_code(404);
        $tryb = 'brak_kategorii';
    } else {
        $tryb = 'kategoria';
        lk_stat_odslona($db, $cfg, 'kategoria', $katDzial . ($katPod !== '' ? '/' . $katPod : ''));
        lk_zywo_zapisz($db, $cfg, 'kategoria', $katDzial . ($katPod !== '' ? ' / ' . $katPod : ''));
        lk_dziennik($db, $cfg, 'odslona', ['strona' => 'kategoria/' . $katDzial . ($katPod !== '' ? '/' . $katPod : '')]);
        $katNazwa = $kat['pod'] ? $kat['pod']['nazwa'] : $kat['dzial']['nazwa'];
        $katIle   = lk_kat_licznik($db, $kat['dzial']['nazwa'],
                                   $kat['pod'] ? $kat['pod']['nazwa'] : '');
        $naStrone   = 60;
        $katStron   = max(1, (int) ceil($katIle / $naStrone));
        $katStrona  = min($katStrona, $katStron);
        // Sortowanie z adresu — nazwa sprawdzana z listy, nie brana wprost.
        $katSort = lk_sortowanie_wybierz((string) ($_GET['sort'] ?? ''));

        $katKsiazki = lk_kat_ksiazki($db, $kat['dzial']['nazwa'],
                                     $kat['pod'] ? $kat['pod']['nazwa'] : '',
                                     $naStrone, ($katStrona - 1) * $naStrone,
                                     $katSort);
    }
} elseif (isset($_GET['jak-to-dziala'])) {
    $tryb = 'ojak';

} elseif (isset($_GET['zapowiedzi']) && $db) {
    $tryb = 'zapowiedzi';
    $zapNaStrone = 60;
    $zapStrona = max(1, (int) ($_GET['strona'] ?? 1));
    $zapIle = lk_zapowiedzi_ile($db);
    $zapStron = max(1, (int) ceil($zapIle / $zapNaStrone));
    $zapowiedzi = lk_zapowiedzi($db, $zapNaStrone, ($zapStrona - 1) * $zapNaStrone);

} elseif (isset($_GET['promocje']) && $db) {
    $tryb = 'promocje';
    $promoStrona = max(1, min(100, (int) ($_GET['strona'] ?? 1)));
    $promoNaStrone = 60;
    /*
     * Filtry z adresu. Nazwa 'fmt', nie 'format' — ta druga jest już
     * zajęta przez strony /format/papier i kolizja mieszałaby routing.
     */
    $promoFmt = (string) ($_GET['fmt'] ?? '');
    /*
     * Nazwa 'dzial', nie 'kat' — ta druga jest zajęta przez strony
     * kategorii (/kategoria/x → index.php?kat=x). Przy kolizji routing
     * wybierał kategorię zamiast promocji i strona wychodziła pusta.
     */
    $promoKat = trim((string) ($_GET['dzial'] ?? ''));

    $promoRozklad = lk_promo_rozklad($db, $promoFmt, $promoKat);
    $promoIle = lk_promo_ile($db, $promoFmt, $promoKat);
    $promoStron = max(1, (int) ceil($promoIle / $promoNaStrone));
    $promoStrona = min($promoStrona, $promoStron);
    $promocje = lk_promo_lista($db, $promoNaStrone,
                               ($promoStrona - 1) * $promoNaStrone,
                               $promoFmt, $promoKat);
} elseif (isset($_GET['format']) && $db) {
    $fmtNazwy = ['papier' => 'paper', 'ebooki' => 'ebook', 'audiobooki' => 'audiobook'];
    $fmtSlug = trim((string) $_GET['format']);
    if (!isset($fmtNazwy[$fmtSlug])) {
        http_response_code(404);
        $tryb = 'brak_autora';
    } else {
        $tryb = 'format';
        $fmt = $fmtNazwy[$fmtSlug];
        $fmtStrona = max(1, min(500, (int) ($_GET['strona'] ?? 1)));
        $fmtIle = lk_format_ile($db, $fmt);
        $fmtStron = max(1, (int) ceil($fmtIle / 60));
        $fmtStrona = min($fmtStrona, $fmtStron);
        $fmtKsiazki = lk_ksiazki_format($db, $fmt, 60, ($fmtStrona - 1) * 60);
        lk_stat_odslona($db, $cfg, 'format', $fmtSlug);
        lk_dziennik($db, $cfg, 'odslona', ['strona' => 'format/' . $fmtSlug]);
    }
} elseif (isset($_GET['nowosci']) && $db) {
    $tryb = 'nowosci';
    $nowStrona = max(1, min(500, (int) ($_GET['strona'] ?? 1)));
    $nowIle = lk_nowosci_ile($db);
    $nowStron = max(1, (int) ceil($nowIle / 60));
    $nowStrona = min($nowStrona, $nowStron);
    $nowKsiazki = lk_ksiazki_nowosci($db, 60, ($nowStrona - 1) * 60);
    lk_stat_odslona($db, $cfg, 'nowosci');
    lk_dziennik($db, $cfg, 'odslona', ['strona' => 'nowosci']);
} elseif (isset($_GET['bestsellery']) && $db) {
    $tryb = 'bestsellery';
    $bestStrona = max(1, min(500, (int) ($_GET['strona'] ?? 1)));
    $bestIle = lk_bestsellery_ile($db);
    $bestStron = max(1, (int) ceil($bestIle / 60));
    $bestStrona = min($bestStrona, $bestStron);
    $bestKsiazki = lk_ksiazki_bestsellery($db, 60, ($bestStrona - 1) * 60);
    lk_stat_odslona($db, $cfg, 'bestsellery');
    lk_dziennik($db, $cfg, 'odslona', ['strona' => 'bestsellery']);
} elseif (isset($_GET['wydawnictwo']) && $db) {
    $wydSlug = trim((string) $_GET['wydawnictwo']);
    $wyd = lk_wyd_po_slug($db, $wydSlug);
    if (!$wyd) {
        http_response_code(404);
        $tryb = 'brak_autora';
    } else {
        $tryb = 'wydawnictwo';
        $wydStrona = max(1, min(200, (int) ($_GET['strona'] ?? 1)));
        $wydNaStrone = 60;
        // Liczba z katalogu, nie z indeksu — indeks liczy wszystkie
        // pozycje wydawnictwa, a strona pokazuje tylko indeksowalne.
        $wydIle = lk_wyd_ile($db, (string) $wyd['klucz']);
        $wydStron = max(1, (int) ceil($wydIle / $wydNaStrone));
        $wydStrona = min($wydStrona, $wydStron);
        $wydKsiazki = lk_wyd_ksiazki($db, (string) $wyd['klucz'],
                                     $wydNaStrone, ($wydStrona - 1) * $wydNaStrone);
        lk_stat_odslona($db, $cfg, 'wydawnictwo', $wydSlug);
        lk_zywo_zapisz($db, $cfg, 'wydawnictwo', (string) $wyd['nazwa']);
        lk_dziennik($db, $cfg, 'odslona', ['strona' => 'wydawnictwo/' . $wydSlug]);
    }
} elseif (isset($_GET['wydawnictwa']) && $db) {
    $tryb = 'wydawnictwa';
    $wydLitery = lk_wydawnictwa_litery($db);
    $wydLitera = mb_strtoupper(trim((string) $_GET['wydawnictwa']), 'UTF-8');
    $wydLStrona = max(1, min(200, (int) ($_GET['strona'] ?? 1)));

    if ($wydLitera === '' || $wydLitera === '1') {
        $wydLitera = '';
        $wydLista = $db->query('SELECT * FROM wydawnictwa ORDER BY ksiazek DESC LIMIT 200')->fetchAll();
        $wydLStron = 1;
    } else {
        $ileW = 0;
        foreach ($wydLitery as $l) {
            if ($l['litera'] === $wydLitera) { $ileW = (int) $l['ile']; }
        }
        $wydLStron = max(1, (int) ceil($ileW / 300));
        $wydLStrona = min($wydLStrona, $wydLStron);
        $wydLista = lk_wydawnictwa_litera($db, $wydLitera, 300, ($wydLStrona - 1) * 300);
    }
    lk_stat_odslona($db, $cfg, 'wydawnictwa');
    lk_dziennik($db, $cfg, 'odslona', ['strona' => 'wydawnictwa']);
} elseif (isset($_GET['autor']) && $db) {
    $autSlug = trim((string) $_GET['autor']);
    $autor = lk_autor_po_slug($db, $autSlug);
    if (!$autor) {
        http_response_code(404);
        $tryb = 'brak_autora';
    } else {
        $tryb = 'autor';
        lk_stat_odslona($db, $cfg, 'autor', $autSlug);
        lk_zywo_zapisz($db, $cfg, 'autor', $autSlug);
        lk_dziennik($db, $cfg, 'odslona', ['strona' => 'autor/' . $autSlug]);
        $autStrona = max(1, min(200, (int) ($_GET['strona'] ?? 1)));
        $autNaStrone = 60;
        $autStron = max(1, (int) ceil($autor['ksiazek'] / $autNaStrone));
        $autStrona = min($autStrona, $autStron);
        $autKsiazki = lk_autor_ksiazki($db, (string) $autor['klucz'],
                                       $autNaStrone, ($autStrona - 1) * $autNaStrone);
    }
} elseif (isset($_GET['autorzy']) && $db) {
    $tryb = 'autorzy';
        lk_stat_odslona($db, $cfg, 'autorzy');
        lk_zywo_zapisz($db, $cfg, 'autorzy');
        lk_dziennik($db, $cfg, 'odslona', ['strona' => 'autorzy']);
    $litery = lk_autorzy_litery($db);
    $litera = mb_strtoupper(trim((string) $_GET['autorzy']), 'UTF-8');

    $litStrona = max(1, min(500, (int) ($_GET['strona'] ?? 1)));
    $litNaStrone = 300;
    $litStron = 1;

    /*
     * Szukanie autora po nazwisku.
     *
     * Przy 51 tys. autorów przeglądanie po literach jest niewygodne,
     * a wyszukiwarka książek wymaga tytułu — samo nazwisko nie miało
     * gdzie trafić.
     *
     * Jedno trafienie przenosi wprost na stronę autora, kilka pokazuje
     * listę do wyboru.
     */
    $szukAut = trim((string) ($_GET['kto'] ?? ''));
    $wynikiAut = null;

    if ($szukAut !== '') {
        $wynikiAut = lk_autorzy_szukaj($db, $szukAut, 60);

        if (count($wynikiAut) === 1) {
            header('Location: /autor/' . rawurlencode((string) $wynikiAut[0]['slug']), true, 302);
            exit;
        }
        $autLista = $wynikiAut;
        $litera = '';
    } elseif ($litera === '' || $litera === '1') {
        // Bez wskazanej litery pokazujemy najpłodniejszych.
        $litera = '';
        $autLista = $db->query('SELECT * FROM autorzy ORDER BY ksiazek DESC, nazwa LIMIT 200')->fetchAll();
    } else {
        // Stronicowanie: przy literze M autorów jest kilka tysięcy,
        // więc jedna strona pokazywałaby tylko początek alfabetu.
        $litIle   = lk_autorzy_litera_ile($db, $litera);
        $litStron = max(1, (int) ceil($litIle / $litNaStrone));
        $litStrona = min($litStrona, $litStron);
        $autLista = lk_autorzy_litera($db, $litera, $litNaStrone,
                                      ($litStrona - 1) * $litNaStrone);
    }
} elseif (isset($_GET['kategorie']) && $db) {
    $tryb = 'kategorie';
        lk_stat_odslona($db, $cfg, 'kategorie');
        lk_zywo_zapisz($db, $cfg, 'kategorie');
        lk_dziennik($db, $cfg, 'odslona', ['strona' => 'kategorie']);
    $dzialy = lk_kat_dzialy($db);
} elseif ($slug !== '' && $db) {
    $rekord = lk_book_by_slug($db, $slug);

    /*
     * Stary adres — przekierowanie na nowy.
     *
     * Poprawienie autora zmienia adres strony. Bez tego wszystko,
     * co prowadziło do starego, trafiałoby na pustkę.
     */
    if (!$rekord) {
        try {
            $st = $db->prepare('SELECT nowy FROM stare_adresy WHERE stary = ? LIMIT 1');
            $st->execute([$slug]);
            $nowyA = $st->fetchColumn();
            $st->closeCursor();

            if ($nowyA) {
                // 301: adres zmieniony na stałe, Google przeniesie pozycję.
                header('Location: /ksiazka/' . rawurlencode((string) $nowyA), true, 301);
                exit;
            }
        } catch (Throwable $e) { /* tabeli może jeszcze nie być */ }
    }

    if (!$rekord) {
        /*
         * Nieistniejąca strona książki pokazywała PUSTY formularz —
         * bez komunikatu, bez wyjaśnienia. Człowiek nie wiedział,
         * czy szukanie trwa, czy się nie powiodło.
         *
         * Traktujemy to jak nieudane wyszukiwanie: pokazujemy podpowiedzi
         * i możliwość zapisania się na powiadomienie.
         */
        http_response_code(404);
        $tryb = 'szukanie';
        $q = trim(str_replace('-', ' ', $slug));
    } else {
        $tryb = 'ksiazka';

        /*
         * Licznik wejść — wyłącznie ludzie.
         *
         * Roboty pominięte celowo: przy 112 tys. podstron Googlebot
         * wygenerowałby ruch, którego nie ma, i zafałszował obraz tak
         * samo jak wcześniejsze 'hits'.
         */
        if ($db && !lk_czy_robot()) {
            lk_book_wejscie($db, (int) $rekord['id']);
            lk_stat_odslona($db, $cfg, 'ksiazka', (string) $rekord['slug']);
            lk_zywo_zapisz($db, $cfg, 'ksiazka', (string) $rekord['title']);
            lk_dziennik($db, $cfg, 'odslona', ['strona' => 'ksiazka/' . $rekord['slug'], 'tytul' => (string) $rekord['title']]);
        }

        /*
         * Ceny z feedów, jeśli włączone i jeśli mamy ISBN tej książki.
         * W przeciwnym razie stara ścieżka przez API — dzięki temu
         * przełączenie jest odwracalne i nie zostawia dziur.
         */
        /*
         * Oferty pobierane od razu, przy generowaniu strony.
         *
         * Był tu wariant z dociąganiem ich skryptem po wyświetleniu —
         * strona pojawiała się szybciej, ale wprowadzał szkielet i dwie
         * ścieżki renderowania. Wycofany na życzenie; zostaje jedna,
         * prosta droga.
         */
        $r = null;
        if (!empty($cfg['ceny_z_feedow']) && $db) {
            $isbnKs = (string) ($rekord['isbn'] ?? '');
            if ($isbnKs === '') {
                $isbnKs = (string) (lk_isbn_po_tytule($db, (string) $rekord['title'],
                                                      (string) $rekord['author']) ?? '');
            }
            if ($isbnKs !== '') {
                $r = lk_wynik_z_feedow($db, $isbnKs, $cfg, $plany);
            }
        }
        if ($r === null) {
            /*
             * Pola zapytania uzupełniamy z katalogu, gdy są puste.
             *
             * Wpisy utworzone z wyszukiwarki mają q_title z tego, co ktoś
             * wpisał — czasem małymi literami i bez autora. Wtedy BUY.BOX
             * dostaje sam tytuł i przy dwóch autorkach trafia w przypadkowe
             * wydanie: "Jesień w chacie pod starym świerkiem" zwracała
             * jeden audiobook zamiast pełnej listy ofert.
             *
             * Tytuł i autor z katalogu pochodzą z feedu, więc są pełniejsze.
             */
            $zapTytul = trim((string) ($rekord['q_title'] ?? ''));
            $zapAutor = trim((string) ($rekord['q_author'] ?? ''));

            if ($zapTytul === '') { $zapTytul = (string) $rekord['title']; }
            if ($zapAutor === '') { $zapAutor = (string) $rekord['author']; }

            /*
             * ?fresh=1 wymusza pominięcie cache — przydatne przy
             * sprawdzaniu, czy poprawka zadziałała, bez czekania godziny.
             */
            $swiezo = !empty($_GET['fresh']);

            $r = lk_search($zapTytul, $zapAutor, $cfg, $swiezo, $diagN, $plany,
                           (string) ($rekord['isbn'] ?? ''),
                           (string) ($rekord['bb_oid'] ?? ''));
        }
        /*
         * Doklejamy używane z własnych feedów.
         *
         * BUY.BOX podaje jedną cenę na sklep i nie rozróżnia stanu —
         * pole condition w feedach ma wszędzie "new". Antykwariaty mają
         * to opisane w etykietach własnych, więc bierzemy stamtąd
         * i dokładamy jako osobne oferty w zakładce giełdowej.
         *
         * To coś, czego nie pokazuje żadna polska porównywarka: konkretny
         * stopień zużycia zamiast domysłu po nazwie sklepu.
         */
        if ($db && !empty($rekord['isbn']) && function_exists('lk_uzywane_dla')) {
            $uzyw = lk_uzywane_dla($db, (string) $rekord['isbn'], $cfg);
            if ($uzyw) {
                $wszystkie = [];
                foreach ($r['groups'] as $g) {
                    foreach ($g['offers'] as $o) { $wszystkie[] = $o; }
                }
                foreach ($uzyw as $o) { $wszystkie[] = $o; }

                $r['groups'] = lk_grupuj($wszystkie);
                $r['total']  = count($wszystkie);
            }
        }

        /*
         * KATALOG JEST ŹRÓDŁEM PRAWDY dla tytułu, autora i okładki.
         *
         * Dotąd nagłówek brał te dane z odpowiedzi BUY.BOX, więc przy
         * niepewnym dopasowaniu strona "Siostry Burzy" wyświetlała
         * "Siedem sióstr / Jeff T Bowles" z cudzą okładką — mimo że
         * w bazie było poprawnie: tytuł, autor, ISBN, wydawnictwo Albatros.
         *
         * Partner dostarcza OFERTY I CENY. Opis książki mamy własny,
         * z feedu, i jest wiarygodniejszy.
         */
        if (!empty($rekord['title']))  { $r['book']['title']  = (string) $rekord['title']; }
        if (!empty($rekord['author'])) { $r['book']['author'] = (string) $rekord['author']; }
        if (!empty($rekord['cover']))  { $r['book']['cover']  = (string) $rekord['cover']; }

        $q = $rekord['q_title'];
        $a = $rekord['q_author'];

        if ($r['groups']) {
            if (empty($r['cached'])) {
                lk_price_snapshot($db, (int) $rekord['id'], $r['groups']);
                lk_book_save($db, $r, $cfg);
            }
            lk_prefix_obserwuj($db, (int) $rekord['id'], $r['groups']);
            foreach ($r['groups'] as $g) {
                $hist[$g['format']] = lk_render_history(
                    lk_price_history($db, (int) $rekord['id'], $g['format']),
                    lk_price_stats($db, (int) $rekord['id'], $g['format']),
                    (float) $g['min']
                );
            }
        }
    }
} elseif ($q !== '') {
    $tryb = 'szukanie';

    /*
     * NAJPIERW WŁASNY KATALOG, dopiero potem BUY.BOX.
     *
     * Wyszukiwarka pytała od razu partnera, mimo że 136 tys. książek
     * mamy u siebie — z ISBN-em, poprawnym autorem i historią cen.
     * Przy literówce w nazwisku ("Lucinda rilley") zapytanie wracało
     * puste i użytkownik dostawał "brak ofert", choć książka jest
     * w katalogu.
     *
     * Szukamy po tytule, biorąc wpis z ISBN-em i największą liczbą
     * ofert. Trafienie oznacza przekierowanie na gotową stronę książki —
     * szybciej, trafniej i bez zapytania do partnera.
     */
    if ($db) {
        $szTytul = trim($q);
        $trafiony = null;
        $wybor = null;   // kilka książek o tym samym tytule

        /*
         * Trzy próby, od najściślejszej.
         *
         * Dokładny tytuł nie wystarcza: w katalogu "Siedem sióstr" figuruje
         * jako "Siedem Sióstr. Tom 1", bo sklepy dopisują numer tomu
         * i podtytuł. Dlatego druga próba szuka tytułów ZACZYNAJĄCYCH SIĘ
         * od wpisanej frazy — to wciąż precyzyjne, a łapie takie warianty.
         */
        /*
         * Porównanie po kolumnie znormalizowanej.
         *
         * LOWER() w SQLite nie rusza polskich znaków — "Ó" zostaje wielkie,
         * więc "siedem sióstr" nigdy nie trafiało w "Siedem Sióstr. Tom 1".
         * Kolumna title_norm ma wszystko małymi literami i bez ogonków,
         * więc porównanie jest odporne także na brak polskich znaków
         * w zapytaniu.
         */
        $szNorm = lk_title_norm($szTytul);

        $proby = [
            ["title_norm = ?",      $szNorm],
            ["title_norm LIKE ?",   $szNorm . ' %'],
            ["title_norm LIKE ?",   $szNorm . '%'],
            ["title_norm LIKE ?",   '%' . $szNorm . '%'],
        ];

        /*
         * ISBN decyduje PIERWSZY, dopiero potem ścisłość dopasowania.
         *
         * Odwrotna kolejność dawała zły wynik: przy zapytaniu
         * "Siedem sióstr" dokładne dopasowanie trafiało w uszkodzony
         * wpis bez ISBN-u, zamiast w "Siedem Sióstr. Tom 1" z feedu.
         */
        /*
         * AUTOR MA ZNACZENIE.
         *
         * Wcześniej dopasowywaliśmy sam tytuł, więc przy "Skazie" —
         * którą napisali i Małecki, i Modrzejewski — kod brał pierwszą
         * lepszą i ignorował to, że ktoś wpisał nazwisko.
         *
         * Gdy autor jest podany, najpierw szukamy z nim. Dopiero gdy
         * nic nie ma, schodzimy na sam tytuł.
         */
        $szAutor = trim($a);
        $warAutora = [];

        if ($szAutor !== '') {
            // Po nazwisku, bo kolejność imienia i nazwiska bywa różna.
            $czlonyA = preg_split('~\s+~u', $szAutor) ?: [];
            foreach ($czlonyA as $cz) {
                if (mb_strlen($cz, 'UTF-8') >= 3) {
                    $warAutora[] = '%' . $cz . '%';
                }
            }
        }

        foreach (["isbn != ''", "1=1"] as $dodatkowy) {
            // Najpierw próby Z AUTOREM, potem bez niego.
            foreach ($warAutora as $wzorAut) {
                foreach ($proby as [$war, $arg]) {
                    $st = $db->prepare("SELECT slug FROM books
                                        WHERE $war AND $dodatkowy AND author LIKE ?
                                          AND offers > 0 AND priced = 1
                                        ORDER BY LENGTH(title) ASC, offers DESC LIMIT 1");
                    $st->execute([$arg, $wzorAut]);
                    $trafiony = $st->fetchColumn();
                    $st->closeCursor();
                    if ($trafiony) { break 3; }
                }
            }

            /*
             * Bez autora szukamy TYLKO wtedy, gdy nikt go nie podał.
             * Inaczej wpisanie "Skaza / Małecki" trafiałoby w książkę
             * Modrzejewskiego — czyli dokładnie w to, co naprawiamy.
             */
            if ($szAutor === '') {
                foreach ($proby as [$war, $arg]) {
                    /*
                     * Bierzemy KILKA dopasowań, nie jedno.
                     *
                     * Przy tytule bez autora "Cierń" pasują dwie różne
                     * książki. Przekierowanie na pierwszą lepszą kazało
                     * użytkownikowi domyślać się, że trafił nie tam.
                     *
                     * Jedno dopasowanie — przekierowujemy jak dotąd.
                     * Więcej — pokazujemy listę do wyboru.
                     */
                    $st = $db->prepare("SELECT slug, title, author, cover, min_price, offers
                                        FROM books
                                        WHERE $war AND $dodatkowy AND offers > 0 AND priced = 1
                                        ORDER BY LENGTH(title) ASC, offers DESC LIMIT 6");
                    $st->execute([$arg]);
                    $kandydaci = $st->fetchAll();
                    $st->closeCursor();

                    if (count($kandydaci) === 1) {
                        $trafiony = (string) $kandydaci[0]['slug'];
                        break 2;
                    }

                    if (count($kandydaci) > 1) {
                        $wybor = $kandydaci;
                        break 2;
                    }
                }
            }
        }

        if ($trafiony) {
            header('Location: /ksiazka/' . rawurlencode((string) $trafiony), true, 302);
            exit;
        }

        /*
         * Nie książka — może AUTOR.
         *
         * Ludzie wpisują w wyszukiwarkę nazwiska równie często jak tytuły,
         * a dotąd dostawali "nie znalazłem", mimo że autor był w katalogu.
         * Sprawdzamy indeks autorów, zanim odpytamy partnera.
         *
         * Klucz w tabeli to posortowane słowa, więc kolejność imienia
         * i nazwiska nie ma znaczenia.
         */
        $kluczAut = lk_autor_klucz($szTytul);
        if ($kluczAut !== '') {
            $st = $db->prepare('SELECT slug FROM autorzy
                                WHERE klucz = ? AND ksiazek > 0 LIMIT 1');
            $st->execute([$kluczAut]);
            $autTraf = $st->fetchColumn();
            $st->closeCursor();

            // Bez trafienia dokładnego — po nazwisku, gdy podano samo.
            if (!$autTraf && !preg_match('~\s~u', trim($szTytul))) {
                $st = $db->prepare('SELECT slug FROM autorzy
                                    WHERE nazwisko = ? AND ksiazek > 0
                                    ORDER BY ksiazek DESC LIMIT 1');
                $st->execute([trim($szTytul)]);
                $autTraf = $st->fetchColumn();
                $st->closeCursor();
            }

            if ($autTraf) {
                header('Location: /autor/' . rawurlencode((string) $autTraf), true, 302);
                exit;
            }
        }
    }

    /*
     * Kilka książek o tym samym tytule — pokazujemy je zamiast pytać
     * partnera. Katalog wie więcej: ma autorów, okładki i ceny.
     */
    if (!empty($wybor)) {
        $tryb = 'wybor';
    }

    $r = $tryb === 'wybor' ? null
       : lk_search($q, $a, $cfg, false, $diagN, $plany);
    // BUY.BOX odsyła zapytanie w niezmienionej postaci, więc wpisane
    // małą literą "potop sienkiewicz" wróciłoby jako tytuł strony.
    $r = $r ? lk_popraw_nazwy($db, $r) : null;

    /*
     * DRUGA kontrola autora — po uzupełnieniu nazw z katalogu.
     *
     * Partner czasem zwraca pustego autora, a wtedy pierwsza kontrola
     * przepuszcza, bo nie ma czego porównać. Dopiero uzupełnienie nazw
     * z katalogu ujawnia, czyja to książka.
     *
     * Bez tego zapytanie "Cierń / Żarski" kończyło się na stronie
     * T. Kingfishera — a przy okazji nadpisywało jego okładkę.
     */
    if ($a !== '' && $r && !empty($r['groups'])) {
        $autorPo = (string) ($r['book']['author'] ?? '');
        if ($autorPo !== '' && !lk_wynik_pasuje($a, $autorPo)) {
            $r = ['groups' => [], 'total' => 0,
                  'book' => ['title' => $q, 'author' => $a, 'cover' => '', 'shops' => 0],
                  'title' => $q, 'author' => $a, 'cached' => false];
        }
    }

    if ($db && $r && !empty($r['groups'])) {
        $id = lk_book_save($db, $r, $cfg);
        if ($id && empty($r['cached'])) {
            lk_price_snapshot($db, $id, $r['groups']);
        }

        /*
         * Adres bierzemy Z ZAPISANEGO WPISU, nie wyliczamy go na nowo.
         *
         * lk_book_save potrafi użyć istniejącej pozycji zamiast tworzyć
         * nową, więc wyliczony adres bywał inny niż faktyczny. Wtedy
         * przekierowanie prowadziło na nieistniejącą stronę i użytkownik
         * dostawał pusty formularz bez żadnego komunikatu.
         */
        $celSlug = '';
        if ($id) {
            $stC = $db->prepare('SELECT slug FROM books WHERE id = ?');
            $stC->execute([(int) $id]);
            $celSlug = (string) ($stC->fetchColumn() ?: '');
            $stC->closeCursor();
        }
        if ($celSlug === '') {
            $celSlug = lk_slug($r['book']['title'], $r['book']['author']);
        }

        if ($celSlug !== '') {
            header('Location: ' . $base . 'ksiazka/' . rawurlencode($celSlug), true, 302);
            exit;
        }
    }
}

/* ===================== metadane ===================== */

if ($tryb === 'ksiazka' && $r && $r['groups']) {
    $ile   = (int) $r['total'];
    $od    = lk_zl((float) lk_lowest($r['groups']));
    $autor = $r['book']['author'] !== '' ? ' - ' . $r['book']['author'] : '';

    $tytulStrony = $r['book']['title'] . $autor . ': ceny od ' . $od . ' | Łowca Książek';
    $opis   = 'Gdzie kupić „' . $r['book']['title'] . '”' . $autor . ' najtaniej? Porównanie '
            . $ile . ' ' . lk_oferty($ile) . ' - papier, ebook, audiobook i oferty giełdowe. Najtaniej ' . $od . '.';
    $robots = ((int) ($rekord['indexable'] ?? 1) === 1) ? 'index, follow' : 'noindex, follow';
    $kanon  = $base . 'ksiazka/' . rawurlencode($slug);
} elseif ($tryb === 'ksiazka') {
    $tytulStrony = 'Nie znaleziono książki | Łowca Książek';
    $opis   = 'Ta strona nie istnieje albo tytuł zniknął z oferty księgarni.';
    $robots = 'noindex, follow';
    $kanon  = $base;
} elseif ($tryb === 'szukanie' && $r && $r['groups']) {
    // Ścieżka awaryjna: baza niedostępna, więc nie było przekierowania
    // na stałą stronę książki. Wyniki pokazujemy tutaj, ale bez indeksu.
    $tytulStrony = $r['book']['title'] . ': ceny w księgarniach | Łowca Książek';
    $opis   = 'Porównanie ofert na „' . $r['book']['title'] . '”.';
    $robots = 'noindex, follow';
    $kanon  = $base;
} elseif ($tryb === 'wybor') {
    $tytulStrony = 'Kilka książek: „' . $q . '" | Łowca Książek';
    $opis = 'Znaleziono kilka książek o tym tytule. Wybierz właściwą, '
          . 'żeby zobaczyć porównanie cen.';
    $robots = 'noindex, follow';
    $kanon  = $base;
} elseif ($tryb === 'szukanie') {
    $tytulStrony = 'Brak ofert na „' . $q . '” | Łowca Książek';
    $opis   = 'Nie znaleźliśmy ofert na ten tytuł. Sprawdź inne książki w porównywarce cen.';
    $robots = 'noindex, follow';
    $kanon  = $base;
} elseif ($tryb === 'kategoria') {
    $tytulStrony = $katNazwa
                 . ($katStrona > 1 ? ' - strona ' . $katStrona : '')
                 . ' - ceny w kilkudziesięciu księgarniach | Łowca Książek';
    $opis = 'Porównaj ceny książek z kategorii ' . $katNazwa . '. ' . $katIle
          . ' tytułów, ceny z kilkudziesięciu księgarni - papier, ebook i audiobook.';
    $robots = 'index, follow';
    // Kanoniczny z numerem strony — każda strona to osobna treść,
    // więc wskazywanie wszystkich na pierwszą ukryłoby resztę katalogu.
    $kanon = $base . 'kategoria/' . rawurlencode($katDzial)
           . ($katPod !== '' ? '/' . rawurlencode($katPod) : '')
           . ($katStrona > 1 ? '?strona=' . $katStrona : '');
} elseif ($tryb === 'ojak') {
    $tytulStrony = 'Jak to działa | Łowca Książek';
    $opis = 'Skąd biorę ceny, jak często je odświeżam i na czym zarabiam. '
          . 'Porównywarka cen książek prowadzona przez jedną osobę.';
    $robots = 'index, follow';
    $kanon  = $base . 'jak-to-dziala';

} elseif ($tryb === 'zapowiedzi') {
    $tytulStrony = 'Zapowiedzi książkowe - tytuły przed premierą'
                 . ($zapStrona > 1 ? ' - strona ' . $zapStrona : '')
                 . ' | Łowca Książek';
    $opis = 'Książki zapowiedziane przez księgarnie, których nikt jeszcze nie '
          . 'sprzedaje. Zapisz się, a napiszę, gdy pojawi się pierwsza oferta.';
    $robots = 'index, follow';
    $kanon = $base . 'zapowiedzi' . ($zapStrona > 1 ? '?strona=' . $zapStrona : '');

} elseif ($tryb === 'promocje') {
    $tytulStrony = 'Promocje dnia - książki w najniższej cenie od tygodnia'
                 . ($promoStrona > 1 ? ' - strona ' . $promoStrona : '')
                 . ' | Łowca Książek';
    $opis = 'Książki, które dziś kosztują mniej niż przez cały ostatni tydzień. '
          . 'Ceny sprawdzane co godzinę w kilkudziesięciu księgarniach.';
    $robots = 'index, follow';
    $kanon = $base . 'promocje' . ($promoStrona > 1 ? '?strona=' . $promoStrona : '');
} elseif ($tryb === 'autor') {
    $tytulStrony = $autor['nazwa'] . ' - wszystkie książki i ceny | Łowca Książek';
    $opis = 'Książki autora ' . $autor['nazwa'] . ' - ' . (int) $autor['ksiazek']
          . ' tytułów z porównaniem cen w kilkudziesięciu księgarniach.';
    $robots = 'index, follow';
    $kanon = $base . 'autor/' . rawurlencode((string) $autor['slug'])
           . ($autStrona > 1 ? '?strona=' . $autStrona : '');
} elseif ($tryb === 'format') {
    $fmtOpisy = [
        'papier'     => ['Książki papierowe', 'Książki w wersji papierowej'],
        'ebooki'     => ['Ebooki', 'Książki elektroniczne'],
        'audiobooki' => ['Audiobooki', 'Książki do słuchania'],
    ];
    $tytulStrony = $fmtOpisy[$fmtSlug][0]
                 . ($fmtStrona > 1 ? ' - strona ' . $fmtStrona : '')
                 . ' - porównaj ceny | Łowca Książek';
    $opis = $fmtOpisy[$fmtSlug][1] . ' - ' . $fmtIle
          . ' tytułów z cenami z kilkudziesięciu księgarni.';
    $robots = 'index, follow';
    $kanon = $base . 'format/' . rawurlencode($fmtSlug)
           . ($fmtStrona > 1 ? '?strona=' . $fmtStrona : '');
} elseif ($tryb === 'nowosci') {
    /*
     * Sama nazwa "Nowości".
     *
     * Zapowiedzi mają teraz własną stronę, więc wspólna nazwa myliła:
     * tu są książki JUŻ dostępne, tam te przed premierą.
     */
    $tytulStrony = 'Nowości'
                 . ($nowStrona > 1 ? ' - strona ' . $nowStrona : '')
                 . ' - ceny najnowszych książek | Łowca Książek';
    $opis = 'Najnowsze książki w sprzedaży z porównaniem cen '
          . 'w kilkudziesięciu księgarniach. ' . $nowIle . ' tytułów.';
    $robots = 'index, follow';
    $kanon = $base . 'nowosci' . ($nowStrona > 1 ? '?strona=' . $nowStrona : '');
} elseif ($tryb === 'bestsellery') {
    $tytulStrony = 'Bestsellery' . ($bestStrona > 1 ? ' - strona ' . $bestStrona : '')
                 . ' - najpopularniejsze książki i ich ceny | Łowca Książek';
    $opis = 'Najpopularniejsze książki z porównaniem cen w kilkudziesięciu księgarniach. '
          . $bestIle . ' tytułów.';
    $robots = 'index, follow';
    $kanon = $base . 'bestsellery' . ($bestStrona > 1 ? '?strona=' . $bestStrona : '');
} elseif ($tryb === 'wydawnictwo') {
    $tytulStrony = $wyd['nazwa'] . ' - książki wydawnictwa i ceny | Łowca Książek';
    $opis = 'Książki wydawnictwa ' . $wyd['nazwa'] . ' - ' . (int) $wyd['ksiazek']
          . ' tytułów z porównaniem cen w kilkudziesięciu księgarniach.';
    $robots = 'index, follow';
    $kanon = $base . 'wydawnictwo/' . rawurlencode((string) $wyd['slug'])
           . ($wydStrona > 1 ? '?strona=' . $wydStrona : '');
} elseif ($tryb === 'wydawnictwa') {
    $tytulStrony = ($wydLitera !== '' ? 'Wydawnictwa na literę ' . $wydLitera : 'Wydawnictwa')
                 . ' - spis | Łowca Książek';
    $opis = 'Spis wydawnictw. Znajdź książki konkretnej oficyny i porównaj ceny.';
    $robots = 'index, follow';
    $kanon = $base . 'wydawnictwa' . ($wydLitera !== '' ? '/' . mb_strtolower($wydLitera, 'UTF-8') : '');
} elseif ($tryb === 'autorzy') {
    $tytulStrony = ($litera !== '' ? 'Autorzy na literę ' . $litera : 'Autorzy')
                 . ($litStrona > 1 ? ' - strona ' . $litStrona : '')
                 . ' - spis alfabetyczny | Łowca Książek';
    $opis = 'Alfabetyczny spis autorów. Znajdź wszystkie książki autora '
          . 'i porównaj ceny w kilkudziesięciu księgarniach.';
    $robots = 'index, follow';
    $kanon = $base . 'autorzy' . ($litera !== '' ? '/' . mb_strtolower($litera, 'UTF-8') : '')
           . ($litStrona > 1 ? '?strona=' . $litStrona : '');
} elseif ($tryb === 'brak_autora') {
    $tytulStrony = 'Nie znaleziono autora | Łowca Książek';
    $opis = 'Ten autor nie istnieje w katalogu.';
    $robots = 'noindex, follow';
    $kanon = $base . 'autorzy';
} elseif ($tryb === 'kategorie') {
    $tytulStrony = 'Kategorie książek - przeglądaj katalog | Łowca Książek';
    $opis = 'Przeglądaj książki według kategorii: kryminał, fantastyka, literatura obyczajowa, '
          . 'biografie i więcej. Ceny z kilkudziesięciu księgarni.';
    $robots = 'index, follow';
    $kanon = $base . 'kategorie';
} elseif ($tryb === 'brak_kategorii') {
    $tytulStrony = 'Nie znaleziono kategorii | Łowca Książek';
    $opis = 'Ta kategoria nie istnieje.';
    $robots = 'noindex, follow';
    $kanon = $base . 'kategorie';
} else {
    $tytulStrony = 'Łowca Książek - porównaj ceny książek, ebooków i audiobooków';
    $opis   = 'Wpisz tytuł książki i sprawdź, gdzie kupisz ją najtaniej. Ceny z kilkudziesięciu księgarni w podziale na papier, ebook, audiobook i oferty giełdowe.';
    $robots = 'index, follow';
    $kanon  = $base;
}

/*
 * Odsłona i obecność dla strony głównej oraz wyszukiwania.
 * Strony książek, kategorii i autorów liczą się wcześniej, przy routingu.
 */
if ($db && !lk_czy_robot() && ($tryb === 'start' || $tryb === 'szukanie')) {
    lk_stat_odslona($db, $cfg, $tryb);
    lk_zywo_zapisz($db, $cfg, $tryb, $tryb === 'szukanie' ? (string) ($q ?? '') : '');
    lk_dziennik($db, $cfg, 'odslona', ['strona' => $tryb, 'tytul' => $tryb === 'szukanie' ? (string) ($q ?? '') : '']);
}

$ostatnie    = ($tryb === 'start' && $db) ? lk_books_recent($db, 18) : [];
$bestsellery = ($tryb === 'start' && $db) ? lk_books_bestsellery($db, 18, $cfg) : [];
$nowosci     = ($tryb === 'start' && $db) ? lk_books_nowosci($db, 18) : [];
?><!doctype html>
<html lang="pl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= lk_e($tytulStrony) ?></title>
<meta name="description" content="<?= lk_e($opis) ?>">
<meta name="robots" content="<?= lk_e($robots) ?>">
<link rel="canonical" href="<?= lk_e($kanon) ?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="pl_PL">
<meta property="og:title" content="<?= lk_e($tytulStrony) ?>">
<meta property="og:description" content="<?= lk_e($opis) ?>">
<meta property="og:url" content="<?= lk_e($kanon) ?>">
<?php if ($tryb === 'ksiazka' && $r && $r['book']['cover'] !== ''): ?>
<!--
  Strona konkretnej książki: pokazujemy jej okładkę.

  WYMIARY SĄ OBOWIĄZKOWE. Bez nich Facebook musi sam pobrać obrazek
  i go zmierzyć - a przy podglądzie w komentarzu, który powstaje
  szybciej i preferuje kafelek bliski kwadratowi, sięgał po logotyp
  księgarni zamiast po okładkę.

  Podajemy proporcje okładki książkowej. Nie muszą być co do piksela;
  chodzi o to, żeby serwis wiedział, czego się spodziewać, i nie
  szukał kandydatów na własną rękę.
-->
<meta property="og:image" content="<?= lk_e($r['book']['cover']) ?>">
<meta property="og:image:width" content="400">
<meta property="og:image:height" content="600">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:alt" content="Okładka: <?= lk_e($r['book']['title']) ?>">
<link rel="image_src" href="<?= lk_e($r['book']['cover']) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="<?= lk_e($r['book']['cover']) ?>">
<?php else: ?>
<!-- Strona główna i wyszukiwania: stały, brandowany obraz zamiast
     przypadkowej okładki, którą Facebook wcześniej sam sobie wybierał
     z pierwszego <img> na stronie. -->
<meta property="og:image" content="<?= lk_e($base) ?>og-image.png?v=1">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="Łowca Książek - porównywarka cen książek, ebooków i audiobooków">
<meta name="twitter:card" content="summary_large_image">
<?php endif; ?>
<meta name="theme-color" content="#1E4736">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<?php
/*
 * Okładki i ikony sklepów ładują się z siedmiu obcych domen. Każda
 * wymaga osobnego DNS, TCP i TLS, zanim pobierze pierwszy bajt —
 * przy 18 kaflach dawało to sekundy czekania na obrazki.
 *
 * preconnect dla trzech najczęstszych: nawiązanie połączenia rusza
 * równolegle z parsowaniem strony, zamiast czekać na napotkanie <img>.
 * dns-prefetch dla reszty jest tańszy i nie blokuje.
 */
?>
<link rel="preconnect" href="https://assets.buybox.click" crossorigin>
<link rel="preconnect" href="https://a.allegroimg.com" crossorigin>
<link rel="preconnect" href="https://cf-tk.statiki.pl" crossorigin>
<link rel="dns-prefetch" href="https://files.legimi.com">
<link rel="dns-prefetch" href="https://cf-gd.statiki.pl">
<link rel="dns-prefetch" href="https://woblink.com">
<link rel="dns-prefetch" href="https://publio.pl">
<link href="https://fonts.googleapis.com/css2?family=Petrona:ital,wght@0,500;0,700;1,500&family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@500;600&display=swap&subset=latin-ext" rel="stylesheet">
<link rel="stylesheet" href="/styl-1547fd75.css">
<?php if ($tryb === 'ksiazka' && $r): echo lk_render_jsonld($r); ?>
<script type="application/ld+json"><?= json_encode([
  '@context' => 'https://schema.org',
  '@type' => 'BreadcrumbList',
  'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Łowca Książek', 'item' => $base],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $r['book']['title']],
  ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php endif; ?>
</head>
<body>

<a class="skip" href="#szukaj">Przejdź do wyszukiwarki</a>

<div class="gora">
<header class="bar">
  <a class="bar__mark" href="/"><span class="bar__name">Łowca Książek</span></a>
  <span class="bar__note">ceny z kilkudziesięciu księgarni</span>
</header>

<?php
/*
 * Mega menu — jeden panel z całą mapą katalogu.
 *
 * Osobny dropdown dla każdego działu nie miał sensu: średnio 4 podkategorie
 * na dział, więc panel na całą szerokość byłby w większości pusty. Księgarnie
 * robią to inaczej — jedno otwarcie pokazuje WSZYSTKIE działy w kolumnach,
 * z podkategoriami pod każdym. Użytkownik widzi całość, nie klika po kolei.
 *
 * Na telefonie ten sam panel staje się listą rozwijaną hamburgerem.
 */
$menuKat = $db ? lk_kat_menu($db) : [];
?>
<?php if ($menuKat): ?>
<nav class="mega" aria-label="Kategorie książek">

  <div class="mega__pasek">
    <button class="mega__przycisk" type="button" aria-expanded="false" aria-controls="mega-panel">
      <span class="mega__kreski" aria-hidden="true"><span></span><span></span><span></span></span>
      <span class="mega__etykieta">
        <span class="mega__pelna">Kategorie książek</span>
        <span class="mega__krotka">Przeglądaj</span>
      </span>
      <span class="mega__strzalka" aria-hidden="true">▾</span>
    </button>
    <a class="mega__link<?= $tryb === 'autorzy' || $tryb === 'autor' ? ' mega__link--on' : '' ?>"
       href="/autorzy">Autorzy</a>
    <a class="mega__link<?= $tryb === 'wydawnictwa' || $tryb === 'wydawnictwo' ? ' mega__link--on' : '' ?>"
       href="/wydawnictwa">Wydawnictwa</a>
    <a class="mega__link<?= $tryb === 'promocje' ? ' mega__link--on' : '' ?>"
       href="/promocje">Promocje dnia</a>
    <a class="mega__link<?= $tryb === 'bestsellery' ? ' mega__link--on' : '' ?>"
       href="/bestsellery">Bestsellery</a>
    <a class="mega__link<?= $tryb === 'nowosci' ? ' mega__link--on' : '' ?>"
       href="/nowosci">Nowości</a>
    <a class="mega__link<?= $tryb === 'zapowiedzi' ? ' mega__link--on' : '' ?>"
       href="/zapowiedzi">Zapowiedzi</a>
    <a class="mega__link<?= $tryb === 'ojak' ? ' mega__link--on' : '' ?>"
       href="/jak-to-dziala">Jak to działa</a>
  </div>

  <div class="mega__panel" id="mega-panel">
    <?php
    /*
     * Skróty na górze panelu — widoczne TYLKO na telefonie.
     *
     * Poniżej 480 px pozycje z paska się nie mieszczą (cztery linki plus
     * przycisk kategorii to ponad 500 px), więc chowamy je i pokazujemy
     * tutaj, jedna pod drugą.
     */
    $skroty = [
        ['/autorzy',     'Autorzy',     $tryb === 'autorzy' || $tryb === 'autor'],
        ['/wydawnictwa', 'Wydawnictwa', $tryb === 'wydawnictwa' || $tryb === 'wydawnictwo'],
        ['/promocje',    'Promocje dnia', $tryb === 'promocje'],
        ['/bestsellery', 'Bestsellery', $tryb === 'bestsellery'],
        ['/nowosci',     'Nowości',     $tryb === 'nowosci'],
        ['/zapowiedzi',  'Zapowiedzi',  $tryb === 'zapowiedzi'],
        ['/jak-to-dziala', 'Jak to działa', $tryb === 'ojak'],
    ];
    ?>
    <div class="mega__skroty">
      <?php foreach ($skroty as [$adres, $etykieta, $aktywny]): ?>
      <a class="mega__wpanelu<?= $aktywny ? ' mega__wpanelu--on' : '' ?>" href="<?= $adres ?>">
        <?= lk_e($etykieta) ?> <span class="mega__strzalka2" aria-hidden="true">→</span>
      </a>
      <?php endforeach; ?>
    </div>
    <div class="mega__wnetrze">
      <?php foreach ($menuKat as $m): ?>
      <div class="mega__dzial">
        <a class="mega__tytul<?= ($tryb === 'kategoria' && $katDzial === $m['slug']) ? ' mega__tytul--on' : '' ?>"
           href="/kategoria/<?= lk_e($m['slug']) ?>">
          <?= lk_e($m['nazwa']) ?>
          <span class="mega__ile"><?= (int) $m['ile'] ?></span>
        </a>
        <?php if (!empty($m['pod'])): ?>
        <ul class="mega__pod">
          <?php foreach ($m['pod'] as $pk): ?>
          <li><a href="/kategoria/<?= lk_e($m['slug']) ?>/<?= lk_e($pk['slug']) ?>"><?= lk_e($pk['nazwa']) ?></a></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

</nav>
<?php endif; ?>
</div>

<main>

  <section class="hero<?= $tryb !== 'start' ? ' hero--slim' : '' ?>">
    <?php if ($tryb === 'start'): ?>
    <h1 class="hero__title">Znajdź najtańsze<br><em>wydanie</em>.</h1>
    <p class="hero__lead">Wpisz tytuł, a dla pewności też autora. Pokażę ceny w podziale na papier, ebook, audiobook i oferty giełdowe.</p>
    <?php elseif ($tryb === 'ksiazka' && $r && $r['groups']): ?>
    <h1 class="hero__title hero__title--small">Gdzie kupić <em><?= lk_e($r['book']['title']) ?></em></h1>
    <?php else: ?>
    <h1 class="hero__title hero__title--small">Szukaj ponownie</h1>
    <?php endif; ?>

    <form class="find" id="szukaj" role="search" method="get" action="/" autocomplete="off">
      <div class="find__grid">
        <div class="find__field">
          <label class="find__label" for="q">Tytuł lub ISBN</label>
          <input class="find__input" id="q" name="q" type="search"
                 placeholder="Chłopki" value="<?= lk_e($q) ?>" enterkeyhint="search" required>
        </div>
        <div class="find__field find__field--sub">
          <label class="find__label" for="a">Autor <span class="find__opt">- opcjonalnie</span></label>
          <input class="find__input" id="a" name="a" type="search"
                 placeholder="Joanna Kuciel-Frydryszak" value="<?= lk_e($a) ?>" enterkeyhint="search">
        </div>
        <button class="find__go" type="submit">Szukaj</button>
      </div>
    </form>

    <?php if ($tryb === 'start'): ?>

    <?php endif; ?>
  </section>

  <?php if ($tryb === 'ksiazka' && $rekord): ?>
  <nav class="krok" aria-label="Ścieżka nawigacji">
    <a class="krok__wroc" href="/">
      <span aria-hidden="true">←</span> Szukaj innej książki
    </a>
  </nav>
  <?php endif; ?>

  <?php if ($tryb === 'kategoria'): ?>
  <nav class="krok" aria-label="Ścieżka nawigacji">
    <a class="krok__wroc" href="/kategorie"><span aria-hidden="true">←</span> Wszystkie kategorie</a>
  </nav>
  <section class="katstr">
    <h1 class="katstr__head"><?= lk_e($katNazwa) ?></h1>
    <p class="katstr__lead"><?= (int) $katIle ?> tytułów z porównaniem cen</p>

    <?php
    /*
     * Sortowanie listy.
     *
     * Adres zachowuje wybór, więc da się go udostępnić i wrócić
     * do niego z historii przeglądarki. Zmiana sortowania wraca
     * na pierwszą stronę — inaczej trafiłoby się w pustkę.
     */
    $katBaza = '/kategoria/' . rawurlencode((string) $kat['dzial']['slug'])
             . ($kat['pod'] ? '/' . rawurlencode((string) $kat['pod']['slug']) : '');
    ?>
    <nav class="sortuj" aria-label="Sortowanie">
      <?php foreach (lk_sortowania() as $klucz => $opt): ?>
      <a class="sortuj__opt<?= $katSort === $klucz ? ' sortuj__opt--on' : '' ?>"
         href="<?= lk_e($katBaza) ?><?= $klucz === 'polecane' ? '' : '?sort=' . $klucz ?>"
         <?= $katSort === $klucz ? 'aria-current="true"' : '' ?>><?= lk_e($opt['etykieta']) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php if (!$kat['pod']) { echo lk_render_podkategorie($kat['dzial']); } ?>
    <div class="recent__grid">
      <?php foreach ($katKsiazki as $b) { echo lk_render_kafel($b); } ?>
    </div>
    <?php
    $bazaKat = '/kategoria/' . rawurlencode($katDzial)
             . ($katPod !== '' ? '/' . rawurlencode($katPod) : '');
    echo lk_render_stronicowanie($bazaKat, $katStrona, $katStron,
                                 $katSort !== 'polecane' ? ['sort' => $katSort] : []);
    ?>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'ojak'): ?>
  <?php
  /*
   * Jak to działa.
   *
   * Odpowiada na pytania, które ludzie faktycznie mają: skąd ceny,
   * czemu bywają nieaktualne, na czym zarabiam. Przy porównywarce
   * prowadzonej przez jedną osobę to buduje zaufanie skuteczniej
   * niż jakikolwiek opis firmy.
   *
   * Przydaje się też przy pisaniu do blogerek i księgarni — zamiast
   * tłumaczyć wszystko w wiadomości, wystarczy podać odnośnik.
   */
  ?>
  <section class="ojak">
    <h1 class="ojak__head">Jak to działa</h1>

    <p class="ojak__lead">
      Łowca Książek to porównywarka cen książek. Wpisujesz tytuł, a ja pokazuję,
      ile kosztuje w kilkudziesięciu księgarniach - osobno papier, ebook i audiobook.
    </p>

    <h2>Skąd biorę ceny</h2>
    <p>
      Sprawdzam kilkadziesiąt polskich księgarni - od największych po małe,
      o których łatwo zapomnieć. Ceny odświeżam co godzinę, a przy popularnych
      tytułach jeszcze częściej.
    </p>
    <p>
      Nie każda książka jest wszędzie, więc przy jednej zobaczysz trzydzieści ofert,
      a przy innej trzy. Pokazuję wszystko, co uda się znaleźć.
    </p>

    <h2>Dlaczego cena bywa inna niż w sklepie</h2>
    <p>
      Bo księgarnie zmieniają je częściej, niż zdążę sprawdzić. Cena u mnie to
      zdjęcie z ostatniego pomiaru, a nie gwarancja. Zanim kupisz, warto rzucić
      okiem na stronę sklepu.
    </p>
    <p>
      Jeśli zauważysz różnicę, kliknij „zgłoś błąd" przy książce. Naprawdę to czytam.
    </p>

    <h2>Historia cen</h2>
    <p>
      Przy każdej książce zapisuję, jak zmieniała się najniższa cena. Dzięki temu
      widać, czy dzisiejsza promocja to prawdziwa obniżka, czy powrót do zwykłego
      poziomu po wcześniejszej podwyżce.
    </p>
    <p>To rzecz, której nie pokaże żadna księgarnia.</p>

    <h2>Powiadomienia</h2>
    <p>
      Możesz zostawić adres i dostaniesz wiadomość, gdy książka stanieje poniżej
      wybranej kwoty. Albo gdy <a href="/zapowiedzi">zapowiedź</a> trafi wreszcie
      do sprzedaży.
    </p>
    <p>Piszę raz, w konkretnej sprawie. Rezygnacja jednym kliknięciem.</p>

    <h2>Na czym zarabiam</h2>
    <p>
      Kiedy przejdziesz stąd do księgarni i coś kupisz, dostaję niewielką prowizję
      - od sklepu, nie od Ciebie. Cena jest ta sama, niezależnie od tego, czy
      trafisz tam przeze mnie, czy wprost.
    </p>
    <p>
      Prowizja nie wpływa na kolejność ofert. Zawsze pokazuję najtańszą na górze,
      także wtedy, gdy zarabiam na niej mniej.
    </p>
    <p>Dlatego nie ma tu reklam ani banerów.</p>

    <h2>Kto za tym stoi</h2>
    <p>
      Nazywam się Paweł. Zbudowałem ten serwis, bo miałem już dosyć sprawdzania
      po kolei pięciu księgarni przed każdym zakupem - a przy dzisiejszych cenach
      książek warto to robić.
    </p>
    <p>
      Stoi za tym jedna osoba, nie firma. Jeśli coś nie działa albo czegoś brakuje,
      napisz: <a href="mailto:kontakt@lowcaksiazek.pl">kontakt@lowcaksiazek.pl</a>
    </p>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'zapowiedzi'): ?>
  <section class="katstr">
    <h1 class="katstr__head">Zapowiedzi</h1>
    <?php if (isset($_GET['alert_ok'])): ?>
    <p class="zgl__dziekujemy">
      <?= $_GET['alert_ok'] === '1'
          ? 'Sprawdź skrzynkę - wysłałem wiadomość z prośbą o potwierdzenie.'
          : 'Nie udało się ustawić powiadomienia. Sprawdź adres e-mail.' ?>
    </p>
    <?php endif; ?>
    <p class="katstr__lead">
      <?= (int) $zapIle ?> tytułów zapowiedzianych przez księgarnie, których nikt
      jeszcze nie sprzedaje. Zapisz się, a napiszę, gdy pojawi się pierwsza oferta.
    </p>

    <?php if (!$zapowiedzi): ?>
    <p class="stage__blad">Wszystkie zapowiedzi mają już oferty. Zajrzyj za kilka dni.</p>
    <?php else: ?>
    <div class="zap__siatka">
      <?php foreach ($zapowiedzi as $z) { echo lk_render_kafel_zapowiedz($z); } ?>
    </div>
    <?= lk_render_stronicowanie('/zapowiedzi', $zapStrona, $zapStron) ?>
    <?php endif; ?>
  </section>

  <?php
  /*
   * Formularz powiadomienia — jeden na całą stronę, wypełniany
   * po kliknięciu w kafel. Osobny dla każdej książki byłby
   * sześćdziesięcioma kopiami tego samego.
   */
  ?>
  <div class="alert" id="zapowiedz-form" hidden>
    <div class="alert__box">
      <p class="alert__head">Napiszę, gdy się pojawi</p>
      <p class="alert__ksiazka" id="zapowiedz-tytul"></p>

      <form class="alert__form" method="post" action="/?alert=1">
        <input type="hidden" name="slug" id="zapowiedz-slug" value="">
        <input type="hidden" name="kiedy" value="prog">
        <input type="hidden" name="prog" value="9999">
        <input type="hidden" name="format" value="paper">

        <label class="alert__pole"><span>Twój e-mail</span>
          <input type="email" name="email" required maxlength="120"
                 placeholder="jan@example.com" autocomplete="email"></label>

        <div class="alert__stopka">
          <button class="alert__wyslij" type="submit">Powiadom mnie</button>
          <button class="alert__anuluj" type="button">Anuluj</button>
        </div>

        <p class="alert__drobne">Wyślę wiadomość z prośbą o potwierdzenie.
          Napiszę raz - gdy książka pojawi się w sprzedaży.</p>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($tryb === 'promocje'): ?>
  <section class="katstr">
    <h1 class="katstr__head">Promocje dnia</h1>
    <p class="katstr__lead">
      <?= (int) $promoIle ?> tytułów w najniższej cenie od tygodnia.
      Sprawdzamy ceny co godzinę, więc łapiemy też krótkie obniżki.
      Procent przy okładce mówi, o ile książka potaniała.
    </p>

    <?php
    /*
     * Filtry pokazujemy TYLKO tam, gdzie coś jest.
     *
     * Pusta lista po kliknięciu frustruje bardziej, niż pomaga —
     * dlatego kategorie bez promocji w ogóle się nie pojawiają,
     * a przy każdej widać liczbę.
     */
    $promoBaza = '/promocje';
    $link = function (array $zmiana) use ($promoFmt, $promoKat, $promoBaza) {
        $p = [];
        $f = array_key_exists('fmt', $zmiana) ? $zmiana['fmt'] : $promoFmt;
        $k = array_key_exists('kat', $zmiana) ? $zmiana['kat'] : $promoKat;
        if ($f !== '') { $p['fmt'] = $f; }
        if ($k !== '') { $p['dzial'] = $k; }
        return $promoBaza . ($p ? '?' . http_build_query($p) : '');
    };
    $nazwyFmt = ['paper' => 'Papier', 'ebook' => 'Ebooki',
                 'audiobook' => 'Audiobooki', 'used' => 'Giełda'];
    ?>

    <?php
    /*
     * Pasek formatów pokazujemy też przy JEDNYM formacie, o ile filtr
     * jest aktywny — inaczej po zawężeniu do kategorii z samymi ebookami
     * pasek znikał i nie dało się wrócić do wszystkich formatów.
     */
    ?>
    <?php if (count($promoRozklad['formaty']) > 1 || $promoFmt !== ''): ?>
    <nav class="sortuj" aria-label="Format">
      <a class="sortuj__opt<?= $promoFmt === '' ? ' sortuj__opt--on' : '' ?>"
         href="<?= lk_e($link(['fmt' => ''])) ?>">Wszystkie</a>
      <?php foreach ($promoRozklad['formaty'] as $f => $ile): ?>
      <a class="sortuj__opt<?= $promoFmt === $f ? ' sortuj__opt--on' : '' ?>"
         href="<?= lk_e($link(['fmt' => $f])) ?>"><?= lk_e($nazwyFmt[$f] ?? $f) ?>
         <span class="sortuj__ile"><?= (int) $ile ?></span></a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <?php if ($promoRozklad['kategorie']): ?>
    <nav class="sortuj sortuj--kat" aria-label="Kategoria">
      <a class="sortuj__opt<?= $promoKat === '' ? ' sortuj__opt--on' : '' ?>"
         href="<?= lk_e($link(['kat' => ''])) ?>">Wszystkie kategorie</a>
      <?php foreach ($promoRozklad['kategorie'] as $k => $ile): ?>
      <a class="sortuj__opt<?= $promoKat === $k ? ' sortuj__opt--on' : '' ?>"
         href="<?= lk_e($link(['kat' => $k])) ?>"><?= lk_e($k) ?>
         <span class="sortuj__ile"><?= (int) $ile ?></span></a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php if (!$promocje): ?>
    <?php
      /*
       * Rozróżniamy dwa przypadki.
       *
       * "Nic nie staniało" przy aktywnym filtrze wprowadza w błąd —
       * promocje są, tylko nie w tej kombinacji. Wtedy proponujemy
       * odnośnik zdejmujący filtry zamiast kazać szukać samemu.
       */
      $sazFiltry = $promoFmt !== '' || $promoKat !== '';
    ?>
    <p class="stage__blad">
      <?php if ($sazFiltry): ?>
      W tym wyborze nic dziś nie staniało.
      <a href="/promocje">Zobacz wszystkie promocje</a>
      <?php else: ?>
      Dziś nic nie staniało na tyle, żeby warto było pokazywać. Zajrzyj jutro.
      <?php endif; ?>
    </p>
    <?php else: ?>
    <div class="recent__grid">
      <?php foreach ($promocje as $p) { echo lk_render_kafel_promo($p); } ?>
    </div>
    <?php
      $promoParam = [];
      if ($promoFmt !== '') { $promoParam['fmt'] = $promoFmt; }
      if ($promoKat !== '') { $promoParam['dzial'] = $promoKat; }
    ?>
    <?= lk_render_stronicowanie('/promocje', $promoStrona, $promoStron, $promoParam) ?>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'nowosci'): ?>
  <section class="katstr">
    <h1 class="katstr__head">Nowości</h1>
    <p class="katstr__lead">
      <?= (int) $nowIle ?> najnowszych tytułów w sprzedaży - od ostatnio dodanych.
      Szukasz książek przed premierą? Zajrzyj do <a href="/zapowiedzi">zapowiedzi</a>.
    </p>
    <div class="recent__grid">
      <?php foreach ($nowKsiazki as $b) { echo lk_render_kafel($b); } ?>
    </div>
    <?= lk_render_stronicowanie('/nowosci', $nowStrona, $nowStron) ?>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'bestsellery'): ?>
  <section class="katstr">
    <h1 class="katstr__head">Bestsellery</h1>
    <p class="katstr__lead"><?= (int) $bestIle ?> najpopularniejszych tytułów z porównaniem cen</p>
    <div class="recent__grid">
      <?php foreach ($bestKsiazki as $b) { echo lk_render_kafel($b); } ?>
    </div>
    <?= lk_render_stronicowanie('/bestsellery', $bestStrona, $bestStron) ?>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'format'): ?>
  <section class="katstr">
    <h1 class="katstr__head"><?= lk_e($fmtOpisy[$fmtSlug][0]) ?></h1>
    <p class="katstr__lead"><?= (int) $fmtIle ?> tytułów z porównaniem cen</p>
    <div class="podkat">
      <?php foreach (['papier' => 'Papier', 'ebooki' => 'Ebooki', 'audiobooki' => 'Audiobooki'] as $sl => $et): ?>
      <a class="podkat__link<?= $sl === $fmtSlug ? ' podkat__link--on' : '' ?>"
         href="/format/<?= $sl ?>"><?= $et ?></a>
      <?php endforeach; ?>
    </div>
    <div class="recent__grid">
      <?php foreach ($fmtKsiazki as $b) { echo lk_render_kafel($b); } ?>
    </div>
    <?= lk_render_stronicowanie('/format/' . $fmtSlug, $fmtStrona, $fmtStron) ?>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'wydawnictwa'): ?>
  <section class="katstr">
    <h1 class="katstr__head"><?= $wydLitera !== '' ? 'Wydawnictwa na literę ' . lk_e($wydLitera) : 'Wydawnictwa' ?></h1>
    <p class="katstr__lead">
      <?= $wydLitera !== '' ? 'Kliknij nazwę, żeby zobaczyć książki tej oficyny.'
                            : 'Największe w katalogu. Wybierz literę, żeby przeglądać alfabetycznie.' ?>
    </p>
    <nav class="litery" aria-label="Alfabet">
      <?php foreach ($wydLitery as $l): ?>
      <a class="litery__l<?= $l['litera'] === $wydLitera ? ' litery__l--on' : '' ?>"
         href="/wydawnictwa/<?= lk_e(mb_strtolower($l['litera'], 'UTF-8')) ?>"
         title="<?= (int) $l['ile'] ?> wydawnictw"><?= lk_e($l['litera']) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php if (!$wydLista): ?>
    <p class="stage__blad">
      Spis wydawnictw jeszcze nie został zbudowany.
    </p>
    <?php else: ?>
    <div class="autlista">
      <?php foreach ($wydLista as $w): ?>
      <a class="autlista__a" href="/wydawnictwo/<?= lk_e($w['slug']) ?>">
        <span class="autlista__nazwa"><?= lk_e($w['nazwa']) ?></span>
        <span class="autlista__ile"><?= (int) $w['ksiazek'] ?></span>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($wydLitera !== ''): ?>
    <?= lk_render_stronicowanie('/wydawnictwa/' . mb_strtolower($wydLitera, 'UTF-8'), $wydLStrona, $wydLStron) ?>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'wydawnictwo'): ?>
  <nav class="krok" aria-label="Ścieżka nawigacji">
    <a class="krok__wroc" href="/wydawnictwa"><span aria-hidden="true">←</span> Wszystkie wydawnictwa</a>
  </nav>
  <section class="katstr">
    <h1 class="katstr__head"><?= lk_e($wyd['nazwa']) ?></h1>
    <p class="katstr__lead"><?= (int) $wydIle ?> książek z porównaniem cen</p>
    <div class="recent__grid">
      <?php foreach ($wydKsiazki as $b) { echo lk_render_kafel($b); } ?>
    </div>
    <?= lk_render_stronicowanie('/wydawnictwo/' . rawurlencode((string) $wyd['slug']), $wydStrona, $wydStron) ?>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'autorzy'): ?>
  <section class="katstr">
    <h1 class="katstr__head"><?php
      if ($szukAut !== '') {
          echo 'Autorzy: „' . lk_e($szukAut) . '”';
      } elseif ($litera !== '') {
          echo 'Autorzy na literę ' . lk_e($litera);
      } else {
          echo 'Autorzy';
      }
    ?></h1>

    <p class="katstr__lead">
      <?php if ($szukAut !== ''): ?>
        <?= count($autLista) ?>
        <?= count($autLista) === 1 ? 'autor pasuje' : (count($autLista) < 5 ? 'autorów pasuje' : 'autorów pasuje') ?>
        do wpisanej frazy.
      <?php elseif ($litera !== ''): ?>
        <?= (int) $litIle ?> autorów. Kliknij nazwisko, żeby zobaczyć wszystkie książki i ceny.
      <?php else: ?>
        Najczęściej występujący w katalogu. Wpisz nazwisko albo wybierz literę.
      <?php endif; ?>
    </p>

    <?php
    /*
     * Wyszukiwarka autorów.
     *
     * Osobna od wyszukiwarki książek, bo tamta wymaga tytułu —
     * wpisanie samego nazwiska nie miało gdzie trafić.
     */
    ?>
    <form class="szukaut" method="get" action="/autorzy" role="search">
      <label class="szukaut__lab" for="kto">Szukaj autora</label>
      <div class="szukaut__rzad">
        <input class="szukaut__pole" type="search" id="kto" name="kto"
               value="<?= lk_e($szukAut) ?>"
               placeholder="nazwisko albo imię i nazwisko"
               autocomplete="off" spellcheck="false">
        <button class="szukaut__btn" type="submit">Szukaj</button>
      </div>
    </form>

    <?php if ($szukAut !== '' && !$autLista): ?>
    <p class="szukaut__pusto">
      Nie znalazłem takiego autora. Sprawdź pisownię albo
      <a href="/autorzy">przejrzyj listę</a>.
    </p>
    <?php endif; ?>

    <?php if ($szukAut === ''): ?>
    <?= lk_render_litery($litery, $litera) ?>
    <?php endif; ?>
    <?= lk_render_autorzy($autLista) ?>
    <?php if ($litera !== ''): ?>
    <?= lk_render_stronicowanie('/autorzy/' . mb_strtolower($litera, 'UTF-8'), $litStrona, $litStron) ?>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'autor'): ?>
  <nav class="krok" aria-label="Ścieżka nawigacji">
    <a class="krok__wroc" href="/autorzy"><span aria-hidden="true">←</span> Wszyscy autorzy</a>
  </nav>
  <section class="katstr">
    <h1 class="katstr__head"><?= lk_e($autor['nazwa']) ?></h1>
    <p class="katstr__lead"><?= (int) $autor['ksiazek'] ?> książek z porównaniem cen</p>
    <div class="recent__grid">
      <?php foreach ($autKsiazki as $b) { echo lk_render_kafel($b); } ?>
    </div>
    <?= lk_render_stronicowanie('/autor/' . rawurlencode((string) $autor['slug']), $autStrona, $autStron) ?>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'brak_autora'): ?>
  <section class="katstr">
    <h1 class="katstr__head">Nie znaleziono autora</h1>
    <p class="katstr__lead"><a href="/autorzy">Przejdź do spisu autorów</a></p>
  </section>
  <?php endif; ?>

  <?php if ($tryb === 'kategorie'): ?>
  <section class="katstr">
    <h1 class="katstr__head">Kategorie</h1>
    <p class="katstr__lead">Przeglądaj katalog według działów</p>
    <?= lk_render_dzialy($dzialy) ?>
  </section>
  <?php endif; ?>

  <section class="stage" id="stage"><?php
    if ($tryb === 'ksiazka' && $rekord) {
        // Potwierdzenie po ustawieniu alertu.
        if (isset($_GET['alert_ok'])) {
            echo '<p class="zgl__dziekujemy">'
               . ($_GET['alert_ok'] === '1'
                  ? 'Sprawdź skrzynkę - wysłałem wiadomość z prośbą o potwierdzenie.'
                  : 'Nie udało się ustawić powiadomienia. Sprawdź adres e-mail.')
               . '</p>';
        }

        // Potwierdzenie po wysłaniu zgłoszenia.
        if (isset($_GET['dziekujemy'])) {
            echo '<p class="zgl__dziekujemy">'
               . ($_GET['dziekujemy'] === '1'
                  ? 'Dzięki, zgłoszenie zapisane. Sprawdzę to.'
                  : 'Nie udało się zapisać - spróbuj jutro.')
               . '</p>';
        }

        echo lk_render_stage($r, $hist, $plany);

        /*
         * Alert cenowy — jedyna funkcja dająca powód do POWROTU.
         * Umieszczony pod ofertami, gdy człowiek już wie, ile kosztuje
         * i może uznać, że poczeka na taniej.
         */
        if (!empty($cfg['alerty']) && $db && !empty($rekord['min_price'])) {
            echo '<p class="alert__pod">Za drogo? '
               . lk_render_alert_link() . '</p>';
            /*
             * Ceny w podziale na formaty — z tego, co przed chwilą
             * pobraliśmy. Bez nich alert pilnowałby najniższej ceny
             * ze wszystkich formatów naraz.
             */
            $cenyFmt = [];
            foreach ($r['groups'] as $g) {
                if (!empty($g['format']) && !empty($g['min'])) {
                    $cenyFmt[(string) $g['format']] = (float) $g['min'];
                }
            }

            echo lk_render_alert($rekord, (float) $rekord['min_price'],
                                 lk_alerty_ile($db, (int) $rekord['id']), $cenyFmt);
        }

        // Drugi odsyłacz — pod ofertami, dla złych linków do sklepów.
        echo '<p class="zgl__pod">Coś się nie zgadza? '
           . lk_render_zglos_link('', 'Zgłoś błąd w ofertach') . '</p>';

        /*
         * Opis książki — POD odsyłaczami.
         *
         * Odsyłacze dotyczą ofert, więc należą tuż przy nich. Opis to
         * osobna, dłuższa treść i wypada naturalniej na końcu, gdzie
         * nie rozdziela ceny od możliwości zgłoszenia błędu.
         *
         * To zarazem jedyna treść odróżniająca strony książek od siebie
         * — bez niej różnią się tylko tytułem i liczbami.
         */
        if (!empty($rekord['opis'])) {
            echo lk_render_opis((string) $rekord['opis']);
        }

        echo lk_render_zglos((string) $rekord['slug'], (string) $rekord['title']);
        if (!empty($cfg['opisy_widoczne'])) {
            echo lk_render_opis(lk_opis_ksiazki($db, (int) $rekord['id']));
        }

        echo lk_render_widget_kod((string) $rekord['slug']);
        echo lk_render_udostepnij(
            $kanon,
            (string) ($r['book']['title'] ?? $rekord['title']),
            $r['groups'] ? lk_lowest($r['groups']) : null,
            $r['groups'] ? lk_highest($r['groups']) : null
        );
    } elseif ($tryb === 'ksiazka') {
        echo lk_render_note('Nie znaleziono tej strony', 'Książka mogła zniknąć z katalogu. Poszukaj jej ponownie powyżej.');
    } elseif ($tryb === 'szukanie' && $r && $r['groups']) {
        echo lk_render_stage($r, [], $plany);
    } elseif ($tryb === 'wybor') {
        /*
         * Kilka książek o tym samym tytule.
         *
         * Przekierowanie na pierwszą lepszą kazało użytkownikowi
         * domyślać się, że trafił nie tam — a przy "Cierniu" różnica
         * między Żarskim a Kingfisherem to dwie zupełnie inne książki.
         */
        echo lk_render_wybor($q, $wybor);
    } elseif ($tryb === 'szukanie') {
        // Odnotowujemy, czego szukano — to mówi wprost, czego brakuje.
        if ($db) { lk_szukane_zapisz($db, $q, (string) ($a ?? '')); }

        // Podpowiedzi z katalogu zamiast samej rady.
        echo lk_render_brak($q, $db ? lk_podpowiedzi($db, $q, 4) : []);
    }
  ?></section>

  <?php if ($ostatnie || $bestsellery || $nowosci): ?>
  <section class="recent">
    <div class="shelf__head">
      <div>
        <h2 class="recent__head">Książki w katalogu</h2>
        <p class="recent__lead">Każda ma własną stronę z porównaniem cen i historią.</p>
      </div>
      <?php
      $zakladki = [];
      if ($nowosci)     { $zakladki['nowosci']  = 'Nowości'; }
      if ($bestsellery) { $zakladki['best']     = 'Bestsellery'; }
      if ($ostatnie)    { $zakladki['ostatnie'] = 'Ostatnio sprawdzane'; }
      ?>
      <?php if (count($zakladki) > 1): ?>
      <div class="shelf__tabs" role="tablist">
        <?php $p = true; foreach ($zakladki as $k => $etykieta): ?>
        <button class="shelf__tab<?= $p ? ' shelf__tab--on' : '' ?>" type="button" role="tab"
                aria-selected="<?= $p ? 'true' : 'false' ?>" data-s="<?= lk_e($k) ?>"><?= lk_e($etykieta) ?></button>
        <?php $p = false; endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <?php
    $polki = [];
    if ($nowosci)     { $polki['nowosci']  = $nowosci; }
    if ($bestsellery) { $polki['best']     = $bestsellery; }
    if ($ostatnie)    { $polki['ostatnie'] = $ostatnie; }
    $pierwsza = true;
    foreach ($polki as $klucz => $lista_ks):
    ?>
    <div class="shelf__pane<?= $pierwsza ? ' shelf__pane--on' : '' ?>" data-s="<?= lk_e($klucz) ?>">
      <div class="recent__grid">
        <?php foreach ($lista_ks as $b): ?>
        <a class="rec" href="/ksiazka/<?= lk_e($b['slug']) ?>">
          <span class="rec__cover">
            <?php if (!empty($b['cover'])): ?>
            <?php
            /*
             * width/height MUSZĄ być podane, choć CSS i tak je nadpisuje.
             * Bez nich przeglądarka nie zna proporcji przed pobraniem
             * obrazka i układ skacze w trakcie ładowania. Proporcja 2:3
             * to standard okładki książki.
             *
             * fetchpriority="low" odsuwa okładki za treść tekstową —
             * użytkownik zobaczy tytuły i ceny, nie czekając na obrazki
             * z serwerów kilkunastu księgarni.
             */
            ?>
            <img src="<?= lk_e(lk_okl_url($cfg, (string) $b['cover'], (int) ($cfg['okladki_szerokosc'] ?? 200))) ?>"
                 alt="" width="200" height="300"
                 loading="lazy" decoding="async" fetchpriority="low"
                 onerror="lkBlad(this);">
            <?php else: ?>
            <span class="rec__ph"><?= lk_e(lk_initial((string) $b['title'])) ?></span>
            <?php endif; ?>
            <?php
            /*
             * Rozpiętość między najtańszą a najdroższą ofertą.
             *
             * NIE jest to rabat od ceny katalogowej — tej nie mamy, bo ani
             * BUY.BOX, ani feedy (poza audiobookami Woblinka) jej nie podają.
             * Pokazujemy więc to, co wiemy naprawdę: ile można zaoszczędzić,
             * wybierając najtańszy sklep zamiast najdroższego.
             *
             * Próg 15% i 3 zł odcina różnice, które nie robią wrażenia
             * i tylko zaśmiecałyby półkę plakietkami.
             */
            $mn = $b['min_price'] !== null ? (float) $b['min_price'] : null;
            $mx = isset($b['max_price']) && $b['max_price'] !== null ? (float) $b['max_price'] : null;
            $proc = null;
            if ($mn !== null && $mx !== null && $mx > $mn && $mn > 0) {
                $p = (int) round((1 - $mn / $mx) * 100);
                if ($p >= 15 && ($mx - $mn) >= 3.0) {
                    $proc = $p;
                }
            }
            ?>
            <?php if ($proc !== null): ?>
            <span class="rec__diff" title="Najtaniej <?= lk_zl($mn) ?>, najdrożej <?= lk_zl($mx) ?>">−<?= $proc ?>%</span>
            <?php endif; ?>
            <?php if ($mn !== null): ?>
            <span class="rec__p"><?= lk_zl($mn) ?></span>
            <?php endif; ?>
          </span>
          <span class="rec__t"><?= lk_e($b['title']) ?></span>
          <?php if (!empty($b['author'])): ?><span class="rec__a"><?= lk_e($b['author']) ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php $pierwsza = false; endforeach; ?>
  </section>
  <?php endif; ?>

  <section class="support">
    <h2 class="support__title">Postaw kawę</h2>
    <p>Jeśli Łowca oszczędził Ci pieniędzy, możesz się zrewanżować. Dzięki temu serwis zostaje darmowy i bez reklam.</p>
    <div class="support__row">
      <a class="cup" href="https://buycoffee.to/lowcaksiazek?coffeeSize=small" rel="nofollow noopener" target="_blank">7 zł</a>
      <a class="cup" href="https://buycoffee.to/lowcaksiazek?coffeeSize=medium" rel="nofollow noopener" target="_blank">10 zł</a>
      <a class="cup" href="https://buycoffee.to/lowcaksiazek?coffeeSize=large" rel="nofollow noopener" target="_blank">15 zł</a>
    </div>
  </section>

</main>

<footer class="foot">
  <span>© <?= date('Y') ?> LowcaKsiazek.pl</span>
  <a href="/autorzy">Autorzy</a>
  <a href="/wydawnictwa">Wydawnictwa</a>
  <a href="/promocje">Promocje dnia</a>
  <a href="/bestsellery">Bestsellery</a>
  <a href="/nowosci">Nowości</a>
  <a href="/zapowiedzi">Zapowiedzi</a>
  <a href="/jak-to-dziala">Jak to działa</a>
  <a href="/format/ebooki">Ebooki</a>
  <a href="/format/audiobooki">Audiobooki</a>
  <a href="/kategorie">Kategorie</a>
  <a href="/regulamin.html">Regulamin</a>
  <a href="/polityka-prywatnosci.html">Polityka prywatności</a>
</footer>

<script src="/skrypt-ac11c55e.js" defer></script>

<div class="cc" id="cc" role="dialog" aria-live="polite" aria-label="Zgoda na pliki cookies">
  <p class="cc__title">Zanim zaczniesz szukać</p>
  <p class="cc__text">Strona działa dzięki podstawowym plikom cookies. Chcielibyśmy też włączyć anonimowe statystyki odwiedzin - dzięki nim wiemy, co poprawić, żeby porównywarka działała szybciej i trafniej. Wybór niczego nie ogranicza w wyszukiwarce. Więcej w <a href="/polityka-prywatnosci.html">polityce prywatności</a>.</p>
  <div class="cc__row">
    <button class="cc__btn cc__btn--yes" type="button" data-cc="accept">Zgadzam się</button>
    <button class="cc__btn" type="button" data-cc="reject">Tylko niezbędne</button>
  </div>
</div>

<script>
/* Zgoda na cookies. Google Analytics ładuje się WYŁĄCZNIE po akceptacji -
   wymóg RODO: cookies analityczne nie mogą powstać przed zgodą. */
(function () {
  var KEY = 'lk_cookies', ID = 'G-NYG3WP516P';

  function loadGA() {
    if (window.__lkGA) return;
    window.__lkGA = true;

    /* Ładowanie DOPIERO po wyświetleniu strony.
       Wcześniej skrypt pomiarowy konkurował o łącze z okładkami
       i krojami pisma, opóźniając to, co użytkownik faktycznie widzi.
       Statystyka nie musi być pierwsza w kolejce. */
    var wstaw = function () {
      var s = document.createElement('script');
      s.async = true;
      s.src = 'https://www.googletagmanager.com/gtag/js?id=' + ID;
      document.head.appendChild(s);
    };

    if (document.readyState === 'complete') {
      setTimeout(wstaw, 200);
    } else {
      window.addEventListener('load', function () { setTimeout(wstaw, 200); });
    }

    window.dataLayer = window.dataLayer || [];
    window.gtag = function () { window.dataLayer.push(arguments); };
    window.gtag('js', new Date());
    window.gtag('config', ID, { anonymize_ip: true });
  }

  function read() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
  function write(v) { try { localStorage.setItem(KEY, v); } catch (e) {} }

  var choice = read();
  if (choice === 'accept') { loadGA(); return; }
  if (choice === 'reject') { return; }

  var box = document.getElementById('cc');
  if (!box) return;
  box.classList.add('cc--on');

  box.querySelectorAll('[data-cc]').forEach(function (b) {
    b.addEventListener('click', function () {
      var v = b.dataset.cc;
      write(v);
      box.classList.remove('cc--on');
      if (v === 'accept') loadGA();
    });
  });
})();
</script>

</body>
</html>
