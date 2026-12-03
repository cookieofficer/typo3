<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Configuration;

/**
 * Ustawienia rozszerzenia dla jednej witryny TYPO3 (PRZEWODNIK, 2.1).
 *
 * Brak zapisu = wartość domyślna, a nie „wyłączone”: GCM włączony, ukrywanie dla
 * administratorów wyłączone, synchronizacja języka włączona, sygnały jak w kanonie.
 * Wykluczeń cache nie ma: kod wstawia middleware na gotowym HTML, poza agregacją
 * i kompresją JS TYPO3 (README, „Czego nie ma i dlaczego”).
 */
final class SiteSettings
{
    /**
     * @param array<string, string|int> $signals
     */
    public function __construct(
        public readonly string $projectId = '',
        public readonly bool $gcm = true,
        public readonly bool $hideAdmins = false,
        public readonly bool $langSync = true,
        public readonly array $signals = [],
    ) {}

    /** @param array<string, mixed> $data zapis z rejestru (sys_registry) */
    public static function fromArray(array $data): self
    {
        $flag = static fn(string $key, bool $default): bool => array_key_exists($key, $data) ? (bool)$data[$key] : $default;
        return new self(
            ProjectId::normalize(is_string($data['projectId'] ?? null) ? $data['projectId'] : ''),
            $flag('gcm', true),
            $flag('hideAdmins', false),
            $flag('langSync', true),
            ConsentSignals::sanitize(is_array($data['signals'] ?? null) ? $data['signals'] : []),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'projectId' => $this->projectId,
            'gcm' => $this->gcm,
            'hideAdmins' => $this->hideAdmins,
            'langSync' => $this->langSync,
            'signals' => ConsentSignals::sanitize($this->signals),
        ];
    }

    public function isConnected(): bool
    {
        return $this->projectId !== '';
    }

    public function withProjectId(string $projectId): self
    {
        return new self($projectId, $this->gcm, $this->hideAdmins, $this->langSync, $this->signals);
    }

    /** @param array<string, string|int> $signals */
    public function withFlags(bool $gcm, bool $hideAdmins, bool $langSync, array $signals): self
    {
        return new self($this->projectId, $gcm, $hideAdmins, $langSync, $signals);
    }

    /** @return array<string, string|int> */
    public function signals(): array
    {
        return ConsentSignals::sanitize($this->signals);
    }
}
