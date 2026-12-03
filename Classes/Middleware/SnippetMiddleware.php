<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Middleware;

use DataWolves\CookieOfficer\Configuration\SettingsRepository;
use DataWolves\CookieOfficer\Configuration\SiteSettings;
use DataWolves\CookieOfficer\Service\HtmlInjector;
use DataWolves\CookieOfficer\Service\Origin;
use DataWolves\CookieOfficer\Service\SnippetBuilder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\ConsumableNonce;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Wstawia kanoniczny kod CookieOfficer jako pierwszy element <head> każdej strony witryny.
 *
 * Dlaczego middleware, a nie page.headerData albo AssetCollector: PageRenderer drukuje je
 * na końcu <head>, po CSS i JS, a nasz skrypt musi stać przed tagami Google i trackerami
 * (PRZEWODNIK 3.5). Middleware działa na gotowym HTML przy każdym żądaniu, także przy
 * stronie z cache TYPO3, więc ukrycie dla administratorów, ?co_debug=1 i zmiana ID działają
 * od razu, bez czyszczenia cache.
 *
 * Kolejność w stosie (Configuration/RequestMiddlewares.php): wewnątrz content-length-headers
 * (długość liczona już z naszym kodem) i csp-headers (widzimy nonce, nagłówek CSP powstaje
 * po nas). Strony panelu TYPO3 mają osobny stos, więc tam kodu nie ma.
 *
 * Przy okazji, tylko na stronach z naszym kodem:
 * - odnośnik z adresem kończącym się na #cookieofficer-settings dostaje href="#" i data-co-open
 *   (menu, RTE, typolink, PRZEWODNIK 4.8), tak jak we wtyczce WP,
 * - element „Deklaracja plików cookies” dostaje skrypt declaration.js z bieżącym ID.
 */
final class SnippetMiddleware implements MiddlewareInterface
{
    /** Odpowiedź większa niż 10 MB zostaje bez zmian. */
    private const MAX_BYTES = 10485760;

    public function __construct(
        private readonly SettingsRepository $settingsRepository,
        private readonly Context $context,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly LoggerInterface $logger,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Przygotowanie (odczyt ustawień, ukrycie dla administratora, nonce). Błąd po naszej
        // stronie = strona bez banera, ale strona działa: żądanie idzie dalej bez zmian.
        try {
            $plan = $this->prepare($request);
        } catch (\Throwable $e) {
            $this->logger->warning('CookieOfficer: snippet skipped', ['exception' => $e]);
            $plan = null;
        }
        $response = $handler->handle($request);
        if ($plan === null) {
            return $response;
        }
        try {
            return $this->inject($response, $plan) ?? $response;
        } catch (\Throwable $e) {
            $this->logger->warning('CookieOfficer: snippet skipped', ['exception' => $e]);
            return $response;
        }
    }

    /**
     * @return array{settings: SiteSettings, site: Site, nonce: string, lang: string}|null
     */
    private function prepare(ServerRequestInterface $request): ?array
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return null;
        }
        $settings = $this->settingsRepository->get($site);
        if (!$settings->isConnected() || $this->hiddenForAdministrator($request, $settings)) {
            return null;
        }
        // CSP frontendu TYPO3 (domyślnie wyłączony): nonce rezerwujemy PRZED renderowaniem.
        // Na stronie bez innych skryptów inline TYPO3 wyłączyłby nonce w nagłówku i nasze
        // bloki inline zostałyby zablokowane. Atrybutu nie ma, gdy CSP nie działa.
        // consumeInline() jest od jednej z łatek TYPO3 13.4; starsza łatka ma tylko consume().
        $nonce = $request->getAttribute('nonce');
        $nonceValue = '';
        if ($nonce instanceof ConsumableNonce) {
            $nonceValue = method_exists($nonce, 'consumeInline') ? $nonce->consumeInline(Directive::ScriptSrcElem) : $nonce->consume();
        }
        return ['settings' => $settings, 'site' => $site, 'nonce' => $nonceValue, 'lang' => $this->pageLanguage($request, $site, $settings)];
    }

    /** @param array{settings: SiteSettings, site: Site, nonce: string, lang: string} $plan */
    private function inject(ResponseInterface $response, array $plan): ?ResponseInterface
    {
        if (!str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'text/html')) {
            return null;
        }
        $body = $response->getBody();
        $size = $body->getSize();
        // Bardzo duże odpowiedzi (np. wygenerowane eksporty) zostawiamy w spokoju: kopia w pamięci
        // mogłaby przekroczyć memory_limit, a baner na takiej stronie nie jest potrzebny.
        if ($size === 0 || $size > self::MAX_BYTES || !$body->isReadable()) {
            return null;
        }
        $html = (string)$body;
        if (strlen($html) > self::MAX_BYTES) {
            return null;
        }
        $settings = $plan['settings'];
        $origin = Origin::get();
        $result = HtmlInjector::inject(
            $html,
            SnippetBuilder::build($settings->projectId, $settings, $origin, $plan['lang'], $plan['nonce']),
            SnippetBuilder::declarationScript($settings->projectId, $origin, $plan['nonce']),
        );
        if ($result === null) {
            return null;
        }
        return $response->withBody($this->streamFactory->createStream($result))->withoutHeader('Content-Length');
    }

    /**
     * Ukrycie dla zalogowanych administratorów (domyślnie wyłączone, PRZEWODNIK 5.5).
     * „Administrator” to administrator TYPO3, czyli to samo uprawnienie, które otwiera ekran
     * rozszerzenia (moduł z access=admin). Wyjątek: ?co_debug=1 pokazuje baner zawsze.
     */
    private function hiddenForAdministrator(ServerRequestInterface $request, SiteSettings $settings): bool
    {
        if (!$settings->hideAdmins || ($request->getQueryParams()['co_debug'] ?? null) === '1') {
            return false;
        }
        return (bool)$this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false)
            && (bool)$this->context->getPropertyFromAspect('backend.user', 'isAdmin', false);
    }

    /**
     * Język podstrony dla data-co-lang (PRZEWODNIK 5.6). Tylko przy włączonej synchronizacji
     * i witrynie z więcej niż jednym językiem: co.js czyta <html lang> wyłącznie przy
     * automatycznym wykrywaniu w panelu, więc język trzeba wymusić atrybutem.
     */
    private function pageLanguage(ServerRequestInterface $request, Site $site, SiteSettings $settings): string
    {
        if (!$settings->langSync || count($site->getAllLanguages()) < 2) {
            return '';
        }
        $language = $request->getAttribute('language');
        if (!$language instanceof SiteLanguage) {
            return '';
        }
        $locale = $language->getLocale();
        $name = strtolower(str_replace('_', '-', $locale->getName()));
        if (preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $name)) {
            return $name;
        }
        $code = strtolower($locale->getLanguageCode());
        return preg_match('/^[a-z]{2,3}$/', $code) ? $code : '';
    }
}
