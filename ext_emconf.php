<?php

// Metadane dla trybu klasycznego TYPO3 13.4 i dla TER. TYPO3 14 czyta composer.json
// (ma wersję i providesPackages), więc tego pliku nie potrzebuje. Wersja jak w composer.json.
$EM_CONF[$_EXTKEY] = [
    'title' => 'CookieOfficer',
    'description' => 'Cookie banner adapted to GDPR, CCPA and other regulations. Google Consent Mode v2 integration. Automatic cookie scanning and blocking. Free plan available. Setup in minutes.',
    'category' => 'fe',
    'author' => 'CookieOfficer',
    'author_company' => 'DataWolves',
    'author_email' => 'contact@cookieofficer.com',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.5.99',
            'typo3' => '13.4.0-14.99.99',
            'backend' => '13.4.0-14.99.99',
            'frontend' => '13.4.0-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
    'autoload' => [
        'psr-4' => [
            'DataWolves\\CookieOfficer\\' => 'Classes/',
        ],
    ],
];
