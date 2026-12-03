<?php

declare(strict_types=1);

use DataWolves\CookieOfficer\Middleware\SnippetMiddleware;

/**
 * Kod CookieOfficer na początku <head> każdej strony (SnippetMiddleware).
 *
 * Pozycja: wewnątrz content-length-headers (długość odpowiedzi liczona już z naszym kodem)
 * i csp-headers (widzimy nonce CSP, nagłówek powstaje po nas). Obie nazwy są wewnętrzne
 * w TYPO3; nieistniejąca nazwa nie psuje kolejności (DependencyOrderingService dodaje pusty
 * węzeł). Kolejność sprawdzona w TYPO3 13.4 i 14.3 (README, „Testy”).
 */
return [
    'frontend' => [
        'datawolves/cookieofficer/snippet' => [
            'target' => SnippetMiddleware::class,
            'after' => [
                'typo3/cms-frontend/content-length-headers',
                'typo3/cms-frontend/csp-headers',
            ],
        ],
    ],
];
