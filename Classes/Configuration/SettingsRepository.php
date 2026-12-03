<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Configuration;

use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Zapis ustawień rozszerzenia per witryna TYPO3 w rejestrze (tabela sys_registry).
 *
 * Dlaczego rejestr, a nie ustawienia witryny (config/sites/<witryna>/settings.yaml): ekran
 * zapisuje w czasie działania, a katalog config/ bywa tylko do odczytu albo nadpisywany przy
 * wdrożeniu; zapis ustawień witryny z kodu to wewnętrzne API TYPO3 (SiteWriter, @internal).
 * Skutek opisany w README: kopia bazy (np. produkcja -> staging) przenosi ID projektu.
 *
 * Klucze: site.<uid strony głównej> (ID i przełączniki), check.<uid strony głównej> (wynik
 * ostatniego sprawdzenia instalacji). Przestrzeń nazw: cookieofficer. Klucz to uid strony
 * głównej witryny, a nie jej identyfikator: identyfikator można zmienić w module Sites,
 * a strony głównej witryny nie (rootPageId jest tylko do odczytu).
 *
 * Zasady z PRZEWODNIK 2.2: zapis ID nie zmienia przełączników, zapis przełączników nie
 * zmienia ID, brak pola sygnałów w formularzu = zostają zapisane wartości.
 */
final class SettingsRepository
{
    public const NAMESPACE = 'cookieofficer';

    /** @var array<string, SiteSettings> pamięć w obrębie żądania (middleware czyta na każdej odsłonie) */
    private array $cache = [];

    public function __construct(private readonly Registry $registry) {}

    public function get(Site $site): SiteSettings
    {
        $key = self::key($site);
        if (!isset($this->cache[$key])) {
            $data = $this->read('site.' . $key);
            $this->cache[$key] = SiteSettings::fromArray(is_array($data) ? $data : []);
        }
        return $this->cache[$key];
    }

    /** Klucz witryny w rejestrze: uid strony głównej (nie zmienia się przy zmianie identyfikatora). */
    public static function key(Site $site): string
    {
        return (string)$site->getRootPageId();
    }

    /** Zapis samego ID (Połącz, Zmień). Zmiana ID kasuje wynik sprawdzenia instalacji. */
    public function saveProjectId(Site $site, string $projectId): void
    {
        $current = $this->get($site);
        $this->write($site, $current->withProjectId($projectId));
        if ($current->projectId !== $projectId) {
            $this->registry->remove(self::NAMESPACE, 'check.' . self::key($site));
        }
    }

    /** Rozłączenie: kasuje ID i wynik sprawdzenia; przełączniki i sygnały zostają (PRZEWODNIK 6.3). */
    public function disconnect(Site $site): void
    {
        $this->write($site, $this->get($site)->withProjectId(''));
        $this->registry->remove(self::NAMESPACE, 'check.' . self::key($site));
    }

    /**
     * Zapis przełączników (Zapisz zmiany). Nie zmienia ID i nie sprawdza projektu.
     *
     * @param mixed $signals pola opcji zaawansowanych z formularza; null = nie było ich w formularzu
     */
    public function saveFlags(Site $site, bool $gcm, bool $hideAdmins, bool $langSync, mixed $signals): void
    {
        $current = $this->get($site);
        $this->write($site, $current->withFlags($gcm, $hideAdmins, $langSync, ConsentSignals::sanitize($signals, $current->signals())));
    }

    /** @return array<string, mixed>|null */
    public function getCheck(Site $site): ?array
    {
        $check = $this->read('check.' . self::key($site));
        return is_array($check) ? $check : null;
    }

    /** @param array<string, mixed> $check */
    public function saveCheck(Site $site, array $check): void
    {
        $this->registry->set(self::NAMESPACE, 'check.' . self::key($site), $check);
    }

    /** Sprzątanie przy odinstalowaniu: wszystkie wpisy rozszerzenia (zgody w silniku zostają). */
    public function removeAll(): void
    {
        $this->registry->removeAllByNamespace(self::NAMESPACE);
        $this->cache = [];
    }

    /**
     * Odczyt z rejestru. Uszkodzony wpis (np. ręcznie zmieniony w bazie) TYPO3 zgłasza wyjątkiem
     * przy odczycie całej przestrzeni nazw. Wtedy traktujemy witrynę jak niepodłączoną: strona
     * działa bez banera, ekran rozszerzenia się otwiera, a nowy zapis nadpisuje uszkodzony wpis.
     */
    private function read(string $key): mixed
    {
        try {
            return $this->registry->get(self::NAMESPACE, $key);
        } catch (\Throwable) {
            return null;
        }
    }

    private function write(Site $site, SiteSettings $settings): void
    {
        try {
            $this->registry->set(self::NAMESPACE, 'site.' . self::key($site), $settings->toArray());
        } catch (\Throwable) {
            // Rejestr przed zapisem czyta całą przestrzeń nazw, więc uszkodzony wpis blokuje też
            // zapis. Usuwamy wpis tej witryny (remove() niczego nie czyta) i zapisujemy jeszcze raz.
            $this->registry->remove(self::NAMESPACE, 'site.' . self::key($site));
            $this->registry->remove(self::NAMESPACE, 'check.' . self::key($site));
            $this->registry->set(self::NAMESPACE, 'site.' . self::key($site), $settings->toArray());
        }
        $this->cache[self::key($site)] = $settings;
    }
}
