<?php

use Makewert\Qwissit\Compat\Tca;

defined('TYPO3') or die();

return [
    'ctrl' => Tca::ctrl('question', 'question') + ['label_alt' => 'level', 'label_alt_force' => false],
    'columns' => Tca::systemColumns('tx_qwissit_question') + [
        'level' => [
            'label' => Tca::LL . 'question.level',
            'l10n_mode' => 'exclude',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    Tca::item(Tca::LL . 'level.easy', 'easy'),
                    Tca::item(Tca::LL . 'level.medium', 'medium'),
                    Tca::item(Tca::LL . 'level.hard', 'hard'),
                ],
                'default' => 'easy',
            ],
        ],
        'question' => [
            'label' => Tca::LL . 'question.question',
            'config' => Tca::text(true),
        ],
        'answers' => [
            'label' => Tca::LL . 'question.answers',
            'description' => Tca::LL . 'question.answers.description',
            'config' => Tca::inline('tx_qwissit_answer', Tca::LL . 'answer.new', 2, 6),
        ],
        'explanation' => [
            'label' => Tca::LL . 'question.explanation',
            'config' => Tca::text(false, true),
        ],
        'image' => [
            'label' => Tca::LL . 'question.image',
            'l10n_mode' => 'exclude',
            'config' => Tca::image(),
        ],
        'image_alt' => [
            'label' => Tca::LL . 'question.image_alt',
            'config' => Tca::input(255),
        ],
        'incomplete' => [
            'label' => Tca::LL . 'question.incomplete',
            'config' => ['type' => 'check', 'readOnly' => true, 'default' => 0],
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'level, question, answers, explanation, image, image_alt, '
            . '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language, sys_language_uid, l10n_parent, '
            . '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access, hidden'],
    ],
];
