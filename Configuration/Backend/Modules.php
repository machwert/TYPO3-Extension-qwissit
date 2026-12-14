<?php

/*
 * The backend module "Qwissit" from TYPO3 12 on (11: ext_tables.php).
 */

return [
    'web_qwissit' => [
        'parent' => 'web',
        'position' => ['bottom'],
        'access' => 'user',
        'path' => '/module/web/qwissit',
        'iconIdentifier' => 'qwissit-module',
        'labels' => 'LLL:EXT:qwissit/Resources/Private/Language/locallang_mod.xlf',
        'inheritNavigationComponentFromMainModule' => false,
        'routes' => [
            '_default' => [
                'target' => \Makewert\Qwissit\Backend\ModuleController::class . '::handle',
            ],
        ],
    ],
];
