<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Configuration;

/**
 * Wartości domyślne sygnałów Google Consent Mode z opcji zaawansowanych.
 *
 * Sześć sygnałów: 'granted' tylko gdy przyszło dokładnie 'granted', wszystko inne 'denied'.
 * security_storage jest zawsze 'granted' (jak w szablonie GTM) i nie ma pola.
 * wait_for_update: puste albo niedodatnie = 2000, poniżej 100 = 100, bez górnego limitu.
 * Wzór: cookieofficer_sanitize_gcm_signals() we wtyczce WP (PRZEWODNIK, 2.4).
 */
final class ConsentSignals
{
    public const NAMES = [
        'ad_storage',
        'ad_user_data',
        'ad_personalization',
        'analytics_storage',
        'functionality_storage',
        'personalization_storage',
    ];

    public const DEFAULT_WAIT = 2000;

    /**
     * @param mixed $raw wartości z formularza albo z zapisu; null = pola nie było w formularzu,
     *                   wtedy zostają wartości zapisane ($saved), a nie domyślne
     * @param array<string, mixed> $saved
     * @return array<string, string|int>
     */
    public static function sanitize(mixed $raw, array $saved = []): array
    {
        if ($raw === null) {
            $raw = $saved;
        }
        $raw = is_array($raw) ? $raw : [];
        $result = [];
        foreach (self::NAMES as $name) {
            $result[$name] = (isset($raw[$name]) && $raw[$name] === 'granted') ? 'granted' : 'denied';
        }
        $wait = isset($raw['wait_for_update']) && is_scalar($raw['wait_for_update']) ? (int)$raw['wait_for_update'] : 0;
        $result['wait_for_update'] = $wait > 0 ? max(100, $wait) : self::DEFAULT_WAIT;
        return $result;
    }

    /** @return array<string, string|int> wszystko 'denied' i 2000 ms, czyli kanon z gcm-default.js */
    public static function defaults(): array
    {
        return self::sanitize([]);
    }
}
