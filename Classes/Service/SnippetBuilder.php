<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Service;

use DataWolves\CookieOfficer\Configuration\ConsentSignals;
use DataWolves\CookieOfficer\Configuration\ProjectId;
use DataWolves\CookieOfficer\Configuration\SiteSettings;

/**
 * Kanoniczny kod CookieOfficer na początek <head> (PRZEWODNIK, rozdział 3).
 *
 * Kolejność: komentarz z wersją, blok Google Consent Mode default, blok ratunkowy __coRescue,
 * nasz skrypt async. Blok default zostawia znacznik __coTYPO3 dla zgodności z kanonem innych
 * integracji; silnik go nie czyta (decyzja właściciela 2026-11-26, jak przy Drupalu): update
 * Consent Mode wysyła co.js, gdy Consent Mode jest włączony w panelu CookieOfficer.
 *
 * Bloki inline leżą 1:1 w Resources/Private/Snippet (gcm-default.js, rescue.js). Parytetu
 * z wtyczką WP i panelem pilnuje apps/cookies/scripts/check-snippet.mjs. Wartości z opcji
 * zaawansowanych podmieniamy dopiero tutaj: tylko 'granted'/'denied' i liczbę całkowitą,
 * więc do skryptu nie trafi nic obcego. ID trafia do skryptu jako literał JSON po walidacji.
 *
 * `async` jest OBOWIĄZKOWE: skrypt blokujący parser = pusta strona przy awarii silnika.
 * Atrybuty data-cfasync/data-no-optimize/data-no-defer proszą optymalizatory, by nie ruszały tagów.
 */
final class SnippetBuilder
{
    public const VERSION = '1.0.0';
    public const MARKER = '__coTYPO3';

    private const OPTIMIZER_ATTRIBUTES = ' data-cfasync="false" data-no-optimize="1" data-no-defer="1"';

    /** @var array<string, string> */
    private static array $canon = [];

    /**
     * @param string $lang kod języka podstrony dla data-co-lang albo '' (bez atrybutu)
     * @param string $nonce nonce CSP z TYPO3 albo '' (bez atrybutu)
     */
    public static function build(string $projectId, SiteSettings $settings, string $origin, string $lang = '', string $nonce = ''): string
    {
        if (!ProjectId::isValid($projectId)) {
            return '';
        }
        $nonceAttribute = $nonce !== '' ? ' nonce="' . self::attr($nonce) . '"' : '';
        $inline = '<script' . self::OPTIMIZER_ATTRIBUTES . $nonceAttribute . '>';
        // Znacznik w kodzie strony: pomoc techniczna od razu widzi integrację i jej wersję.
        $html = "\n<!-- CookieOfficer Consent Banner (TYPO3 extension v" . self::VERSION . ") -->\n";
        if ($settings->gcm) {
            $html .= $inline . "\n" . self::gcmDefault($projectId, $settings->signals()) . "\n</script>\n";
        }
        // Blok ratunkowy: gdy co.js się nie załaduje, ożywia ręcznie zagatowane skrypty
        // WYŁĄCZNIE w kategoriach z zapisaną zgodą TEGO serwisu (kontrola z.s w rescue.js).
        $html .= $inline . "\n" . self::inline('rescue.js', $projectId) . "\n</script>\n";
        $src = rtrim($origin, '/') . '/s/' . $projectId . '.js';
        $html .= '<script async src="' . self::attr($src) . '" data-co-id="' . self::attr($projectId) . '" onerror="__coRescue()"'
            . self::OPTIMIZER_ATTRIBUTES
            . ($lang !== '' ? ' data-co-lang="' . self::attr($lang) . '"' : '')
            . $nonceAttribute . "></script>\n";
        return $html;
    }

    /** Kod deklaracji jak declarationSnippet() z engine.ts, z atrybutami dla optymalizatorów (4.8). */
    public static function declarationScript(string $projectId, string $origin, string $nonce = ''): string
    {
        if (!ProjectId::isValid($projectId)) {
            return '';
        }
        return '<script async src="' . self::attr(rtrim($origin, '/') . '/declaration.js') . '" data-co-id="' . self::attr($projectId) . '"'
            . self::OPTIMIZER_ATTRIBUTES
            . ($nonce !== '' ? ' nonce="' . self::attr($nonce) . '"' : '') . '></script>';
    }

    /**
     * Blok stanu domyślnego Consent Mode z wartościami z opcji zaawansowanych.
     *
     * @param array<string, string|int> $signals
     */
    public static function gcmDefault(string $projectId, array $signals): string
    {
        $signals = ConsentSignals::sanitize($signals);
        $js = self::inline('gcm-default.js', $projectId);
        foreach (ConsentSignals::NAMES as $name) {
            $js = str_replace($name . ":'denied'", $name . ":'" . ($signals[$name] === 'granted' ? 'granted' : 'denied') . "'", $js);
        }
        return str_replace('wait_for_update:2000', 'wait_for_update:' . (int)$signals['wait_for_update'], $js);
    }

    /** Treść bloku inline z Resources/Private/Snippet z podstawionym identyfikatorem projektu. */
    public static function inline(string $file, string $projectId): string
    {
        if (!isset(self::$canon[$file])) {
            $path = dirname(__DIR__, 2) . '/Resources/Private/Snippet/' . $file;
            self::$canon[$file] = is_readable($path) ? trim((string)file_get_contents($path)) : '';
        }
        return str_replace('__CO_SITE_ID__', json_encode($projectId, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), self::$canon[$file]);
    }

    private static function attr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
