<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Service;

/**
 * Ocena pobranej strony głównej w „Stanie wdrożenia” (PRZEWODNIK, 4.5).
 *
 * Kopia logiki cookieofficer_run_check() z wtyczki WP z lepszym wariantem punktu „first”
 * z aplikacji Webflow (treść tylko do </script> tego znacznika, żeby nasz skrypt stojący
 * zaraz za obcym nie zaliczył się obcemu). Klucze punktów jak we wtyczce WP.
 *
 * Bez punktu „intact”: jego czerwony tekst odsyła do przełącznika „Wykluczenia cache”,
 * którego w TYPO3 nie ma (kod wstawia middleware na gotowym HTML, PRZEWODNIK 5.4).
 */
final class SetupEvaluator
{
    /**
     * @return list<array{ok: bool, key: string, extra?: string}>
     */
    public static function evaluate(string $html, string $projectId, bool $gcmExpected, bool $projectExists): array
    {
        $end = stripos($html, '</head>');
        $head = $end === false ? $html : substr($html, 0, $end);
        $q = preg_quote($projectId, '#');
        $tag = preg_match('#<script\b[^>]*/s/' . $q . '\.js[^>]*>#i', $html, $m) ? $m[0] : '';
        $present = $tag !== '' && str_contains($tag, 'data-co-id="' . $projectId . '"');

        // Pierwszy WYKONYWANY skrypt w <head>: JSON-LD, importmap i reguły spekulacji nie liczą się.
        $firstIsOurs = false;
        $foreign = '';
        if (preg_match_all('#<script\b([^>]*)>#i', $head, $all, PREG_OFFSET_CAPTURE)) {
            foreach ($all[1] as $i => [$attributes]) {
                if (preg_match('#type=["\']?(application/ld\+json|importmap|speculationrules|application/json)#i', $attributes)) {
                    continue;
                }
                $start = $all[0][$i][1];
                $close = stripos($head, '</script', $start);
                $chunk = substr($head, $start, $close === false ? 600 : $close - $start);
                $firstIsOurs = str_contains($chunk, SnippetBuilder::MARKER) || str_contains($chunk, '__coRescue') || str_contains($all[0][$i][0], '/s/' . $projectId . '.js');
                if (!$firstIsOurs && preg_match('#src=["\']([^"\']+)#i', $attributes, $src)) {
                    $foreign = (string)parse_url(html_entity_decode($src[1]), PHP_URL_HOST);
                }
                break;
            }
        }
        $items = [];
        // Projekt usunięty w panelu albo ID zapisane bez sprawdzenia (serwer bez połączeń
        // wychodzących): skrypt jest na stronie, ale silnik zwraca 404 i baneru nie ma.
        if (!$projectExists) {
            $items[] = ['ok' => false, 'key' => 'project'];
        }
        $items[] = ['ok' => $present, 'key' => 'script'];
        // Kolejność oceniamy tylko, gdy nasz skrypt w ogóle jest na stronie.
        if ($present) {
            $items[] = ['ok' => $firstIsOurs, 'key' => 'first', 'extra' => $foreign];
        }
        if ($gcmExpected) {
            $items[] = ['ok' => str_contains($head, "gtag('consent','default'") && str_contains($head, SnippetBuilder::MARKER), 'key' => 'gcm'];
        }
        return $items;
    }

    /** Czy błąd sieci to zły certyfikat SSL (kody cURL 35, 51, 60 albo tekst o certyfikacie, 4.6). */
    public static function isSslError(string $message, int $curlErrno = 0): bool
    {
        return in_array($curlErrno, [35, 51, 60], true)
            || (bool)preg_match('/cURL error (35|51|60)\b|SSL certificate|certificate subject name|certificate verify failed/i', $message);
    }
}
