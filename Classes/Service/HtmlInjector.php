<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Service;

/**
 * Zmiany w gotowym HTML strony (bez TYPO3, żeby dało się je sprawdzić osobno).
 *
 * Zasada: strona klienta nie może przez nas ucierpieć. Każda operacja, która się nie uda
 * (błąd PCRE przy bardzo dużej stronie albo nietypowym kodowaniu, brak <head>, podejrzanie
 * krótszy wynik), kończy się zwróceniem null, a middleware oddaje wtedy stronę bez zmian.
 * Brak banera na jednej stronie jest lepszy niż pusta albo pocięta strona.
 */
final class HtmlInjector
{
    public const DECLARATION_CONTAINER = '<div id="co-cookie-declaration"></div>';

    /**
     * @param string $snippet kod z SnippetBuilder::build()
     * @param string $declarationScript tag declaration.js (dokładany za kontenerem deklaracji)
     * @return string|null nowy HTML albo null, gdy strony nie zmieniamy
     */
    public static function inject(string $html, string $snippet, string $declarationScript): ?string
    {
        if ($html === '' || $snippet === '' || self::isAmp($html)) {
            return null;
        }
        $position = self::headInsertPosition($html);
        if ($position === null) {
            return null;
        }
        $result = substr($html, 0, $position) . $snippet . substr($html, $position);
        // Wstawienie tylko dokłada znaki. Inna długość znaczy, że coś poszło źle.
        if (strlen($result) !== strlen($html) + strlen($snippet)) {
            return null;
        }
        // Dalsze kroki przy błędzie oddają HTML bez swojej zmiany (nigdy pusty ani ucięty).
        $result = self::settingsLinks($result);
        return self::declaration($result, $declarationScript);
    }

    /**
     * Miejsce zaraz po pierwszym prawdziwym <head ...>, a jeśli tuż za nim stoi <meta charset>
     * (TYPO3 drukuje go zawsze jako pierwszy), to za nim: deklaracja kodowania ma zostać
     * w pierwszych 1024 bajtach. <head> wewnątrz komentarza HTML (np. zakomentowany kawałek
     * szablonu przed prawdziwą sekcją head) pomijamy. <header> to inny znacznik.
     */
    public static function headInsertPosition(string $html): ?int
    {
        $offset = 0;
        $length = strlen($html);
        while ($offset < $length) {
            $head = stripos($html, '<head', $offset);
            if ($head === false) {
                return null;
            }
            $comment = strpos($html, '<!--', $offset);
            if ($comment !== false && $comment < $head) {
                $end = strpos($html, '-->', $comment + 4);
                if ($end === false) {
                    return null;
                }
                $offset = $end + 3;
                continue;
            }
            $next = $html[$head + 5] ?? '';
            if ($next !== '>' && !ctype_space($next)) {
                // <header>, <headline> i podobne
                $offset = $head + 5;
                continue;
            }
            $close = strpos($html, '>', $head);
            if ($close === false) {
                return null;
            }
            $position = $close + 1;
            if (preg_match('/\G\s*<meta\s+charset\s*=[^>]*>/i', $html, $m, 0, $position) === 1) {
                $position += strlen($m[0]);
            }
            return $position;
        }
        return null;
    }

    /** AMP usuwa nasze skrypty i zgłasza je jako błędy walidacji, a baneru i tak nie pokaże. */
    public static function isAmp(string $html): bool
    {
        $start = stripos($html, '<html');
        if ($start === false) {
            return false;
        }
        $end = strpos($html, '>', $start);
        $tag = substr($html, $start, $end === false ? 200 : $end - $start + 1);
        // Bez flagi /u: niepoprawne UTF-8 w stronie nie może wyłączyć sprawdzenia. ⚡ to bajty E2 9A A1.
        return preg_match('/\s(?:amp|\xE2\x9A\xA1)(?=[\s=>\/])/i', $tag) === 1;
    }

    /**
     * Odnośnik #cookieofficer-settings otwiera ustawienia banera bez inline JS: atrybut
     * data-co-open obsługuje co.js. TYPO3 potrafi zrobić z kotwicy adres z bieżącą ścieżką
     * („/strona#cookieofficer-settings”), dlatego patrzymy na koniec adresu.
     * Błąd PCRE = HTML bez tej zmiany (link wtedy nadal działa przez co.js, który rozpoznaje
     * adres kończący się na #cookieofficer-settings).
     */
    public static function settingsLinks(string $html): string
    {
        if (!str_contains($html, '#cookieofficer-settings')) {
            return $html;
        }
        // Tylko atrybut href (spacja przed nazwą), nigdy „location.href='…'” w kodzie JS.
        // Zostaje ten sam cudzysłów: link w napisie JS albo w atrybucie z HTML-em zostaje poprawny.
        $result = preg_replace('/(?<=\s)href=(["\'])[^"\'<>]*#cookieofficer-settings\1/', 'href=$1#$1 data-co-open', $html);
        return is_string($result) ? $result : $html;
    }

    /**
     * Element „Deklaracja plików cookies” renderuje sam kontener (także w cache strony).
     * Skrypt dokładamy tutaj, z bieżącym ID, i tylko raz: jeśli ktoś wkleił kod deklaracji
     * z panelu (z własnym declaration.js), drugiego nie dodajemy.
     */
    public static function declaration(string $html, string $declarationScript): string
    {
        if ($declarationScript === '') {
            return $html;
        }
        $position = strpos($html, self::DECLARATION_CONTAINER);
        if ($position === false || str_contains($html, '/declaration.js')) {
            return $html;
        }
        $position += strlen(self::DECLARATION_CONTAINER);
        return substr($html, 0, $position) . "\n" . $declarationScript . substr($html, $position);
    }
}
