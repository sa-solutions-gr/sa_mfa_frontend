<?php

declare(strict_types=1);

use SASolutions\SaMfaFrontend\MiddleWare\LoginRequirementsMiddleware;

/**
 * Second factor of the frontend login: after the site and the request token are resolved, before the core
 * authentication (which never receives the credentials of a user with active MFA directly).
 */
return [
    'frontend' => [
        'sasolutions/sa-mfa-frontend/login-requirements' => [
            'target' => LoginRequirementsMiddleware::class,
            'after' => [
                'typo3/cms-frontend/site',
                'typo3/cms-core/request-token-middleware',
            ],
            'before' => [
                'typo3/cms-frontend/authentication',
            ],
        ],
    ],
];
