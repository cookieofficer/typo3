<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Controller;

use DataWolves\CookieOfficer\Configuration\ConsentSignals;
use DataWolves\CookieOfficer\Configuration\ProjectId;
use DataWolves\CookieOfficer\Configuration\SettingsRepository;
use DataWolves\CookieOfficer\Service\ProjectChecker;
use DataWolves\CookieOfficer\Service\SetupChecker;
use DataWolves\CookieOfficer\Service\SiteUrls;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Ekran rozszerzenia (moduł Sites > CookieOfficer). Układ, teksty i kolory jak we wtyczce WP
 * 1.0.0 (PRZEWODNIK, rozdział 4): stan niepodłączony z dwiema ścieżkami albo zakładki
 * Przegląd i Ustawienia. Instalacja z kilkoma witrynami dostaje listę witryn (wzór Webflow).
 *
 * Każda akcja zapisu to osobna trasa POST modułu: TYPO3 sprawdza token CSRF trasy
 * i uprawnienie do modułu (tylko administratorzy, Configuration/Backend/Modules.php).
 * Po zapisie przekierowanie na ekran (bez ponownego wysłania formularza przy odświeżeniu),
 * a komunikat czeka w sesji użytkownika panelu i pokazuje się raz, w naszym pasku.
 */
#[AsController]
final class ModuleController
{
    private const LANG = 'LLL:EXT:cookieofficer/Resources/Private/Language/locallang.xlf:';
    private const SESSION_ALERT = 'cookieofficer.alert';
    private const UTM = 'utm_source=typo3&utm_medium=plugin';

    /** Klucze tekstów ekranu (locallang.xlf); w szablonie jako {l.<klucz>}. */
    private const LABELS = [
        'badge.disconnected', 'top.partner', 'top.partnerTitle', 'top.panel', 'newTab',
        'tab.overview', 'tab.settings',
        'connect.title', 'connect.lead', 'path.new', 'path.newSub', 'path.have', 'path.haveSub',
        'step1.title', 'step1.button', 'step2.label', 'step2.button', 'step2.helpLink', 'step2.idHelp',
        'status.title', 'status.lead', 'status.check', 'status.checkAgain',
        'look.title', 'look.text', 'look.link',
        'extras.title', 'decl.title', 'decl.text', 'decl.link', 'link.title',
        'settings.title', 'settings.idLabel', 'settings.change', 'settings.disconnect', 'settings.confirm', 'settings.cancel',
        'gcm.desc', 'adv.summary', 'hideAdmins.title', 'hideAdmins.desc', 'lang.title', 'lang.desc',
        'debug.title', 'debug.desc', 'debug.button', 'settings.save',
        'foot.by', 'foot.docs', 'foot.help', 'foot.feedback',
        'sites.all', 'sites.title', 'sites.lead', 'sites.choose', 'sites.none',
    ];

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly SiteFinder $siteFinder,
        private readonly SettingsRepository $settings,
        private readonly ProjectChecker $projectChecker,
        private readonly SetupChecker $setupChecker,
        private readonly UriBuilder $uriBuilder,
        private readonly FlashMessageService $flashMessageService,
        private readonly PageRenderer $pageRenderer,
    ) {}

    public function indexAction(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        // Cudze komunikaty (kolejka core.template.flashMessages) nie pokazują się na naszym
        // ekranie: podpinamy własną, pustą kolejkę. Nasze komunikaty rysujemy sami (PRZEWODNIK 4.2).
        $view->setFlashMessageQueue($this->flashMessageService->getMessageQueueByIdentifier('cookieofficer.module'));
        $view->setTitle('CookieOfficer');
        $this->pageRenderer->addCssFile('EXT:cookieofficer/Resources/Public/Css/module.css');

        $sites = $this->siteFinder->getAllSites();
        $alert = $this->takeAlert();
        $query = $request->getQueryParams();
        $siteParam = is_string($query['site'] ?? null) ? $query['site'] : '';
        $site = null;
        if ($siteParam !== '') {
            $site = $sites[$siteParam] ?? null;
            if ($site === null) {
                $alert = ['ok' => false, 'text' => $this->label('msg.noSite')];
            }
        } elseif (count($sites) === 1) {
            $site = reset($sites);
        }
        $pl = $this->isPolish();
        $links = $this->links($pl);
        $variables = [
            'l' => $this->labels(),
            'lookLink' => $this->label('look.link') . ' →',
            'links' => $links,
            'alert' => $alert,
            'multi' => count($sites) > 1,
            'allSitesUrl' => (string)$this->uriBuilder->buildUriFromRoute('cookieofficer'),
            'noSites' => $sites === [],
            'site' => null,
        ];
        if ($site === null) {
            $variables['siteList'] = $this->siteList($sites, $request);
            $view->assignMultiple($variables);
            return $view->renderResponse('Module/Index');
        }
        $identifier = $site->getIdentifier();
        $settings = $this->settings->get($site);
        $connected = $settings->isConnected();
        $tab = ($connected && ($query['tab'] ?? null) === 'settings') ? 'settings' : 'overview';
        $host = SiteUrls::host($site, $request);
        $check = $connected ? $this->settings->getCheck($site) : null;
        $variables['site'] = [
            'identifier' => $identifier,
            'host' => $host,
            'connected' => $connected,
            'projectId' => $settings->projectId,
            'tab' => $tab,
            'badge' => sprintf($this->label('badge.connected'), $host !== '' ? $host : $identifier),
            'step1Text' => $this->split($host !== '' ? $this->label('step1.text') : $this->label('step1.textNoHost'), $host),
            'stepOf1' => sprintf($this->label('step'), 1, 2),
            'stepOf2' => sprintf($this->label('step'), 2, 2),
            'help' => $this->split($this->label('step2.help')),
            'linkText' => $this->split($this->label('link.text')),
            'check' => $check === null ? null : $this->presentCheck($check),
            'gcm' => $settings->gcm,
            'hideAdmins' => $settings->hideAdmins,
            'langSync' => $settings->langSync,
            'multilingual' => count($site->getAllLanguages()) > 1,
            'signals' => $this->presentSignals($settings->signals()),
            'wait' => (int)$settings->signals()['wait_for_update'],
            'debugUrl' => SiteUrls::debugUrl($site, $request),
            'urls' => [
                'overview' => (string)$this->uriBuilder->buildUriFromRoute('cookieofficer', ['site' => $identifier]),
                'settings' => (string)$this->uriBuilder->buildUriFromRoute('cookieofficer', ['site' => $identifier, 'tab' => 'settings']),
                'connect' => (string)$this->uriBuilder->buildUriFromRoute('cookieofficer.connect'),
                'save' => (string)$this->uriBuilder->buildUriFromRoute('cookieofficer.save'),
                'disconnect' => (string)$this->uriBuilder->buildUriFromRoute('cookieofficer.disconnect'),
                'check' => (string)$this->uriBuilder->buildUriFromRoute('cookieofficer.check'),
            ],
        ];
        $view->assignMultiple($variables);
        return $view->renderResponse('Module/Index');
    }

    /**
     * Połącz (ekran podłączenia) i Zmień (zakładka Ustawienia): ten sam zapis ID (PRZEWODNIK 6.1).
     * Pusty wpis to błąd, nie rozłączenie. Stare ID zostaje przy każdym błędzie.
     */
    public function connectAction(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->siteFromBody($request);
        $body = (array)$request->getParsedBody();
        $returnTab = ($body['tab'] ?? '') === 'settings' ? 'settings' : '';
        if ($site === null) {
            return $this->back(null, ['ok' => false, 'text' => $this->label('msg.noSite')]);
        }
        $raw = is_string($body['projectId'] ?? null) ? $body['projectId'] : '';
        if (trim($raw) === '') {
            return $this->back($site, ['ok' => false, 'text' => $this->label('msg.empty')], $returnTab);
        }
        $id = ProjectId::extract($raw);
        if ($id === '') {
            return $this->back($site, ['ok' => false, 'text' => $this->label('msg.badFormat')], $returnTab);
        }
        $current = $this->settings->get($site)->projectId;
        // Projekt sprawdzamy tylko przy zmianie ID; 404 blokuje, reszta przepuszcza (6.2).
        if ($id !== $current && !$this->projectChecker->exists($id)) {
            return $this->back($site, ['ok' => false, 'text' => $this->label('msg.notFound')], $returnTab);
        }
        try {
            $this->settings->saveProjectId($site, $id);
        } catch (\Throwable) {
            return $this->back($site, ['ok' => false, 'text' => $this->label('msg.saveFailed')], $returnTab);
        }
        return $this->back($site, ['ok' => true, 'text' => $this->label('msg.saved')], $returnTab);
    }

    /** Zapisz zmiany: przełączniki i opcje zaawansowane. Nie zmienia ID, nie sprawdza projektu. */
    public function saveAction(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->siteFromBody($request);
        if ($site === null) {
            return $this->back(null, ['ok' => false, 'text' => $this->label('msg.noSite')]);
        }
        $body = (array)$request->getParsedBody();
        // Pole wyboru: zaznaczone przychodzi jako '1', odznaczone nie przychodzi wcale.
        $flag = static fn(string $name): bool => ($body[$name] ?? null) === '1';
        $current = $this->settings->get($site);
        try {
            $this->settings->saveFlags(
                $site,
                $flag('gcm'),
                $flag('hideAdmins'),
                // Witryna jednojęzyczna nie ma przełącznika: zostaje zapisany stan.
                array_key_exists('langSyncShown', $body) ? $flag('langSync') : $current->langSync,
                isset($body['signals']) && is_array($body['signals']) ? $body['signals'] : null,
            );
        } catch (\Throwable) {
            return $this->back($site, ['ok' => false, 'text' => $this->label('msg.saveFailed')], 'settings');
        }
        return $this->back($site, ['ok' => true, 'text' => $this->label('msg.saved')], 'settings');
    }

    /** Rozłącz: osobny formularz z potwierdzeniem w oknie TYPO3; kasuje ID i wynik sprawdzenia. */
    public function disconnectAction(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->siteFromBody($request);
        if ($site === null) {
            return $this->back(null, ['ok' => false, 'text' => $this->label('msg.noSite')]);
        }
        try {
            $this->settings->disconnect($site);
        } catch (\Throwable) {
            return $this->back($site, ['ok' => false, 'text' => $this->label('msg.saveFailed')], 'settings');
        }
        return $this->back($site, ['ok' => true, 'text' => $this->label('msg.saved')]);
    }

    /** Sprawdź instalację: pobiera stronę główną witryny i zapisuje wynik (PRZEWODNIK 4.5). */
    public function checkAction(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->siteFromBody($request);
        if ($site === null) {
            return $this->back(null, ['ok' => false, 'text' => $this->label('msg.noSite')]);
        }
        if ($this->settings->get($site)->isConnected()) {
            $home = SiteUrls::homeUrl($site, $request);
            $this->setupChecker->run($site, $home);
        }
        return $this->back($site, null);
    }

    private function siteFromBody(ServerRequestInterface $request): ?Site
    {
        $identifier = ((array)$request->getParsedBody())['site'] ?? null;
        if (!is_string($identifier) || $identifier === '') {
            return null;
        }
        try {
            return $this->siteFinder->getSiteByIdentifier($identifier);
        } catch (SiteNotFoundException) {
            return null;
        }
    }

    /** @param array{ok: bool, text: string}|null $alert */
    private function back(?Site $site, ?array $alert, string $tab = ''): ResponseInterface
    {
        if ($alert !== null) {
            $this->backendUser()?->setAndSaveSessionData(self::SESSION_ALERT, $alert);
        }
        $params = $site !== null ? ['site' => $site->getIdentifier()] : [];
        if ($tab === 'settings' && $site !== null && $this->settings->get($site)->isConnected()) {
            $params['tab'] = 'settings';
        }
        return new RedirectResponse((string)$this->uriBuilder->buildUriFromRoute('cookieofficer', $params), 303);
    }

    /** @return array{ok: bool, text: string}|null */
    private function takeAlert(): ?array
    {
        $user = $this->backendUser();
        $alert = $user?->getSessionData(self::SESSION_ALERT);
        if ($alert !== null) {
            $user->setAndSaveSessionData(self::SESSION_ALERT, null);
        }
        return is_array($alert) && isset($alert['text']) ? ['ok' => (bool)($alert['ok'] ?? false), 'text' => (string)$alert['text']] : null;
    }

    /**
     * @param array<string, Site> $sites
     * @return list<array<string, mixed>>
     */
    private function siteList(array $sites, ServerRequestInterface $request): array
    {
        $list = [];
        foreach ($sites as $identifier => $site) {
            $settings = $this->settings->get($site);
            $host = SiteUrls::host($site, $request);
            $title = (string)($site->getConfiguration()['websiteTitle'] ?? '');
            $list[] = [
                'title' => $title !== '' ? $title : $identifier,
                'host' => $host !== '' ? $host : $identifier,
                'connected' => $settings->isConnected(),
                'badge' => sprintf($this->label('badge.connected'), $settings->projectId),
                'url' => (string)$this->uriBuilder->buildUriFromRoute('cookieofficer', ['site' => $identifier]),
            ];
        }
        return $list;
    }

    /**
     * Wynik sprawdzenia do szablonu: teksty punktów, „Sprawdzono X temu”, komunikat błędu.
     *
     * @param array<string, mixed> $check
     * @return array<string, mixed>
     */
    private function presentCheck(array $check): array
    {
        $error = (string)($check['error'] ?? '');
        $errorText = '';
        if ($error !== '') {
            if (!empty($check['ssl'])) {
                $errorText = $this->label('error.ssl');
            } elseif (!empty($check['server'])) {
                $errorText = sprintf($this->label('error.server'), $error);
            } else {
                $errorText = sprintf($this->label('error.other'), $error);
            }
        }
        $items = [];
        foreach ((array)($check['items'] ?? []) as $item) {
            $key = (string)($item['key'] ?? '');
            if (!in_array($key, ['project', 'script', 'first', 'gcm'], true)) {
                continue;
            }
            $ok = (bool)($item['ok'] ?? false);
            $text = $ok ? ($key === 'project' ? '' : $this->label('check.' . $key . '.ok')) : $this->label('check.' . $key . '.bad');
            if ($key === 'first' && !$ok) {
                $extra = (string)($item['extra'] ?? '');
                $text = sprintf($text, $extra !== '' ? ' (' . $extra . ')' : '');
            }
            $items[] = ['ok' => $ok, 'title' => $this->label('check.' . $key . '.title'), 'text' => $text];
        }
        return [
            'when' => sprintf($this->label('status.checkedAgo'), $this->ago((int)($check['time'] ?? time()))),
            'error' => $errorText,
            'items' => $items,
        ];
    }

    /**
     * @param array<string, string|int> $signals
     * @return list<array{name: string, granted: bool}>
     */
    private function presentSignals(array $signals): array
    {
        $list = [];
        foreach (ConsentSignals::NAMES as $name) {
            $list[] = ['name' => $name, 'granted' => ($signals[$name] ?? 'denied') === 'granted'];
        }
        return $list;
    }

    /** „5 minut”, „2 godziny”, „3 dni” z odmianą jak w aplikacji Webflow (PRZEWODNIK 4.5). */
    private function ago(int $time): string
    {
        $minutes = max(1, (int)round((time() - $time) / 60));
        if ($minutes < 60) {
            [$n, $forms] = [$minutes, ['time.minute', 'time.minutes2', 'time.minutes5']];
        } elseif ($minutes < 1440) {
            [$n, $forms] = [(int)round($minutes / 60), ['time.hour', 'time.hours2', 'time.hours5']];
        } else {
            [$n, $forms] = [(int)round($minutes / 1440), ['time.day', 'time.days2', 'time.days5']];
        }
        if ($n === 1) {
            $form = $forms[0];
        } elseif (!$this->isPolish()) {
            $form = $forms[1];
        } else {
            $d = $n % 10;
            $s = $n % 100;
            $form = ($d >= 2 && $d <= 4 && ($s < 12 || $s > 14)) ? $forms[1] : $forms[2];
        }
        return $n . ' ' . $this->label($form);
    }

    /**
     * Adresy zewnętrzne (PRZEWODNIK 8.3). utm_source mówi panelowi i landingowi, że ruch
     * przyszedł z rozszerzenia TYPO3. Bez utm_campaign (to parametr akcji promocyjnych).
     *
     * @return array<string, string>
     */
    private function links(bool $pl): array
    {
        $site = $pl ? 'https://cookieofficer.pl/' : 'https://cookieofficer.com/';
        return [
            'register' => 'https://app.cookieofficer.com/register?' . self::UTM,
            'panel' => 'https://app.cookieofficer.com/',
            'install' => 'https://app.cookieofficer.com/dashboard/install',
            'banner' => 'https://app.cookieofficer.com/dashboard/banner',
            'declHelp' => $site . ($pl ? 'pomoc/deklaracja-cookies/deklaracja-cookies-na-stronie' : 'help/cookie-declaration/cookie-declaration-on-your-website') . '?' . self::UTM,
            'idHelp' => $site . ($pl ? 'pomoc/implementacja/identyfikator-projektu' : 'help/implementation/project-id') . '?' . self::UTM,
            'partner' => $site . ($pl ? 'partnerzy' : 'partners') . '?' . self::UTM,
            'docs' => $site . ($pl ? 'pomoc/implementacja/wdrozenie-cookieofficer-typo3' : 'help/implementation/setting-up-cookieofficer-on-typo3') . '?' . self::UTM,
            'help' => $site . ($pl ? 'kontakt' : 'contact') . '?' . self::UTM,
            // Ta sama strona kontaktu co „Pomoc”; utm_content odróżnia link z opiniami w statystykach.
            'feedback' => $site . ($pl ? 'kontakt' : 'contact') . '?' . self::UTM . '&utm_content=feedback',
        ];
    }

    /**
     * Teksty ekranu jako zagnieżdżona tablica: klucz "status.title" to {l.status.title}.
     *
     * @return array<string, mixed>
     */
    private function labels(): array
    {
        $labels = [];
        foreach (self::LABELS as $key) {
            $node = &$labels;
            foreach (explode('.', $key) as $part) {
                $node = &$node[$part];
            }
            $node = $this->label($key);
            unset($node);
        }
        return $labels;
    }

    /**
     * Tekst z jednym %s rozcięty na część przed i po wartości (wartość wstawia szablon,
     * np. jako link albo <code>), żeby Fluid escapował każdą część osobno.
     *
     * @return array{before: string, after: string, value: string}
     */
    private function split(string $text, string $value = ''): array
    {
        $parts = explode('%s', $text, 2);
        return ['before' => $parts[0], 'after' => $parts[1] ?? '', 'value' => $value];
    }

    private function label(string $key): string
    {
        return $this->languageService()->sL(self::LANG . $key);
    }

    /** Polski panel = linki na cookieofficer.pl; każdy inny język = cookieofficer.com (PRZEWODNIK 8.1). */
    private function isPolish(): bool
    {
        return $this->languageService()->getLocale()?->getLanguageCode() === 'pl';
    }

    private function languageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    private function backendUser(): ?BackendUserAuthentication
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        return $user instanceof BackendUserAuthentication ? $user : null;
    }
}
