<?php

/*
 * Qwissit for TYPO3 – learning quizzes as content elements.
 * Copyright (C) 2026 Volker Golbig, makewert. License: GPL-2.0-or-later.
 */

$EM_CONF[$_EXTKEY] = [
    'title' => 'Qwissit – learning quizzes',
    'description' => 'Whole Qwissit question sets (learning page, practice in levels, exam) or your own sets as a content element, with results for logged-in users and guests.',
    'category' => 'plugin',
    'author' => 'Volker Golbig',
    'author_email' => 'info@makewert.com',
    'author_company' => 'makewert',
    'state' => 'beta',
    'version' => '1.3.0',
    'constraints' => [
        'depends' => [
            'php' => '8.1.0-8.5.99',
            'typo3' => '11.5.30-11.5.99',
        ],
        'conflicts' => [],
        'suggests' => [
            'scheduler' => '',
        ],
    ],
    'autoload' => [
        'psr-4' => ['Makewert\\Qwissit\\' => 'Classes/'],
    ],
];
