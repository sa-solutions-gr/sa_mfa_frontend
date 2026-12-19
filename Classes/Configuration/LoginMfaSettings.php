<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Configuration;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Log\LogLevel;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Security settings of the MFA (Admin Tools → Settings → Extension Configuration → sa_mfa_frontend).
 * Extension configuration, not TypoScript: the login middleware runs before TypoScript exists.
 * Missing or out-of-range values fall back to / are clamped to safe values.
 */
final class LoginMfaSettings
{
    public const EXTENSION_KEY = 'sa_mfa_frontend';

    private const DEFAULTS = [
        'enabled' => true,
        'codeValidityMinutes' => 10,
        'maxAttempts' => 3,
        'rateLimitMinutes' => 30,
        'rateLimitMaxCodes' => 5,
        'lockDurationMinutes' => 15,
        'challengeValidityMinutes' => 10,
        'verificationPageId' => 0,
        'logLevel' => 'info',
    ];

    /** [min, max] of the integer settings */
    private const RANGES = [
        'codeValidityMinutes' => [1, 60],
        'maxAttempts' => [1, 10],
        'rateLimitMinutes' => [1, 1440],
        'rateLimitMaxCodes' => [1, 50],
        'lockDurationMinutes' => [0, 1440],
        'challengeValidityMinutes' => [1, 60],
        'verificationPageId' => [0, PHP_INT_MAX],
    ];

    private const LOG_LEVELS = ['debug', 'info', 'notice', 'warning', 'error'];

    private readonly array $settings;

    public function __construct(?ExtensionConfiguration $extensionConfiguration = null)
    {
        $configured = [];
        try {
            $configured = ($extensionConfiguration ?? GeneralUtility::makeInstance(ExtensionConfiguration::class))
                ->get(self::EXTENSION_KEY);
        } catch (\Throwable) {
            // not configured yet (extension not set up in the install tool): defaults
        }
        $this->settings = self::normalize(is_array($configured) ? $configured : []);
    }

    public static function fromArray(array $configured): self
    {
        $settings = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $settings->settings = self::normalize($configured);
        return $settings;
    }

    /**
     * Log level of the MFA log for ext_localconf.php (before dependency injection is available)
     */
    public static function logLevelFromGlobals(): string
    {
        $level = strtolower((string)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS'][self::EXTENSION_KEY]['logLevel'] ?? 'info'));
        return in_array($level, self::LOG_LEVELS, true) ? $level : LogLevel::INFO;
    }

    public function isEnabled(): bool
    {
        return $this->settings['enabled'];
    }

    public function codeValidityMinutes(): int
    {
        return $this->settings['codeValidityMinutes'];
    }

    public function maxAttempts(): int
    {
        return $this->settings['maxAttempts'];
    }

    public function rateLimitMinutes(): int
    {
        return $this->settings['rateLimitMinutes'];
    }

    public function rateLimitMaxCodes(): int
    {
        return $this->settings['rateLimitMaxCodes'];
    }

    /**
     * 0 = the lock is lifted only by an administrator
     */
    public function lockDurationMinutes(): int
    {
        return $this->settings['lockDurationMinutes'];
    }

    public function challengeValiditySeconds(): int
    {
        return $this->settings['challengeValidityMinutes'] * 60;
    }

    /**
     * 0 = the page holding the MFA Verification plugin
     */
    public function verificationPageId(): int
    {
        return $this->settings['verificationPageId'];
    }

    public function logLevel(): string
    {
        return $this->settings['logLevel'];
    }

    /**
     * Values for the views (security notices)
     */
    public function toViewArray(): array
    {
        return [
            'codeValidityMinutes' => $this->codeValidityMinutes(),
            'maxAttempts' => $this->maxAttempts(),
            'rateLimitMinutes' => $this->rateLimitMinutes(),
            'rateLimitMaxCodes' => $this->rateLimitMaxCodes(),
            'lockDurationMinutes' => $this->lockDurationMinutes(),
        ];
    }

    private static function normalize(array $configured): array
    {
        $settings = self::DEFAULTS;
        if (array_key_exists('enabled', $configured)) {
            $settings['enabled'] = filter_var($configured['enabled'], FILTER_VALIDATE_BOOLEAN);
        }
        foreach (self::RANGES as $key => [$min, $max]) {
            if (isset($configured[$key]) && is_numeric($configured[$key])) {
                $settings[$key] = max($min, min($max, (int)$configured[$key]));
            }
        }
        $level = strtolower((string)($configured['logLevel'] ?? ''));
        if (in_array($level, self::LOG_LEVELS, true)) {
            $settings['logLevel'] = $level;
        }
        return $settings;
    }
}
