<?php

/*
 * ES modules of the backend (TYPO3 12+; TYPO3 11 loads the same files through RequireJS).
 */

return [
    'dependencies' => ['backend'],
    'imports' => [
        '@makewert/qwissit/' => 'EXT:qwissit/Resources/Public/JavaScript/Backend/',
    ],
];
