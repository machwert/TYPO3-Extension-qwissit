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
    // The Qwissit logo as 2×2 tiles without the square behind them: two in the text colour (fill="currentColor"), two in
    // blue. TYPO3 14 has an accent colour for icons (--icon-color-accent, bluish): it puts the icon inline in the module
    // menu (source); elsewhere, as in the breadcrumb of the module, it comes from the sprite through <use>, which takes on
    // the colours as well (an <img> would stay black in the dark scheme).
    // TYPO3 11–13 know no such colour and put the SVG inline into the module menu, so currentColor is its text colour
    // and the blue tiles carry the blue of TYPO3 14 directly: on the dark menu of TYPO3 11 and 12 its light blue
    // (primary #205eb5 at 75 % lightness: #93b8ec), on the light menu of TYPO3 13 the darker one (45 %: #2266c3).
    'qwissit-module' => \Makewert\Qwissit\Compat\Typo3Version::atLeast(14) ? [
        'provider' => \TYPO3\CMS\Core\Imaging\IconProvider\SvgSpriteIconProvider::class,
        'source' => 'EXT:qwissit/Resources/Public/Icons/Module.svg',
        'sprite' => 'EXT:qwissit/Resources/Public/Icons/Module-sprite.svg#qwissit-module',
    ] : [
        'provider' => \TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider::class,
        'source' => 'EXT:qwissit/Resources/Public/Icons/Module-'
            . (\Makewert\Qwissit\Compat\Typo3Version::atLeast(13) ? 'light' : 'dark') . '.svg',
    ],
];
