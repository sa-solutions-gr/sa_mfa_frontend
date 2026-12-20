# Changelog — sa_mfa_frontend

All notable changes to the `sa_mfa_frontend` extension are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

**Package**: `sa_mfa_frontend`
**Type**: Multi-Factor Authentication for frontend users
**Created**: December 2025
**TYPO3**: v12.4 LTS (12.x line, branch `12.x`); v13.4 = 13.x line (branch `main`); v11.5 up to 1.2.x

---

## [Roadmap] — planned, not yet implemented

### Planned
- **Enforcement per user group** — require the second factor for all members of a frontend user group, including nested groups
- **TYPO3 14.3 LTS** — support for the current long-term version
- **Plain-text email part** — the code email is sent as HTML and plain text
- **Masked recipient** — the verification page shows the address in masked form (e.g. j***@example.com)
- **Site set** — configuration as a TYPO3 site set instead of static TypoScript
- **Registration and profile integration** — enable / disable the second factor from EXT:femanager and EXT:sf_register forms
- **German translation**
- **Resend cooldown** — a short waiting time between two code emails, in addition to the rate limit
- **Audit log in the database** — own table with a retention setting (0 = keep forever), cleaned by the core task "Table garbage collection"
- **IP anonymisation setting** — extension setting to log the client IP in full, anonymised (/24 IPv4, /64 IPv6) or not at all
- **Address removal on disable** — the MFA email address is deleted when the user switches the second factor off
- **Content Security Policy** — inline styles of the page templates moved to the stylesheet
- **Constructor injection** — services injected instead of created with `makeInstance()` where the core allows it
- **Quality tooling** — continuous integration (unit and functional tests on PHP 8.2–8.4), static analysis, coding standards
- **Template styling** — visual polish of the verification and setup pages

---

## [Unreleased]

### Added
- **Test runner** — `Build/runTests.sh` runs the unit and functional tests in the TYPO3 core-testing Docker images
  for every supported PHP version (TYPO3 version from the branch); not part of the Composer package

### Changed
- **Troubleshooting** — "MFA Verification" is a plugin (content element "Insert Plugin") on TYPO3 12

---

## [12.0.1] — 2026-12-20

The changes of 13.0.1 for the 12.x line (TYPO3 12.4, PHP 8.1–8.4), from the same code base: plugins stay `list_type`
plugins, the mail template is rendered with `StandaloneView`.

### Security
- **Client IP on the security events**, **no personal data in error entries**, **user uid on failed challenges** — as in 13.0.1

### Changed
- **Immediate lock**, **message after a wrong code**, **flash messages**, **setting labels**, **lock texts**, **title and
  description**, **logging documentation**, **package metadata**, **repository files**, **line endings** — as in 13.0.1
- **Documentation** — reStructuredText manual for docs.typo3.org (Installation, Configuration, Usage, Administration,
  Security, Troubleshooting), written for TYPO3 12.4 (plugin "Insert Plugin" > "MFA Verification"); the screenshots come
  from TYPO3 13
- **Plugin and TypoScript registration** in `Configuration/TCA/Overrides/` (`tt_content.php`, `sys_template.php`),
  `ext_tables.php` removed — same as 13.x, supported by TYPO3 12.4

### Removed
- **Unused templates, code and labels** — as in 13.0.1

### Tests
- Unit (63) and functional (21) tests pass on TYPO3 12.4.45 with PHP 8.1 and 8.4

---

## [13.0.1] — 2026-12-20

### Security
- **Client IP on the security events of the provider** — rate limit, refused while locked, account locked, wrong code, setup code sent / verified / refused, code sent, MFA enabled / disabled, and the second factor of another user now carry the client IP (before: only the login, challenge and authentication events)
- **No personal data in error entries** — unexpected failures and mail transport failures log the exception class and code at level `error`; the exception message (it may quote the recipient address or SQL parameters) only at level `debug`
- **User uid on failed challenges** — the error entries of the login and code steps carry the user uid when it is already known

### Changed
- **Immediate lock** — the last allowed wrong code (`maxAttempts`) locks the account at once; before, the page said "0 attempts remaining" and only the next try locked it. Texts of the pages ("locked after 3 failed attempts") are now exact
- **Message after a wrong code** — "1 attempt remaining" in the singular; on the setup page, with no attempts left, the page asks for a new code instead of "0 attempts remaining"
- **Flash messages** — shown without list bullets
- **Setting label** — the label of `verificationPageId` was cut at the semicolon in the extension configuration; the label of `logLevel` names the log folder of Composer and classic mode
- **Lock texts** — "temporarily" removed (with `lockDurationMinutes` = 0 only an administrator unlocks)
- **Title and description** — `ext_emconf.php` and the README carry the title "Frontend Email MFA by SA Solutions"; same description in `ext_emconf.php` and `composer.json`; the README links the documentation
- **Logging documentation** — the README lists which events carry the user uid and the client IP, the reverse proxy setting, and the operator's duties for the log as personal data (rotation, access, privacy notice)
- **Package metadata** — title "Frontend Email MFA by SA Solutions", description, author e-mail and company, state beta, PHP 8.2–8.4; Composer keywords, authors, homepage and support links
- **Installation guide** — describes the TYPO3 13 TypoScript module (Site Management > TypoScript > Include TypoScript sets); obsolete step removed; the unlock example is marked as MySQL / MariaDB
- **Repository files** — licence text (GPL-2.0-or-later), security policy (private reports to support@sa-solutions.gr, confirmation within 3 working days), Git attributes (LF line endings, tests excluded from the Composer package) and ignore rules
- **Line endings** — all files use LF

### Removed
- **Unused templates** — login templates with a hard-coded logo path of another project, and the setup templates `Login`, `Authenticate`, `Setup` with their partials, none of them rendered by any action
- **Unused code** — `ProviderRegistry` (referred to a removed interface) and the unused plain-text email template
- **Unused labels** — 20 labels in English and Greek, the unused backend tab label and the empty partial path

---

## [13.0.0] — 2026-10-15

Port of 12.0.0 (same security fixes, flow, extension configuration and audit log) to TYPO3 v13.4.

### Changed
- Plugins registered as content elements (CType `samfafrontend_mfa`, `samfafrontend_setup`) — list_type plugins are
  deprecated in v13.4; plugin and static TypoScript registration in `Configuration/TCA/Overrides/` (`tt_content.php`,
  `sys_template.php`), `ext_tables.php` removed
- Mail template rendered with `ViewFactoryInterface` (StandaloneView is deprecated in v13)
- `ext_emconf.php` / `composer.json`: TYPO3 13.4, felogin 13.4

### Tests
- Same unit (59) and functional (21) tests, on TYPO3 13.4

---

## [12.0.0] — 2026-10-15

### Security
- **Second factor before the session** — `LoginRequirementsMiddleware` (after the request token, before the core authentication) checks the password of a felogin login itself; for a user with active MFA it sends the code and redirects to the verification page, so the core never creates a session before the second factor
- **No user identity in the URL** — the verification page is opened with a one-time challenge token (`mfa_token`, random 256 bit, only its SHA-256 stored, 10 minutes); the former `user_id` / `mfa_pending` / `timestamp` parameters, which let anybody start the MFA of any user without the password, are gone
- **Login only through the second factor** — `MfaAuthenticationService` (auth service, priority 80) authenticates a user with active MFA only on a request marked by the middleware after a correct code; any other login of that user is refused
- **Codes stored as HMAC** — verification and setup codes are stored as HMAC-SHA256 with the installation key (not readable in the backend) and compared in constant time
- **Disable only by form** — switching MFA off needs a POST of the setup page form; the former link (GET) changed the state
- **No server error on unknown user names** — an unknown user name or a broken password hash gives the normal login error (before: error page, which revealed whether a user name exists)

### Added
- **Extension configuration** (`ext_conf_template.txt`, `LoginMfaSettings`): `enabled`, `codeValidityMinutes`, `maxAttempts`,
  `rateLimitMinutes`, `rateLimitMaxCodes`, `lockDurationMinutes` (0 = unlocked by an administrator only),
  `challengeValidityMinutes`, `verificationPageId`, `logLevel` — read everywhere, also by the login middleware; out-of-range
  values clamped
- **Audit log** of every security event (no codes, no tokens) at the configured level: user uid, and the client IP on the login, challenge and authentication events
- Page texts show the configured values (validity, attempts, rate limit); Greek labels completed (5 were missing)

### Changed
- The former TypoScript constants of the security values (never read at runtime) are removed — extension configuration
- The final login is done by the TYPO3 core (session, cookie, `lastlogin`, login events) instead of setting core internals with Reflection; the request token of that login is provided by `ProvideRequestTokenForMfaLogin` (`BeforeRequestTokenProcessedEvent`)
- The verification page is found from the plugin (CType or list_type) — the constant `mfaVerificationPageId` is no longer needed
- Plugins stay `list_type` plugins on v12 (existing content elements keep working); `cacheHash.excludedParameters` gets `mfa_token`
- `MfaController`: actions `verify`, `resendCode` (the code is checked by the middleware); no `$GLOBALS['TSFE']` in the controllers
- `composer.json` requires TYPO3 ^12.4

### Removed
- `LoginConfirmedEventListener` (v11 flow) and its stale service definition; `SessionUtility`; action `checkCode`

### Tests
- Unit: `Tests/Unit` — settings, challenge token, authentication service (incl. audit log), code hashing / attempts / lock (59 tests)
- Functional: `Tests/Functional/LoginFlowTest` — password and code step on a real instance, login by the core only for the verified
  user, middleware / listener / auth service order, settings (21 tests)

---

## Earlier versions

Versions before 12.0.0 (1.x, TYPO3 v11.5) were internal and were never published.
