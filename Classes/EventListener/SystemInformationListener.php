<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\EventListener;

use DataWolves\CookieOfficer\Configuration\SettingsRepository;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Backend\Event\SystemInformationToolbarCollectorEvent;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Toolbar\InformationStatus;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Powiadomienie o niepodłączonej integracji (PRZEWODNIK 7) w „Informacjach o systemie”
 * (dzwonek w górnym pasku panelu TYPO3). Decyzja właściciela z 21.11.2026: TYPO3 nie ma
 * paska z krzyżykiem jak WordPress, więc komunikat jest tu i znika sam po podłączeniu.
 *
 * Widzą go tylko administratorzy (TYPO3 pokazuje ten pasek tylko im, a ekran rozszerzenia
 * też jest tylko dla nich). Jeden komunikat, gdy choć jedna witryna nie ma ID projektu.
 */
#[AsEventListener('cookieofficer/system-information')]
final class SystemInformationListener
{
    private const LANG = 'LLL:EXT:cookieofficer/Resources/Private/Language/locallang.xlf:';

    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly SettingsRepository $settings,
        private readonly UriBuilder $uriBuilder,
        private readonly LanguageServiceFactory $languageServiceFactory,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(SystemInformationToolbarCollectorEvent $event): void
    {
        // Błąd po naszej stronie nie może zepsuć górnego paska panelu TYPO3.
        try {
            $this->collect($event);
        } catch (\Throwable $e) {
            $this->logger->warning('CookieOfficer: system information message skipped', ['exception' => $e]);
        }
    }

    private function collect(SystemInformationToolbarCollectorEvent $event): void
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if ($user === null || !$user->isAdmin()) {
            return;
        }
        $sites = $this->siteFinder->getAllSites();
        $notConnected = array_filter($sites, fn($site): bool => !$this->settings->get($site)->isConnected());
        if ($sites === [] || $notConnected === []) {
            return;
        }
        $params = count($sites) > 1 ? [] : ['site' => array_key_first($sites)];
        $lang = $this->languageServiceFactory->createFromUserPreferences($user);
        $url = (string)$this->uriBuilder->buildUriFromRoute('cookieofficer', $params);
        // TYPO3 wypisuje tekst komunikatu bez escapowania, więc escapujemy każdą część sami.
        $text = htmlspecialchars($lang->sL(self::LANG . 'notice.text'))
            . ' <a href="' . htmlspecialchars($url) . '">' . htmlspecialchars($lang->sL(self::LANG . 'notice.button')) . '</a>';
        $event->getToolbarItem()->addSystemMessage($text, InformationStatus::WARNING, 1, 'cookieofficer', http_build_query($params));
    }
}
