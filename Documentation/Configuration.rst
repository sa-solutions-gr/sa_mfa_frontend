.. include:: /Includes.rst.txt

.. _configuration:

=============
Configuration
=============

.. _configuration-extension-settings:

Extension settings
==================

Go to :guilabel:`Admin Tools > Settings > Extension Configuration > sa_mfa_frontend`.
The values are stored in ``settings.php``.
They are not TypoScript constants, because the login middleware runs before TypoScript is available.

.. confval-menu::
   :name: sa-mfa-frontend-settings
   :display: tree

   .. confval:: enabled
      :name: confval-enabled
      :type: int
      :Default: 1

      Range: 0 or 1. Enforce MFA. Switch off only in an emergency. See :ref:`Administration <administration-emergency-switch>`.

   .. confval:: codeValidityMinutes
      :name: confval-codevalidityminutes
      :type: int
      :Default: 10

      Range: 1 – 60. How long an emailed code is valid.

   .. confval:: maxAttempts
      :name: confval-maxattempts
      :type: int
      :Default: 3

      Range: 1 – 10. Number of wrong codes that locks the account.

   .. confval:: rateLimitMinutes
      :name: confval-ratelimitminutes
      :type: int
      :Default: 30

      Range: 1 – 1440. Length of the rate limit window.

   .. confval:: rateLimitMaxCodes
      :name: confval-ratelimitmaxcodes
      :type: int
      :Default: 5

      Range: 1 – 50. Codes that may be sent in one window.

   .. confval:: lockDurationMinutes
      :name: confval-lockdurationminutes
      :type: int
      :Default: 15

      Range: 0 – 1440. Lock time. ``0`` means only an administrator can unlock.

   .. confval:: challengeValidityMinutes
      :name: confval-challengevalidityminutes
      :type: int
      :Default: 10

      Range: 1 – 60. How long the verification step after the password stays valid.

   .. confval:: verificationPageId
      :name: confval-verificationpageid
      :type: int
      :Default: 0

      Range: 0 or a page uid. Page of the MFA verification. ``0`` means the page with the MFA Verification plugin.

   .. confval:: logLevel
      :name: confval-loglevel
      :type: string
      :Default: info

      Range: debug, info, notice, warning, error. Level of the MFA log.

A value outside the range is set to the nearest allowed value.
A missing or invalid value uses the default.
The texts on the pages (code validity, attempts, rate limit) show the configured values.

A changed setting, the log level included, applies from the next request.

.. _configuration-verification-page:

The verification page
=====================

When a user with MFA enters the right password, the extension needs the address of the verification page.
It looks it up like this:

1. If ``verificationPageId`` is greater than 0, only this page is used.
2. Otherwise it uses the pages that contain the content element :guilabel:`MFA Verification`.
3. If there are several candidates, the page in the same site as the login request is preferred.
   Otherwise the first page found is used.

If no page is found, the login of that user is refused and the log shows
``MFA verification page not found, login refused``. See :ref:`Troubleshooting <troubleshooting>`.

The page must be accessible without login and should be hidden from menus.

The two plugins
===============

.. list-table::
   :header-rows: 1
   :widths: 25 25 50

   * - Content element
     - CType
     - Purpose
   * - MFA Verification
     - ``samfafrontend_mfa``
     - Required. Shows the code form after the password.
   * - MFA Setup
     - ``samfafrontend_setup``
     - Optional. Logged-in users switch email MFA on or off.

Both plugins are not cached.

Templates
=========

The static TypoScript sets these paths:

.. code-block:: typoscript

   plugin.tx_samfafrontend {
       view {
           templateRootPaths.0 = EXT:sa_mfa_frontend/Resources/Private/Templates/
           layoutRootPaths.0 = EXT:sa_mfa_frontend/Resources/Private/Layouts/
       }
   }

To change a template, copy it from the extension to your own site package and add a path with a higher number
in your TypoScript:

.. code-block:: typoscript

   plugin.tx_samfafrontend {
       view {
           templateRootPaths.10 = EXT:my_sitepackage/Resources/Private/Templates/SaMfaFrontend/
           layoutRootPaths.10 = EXT:my_sitepackage/Resources/Private/Layouts/SaMfaFrontend/
       }
   }

The templates in the extension are:

-  ``Mfa/Verify.html``: the code form.
-  ``Setup/Index.html``, ``Setup/SetupEmail.html``, ``Setup/VerifyEmail.html``: the setup pages.
-  ``Email/AuthCode.html``: the code email.

Keep the form field names of ``Mfa/Verify.html`` (``sa_mfa_token`` and ``sa_mfa_code``). The login middleware reads them.
The code email (``Email/AuthCode.html``) is loaded from a fixed path in the extension. The TypoScript view paths do not change it.

The stylesheet is ``EXT:sa_mfa_frontend/Resources/Public/Css/mfa-frontend.css``.
You can replace it in your TypoScript, for example with ``page.includeCSS.mfa_frontend = EXT:my_sitepackage/Resources/Public/Css/mfa.css``.

Languages
=========

The page labels are available in English and Greek (files ``locallang.xlf`` and ``el.locallang.xlf`` in ``Resources/Private/Language``).
The label language follows the language of the frontend page.

Some messages are English only: the code email, and the messages after a wrong code, a lock or a rate limit.
They are written by the extension code and are not in the language files.
