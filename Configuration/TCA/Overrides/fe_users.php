<?php

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die();

$tempColumns = [
    'tx_samfafrontend_config' => [
        'label' => 'MFA Configuration',
        'config' => [
            'type' => 'text',
            'cols' => 40,
            'rows' => 10,
            'readOnly' => true,
        ],
    ],
];

ExtensionManagementUtility::addTCAcolumns('fe_users', $tempColumns);

ExtensionManagementUtility::addToAllTCAtypes(
    'fe_users',
    '--div--;MFA,tx_samfafrontend_config',
    '',
    'after:password'
);
