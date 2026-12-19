<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'SA MFA Frontend',
    'description' => 'Multi-Factor Authentication for TYPO3 Frontend Users with Email verification',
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
