<?php

use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

defined('TYPO3') || die();

(function () {
    // Configure MFA verification plugin
    \TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
        'SaMfaFrontend',
        'Mfa',
        [
            \SASolutions\SaMfaFrontend\Controller\MfaController::class => 'verify, resendCode',
        ],
        // non-cacheable actions
        [
            \SASolutions\SaMfaFrontend\Controller\MfaController::class => 'verify, resendCode',
        ],
        ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
    );

    // Configure MFA setup plugin
    \TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
        'SaMfaFrontend',
        'Setup',
        [
            \SASolutions\SaMfaFrontend\Controller\SetupController::class => 'index, setupEmail, enableEmail, verifyEmail, confirmEmail, resendSetupCode, disableEmail',
        ],
        // non-cacheable actions
        [
            \SASolutions\SaMfaFrontend\Controller\SetupController::class => 'index, setupEmail, enableEmail, verifyEmail, confirmEmail, resendSetupCode, disableEmail',
        ],
        ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
    );
    // Second factor: only this service authenticates a user with active MFA (after LoginRequirementsMiddleware)
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addService(
        'sa_mfa_frontend',
        'auth',
        \SASolutions\SaMfaFrontend\Authentication\MfaAuthenticationService::class,
        [
            'title' => 'MFA frontend authentication',
            'description' => 'Authenticates frontend users with active email MFA only after the second factor',
            'subtype' => 'getUserFE,authUserFE',
            'available' => true,
            'priority' => 80,
            'quality' => 80,
            'os' => '',
            'exec' => '',
            'className' => \SASolutions\SaMfaFrontend\Authentication\MfaAuthenticationService::class,
        ]
    );

    // The challenge token is not part of the page cache identity (and needs no cHash)
    $GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'][] = \SASolutions\SaMfaFrontend\Service\MfaChallengeService::TOKEN_PARAMETER;

    // MFA audit log: var/log/typo3_mfa_frontend_<hash>.log (classic mode typo3temp/var/log/), level from the extension setting logLevel
    $GLOBALS['TYPO3_CONF_VARS']['LOG']['SASolutions']['SaMfaFrontend']['writerConfiguration'] = [
        \SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings::logLevelFromGlobals() => [
            \TYPO3\CMS\Core\Log\Writer\FileWriter::class => [
                'logFileInfix' => 'mfa_frontend',
            ],
        ],
    ];
})();
