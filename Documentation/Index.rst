.. include:: /Includes.rst.txt

.. _start:

==================================
Frontend Email MFA by SA Solutions
==================================

.. list-table::
   :widths: 25 75

   * - **Extension key**
     - ``sa_mfa_frontend``
   * - **Composer package**
     - ``sasolutions/sa-mfa-frontend``
   * - **Version**
     - 12.0.1 (state: beta)
   * - **TYPO3**
     - 12.4 LTS (for TYPO3 13.4 use version 13.x)
   * - **PHP**
     - 8.1 – 8.4
   * - **License**
     - GPL-2.0-or-later

This extension adds a second login step to the TYPO3 frontend login (EXT:felogin).
A frontend user with active email MFA enters username and password as usual.
Then the user gets a 6-digit code by email and must enter it. Only then the login is complete.

How it works
============

1. The user sends the felogin form (username and password).
2. If the password is correct and the user has active email MFA, no session is created.
   The extension emails a 6-digit code.
3. The browser is redirected (HTTP 303) to the MFA verification page. The address contains a one-time challenge token (``mfa_token``).
4. The user enters the code on that page.
5. If the code is correct, the extension hands the login to the TYPO3 core.
   The authentication service of the extension accepts it. The session is created and felogin redirects the user as usual.

Any other login of a user with active MFA is refused by the extension, even with the right password.
Users without active MFA log in with the password as usual.

Features
========

-  6-digit codes by email, valid for a configurable time.
-  Works with the standard felogin form. No session exists before the second factor.
-  Self-service: users switch email MFA on and off on a setup page (optional plugin).
-  Limits for wrong codes, rate limit for code emails, and an account lock.
-  Settings in the extension configuration. No TypoScript constants needed.
-  Security log without codes and tokens.
-  Labels in English and Greek.

Requirements
============

-  TYPO3 12.4 with EXT:felogin.
-  PHP 8.1 to 8.4.
-  Working email sending in TYPO3.
-  Frontend users with a record in the storage folder of the felogin form.

Contents
========

-  :ref:`Installation <installation>`: install, activate, include TypoScript, create the pages.
-  :ref:`Configuration <configuration>`: extension settings, verification page, templates, languages.
-  :ref:`Usage <usage>`: what end users see and do.
-  :ref:`Administration <administration>`: backend, enable and unlock users, emergency switch, log.
-  :ref:`Security <security>`: what is protected, what is logged, personal data.
-  :ref:`Troubleshooting <troubleshooting>`: symptoms, causes and fixes.

.. toctree::
   :maxdepth: 2
   :titlesonly:
   :hidden:

   Installation
   Configuration
   Usage
   Administration
   Security
   Troubleshooting

Support
=======

-  Email: support@sa-solutions.gr
-  Issues: `GitHub issues <https://github.com/sa-solutions-gr/sa_mfa_frontend/issues>`__
-  Security problems: do not open a public issue. See :ref:`Security <security-reporting>`.

Planned
=======

Some ideas are not implemented yet. See the roadmap in the
`CHANGELOG <https://github.com/sa-solutions-gr/sa_mfa_frontend/blob/main/CHANGELOG.md>`__.

License
=======

GPL-2.0-or-later.
