<?php

declare(strict_types=1);

use DataWolves\CookieOfficer\Controller\ModuleController;

/**
 * Moduł CookieOfficer w grupie „Sites” (Site Management), obok konfiguracji witryn.
 *
 * Tylko administratorzy (jak konfiguracja witryn w TYPO3): ten sam poziom co manage_options
 * we wtyczce WP. Każda trasa POST jest chroniona tokenem CSRF trasy przez TYPO3.
 */
return [
    'cookieofficer' => [
        'parent' => 'site',
        'access' => 'admin',
        'workspaces' => 'live',
        'path' => '/module/site/cookieofficer',
        'iconIdentifier' => 'module-cookieofficer',
        'labels' => 'LLL:EXT:cookieofficer/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => [
                'target' => ModuleController::class . '::indexAction',
            ],
            'connect' => [
                'target' => ModuleController::class . '::connectAction',
                'methods' => ['POST'],
            ],
            'save' => [
                'target' => ModuleController::class . '::saveAction',
                'methods' => ['POST'],
            ],
            'disconnect' => [
                'target' => ModuleController::class . '::disconnectAction',
                'methods' => ['POST'],
            ],
            'check' => [
                'target' => ModuleController::class . '::checkAction',
                'methods' => ['POST'],
            ],
        ],
    ],
];
