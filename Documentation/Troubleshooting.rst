.. include:: /Includes.rst.txt

.. _troubleshooting:

===============
Troubleshooting
===============

Look at the MFA log first (see :ref:`Administration <administration-logging>`). Set ``logLevel`` to ``debug`` for more detail.
Debug entries can contain personal data. Set the level back afterwards.

.. list-table::
   :header-rows: 1
   :widths: 22 24 54

   * - Symptom
     - Cause
     - Fix
   * - No email arrives
     - TYPO3 cannot send mail, or the mail is in spam, or the user has no address.
     - Test with :guilabel:`Admin Tools > Environment > Test Mail Setup`. Check the ``MAIL`` settings. In DDEV open Mailpit. Check that the MFA address (or the ``email`` of the user) is set. The log shows ``Failed to send verification code`` at level ``error``.
   * - No code is asked, the user is logged in with the password
     - MFA is not active for this user.
     - Check the MFA tab of the user: ``"active":true``.
   * - No code is asked, the user is logged in with the password
     - The extension setting ``enabled`` is ``0``.
     - Set it to ``1``. The log shows the warning ``MFA not enforced``.
   * - No code is asked, the user is logged in with the password
     - The extension is not active, or the caches are old.
     - Activate ``sa_mfa_frontend`` and clear all caches.
   * - No code is asked and the login fails
     - The user record is not in the storage folder of the felogin form.
     - Move the user to the folder that is set as storage of the login form, or change the storage of the form.
   * - Login is refused after the correct password, no code page. Log: ``MFA verification page not found, login refused``
     - No page with the MFA Verification plugin exists, or ``verificationPageId`` points to a page that is not in a site.
     - Create a page with the content element :guilabel:`MFA Verification` or set ``verificationPageId``. See :ref:`Configuration <configuration-verification-page>`.
   * - "Page not found" after the password
     - The verification page is hidden, deleted or restricted.
     - Make the page accessible without login.
   * - Page says "Your verification session has expired"
     - The verification step is older than ``challengeValidityMinutes``, or the user logged in again in the meantime.
     - Log in again. Raise ``challengeValidityMinutes`` if users need more time.
   * - Message "Verification code has expired. Please request a new one."
     - The code is older than ``codeValidityMinutes``.
     - Click :guilabel:`Resend Code`, or raise ``codeValidityMinutes``.
   * - Message "Too many verification codes requested"
     - The rate limit is reached.
     - Wait for ``rateLimitMinutes``, or raise ``rateLimitMaxCodes``.
   * - Page says the account is locked
     - Too many wrong codes.
     - Wait for ``lockDurationMinutes``, or unlock with SQL. See :ref:`Administration <administration-unlock>`.
   * - The log shows the IP address of the proxy
     - The site is behind a reverse proxy.
     - Set ``[SYS][reverseProxyIP]``. See :ref:`Security <security-reverse-proxy>`.
   * - The setup page says the user is not logged in
     - The setup page is shown to a visitor.
     - Restrict the page to logged-in users.
   * - The log file cannot be found
     - Wrong path, or the folder is not writable.
     - Look in ``var/log/`` (Composer) or ``typo3temp/var/log/`` (classic). The file name is ``typo3_mfa_frontend_<hash>.log``.

If the problem remains, write to support@sa-solutions.gr or open a `GitHub issue <https://github.com/sa-solutions-gr/sa_mfa_frontend/issues>`__.
Do not post codes, tokens or personal data.
