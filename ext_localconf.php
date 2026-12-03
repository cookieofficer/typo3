<?php

declare(strict_types=1);

defined('TYPO3') or die();

// Renderowanie elementu „Deklaracja plików cookies”. addTypoScriptSetup trafia do każdej
// witryny (z szablonem sys_template i z zestawami witryny), bez dołączania szablonu
// statycznego i bez zależności od fluid_styled_content. Skrypt declaration.js dokłada
// SnippetMiddleware z bieżącym ID projektu.
\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTypoScriptSetup(
    'tt_content.cookieofficer_declaration = USER
tt_content.cookieofficer_declaration.userFunc = DataWolves\CookieOfficer\Frontend\DeclarationElement->render'
);

// Tryb debugowania (?co_debug=1, PRZEWODNIK 5.7) i wyjątek od ukrycia dla administratorów.
// Nowe instalacje TYPO3 mają włączone sprawdzanie cHash: nieznany parametr w adresie daje 404.
// Parametr nie zmienia treści strony (czyta go tylko SnippetMiddleware i co.js), więc
// wyłączamy go z cHash, tak jak TYPO3 robi to z parametrami utm_* i mtm_*.
$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'][] = 'co_debug';
