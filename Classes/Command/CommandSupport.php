<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Command;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Wspólne elementy poleceń `typo3 cookieofficer:*` (odpowiednik WP-CLI, PRZEWODNIK 6.5).
 * Teksty po angielsku (wiersz poleceń nie ma użytkownika panelu ani jego języka).
 */
final class CommandSupport
{
    private const LANG = 'LLL:EXT:cookieofficer/Resources/Private/Language/locallang.xlf:';

    private ?LanguageService $languageService = null;

    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function label(string $key): string
    {
        $this->languageService ??= $this->languageServiceFactory->create('en');
        return $this->languageService->sL(self::LANG . $key);
    }

    /**
     * Witryna z argumentu. Bez argumentu: jedyna witryna instalacji.
     *
     * @throws \RuntimeException z tekstem dla użytkownika, gdy witryny nie da się ustalić
     */
    public function site(?string $identifier): Site
    {
        $sites = $this->siteFinder->getAllSites();
        if ($identifier === null || $identifier === '') {
            if (count($sites) === 1) {
                return reset($sites);
            }
            if ($sites === []) {
                throw new \RuntimeException($this->label('sites.none'));
            }
            throw new \RuntimeException(sprintf($this->label('cli.chooseSite'), implode(', ', array_keys($sites))));
        }
        try {
            return $this->siteFinder->getSiteByIdentifier($identifier);
        } catch (SiteNotFoundException) {
            throw new \RuntimeException(sprintf($this->label('cli.unknownSite'), $identifier));
        }
    }
}
