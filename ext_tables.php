<?php

/*
 * Qwissit for TYPO3. License: GPL-2.0-or-later.
 */

defined('TYPO3') or die();

// The backend module in TYPO3 11 (from 12: Configuration/Backend/Modules.php).
if ((new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion() < 12) {
    // @extensionScannerIgnoreLine v11 only (this file is not part of the line 2.x)
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addModule(
        'web',
        'qwissit',
        'bottom',
        null,
        [
            'routeTarget' => \Makewert\Qwissit\Backend\ModuleController::class . '::handle',
            'access' => 'user,group',
            'name' => 'web_qwissit',
            'iconIdentifier' => 'qwissit-module-color',
            'labels' => 'LLL:EXT:qwissit/Resources/Private/Language/locallang_mod.xlf',
            'navigationComponentId' => '',
            'inheritNavigationComponentFromMainModule' => false,
        ]
    );
}
