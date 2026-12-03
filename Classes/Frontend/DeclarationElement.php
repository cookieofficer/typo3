<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Frontend;

use TYPO3\CMS\Core\Attribute\AsAllowedCallable;

/**
 * Element treści „Deklaracja plików cookies” (CType cookieofficer_declaration).
 *
 * Renderuje tylko kontener z declarationSnippet() (engine.ts). Skrypt declaration.js
 * z bieżącym ID dokłada SnippetMiddleware, bo treść elementu trafia do cache strony,
 * a ID może się zmienić. Inny id kontenera = declaration.js nie znajdzie miejsca na tabelę.
 */
final class DeclarationElement
{
    #[AsAllowedCallable]
    public function render(mixed $content = '', mixed $configuration = []): string
    {
        return '<div id="co-cookie-declaration"></div>';
    }
}
