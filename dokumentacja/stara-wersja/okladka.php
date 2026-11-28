<?php
/**
 * Pośrednik okładek — CAŁKOWICIE SAMODZIELNY.
 *
 * Nie wczytuje config.php ani plików z lib/, bo w instalacji jednoplikowej
 * one nie istnieją — cała aplikacja siedzi w index.php. Wszystko, czego
 * ten plik potrzebuje, ma w sobie.
 *
 * Pobiera okładkę z serwera księgarni, skaluje do 200 px szerokości,
 * zapisuje jako WebP i odsyła. Kolejne żądania tego samego obrazka
 * obsługuje już Apache wprost z pliku, z pominięciem PHP.
 */

$KATALOG = __DIR__ . '/dane/okladki';
$SZEROKOSC_MAX = 600;

/*
 * Klucz do weryfikacji podpisu — ten sam, który chroni crona.
 * Leży poza public_html, więc nikt go nie odczyta przez przeglądarkę.
 */
$KLUCZ = '';
$sekrety = dirname((string) ($_SERVER['DOCUMENT_ROOT'] ?? __DIR__)) . '/lowca-sekrety.php';
if (is_readable($sekrety)) {
    $w = @include $sekrety;
    if (is_array($w) && !empty($w['cron_key'])) {
        $KLUCZ = (string) $w['cron_key'];
    }
}

/* ---- odczyt tokenu (base64url, jak w index.php) ---- */

function okl_dekoduj(string $token): string
{
    $b64 = strtr($token, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    return (string) base64_decode($b64, true);
}

/* Podgląd nieudanych pobrań: /okladka.php?raport=1 */
if (!empty($_GET['raport'])) {
    header('Content-Type: text/plain; charset=utf-8');
    $log = $KATALOG . '/bledy.log';

    $ile = 0;
    foreach (glob($KATALOG . '/*/*.webp') ?: [] as $f) { $ile++; }
    echo "okladek zapisanych : $ile\n";
    echo "katalog            : $KATALOG\n";
    echo "istnieje           : " . (is_dir($KATALOG) ? 'tak' : 'NIE') . "\n";
    echo "zapisywalny        : " . (is_writable($KATALOG) ? 'tak' : 'NIE') . "\n\n";

    if (!is_readable($log)) {
        exit("Brak nieudanych pobran - wszystkie okladki sie udaly.\n");
    }

    $linie = file($log, FILE_IGNORE_NEW_LINES) ?: [];
    echo "NIEUDANE POBRANIA: " . count($linie) . "\n\n";

    $powody = [];
    $domeny = [];
    foreach ($linie as $l) {
        $cz = explode("\t", $l);
        if (count($cz) < 3) { continue; }
        $powody[$cz[1]] = ($powody[$cz[1]] ?? 0) + 1;
        $host = parse_url($cz[2], PHP_URL_HOST) ?: '?';
        $domeny[$host] = ($domeny[$host] ?? 0) + 1;
    }
    arsort($powody); arsort($domeny);

    echo "--- POWODY ---\n";
    foreach ($powody as $p => $n) { printf("  %-26s %d\n", $p, $n); }
    echo "\n--- DOMENY ---\n";
    foreach ($domeny as $d => $n) { printf("  %-30s %d\n", $d, $n); }
    echo "\n--- OSTATNIE 15 ---\n";
    foreach (array_slice($linie, -15) as $l) { echo "  $l\n"; }
    exit;
}

$token = (string) ($_GET['u'] ?? '');
$szer  = max(60, min($SZEROKOSC_MAX, (int) ($_GET['w'] ?? 200)));
$zrodlo = $token !== '' ? okl_dekoduj($token) : '';

/*
 * Weryfikacja PODPISU zamiast listy domen.
 *
 * Lista domen była z góry skazana na niekompletność — BUY.BOX zwraca
 * okładki z kilkudziesięciu sklepów, każdy z innego serwera obrazków,
 * i każda brakująca domena oznaczała cicho niedziałającą okładkę.
 *
 * Podpis jest szczelniejszy: pośrednik przyjmuje dowolny adres, ale
 * wyłącznie taki, który wygenerowała nasza strona. Nie da się go użyć
 * do pobierania obcych plików, bo bez klucza nie da się podrobić podpisu.
 */
$podpis = (string) ($_GET['s'] ?? '');

if ($zrodlo === '' || !preg_match('~^https://~i', $zrodlo)) {
    http_response_code(400);
    exit('Zly adres');
}

if ($KLUCZ === '') {
    http_response_code(500);
    exit('Brak klucza w lowca-sekrety.php');
}

$oczekiwany = substr(hash_hmac('sha256', $zrodlo . '|' . $szer, $KLUCZ), 0, 16);
if (!hash_equals($oczekiwany, $podpis)) {
    http_response_code(403);
    exit('Zly podpis');
}

/* ---- ścieżka docelowa ---- */

$hash = sha1($zrodlo . '|' . $szer);
$pod  = substr($hash, 0, 2);
$kat  = $KATALOG . '/' . $pod;
$plik = $kat . '/' . substr($hash, 2) . '.webp';

/*
 * Znacznik nieudanego pobrania.
 *
 * Bez tego ten sam niedostępny obrazek był próbowany przy KAŻDYM
 * wyświetleniu strony — z dziesięciosekundowym limitem oczekiwania,
 * co blokowało ładowanie całej półki. Teraz po porażce zapisujemy
 * pusty znacznik i przez dobę odsyłamy od razu do oryginału.
 */
$znacznik = $kat . '/' . substr($hash, 2) . '.nieudane';

if (is_file($znacznik) && (time() - filemtime($znacznik)) < 86400) {
    header('Location: ' . $zrodlo, true, 302);
    header('Cache-Control: public, max-age=3600');
    exit;
}

/* ---- jeśli już mamy, odsyłamy od razu ---- */

if (is_file($plik)) {
    header('Content-Type: image/webp');
    header('Cache-Control: public, max-age=31536000, immutable');
    header('Content-Length: ' . filesize($plik));
    readfile($plik);
    exit;
}

/* ---- pobranie ---- */

function okl_pobierz(string $url): ?string
{
    // Referer z domeny źródłowej — serwery obrazków zwykle przepuszczają
    // żądania "z własnej strony", a odrzucają te bez odsyłacza.
    $host = parse_url($url, PHP_URL_HOST) ?: '';
    $refererDlaZrodla = $host !== '' ? 'https://' . $host . '/' : 'https://lowcaksiazek.pl/';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            // Krótko: przy pobieraniu w trakcie wyświetlania strony lepiej
            // szybko odpuścić i pokazać oryginał, niż kazać czekać.
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) '
                                    . 'AppleWebKit/537.36 (KHTML, like Gecko) '
                                    . 'Chrome/126.0 Safari/537.36',
            // Część serwerów obrazków (m.in. img.tantis.pl) odrzuca żądania
            // bez tych nagłówków — traktuje je jako pobieranie przez robota.
            CURLOPT_HTTPHEADER     => [
                'Accept: image/avif,image/webp,image/png,image/jpeg,*/*;q=0.8',
                'Accept-Language: pl-PL,pl;q=0.9',
                'Referer: ' . $refererDlaZrodla,
                'Sec-Fetch-Dest: image',
                'Sec-Fetch-Mode: no-cors',
                'Sec-Fetch-Site: cross-site',
            ],
        ]);
        $dane = curl_exec($ch);
        $kod  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $typ  = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        // Drugie zabezpieczenie po podpisie: przyjmujemy wyłącznie obrazki.
        // Gdyby ktoś kiedyś zdobył klucz, nie pobierze przez ten adres
        // niczego poza plikami graficznymi.
        if ($typ !== '' && stripos($typ, 'image/') !== 0) {
            return null;
        }
        if (is_string($dane) && strlen($dane) > 8 * 1024 * 1024) {
            return null;   // 8 MB to znacznie więcej niż jakakolwiek okładka
        }

        return ($kod >= 200 && $kod < 300 && is_string($dane)) ? $dane : null;
    }

    $ctx = stream_context_create(['http' => ['timeout' => 10]]);
    $dane = @file_get_contents($url, false, $ctx);
    return is_string($dane) ? $dane : null;
}

/*
 * Rejestr nieudanych pobrań.
 *
 * Zamiast zgadywać, czy brakujące okładki to błąd kodu, czy po prostu
 * obrazki nieistniejące u księgarni — zapisujemy każdą porażkę z powodem.
 * Podgląd: /okladka.php?raport=1
 */
function okl_zapisz_blad(string $katalog, string $url, string $powod): void
{
    $log = $katalog . '/bledy.log';
    if (!is_dir($katalog)) { return; }
    if (is_file($log) && filesize($log) > 512000) { return; }   // nie rośnie bez końca
    @file_put_contents($log,
        gmdate('Y-m-d H:i') . "\t" . $powod . "\t" . substr($url, 0, 160) . "\n",
        FILE_APPEND | LOCK_EX);
}

$dane = okl_pobierz($zrodlo);

// Nie udało się pobrać albo brak GD — odsyłamy do oryginału, żeby
// użytkownik i tak zobaczył okładkę.
if ($dane === null || strlen($dane) < 500 || !function_exists('imagecreatefromstring')) {
    okl_zapisz_blad($KATALOG, $zrodlo,
        $dane === null ? 'brak-odpowiedzi' :
        (strlen($dane) < 500 ? 'plik-za-maly-' . strlen($dane) : 'brak-GD'));
    if (!is_dir($kat)) { @mkdir($kat, 0755, true); }
    @touch($znacznik);
    header('Location: ' . $zrodlo, true, 302);
    exit;
}

$obraz = @imagecreatefromstring($dane);
if (!$obraz) {
    okl_zapisz_blad($KATALOG, $zrodlo, 'nie-jest-obrazkiem-' . strlen($dane) . 'B');
    if (!is_dir($kat)) { @mkdir($kat, 0755, true); }
    @touch($znacznik);
    header('Location: ' . $zrodlo, true, 302);
    exit;
}

$w = imagesx($obraz);
$h = imagesy($obraz);

// Nie powiększamy — okładka mniejsza niż docelowa zostaje jak jest.
if ($w > $szer && $w > 0 && $h > 0) {
    $nowaH = (int) round($h * ($szer / $w));
    $maly  = imagecreatetruecolor($szer, $nowaH);
    imagecopyresampled($maly, $obraz, 0, 0, 0, 0, $szer, $nowaH, $w, $h);
    imagedestroy($obraz);
    $obraz = $maly;
}

if (!is_dir($kat)) {
    @mkdir($kat, 0755, true);
}

/*
 * Katalog dane/ ma własny .htaccess z "Deny from all" chroniący bazę
 * SQLite. Reguła dziedziczy się na podkatalogi, więc w katalogu okładek
 * kładziemy plik, który ją znosi — ale tylko dla obrazków.
 */
$odblok = $KATALOG . '/.htaccess';
if (is_dir($KATALOG) && !is_file($odblok)) {
    @file_put_contents($odblok,
        "# Znosi blokade z katalogu nadrzednego - tu leza tylko obrazki.\n" .
        "Allow from all\n" .
        "<IfModule mod_authz_core.c>\n    Require all granted\n</IfModule>\n" .
        "<FilesMatch \"\\.(sqlite|xml|log|php)$\">\n    Require all denied\n</FilesMatch>\n");
}

$zapisano = is_dir($kat) && function_exists('imagewebp') && @imagewebp($obraz, $plik, 82);

header('Content-Type: image/webp');
header('Cache-Control: public, max-age=31536000, immutable');

if ($zapisano && is_file($plik)) {
    header('Content-Length: ' . filesize($plik));
    readfile($plik);
} else {
    // Zapis się nie udał (brak praw?) — odsyłamy obrazek bez zapisywania.
    imagewebp($obraz, null, 82);
}

imagedestroy($obraz);
