<?php

return [
    'frontend' => [
        'makewert/qwissit/endpoints' => [
            'target' => \Makewert\Qwissit\Http\Middleware::class,
            'after' => [
                'typo3/cms-frontend/site',
                'typo3/cms-frontend/authentication',
            ],
            'before' => [
                'typo3/cms-frontend/base-redirect-resolver',
                'typo3/cms-frontend/page-resolver',
            ],
        ],
    ],
];
