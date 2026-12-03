<?php

declare(strict_types=1);

defined('TYPO3') or die();

// Element treści „Deklaracja plików cookies” (PRZEWODNIK 4.8). Własna grupa „CookieOfficer”
// w kreatorze nowego elementu. Nagłówek służy tylko do rozpoznania elementu w panelu
// (jak w elemencie „HTML”), na stronie jest sam kontener tabeli.
$GLOBALS['TCA']['tt_content']['columns']['CType']['config']['itemGroups']['cookieofficer']
    = 'LLL:EXT:cookieofficer/Resources/Private/Language/locallang_db.xlf:group';

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addRecordType(
    [
        'label' => 'LLL:EXT:cookieofficer/Resources/Private/Language/locallang_db.xlf:declaration.title',
        'description' => 'LLL:EXT:cookieofficer/Resources/Private/Language/locallang_db.xlf:declaration.description',
        'value' => 'cookieofficer_declaration',
        'icon' => 'cookieofficer-declaration',
        'group' => 'cookieofficer',
    ],
    // Bez palet wyglądu (ramka, odstępy): element renderuje sam kontener tabeli, więc te
    // ustawienia nie miałyby żadnego skutku.
    'header;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:header.ALT.html_formlabel',
    [
        'creationOptions' => [
            'saveAndClose' => true,
        ],
    ]
);
