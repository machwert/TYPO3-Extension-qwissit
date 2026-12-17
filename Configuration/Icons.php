<?php

return [
    'qwissit-quiz' => [
        'provider' => \TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider::class,
        'source' => 'EXT:qwissit/Resources/Public/Icons/Quiz.svg',
    ],
    'qwissit-progress' => [
        'provider' => \TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider::class,
        'source' => 'EXT:qwissit/Resources/Public/Icons/Progress.svg',
    ],
    // The Qwissit logo (2×2 tiles on a rounded square) in one colour, fill="currentColor": light in the dark scheme
    // of TYPO3 14 where the icon is inline (module menu, wizard). TYPO3 12–14.
    'qwissit-module' => [
        'provider' => \TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider::class,
        'source' => 'EXT:qwissit/Resources/Public/Icons/Module.svg',
    ],
    // The logo in its colours: module of TYPO3 11 (coloured module icons there) and the extension icon.
    'qwissit-module-color' => [
        'provider' => \TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider::class,
        'source' => 'EXT:qwissit/Resources/Public/Icons/Extension.svg',
    ],
];
