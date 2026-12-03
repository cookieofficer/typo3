<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Service;

/**
 * Origin silnika CookieOfficer (PRZEWODNIK, 2.1).
 *
 * Nadpisanie tylko do testów i self-host: zmienna środowiska COOKIEOFFICER_ORIGIN albo
 * $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['cookieofficer']['origin'] (np. w settings.php
 * albo additional.php). Zły format wraca do https://cdn.cookieofficer.com.
 */
final class Origin
{
    public const DEFAULT = 'https://cdn.cookieofficer.com';

    public static function get(): string
    {
        $env = getenv('COOKIEOFFICER_ORIGIN');
        $conf = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['cookieofficer']['origin'] ?? '';
        $origin = is_string($env) && $env !== '' ? $env : (is_string($conf) ? $conf : '');
        $origin = rtrim(trim($origin), '/');
        return preg_match('#^https?://[^\s"\'<>]+$#i', $origin) ? $origin : self::DEFAULT;
    }

    /** Host silnika, np. do listy dozwolonych źródeł CSP. */
    public static function host(): string
    {
        return (string)parse_url(self::get(), PHP_URL_HOST);
    }
}
