<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/** Extension configuration of the MFA: defaults, overrides, out-of-range values clamped to safe values. */
final class LoginMfaSettingsTest extends UnitTestCase
{
    #[Test]
    public function withoutConfigurationTheDefaultsApply(): void
    {
        $settings = LoginMfaSettings::fromArray([]);
        self::assertTrue($settings->isEnabled());
        self::assertSame(10, $settings->codeValidityMinutes());
        self::assertSame(3, $settings->maxAttempts());
        self::assertSame(30, $settings->rateLimitMinutes());
        self::assertSame(5, $settings->rateLimitMaxCodes());
        self::assertSame(15, $settings->lockDurationMinutes());
        self::assertSame(600, $settings->challengeValiditySeconds());
        self::assertSame(0, $settings->verificationPageId());
        self::assertSame('info', $settings->logLevel());
    }

    #[Test]
    public function configuredValuesAreUsed(): void
    {
        $settings = LoginMfaSettings::fromArray([
            'enabled' => '1', 'codeValidityMinutes' => '5', 'maxAttempts' => '4', 'rateLimitMinutes' => '60',
            'rateLimitMaxCodes' => '8', 'lockDurationMinutes' => '0', 'challengeValidityMinutes' => '3',
            'verificationPageId' => '66', 'logLevel' => 'warning',
        ]);
        self::assertSame(5, $settings->codeValidityMinutes());
        self::assertSame(4, $settings->maxAttempts());
        self::assertSame(60, $settings->rateLimitMinutes());
        self::assertSame(8, $settings->rateLimitMaxCodes());
        self::assertSame(0, $settings->lockDurationMinutes(), '0 = unlocked by an administrator only');
        self::assertSame(180, $settings->challengeValiditySeconds());
        self::assertSame(66, $settings->verificationPageId());
        self::assertSame('warning', $settings->logLevel());
    }

    public static function outOfRange(): array
    {
        return [
            'zero validity' => [['codeValidityMinutes' => '0'], 'codeValidityMinutes', 1],
            'huge validity' => [['codeValidityMinutes' => '999'], 'codeValidityMinutes', 60],
            'zero attempts' => [['maxAttempts' => '0'], 'maxAttempts', 1],
            'many attempts' => [['maxAttempts' => '1000'], 'maxAttempts', 10],
            'negative lock' => [['lockDurationMinutes' => '-5'], 'lockDurationMinutes', 0],
            'text is ignored' => [['maxAttempts' => 'three'], 'maxAttempts', 3],
            'negative page' => [['verificationPageId' => '-1'], 'verificationPageId', 0],
        ];
    }

    #[Test]
    #[DataProvider('outOfRange')]
    public function outOfRangeValuesAreClamped(array $configured, string $getter, int $expected): void
    {
        self::assertSame($expected, LoginMfaSettings::fromArray($configured)->{$getter}());
    }

    public static function enabledValues(): array
    {
        return [
            'string 0' => ['0', false],
            'string 1' => ['1', true],
            'bool false' => [false, false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('enabledValues')]
    public function enabledFollowsTheCheckbox(mixed $value, bool $expected): void
    {
        self::assertSame($expected, LoginMfaSettings::fromArray(['enabled' => $value])->isEnabled());
    }

    #[Test]
    public function anUnknownLogLevelFallsBackToInfo(): void
    {
        self::assertSame('info', LoginMfaSettings::fromArray(['logLevel' => 'loud'])->logLevel());
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['sa_mfa_frontend']['logLevel'] = 'loud';
        self::assertSame('info', LoginMfaSettings::logLevelFromGlobals());
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['sa_mfa_frontend']['logLevel'] = 'notice';
        self::assertSame('notice', LoginMfaSettings::logLevelFromGlobals());
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['sa_mfa_frontend']);
    }

    #[Test]
    public function anExtensionNotSetUpInTheInstallToolUsesTheDefaults(): void
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willThrowException(new \RuntimeException('not configured'));
        self::assertSame(3, (new LoginMfaSettings($extensionConfiguration))->maxAttempts());
    }

    #[Test]
    public function theExtensionConfigurationIsRead(): void
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->with('sa_mfa_frontend')->willReturn(['maxAttempts' => '5', 'enabled' => '0']);
        $settings = new LoginMfaSettings($extensionConfiguration);
        self::assertSame(5, $settings->maxAttempts());
        self::assertFalse($settings->isEnabled());
    }

    #[Test]
    public function theViewsGetTheValuesOfTheSecurityNotices(): void
    {
        self::assertSame(
            ['codeValidityMinutes' => 10, 'maxAttempts' => 3, 'rateLimitMinutes' => 30, 'rateLimitMaxCodes' => 5, 'lockDurationMinutes' => 15],
            LoginMfaSettings::fromArray([])->toViewArray()
        );
    }
}
