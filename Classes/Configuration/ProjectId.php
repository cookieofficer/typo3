<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Configuration;

/**
 * Identyfikator projektu CookieOfficer: walidacja i wyciąganie z wklejonego kodu.
 *
 * Format: "co-" (albo dawne "cf-") i 4-32 znaki [a-z0-9]. Zapisujemy małymi literami:
 * silnik szuka projektu dokładnie po ID, "CO-..." daje 404 i brak banera.
 * Wzór: cookieofficer_extract_id() we wtyczce WP (PRZEWODNIK, 2.3).
 */
final class ProjectId
{
    private const PATTERN = '(?:co|cf)-[a-z0-9]{4,32}';

    public static function isValid(string $id): bool
    {
        return (bool)preg_match('/^' . self::PATTERN . '$/', $id);
    }

    /** Zwalidowany identyfikator małymi literami albo '' (wtedy integracja nic nie wstawia). */
    public static function normalize(string $raw): string
    {
        $id = strtolower(trim($raw));
        return self::isValid($id) ? $id : '';
    }

    /**
     * Identyfikator z wpisu: samo ID albo cały kod skopiowany z panelu. '' gdy nie ma.
     * Najpierw data-co-id i adres /s/<id>.js. Samo słowo bierzemy tylko wtedy, gdy nie stoi
     * obok myślnika: inaczej z kodu deklaracji (id="co-cookie-declaration") albo linku
     * ustawień (data-co-open) wyszłoby fałszywe ID co-cookie albo co-open.
     */
    public static function extract(string $raw): string
    {
        $text = strtolower(trim($raw));
        if (preg_match('#data-co-id=["\']?(' . self::PATTERN . ')(?![a-z0-9-])#', $text, $m)) {
            return $m[1];
        }
        if (preg_match('#/s/(' . self::PATTERN . ')\.js#', $text, $m)) {
            return $m[1];
        }
        return preg_match('#(?:^|[^a-z0-9-])(' . self::PATTERN . ')(?![a-z0-9-])#', $text, $m) ? $m[1] : '';
    }
}
