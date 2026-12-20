<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Frontend Email MFA by SA Solutions',
    'description' => 'Email-based multi-factor authentication (MFA) for TYPO3 frontend users: a 6-digit code by email after the felogin password',
    'category' => 'fe',
    'author' => 'SA Solutions',
    'author_email' => 'support@sa-solutions.gr',
    'author_company' => 'SA Solutions',
    'state' => 'beta',
    'version' => '13.0.1',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.4.99',
            'typo3' => '13.4.0-13.4.99',
            'felogin' => '13.4.0-13.4.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
