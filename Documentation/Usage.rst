.. include:: /Includes.rst.txt

.. _usage:

=====
Usage
=====

This page is for end users of the website. It shows what happens when MFA is active.

Logging in with a code
======================

1. Enter your username and password in the login form as usual.

   .. figure:: /Images/frontend-login.png
      :alt: The normal login form

      The normal login form.

2. If MFA is active for your account, a new page asks for a verification code.

   .. figure:: /Images/frontend-verify.png
      :alt: The verification page

      The verification page.

3. Open your email. You get a message with a 6-digit code.

   .. figure:: /Images/frontend-code-email.png
      :alt: The email with the code

      The email with the code.

4. Enter the code and click :guilabel:`Verify`. You are now logged in.

The code is valid for a limited time (10 minutes by default). The page shows the exact time.
If you do not enter the code in time, or the verification step expires, log in again from the start.

If MFA is not active for your account, you log in with the password only.

No email? Resend the code
=========================

On the verification page click :guilabel:`Resend Code`. A new code is sent. The old code is no longer valid.
The number of codes is limited (5 codes in 30 minutes by default).
If you ask for too many, you see a message and must wait.
Check your spam folder, too.

Wrong code
==========

After a wrong code the page tells you how many attempts are left.

-  1st and 2nd wrong code (default settings): "Incorrect code. 2 attempts remaining." and then "Incorrect code. 1 attempt remaining."
-  3rd wrong code: the account is locked at once (see below).

.. figure:: /Images/frontend-wrong-code.png
   :alt: Message after a wrong code

   Message after a wrong code.

Before the account is locked, :guilabel:`Resend Code` gives you a new code and the count of wrong codes starts again.
The numbers depend on the setting ``maxAttempts``.

Locked account
==============

When the account is locked, the page says that the account is temporarily locked.

.. figure:: /Images/frontend-locked.png
   :alt: The page for a locked account

   The page for a locked account.

-  By default the lock ends after 15 minutes. Wait, then log in again.
-  If the site is set to manual unlock, contact the administrator of the website.

Switching MFA on or off
=======================

If the site has a page with the :guilabel:`MFA Setup` plugin, you can manage MFA yourself. You must be logged in.

Switch on
---------

1. Open the setup page. It shows MFA as :guilabel:`Not Active`.

   .. figure:: /Images/setup-inactive.png
      :alt: Setup page, MFA not active

      Setup page, MFA not active.

2. Click :guilabel:`Enable`. Enter the email address that should receive the codes.
   The field already contains your profile address. You can use another address.

   .. figure:: /Images/setup-email-form.png
      :alt: Entering the email address

      Entering the email address.

3. Click :guilabel:`Enable Email MFA` (or :guilabel:`Update Email` if MFA is already active). A code is sent to that address.
4. Enter the code on the next page and click :guilabel:`Verify & Enable MFA`.

   .. figure:: /Images/setup-verify.png
      :alt: Confirming the code

      Confirming the code.

5. MFA is now :guilabel:`Active`. From the next login on you need a code.

   .. figure:: /Images/setup-active.png
      :alt: Setup page, MFA active

      Setup page, MFA active.

If the code does not arrive, use :guilabel:`Resend Code` on the confirmation page.
MFA is switched on only after the correct code was entered.

Change the email address
------------------------

Click :guilabel:`Configure` on the setup page, enter the new address and confirm it with a code as above.

Switch off
----------

1. Click :guilabel:`Configure` on the setup page.
2. In the area "Danger Zone" click :guilabel:`Disable Email MFA`.

The change is made by a form button only. A link cannot switch MFA off.
Switching MFA off lowers the security of your account.
