<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Service;

use DataWolves\CookieOfficer\Configuration\SettingsRepository;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Sprawdzenie instalacji (PRZEWODNIK, 4.5 i 4.6).
 *
 * Rozszerzenie pobiera stronę główną witryny tak, jak widzi ją gość (timeout 15 s, najwyżej
 * 3 przekierowania, Accept: text/html), i ocenia, czy nasz skrypt w niej jest, czy stoi
 * przed innymi skryptami i czy jest blok Consent Mode. Wynik zapisujemy z czasem.
 */
final class SetupChecker
{
    /** Strona większa niż 2 MB nie jest potrzebna w całości: <head> jest na początku. */
    private const MAX_BYTES = 2097152;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly ProjectChecker $projectChecker,
        private readonly SettingsRepository $settings,
    ) {}

    /**
     * @return array{time: int, error: string, server?: bool, ssl?: bool, items: list<array{ok: bool, key: string, extra?: string}>}
     */
    public function run(Site $site, string $homeUrl): array
    {
        $settings = $this->settings->get($site);
        $result = ['time' => time(), 'error' => '', 'items' => []];
        try {
            $response = $this->requestFactory->request($homeUrl, 'GET', [
                'timeout' => 15,
                'connect_timeout' => 10,
                'allow_redirects' => ['max' => 3],
                'http_errors' => false,
                'headers' => ['Accept' => 'text/html'],
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                $result['error'] = 'HTTP ' . $status;
                // Błąd serwera (5xx), często tryb konserwacji: hasło ani zapora nie są tu przyczyną.
                $result['server'] = $status >= 500;
                $this->settings->saveCheck($site, $result);
                return $result;
            }
            $body = $response->getBody();
            $html = '';
            while (!$body->eof() && strlen($html) < self::MAX_BYTES) {
                $chunk = $body->read(65536);
                if ($chunk === '') {
                    break;
                }
                $html .= $chunk;
            }
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            $errno = method_exists($e, 'getHandlerContext') ? (int)($e->getHandlerContext()['errno'] ?? 0) : 0;
            if ($errno === 0 && preg_match('/cURL error (\d+)/', $message, $m)) {
                $errno = (int)$m[1];
            }
            // Zły certyfikat SSL to inna przyczyna niż hasło albo zapora i inna poprawka: u firmy hostingowej.
            $result['error'] = self::shortReason($message);
            $result['ssl'] = SetupEvaluator::isSslError($message, $errno);
            $this->settings->saveCheck($site, $result);
            return $result;
        }
        $result['items'] = SetupEvaluator::evaluate(
            $html,
            $settings->projectId,
            $settings->gcm,
            $this->projectChecker->exists($settings->projectId),
        );
        $this->settings->saveCheck($site, $result);
        return $result;
    }

    /**
     * Przyczyna techniczna do komunikatu (PRZEWODNIK 4.6): komunikat cURL bez odsyłacza do
     * dokumentacji Guzzle i bez końcowego „for <adres>”. Nie tniemy na kropce: kropka stoi
     * zwykle w nazwie hosta albo w adresie IP.
     */
    private static function shortReason(string $message): string
    {
        $message = (string)preg_replace('/\s*\(see https?:\/\/[^)]*\)\s*/', ' ', $message);
        $message = trim((string)preg_replace('/\s+for\s+\S+$/', '', trim($message)));
        return mb_substr($message, 0, 160);
    }
}
