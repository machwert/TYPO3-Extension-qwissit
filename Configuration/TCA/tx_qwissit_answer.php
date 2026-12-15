<?php

use Makewert\Qwissit\Compat\Tca;

defined('TYPO3') or die();

return [
    'ctrl' => Tca::ctrl('answer', 'text'),
    'columns' => Tca::systemColumns('tx_qwissit_answer') + [
        'text' => [
            'label' => Tca::LL . 'answer.text',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 2000, 'eval' => 'trim'],
        ],
        'correct' => [
            'label' => Tca::LL . 'answer.correct',
            'l10n_mode' => 'exclude',
            'config' => Tca::check(false),
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'text, correct, --palette--;;language'],
    ],
    'palettes' => [
        'language' => ['showitem' => 'sys_language_uid, l10n_parent, hidden'],
    ],
];
