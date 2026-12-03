<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'module-cookieofficer' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:cookieofficer/Resources/Public/Icons/module.svg',
    ],
    'cookieofficer-declaration' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:cookieofficer/Resources/Public/Icons/declaration.svg',
    ],
];
