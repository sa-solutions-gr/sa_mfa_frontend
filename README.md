# SA MFA Frontend

Email-based Multi-Factor Authentication for TYPO3 v13 frontend users.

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
4. **Create a page** for MFA verification (hide from menu) and add the content element **MFA Verification**
5. **Clear all caches**

Optionally, create a second page with the **MFA Setup** plugin to allow users to enable/disable MFA themselves.

## Configuration

Admin Tools > Settings > **Extension Configuration** > `sa_mfa_frontend` (stored in `settings.php`; the login middleware runs
before TypoScript, so these are not TypoScript constants).

| Setting | Default | Description |
|---------|---------|-------------|
| `enabled` | 1 | Enforce MFA. Switch off only in an emergency: users with MFA then log in with the password only, and every such login is logged as a warning |
| `codeValidityMinutes` | 10 | Validity of an emailed code (1–60) |
| `maxAttempts` | 3 | Wrong codes before the account is locked (1–10) |
| `rateLimitMinutes` | 30 | Rate limit window |
| `rateLimitMaxCodes` | 5 | Codes that may be sent within the window |
| `lockDurationMinutes` | 15 | Lock duration; 0 = unlocked by an administrator only |
| `challengeValidityMinutes` | 10 | Validity of the verification step after the password (1–60) |
| `verificationPageId` | 0 | Page of the MFA verification; 0 = the page holding the MFA Verification plugin |
| `logLevel` | info | Level of the MFA log (debug, info, notice, warning, error) |

Out-of-range values are clamped to the limits shown. The texts of the pages (code validity, attempts, rate limit) show the
configured values.

## Logging

Channel `SASolutions.SaMfaFrontend` → `typo3temp/var/log/typo3_mfa_frontend_<hash>.log` (level `logLevel`). Entries carry the
user uid and the client IP, never codes or tokens: password accepted / challenge issued, code sent / not sent (rate limit,
lock), code refused / accepted, account locked / unlocked, authenticated with the second factor, login without the second
factor refused, MFA not enforced (`enabled` = 0), MFA enabled / disabled by the user.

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

- TYPO3 v13.4
- EXT:felogin
- Working email configuration (Admin Tools > Settings > Mail)

## License

GPL-2.0-or-later
