.. include:: /Includes.rst.txt

.. _installation:

============
Installation
============

1. Install the extension
========================

With Composer:

.. code-block:: bash

   composer require sasolutions/sa-mfa-frontend

Without Composer (classic mode): install the extension ``sa_mfa_frontend`` from the TYPO3 Extension Repository (TER)
or copy it to ``typo3conf/ext/sa_mfa_frontend``.

2. Activate the extension
=========================

In Composer mode the extension is active after the installation.
In classic mode go to :guilabel:`Admin Tools > Extensions` and activate ``sa_mfa_frontend``.
EXT:felogin must be active, too.

3. Update the database
======================

The extension adds the field ``tx_samfafrontend_config`` to the table ``fe_users``.

-  Go to :guilabel:`Admin Tools > Maintenance > Analyze Database Structure` and apply the changes, or
-  run :bash:`vendor/bin/typo3 extension:setup`.

4. Include the TypoScript
=========================

The static TypoScript is called :guilabel:`MFA Frontend`. Include it in the TypoScript record of your site:

1. Go to :guilabel:`Site Management > TypoScript`.
2. Select the root page of your site and edit the TypoScript record.
3. Open :guilabel:`Advanced Options > Include TypoScript sets`.
4. Add :guilabel:`MFA Frontend` and save.

.. figure:: /Images/backend-typoscript-include.png
   :alt: Including the static TypoScript "MFA Frontend" in the site TypoScript record

   Including the static TypoScript "MFA Frontend" in the site TypoScript record.

The TypoScript loads the templates, a small stylesheet and a small JavaScript file.

5. Create the verification page
===============================

The extension needs one page that shows the code form.

1. Create a page, for example "MFA Verification".
2. Hide it from menus. It must be accessible without login.
3. Add a content element :guilabel:`Insert Plugin` and select the plugin :guilabel:`MFA Verification`
   (list_type ``samfafrontend_mfa``) on the tab :guilabel:`Plugin`.

.. figure:: /Images/backend-plugin-content-element.png
   :alt: The plugin "MFA Verification" on its page

   The plugin "MFA Verification" on its page (screenshot from TYPO3 13; in TYPO3 12 the page module shows it as
   plugin "MFA Verification").

The extension finds this page by itself. See :ref:`Configuration <configuration-verification-page>`.

6. Create the setup page (optional)
===================================

Users can switch email MFA on and off themselves.

1. Create a page, for example "Two-factor authentication".
2. Restrict it to logged-in users.
3. Add a content element :guilabel:`Insert Plugin` and select the plugin :guilabel:`MFA Setup`
   (list_type ``samfafrontend_setup``) on the tab :guilabel:`Plugin`.
4. Link to this page from your user menu.

Without this page an administrator must enable MFA for each user. See :ref:`Administration <administration>`.

7. Check the extension settings
===============================

Open :guilabel:`Admin Tools > Settings > Extension Configuration > sa_mfa_frontend`. The defaults are safe.
All settings are described in :ref:`Configuration <configuration-extension-settings>`.

.. figure:: /Images/backend-extension-configuration.png
   :alt: The extension configuration in the backend

   The extension configuration in the backend.

8. Check the email sending
==========================

The code is sent with the TYPO3 mail system. Without working email no user can log in with MFA.

-  Check :guilabel:`Admin Tools > Settings > Configure Installation-Wide Options` (section ``MAIL``) or your ``settings.php``.
-  In a development environment (DDEV) you can read the mails in Mailpit.
-  Send a test mail from :guilabel:`Admin Tools > Environment > Test Mail Setup`.

9. Check the felogin storage folder
===================================

The frontend users must be stored in the folder that is set as storage for the felogin form.
The extension uses the folder that the felogin form puts into its request token.
If the user is in another folder, no code is requested and the normal login fails, too.

10. Clear all caches
====================

Clear all caches in the backend. Then test a login with a user that has MFA enabled (see :ref:`Usage <usage>`).
