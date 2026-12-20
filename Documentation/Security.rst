.. include:: /Includes.rst.txt

.. _security:

========
Security
========

What is protected
=================

-  **No session before the second factor.** For a user with active MFA, the middleware checks the password itself.
   The core authentication never receives these credentials, so no session is created until the code is correct.
-  **Login only through the second factor.** The authentication service of the extension refuses every other login
   of a user with active MFA, whatever the password is.
-  **Codes are not stored.** Only an HMAC-SHA256 of the code is stored. The key is the installation encryption key of TYPO3.
   Codes are compared in constant time.
-  **Challenge token.** After the password the browser gets a one-time token: the user uid and a random secret of 256 bits. Only the SHA-256 of the secret is stored.
   The token is valid for ``challengeValidityMinutes``. It contains no password. Without a valid token the verification page shows only an error.
-  **Code lifetime.** A code is valid for ``codeValidityMinutes``. A new code replaces the old one.
-  **Limits for wrong codes.** The wrong code number ``maxAttempts`` locks the account at once.
-  **Rate limit.** At most ``rateLimitMaxCodes`` login codes are sent per ``rateLimitMinutes``.
-  **Lock.** A locked account is unlocked after ``lockDurationMinutes``, or only by an administrator when the value is ``0``.
-  **Switch off only by form.** MFA can be disabled only with a POST request from the setup form, never with a link.
-  **Unknown users.** An unknown user name gives the normal login error, not an error page.

Use HTTPS for the whole site. The extension does not replace it.

What is not protected
=====================

-  The second factor is an email. Whoever can read the mailbox of the user can read the code.
-  The extension does not enforce MFA for a user. The user or an administrator must enable it.
-  Email MFA is a second step, not a replacement for strong passwords.

What is logged
==============

The log is described in :ref:`Administration <administration-logging>`.
Each security event is logged: password accepted and challenge issued, code sent or not sent (rate limit, lock),
code accepted or refused, account locked, login without the second factor refused, MFA switched on or off by the user,
setup codes.
Codes and tokens are never logged.

Error entries contain the exception class and code. The exception message may contain personal data
(for example a mail address). It is logged only at level ``debug``.

.. _security-personal-data:

Personal data and GDPR
======================

The log contains the frontend user uid and the client IP address. Both are personal data under the GDPR.

-  **User uid** is in every event of a known user. Exception: a code sent with an invalid or expired verification step.
-  **Client IP** is in every event that is caused by a request: password accepted and challenge issued, code sent or not sent
   (rate limit, lock), code refused or accepted, account locked, authentication with the second factor, second factor of another user,
   login without the second factor refused, MFA not enforced, MFA enabled or disabled by the user, setup code sent, verified or refused.
-  **No IP** is in these entries: automatic unlock after the lock time, code expired, code verified inside the provider
   (the same request is logged with the IP as "code accepted"), mail transport failures.

The purpose is account security: detecting and investigating attacks on the login.
The usual legal basis is legitimate interest (Art. 6(1)(f) GDPR, recital 49), or a legal obligation if your site has one
(for example a regulated system).

As the operator of the website you should:

-  **Limit the storage.** TYPO3 does not rotate log files. Rotate and delete them (see the logrotate example in
   :ref:`Administration <administration-logging>`).
-  **Restrict access.** In classic mode ``typo3temp/var/log/`` is inside the web root.
   The default ``.htaccess`` of TYPO3 denies ``typo3temp/var/`` on Apache. For nginx you must add a rule yourself, for example:

   .. code-block:: nginx

      location ~ ^/typo3temp/var/ {
          deny all;
      }

   Only administrators may read the files.
-  **Inform the users.** Name the log in your privacy notice: what is logged (user uid, client IP, event, time),
   the purpose (account security), the legal basis, the retention period and who can read it.

The MFA configuration in ``fe_users`` also holds the email address used for the codes.

.. _security-reverse-proxy:

Reverse proxy
=============

Behind a reverse proxy or load balancer set ``[SYS][reverseProxyIP]`` (and ``reverseProxyHeaderMultiValue`` if needed)
in your TYPO3 configuration. Otherwise the log shows the address of the proxy instead of the client IP.

.. _security-reporting:

Reporting a vulnerability
=========================

Do not open a public issue for a security problem.
Send the details to **support@sa-solutions.gr**: affected version, steps to reproduce and possible impact.
You get a confirmation within 3 working days. The publication is agreed with you after a fix is released.

When the extension is published in the TYPO3 Extension Repository, you can also write to the TYPO3 Security Team: security@typo3.org.

Supported versions: 13.x (TYPO3 13.4) and 12.x (TYPO3 12.4).
