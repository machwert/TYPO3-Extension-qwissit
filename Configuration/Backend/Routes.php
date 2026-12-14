<?php

/*
 * Backend routes of Qwissit outside the module (TYPO3 11–14).
 * qwissit_checkout: the way to the purchase page. It runs in the whole window, not in the frame of the module: a
 * module address opened in the whole window is sent back into the frame by TYPO3 (12+), and the form data would be lost.
 */

return [
    'qwissit_checkout' => [
        'path' => '/qwissit/checkout',
        'methods' => ['POST'],
        'target' => \Makewert\Qwissit\Backend\ModuleController::class . '::checkoutRoute',
    ],
];
