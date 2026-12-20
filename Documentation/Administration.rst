.. include:: /Includes.rst.txt

.. _administration:

==============
Administration
==============

The MFA tab of a frontend user
==============================

Open a record of the table ``fe_users`` in the backend. After the password field there is a tab :guilabel:`MFA`.
It shows the read-only field :guilabel:`MFA Configuration`. This is a JSON text that the extension maintains.

.. figure:: /Images/backend-feuser-mfa-tab.png
   :alt: The MFA tab of a frontend user

   The MFA tab of a frontend user.

Example of an active user:

.. code-block:: json

   {"email":{"active":true,"email":"user@example.com","enabledAt":1700000000,"attempts":0,"locked":false}}

The most important keys under ``email``:

.. list-table::
   :header-rows: 1
   :widths: 20 80

   * - Key
     - Meaning
   * - ``active``
     - ``true`` when email MFA is on.
   * - ``email``
     - The address that receives the codes. If empty, the ``email`` field of the user is used.
   * - ``attempts``
     - Wrong codes since the last code was sent.
   * - ``locked``
     - ``true`` while the account is locked.
   * - ``lockedAt``
     - Time of the lock (Unix timestamp).

The record can also contain a code hash, expiry times and the challenge of a running login.
Never edit these values by hand. Codes are not stored in clear text.

The field is read-only in the backend form. Use the SQL examples below to change it.

Enable MFA for a user
=====================

The user can do it with the MFA Setup plugin (see :ref:`Usage <usage>`).
An administrator can set the configuration with SQL.
The example replaces the whole MFA configuration of the user.

.. code-block:: sql

   UPDATE fe_users
   SET tx_samfafrontend_config = '{"email":{"active":true,"email":"user@example.com","enabledAt":1700000000,"attempts":0,"locked":false}}'
   WHERE uid = <USER_UID>;

At the next login the user gets the code at this address.

Disable MFA for a user
======================

The example uses ``JSON_SET`` (MySQL / MariaDB).

.. code-block:: sql

   UPDATE fe_users
   SET tx_samfafrontend_config = JSON_SET(
       tx_samfafrontend_config,
       '$.email.active', false
   )
   WHERE uid = <USER_UID>;

.. _administration-unlock:

Unlock a locked account
=======================

The example uses ``JSON_SET`` (MySQL / MariaDB).

.. code-block:: sql

   UPDATE fe_users
   SET tx_samfafrontend_config = JSON_SET(
       tx_samfafrontend_config,
       '$.email.locked', false,
       '$.email.attempts', 0
   )
   WHERE uid = <USER_UID>;

With ``lockDurationMinutes`` greater than 0, a lock ends by itself after that time. With ``0`` only this step unlocks the account.
The user must log in again from the start.

Make a backup of the database before you change records by SQL.

.. _administration-emergency-switch:

Emergency switch
================

If the MFA stops working for all users (for example the mail server is down), set ``enabled`` to ``0`` in
:guilabel:`Admin Tools > Settings > Extension Configuration > sa_mfa_frontend`.

Consequences:

-  Users with MFA log in with the password only. No code is requested.
-  Every such login is written to the log as a warning (``MFA not enforced``).
-  The users and their MFA data are not changed.

The change applies from the next request. Set ``enabled`` back to ``1`` as soon as the problem is solved.

.. _administration-logging:

Logging
=======

The extension writes a log file with the security events:

-  Composer mode: ``var/log/typo3_mfa_frontend_<hash>.log``
-  Classic mode: ``typo3temp/var/log/typo3_mfa_frontend_<hash>.log``

The level is set with ``logLevel`` (default ``info``). The log never contains codes or tokens.

Typical entries:

.. list-table::
   :header-rows: 1
   :widths: 80 20

   * - Message
     - Level
   * - Password accepted, MFA challenge issued
     - info
   * - Verification code sent
     - info
   * - Incorrect verification code
     - info
   * - Account locked after too many failed attempts
     - warning
   * - Login without the second factor refused
     - warning
   * - MFA not enforced (extension setting "enabled" = 0)
     - warning
   * - MFA verification page not found, login refused
     - error

TYPO3 does not rotate log files. You must rotate and delete the files yourself, for example with logrotate:

.. code-block:: text

   /var/www/html/var/log/typo3_mfa_frontend_*.log {
       weekly
       rotate 13
       compress
       missingok
       notifempty
   }

Choose the period your policy requires. The log contains personal data. Read :ref:`Security <security-personal-data>` for your duties.
