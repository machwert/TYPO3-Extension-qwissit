<?php

use Makewert\Qwissit\Compat\Tca;

defined('TYPO3') or die();

$columns = Tca::systemColumns('tx_qwissit_set');
unset($columns['parentid']);

return [
    'ctrl' => Tca::ctrl('set', 'title', false),
    'columns' => $columns + [
        'title' => [
            'label' => Tca::LL . 'set.title',
            'config' => Tca::input(190, true),
        ],
        'slug' => [
            'label' => Tca::LL . 'set.slug',
            'description' => Tca::LL . 'set.slug.description',
            'l10n_mode' => 'exclude',
            'config' => Tca::input(64, true, 'trim,lower,alphanum_x'),
        ],
        'color' => [
            'label' => Tca::LL . 'set.color',
            'l10n_mode' => 'exclude',
            'config' => Tca::color('#2E9A7F'),
        ],
        'learning_page' => [
            'label' => Tca::LL . 'set.learning_page',
            'description' => Tca::LL . 'set.learning_page.description',
            'l10n_mode' => 'exclude',
            // Off for a new set: switched on once there is learning content.
            'config' => Tca::check(false),
        ],
        'courses' => [
            'label' => Tca::LL . 'set.courses',
            'config' => Tca::inline('tx_qwissit_course', Tca::LL . 'course.new'),
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'title, slug, color, learning_page, courses, '
            . '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language, sys_language_uid, l10n_parent, '
            . '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access, hidden'],
    ],
];
