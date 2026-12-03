<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Service;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Adres strony głównej i domena witryny TYPO3 (plakietka, krok 1, sprawdzenie instalacji,
 * tryb debugowania).
 *
 * Bierzemy bazę języka domyślnego: TYPO3 łączy ją z bazą witryny i stosuje baseVariants
 * (domena bywa ustawiona tylko na poziomie języka, przy bazie witryny "/"). Gdy i ona nie ma
 * domeny, bierzemy schemat i domenę z bieżącego żądania do panelu (normalizedParams).
 */
final class SiteUrls
{
    public static function homeUrl(Site $site, ?ServerRequestInterface $request = null): string
    {
        $base = $site->getDefaultLanguage()->getBase();
        $host = $base->getHost();
        $scheme = $base->getScheme();
        $path = $base->getPath();
        $origin = '';
        if ($host !== '') {
            $origin = ($scheme !== '' ? $scheme : self::requestScheme($request)) . '://' . $host . ($base->getPort() !== null ? ':' . $base->getPort() : '');
        } else {
            $params = $request?->getAttribute('normalizedParams');
            if ($params instanceof NormalizedParams) {
                $origin = rtrim($params->getRequestHost(), '/');
            }
        }
        if ($origin === '') {
            return '';
        }
        return $origin . '/' . ltrim(rtrim($path, '/') . '/', '/');
    }

    /** Domena (host) strony głównej albo '' gdy nieznana (np. w wierszu poleceń bez domeny w bazie). */
    public static function host(Site $site, ?ServerRequestInterface $request = null): string
    {
        return (string)parse_url(self::homeUrl($site, $request), PHP_URL_HOST);
    }

    /** Adres trybu debugowania: strona główna z ?co_debug=1 (PRZEWODNIK 5.7). */
    public static function debugUrl(Site $site, ?ServerRequestInterface $request = null): string
    {
        $home = self::homeUrl($site, $request);
        return $home === '' ? '' : $home . (str_contains($home, '?') ? '&' : '?') . 'co_debug=1';
    }

    private static function requestScheme(?ServerRequestInterface $request): string
    {
        $params = $request?->getAttribute('normalizedParams');
        return $params instanceof NormalizedParams && !$params->isHttps() ? 'http' : 'https';
    }
}
