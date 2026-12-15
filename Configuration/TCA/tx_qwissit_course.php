<?php

use Makewert\Qwissit\Compat\Tca;

defined('TYPO3') or die();

return [
    'ctrl' => Tca::ctrl('course', 'title') + ['hideTable' => false],
    'columns' => Tca::systemColumns('tx_qwissit_course') + [
        'title' => [
            'label' => Tca::LL . 'course.title',
            'config' => Tca::input(190, true),
        ],
        'questions' => [
            'label' => Tca::LL . 'course.questions',
            'config' => Tca::inline('tx_qwissit_question', Tca::LL . 'question.new'),
        ],
        // The learning page: any content elements, rendered like the other content of the site.
        'content' => [
            'label' => Tca::LL . 'course.content',
            'description' => Tca::LL . 'course.content.description',
            'config' => Tca::inline('tt_content', Tca::LL . 'course.content.new', 0, 0, 'tx_qwissit_course'),
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'title, questions, '
            . '--div--;' . Tca::LL . 'course.content, content, '
            . '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language, sys_language_uid, l10n_parent, '
            . '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access, hidden'],
    ],
];
