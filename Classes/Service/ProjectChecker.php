<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Service;

use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Czy projekt o tym ID istnieje w silniku (PRZEWODNIK, 6.2).
 *
 * Pytamy o publiczny skrypt /s/<id>.js: 404 znaczy, że projektu nie ma. Każda inna odpowiedź,
 * także brak połączenia, przepuszcza zapis. Chwilowa awaria po naszej stronie i serwer bez
 * połączeń wychodzących nie mogą blokować klientowi podłączenia.
 */
final class ProjectChecker
{
    /** @var array<string, bool> pamięć wyniku w obrębie żądania */
    private array $cache = [];

    public function __construct(private readonly RequestFactory $requestFactory) {}

    public function exists(string $projectId): bool
    {
        if (isset($this->cache[$projectId])) {
            return $this->cache[$projectId];
        }
        try {
            $response = $this->requestFactory->request(Origin::get() . '/s/' . rawurlencode($projectId) . '.js', 'GET', [
                'timeout' => 5,
                'connect_timeout' => 5,
                'allow_redirects' => ['max' => 2],
                'http_errors' => false,
            ]);
            $exists = $response->getStatusCode() !== 404;
        } catch (\Throwable) {
            $exists = true;
        }
        return $this->cache[$projectId] = $exists;
    }
}
