<?php

defined('TYPO3') || die();

// Plugins as content elements (CType samfafrontend_mfa / samfafrontend_setup)
\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    'SaMfaFrontend',
    'Mfa',
    'MFA Verification',
    'EXT:sa_mfa_frontend/Resources/Public/Icons/Extension.svg'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    'SaMfaFrontend',
    'Setup',
    'MFA Setup',
    'EXT:sa_mfa_frontend/Resources/Public/Icons/Extension.svg'
);
