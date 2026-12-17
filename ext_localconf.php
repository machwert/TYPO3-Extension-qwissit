<?php

/*
 * Qwissit for TYPO3. License: GPL-2.0-or-later.
 */

defined('TYPO3') or die();

(static function (): void {
    $major = (new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion();

    // Rendering of the content elements, without static template or site set.
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTypoScriptSetup(
        'tt_content.qwissit_quiz >' . "\n"
        . 'tt_content.qwissit_quiz = USER' . "\n"
        . 'tt_content.qwissit_quiz.userFunc = Makewert\\Qwissit\\Frontend\\Renderer->quiz' . "\n"
        . 'tt_content.qwissit_progress >' . "\n"
        . 'tt_content.qwissit_progress = USER_INT' . "\n"
        . 'tt_content.qwissit_progress.userFunc = Makewert\\Qwissit\\Frontend\\Renderer->progress' . "\n"
    );
    // With a content rendering (fluid_styled_content, bootstrap_package …) the elements go through
    // lib.contentElement like Extbase plugins: frame, header, space before/after and anchor of the site package.
    // This part follows the content rendering template (or comes with the site sets), the lines above stay the
    // fallback for sites without one.
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTypoScript(
        'qwissit',
        'setup',
        'tt_content.qwissit_quiz =< lib.contentElement' . "\n"
        . 'tt_content.qwissit_quiz {' . "\n"
        . '    templateName = Generic' . "\n"
        . '    20 = USER' . "\n"
        . '    20.userFunc = Makewert\\Qwissit\\Frontend\\Renderer->quiz' . "\n"
        . '}' . "\n"
        . 'tt_content.qwissit_progress =< lib.contentElement' . "\n"
        . 'tt_content.qwissit_progress {' . "\n"
        . '    templateName = Generic' . "\n"
        . '    20 = USER_INT' . "\n"
        . '    20.userFunc = Makewert\\Qwissit\\Frontend\\Renderer->progress' . "\n"
        . '}' . "\n",
        'defaultContentRendering'
    );

    // Element form: search above the choice of the set, the way to a licence below it.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1765980001] = [
        'nodeName' => 'qwissitSetSearch',
        'priority' => 40,
        'class' => \Makewert\Qwissit\Backend\Form\SetSearch::class,
    ];
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1765980002] = [
        'nodeName' => 'qwissitSetLicence',
        'priority' => 40,
        'class' => \Makewert\Qwissit\Backend\Form\SetLicence::class,
    ];

    // Kept files of the proxy, catalogues and the limit of new guests.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['qwissit'] ??= [
        'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
        'backend' => \TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend::class,
        'groups' => ['system'],
        'options' => ['defaultLifetime' => 86400],
    ];

    // Data of a frontend user are deleted with the user (here and at Qwissit).
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['qwissit'] = \Makewert\Qwissit\Hooks\DataHandlerHook::class;
    // Questions of own sets are checked when saved (incomplete ones are left out of rounds).
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['qwissit'] = \Makewert\Qwissit\Hooks\DataHandlerHook::class;

    // Content element wizard: TSconfig in v11 here, in v12 Configuration/page.tsconfig, from v13 the TCA.
    if ($major < 12) {
        // @extensionScannerIgnoreLine v11 only
        \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPageTSConfig(
            "@import 'EXT:qwissit/Configuration/TsConfig/Page/Wizard.tsconfig'"
        );
    }

})();
