<?php

defined('TYPO3') || die();

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addStaticFile(
    'sa_mfa_frontend',
    'Configuration/TypoScript',
    'MFA Frontend'
);
