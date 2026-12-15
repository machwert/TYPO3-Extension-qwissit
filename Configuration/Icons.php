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
    // fill="currentColor": light in the dark scheme of TYPO3 14 where the icon is inline (module menu, wizard).
    'qwissit-module' => [
        'provider' => \TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider::class,
        'source' => 'EXT:qwissit/Resources/Public/Icons/Extension.svg',
    ],
];
