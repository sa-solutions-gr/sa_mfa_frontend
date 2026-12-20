# Frontend Email MFA by SA Solutions

Email-based Multi-Factor Authentication for TYPO3 v12 frontend users (TYPO3 v13: branch `main`, version 13.x).

Version 12.x is published on GitHub and Packagist only. The TER has version 13.x, for TYPO3 v13.

Full documentation (installation, configuration, usage, administration, security, troubleshooting):
[Documentation/](Documentation/Index.rst), published at https://docs.typo3.org/p/sasolutions/sa-mfa-frontend/12.x/en-us/

## Features

- Email verification codes (6-digit) on frontend login
- Works with the EXT:felogin form: second factor before any session (middleware + authentication service)
- User self-service MFA setup/disable
- Rate limiting and account locking
- Audit logging

## Installation

1. **Activate** the extension in Admin Tools > Extensions
2. **Update database** in Admin Tools > Maintenance > Analyze Database Structure
3. **Include the TypoScript**: In Site Management > TypoScript, edit the TypoScript record of your root page and add
   "MFA Frontend (sa_mfa_frontend)" under Advanced Options > Include TypoScript sets
4. **Create a page** for MFA verification (hide from menu) and add the plugin **MFA Verification** (content element "Insert Plugin")
5. **Clear all caches**

Optionally, create a second page with the **MFA Setup** plugin to allow users to enable/disable MFA themselves.

## Configuration

Admin Tools > Settings > **Extension Configuration** > `sa_mfa_frontend` (stored in `settings.php`; the login middleware runs
before TypoScript, so these are not TypoScript constants).

| Setting | Default | Description |
|---------|---------|-------------|
| `enabled` | 1 | Enforce MFA. Switch off only in an emergency: users with MFA then log in with the password only, and every such login is logged as a warning |
| `codeValidityMinutes` | 10 | Validity of an emailed code (1–60) |
| `maxAttempts` | 3 | Number of wrong codes that locks the account (1–10) |
| `rateLimitMinutes` | 30 | Rate limit window |
| `rateLimitMaxCodes` | 5 | Codes that may be sent within the window |
| `lockDurationMinutes` | 15 | Lock duration; 0 = unlocked by an administrator only |
| `challengeValidityMinutes` | 10 | Validity of the verification step after the password (1–60) |
| `verificationPageId` | 0 | Page of the MFA verification; 0 = the page holding the MFA Verification plugin |
| `logLevel` | info | Level of the MFA log (debug, info, notice, warning, error) |

Out-of-range values are clamped to the limits shown. The texts of the pages (code validity, attempts, rate limit) show the
configured values.

## Logging

Channel `SASolutions.SaMfaFrontend` → `var/log/typo3_mfa_frontend_<hash>.log` (classic mode: `typo3temp/var/log/`) (level `logLevel`). Entries never
contain codes or tokens.

- **User uid** on every event of a known user (all except a code posted with an invalid or expired verification step)
- **Client IP** on every event caused by a request: password accepted / challenge issued, code sent / not sent (rate
  limit, lock), code refused / accepted, account locked, authenticated with the second factor, second factor of another
  user, login without the second factor refused, MFA not enforced (`enabled` = 0), MFA enabled / disabled by the user,
  setup code sent / verified / refused
- **Without IP**: automatic unlock after the lock duration, code expired, code verified inside the provider (the same
  request is logged with the IP as "code accepted"), mail transport failures
- **Errors**: exception class and code at level `error`; the exception message, which may contain a mail address or other
  personal data, only at level `debug`

Behind a reverse proxy set `[SYS][reverseProxyIP]` (and `reverseProxyHeaderMultiValue`), otherwise the proxy address is
logged instead of the client IP.

### Personal data

The log holds the frontend user uid and the client IP, both personal data under the GDPR. The purpose is account security
(detection and investigation of attacks on the login); the usual legal basis is legitimate interest (Art. 6(1)(f), recital
49), or a legal obligation where the site has one (e.g. regulated systems). The site operator should:

- **Limit storage** — TYPO3 does not rotate log files. Rotate and delete them, e.g. with logrotate:
  ```
  /var/www/html/var/log/typo3_mfa_frontend_*.log {
      weekly
      rotate 13
      compress
      missingok
      notifempty
  }
  ```
  (Composer mode: `var/log/`; classic mode: `typo3temp/var/log/`. Choose the period your policy requires.)
- **Restrict access** — in classic mode `typo3temp/var/log/` lies in the web root: make sure the web server denies it
  (TYPO3 ships the rule for Apache, add it for nginx) and that only administrators can read the files.
- **Inform users** — mention the log in the privacy notice: what is logged (user uid, client IP, event, time), purpose
  (account security), legal basis, retention period and who can read it.

## How It Works

1. User submits the felogin form (username + password)
2. `LoginRequirementsMiddleware` (before the core authentication) checks the password; if the user has MFA enabled it
   sends the code by email and redirects to the MFA verification page with a one-time challenge token — no session yet
3. User enters the code; the middleware verifies it and turns the request into a login of that user
4. `MfaAuthenticationService` accepts only such a request for a user with MFA (every other login of that user is refused);
   the core creates the session and the user is redirected to the felogin redirect target

## Enable MFA for a User

Via the **MFA Setup** plugin (if installed), or manually:

```sql
UPDATE fe_users
SET tx_samfafrontend_config = '{"email":{"active":true,"email":"user@example.com","enabledAt":1700000000,"attempts":0,"locked":false}}'
WHERE uid = <USER_UID>;
```

## Unlock a Locked Account

The example uses `JSON_SET` (MySQL / MariaDB).

```sql
UPDATE fe_users
SET tx_samfafrontend_config = JSON_SET(
    tx_samfafrontend_config,
    '$.email.locked', false,
    '$.email.attempts', 0
)
WHERE uid = <USER_UID>;
```

## Requirements

- TYPO3 v12.4
- EXT:felogin
- Working email configuration (Admin Tools > Settings > Mail)

## Running the tests

Needs Docker only (TYPO3 core-testing images, SQLite):

```bash
Build/runTests.sh              # unit + functional tests, all supported PHP versions
Build/runTests.sh -s unit      # unit tests only
Build/runTests.sh -p 8.4       # one PHP version
```

The TYPO3 version (12 or 13) follows the checked-out branch; the test project is installed once in `.Build/`.

## License

GPL-2.0-or-later
