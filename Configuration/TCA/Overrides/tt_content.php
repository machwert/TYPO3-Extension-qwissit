<?php

defined('TYPO3') or die();

(static function (): void {
    $major = (new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion();
    $ll = 'LLL:EXT:qwissit/Resources/Private/Language/locallang_be.xlf:';

    $add = static function (string $ctype, string $icon) use ($major, $ll): void {
        $key = $ctype === 'qwissit_quiz' ? 'quiz' : 'progress';
        // The group "plugins" where the version has it, else "special".
        $group = isset($GLOBALS['TCA']['tt_content']['columns']['CType']['config']['itemGroups']['plugins']) ? 'plugins' : 'special';
        $item = $major >= 12
            ? ['label' => $ll . $key . '.title', 'value' => $ctype, 'icon' => $icon, 'group' => $group]
            : [$ll . $key . '.title', $ctype, $icon, $group];
        if ($major >= 13) {
            $item['description'] = $ll . $key . '.description';
        }
        \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', $item);
        $GLOBALS['TCA']['tt_content']['ctrl']['typeicon_classes'][$ctype] = $icon;
    };
    $add('qwissit_quiz', 'qwissit-quiz');
    $add('qwissit_progress', 'qwissit-progress');

    $general = '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,--palette--;;general,--palette--;;headers,';
    // Tab "Appearance": layout, frame, space before/after and links, rendered by lib.contentElement.
    $appearance = '--div--;' . ($major >= 13
            ? 'LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:appearance'
            : 'LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.appearance')
        . ',--palette--;;frames,--palette--;;appearanceLinks,';
    $access = $appearance . '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,--palette--;;hidden,--palette--;;access,'
        . '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language,--palette--;;language';

    $GLOBALS['TCA']['tt_content']['types']['qwissit_quiz'] = [
        'showitem' => $general . '--div--;' . $ll . 'quiz.tab,pi_flexform,' . $access,
    ];
    $GLOBALS['TCA']['tt_content']['types']['qwissit_progress'] = [
        'showitem' => $general . $access,
    ];

    // The FlexForm: up to v13 in the data structures of pi_flexform, from v14 per type.
    $flex = \Makewert\Qwissit\Backend\FlexForm::xml($major);
    if ($major >= 14) {
        $GLOBALS['TCA']['tt_content']['types']['qwissit_quiz']['columnsOverrides']['pi_flexform']['config']['ds'] = $flex;
    } else {
        $GLOBALS['TCA']['tt_content']['columns']['pi_flexform']['config']['ds']['*,qwissit_quiz'] = $flex;
    }

    // Content elements of the learning page of a course of an own set (inline in tx_qwissit_course.content).
    $GLOBALS['TCA']['tt_content']['columns']['tx_qwissit_course'] = ['config' => ['type' => 'passthrough']];

    // Preview in the page module (the TCA key exists since TYPO3 10.3).
    $GLOBALS['TCA']['tt_content']['types']['qwissit_quiz']['previewRenderer'] = \Makewert\Qwissit\Backend\PreviewRenderer::class;
    $GLOBALS['TCA']['tt_content']['types']['qwissit_progress']['previewRenderer'] = \Makewert\Qwissit\Backend\PreviewRenderer::class;
})();
