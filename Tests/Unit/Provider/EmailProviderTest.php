<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Tests\Unit\Provider;

use PHPUnit\Framework\Attributes\Test;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use SASolutions\SaMfaFrontend\Provider\EmailProvider;
use SASolutions\SaMfaFrontend\Repository\FeUserRepository;
use SASolutions\SaMfaFrontend\Tests\Unit\InMemoryFeUserRepository;
use SASolutions\SaMfaFrontend\Tests\Unit\RecordingLogger;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/** Verification codes: stored only as HMAC, compared in constant time, limited attempts, lock, expiry. */
final class EmailProviderTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;
    private InMemoryFeUserRepository $repository;
    private EmailProvider $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = str_repeat('k', 96);
        $this->repository = new InMemoryFeUserRepository();
        GeneralUtility::addInstance(FeUserRepository::class, $this->repository);
        $this->subject = new EmailProvider();
    }

    private function pendingCode(string $code, int $expiresIn = 600): void
    {
        $this->repository->configs[42] = ['email' => [
            'active' => true,
            'codeHash' => EmailProvider::hashCode($code),
            'expiresAt' => time() + $expiresIn,
            'attempts' => 0,
            'locked' => false,
        ]];
    }

    #[Test]
    public function theCodeIsStoredOnlyAsKeyedHash(): void
    {
        $hash = EmailProvider::hashCode('123456');
        self::assertSame(64, strlen($hash));
        self::assertNotSame(hash('sha256', '123456'), $hash);
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = str_repeat('x', 96);
        self::assertNotSame($hash, EmailProvider::hashCode('123456'), 'the hash depends on the encryption key of the installation');
    }

    #[Test]
    public function theCorrectCodeIsAcceptedOnceAndThenRemoved(): void
    {
        $this->pendingCode('123456');
        self::assertTrue($this->subject->verify(42, '123456')['success']);
        self::assertArrayNotHasKey('codeHash', $this->repository->configs[42]['email']);
        self::assertFalse($this->subject->verify(42, '123456')['success']);
    }

    #[Test]
    public function aWrongCodeCountsAnAttempt(): void
    {
        $this->pendingCode('123456');
        self::assertFalse($this->subject->verify(42, '654321')['success']);
        self::assertSame(1, $this->repository->configs[42]['email']['attempts']);
    }

    #[Test]
    public function aPlainTextCodeOfTheOldStorageIsNotAccepted(): void
    {
        $this->repository->configs[42] = ['email' => ['active' => true, 'code' => '123456', 'expiresAt' => time() + 600, 'attempts' => 0]];
        self::assertFalse($this->subject->verify(42, '123456')['success']);
    }

    #[Test]
    public function anExpiredCodeIsRefused(): void
    {
        $this->pendingCode('123456', -1);
        self::assertFalse($this->subject->verify(42, '123456')['success']);
    }

    #[Test]
    public function afterThreeWrongCodesTheAccountIsLockedAndTheCorrectCodeRefused(): void
    {
        $this->pendingCode('123456');
        foreach (['000001', '000002', '000003'] as $wrong) {
            self::assertFalse($this->subject->verify(42, $wrong)['success']);
        }
        self::assertTrue($this->subject->isLocked(42), 'locked right after the third wrong code');
        $result = $this->subject->verify(42, '123456');
        self::assertFalse($result['success']);
        self::assertTrue($result['locked'] ?? false);
        self::assertTrue($this->subject->isLocked(42));
    }

    #[Test]
    public function theSetupCodeIsStoredOnlyAsKeyedHash(): void
    {
        $this->repository->configs[42] = ['setup_verification' => [
            'codeHash' => EmailProvider::hashCode('111222'),
            'expiresAt' => time() + 600,
            'attempts' => 0,
        ]];
        self::assertFalse($this->subject->verifySetupCode(42, '222111')['success']);
        self::assertTrue($this->subject->verifySetupCode(42, '111222')['success']);
        self::assertArrayNotHasKey('setup_verification', $this->repository->configs[42]);
    }

    private function providerWith(array $settings): EmailProvider
    {
        GeneralUtility::addInstance(FeUserRepository::class, $this->repository);
        return new EmailProvider(LoginMfaSettings::fromArray($settings));
    }

    #[Test]
    public function theNumberOfAttemptsComesFromTheSettings(): void
    {
        $provider = $this->providerWith(['maxAttempts' => '5']);
        $this->pendingCode('123456');
        foreach (['000001', '000002', '000003', '000004'] as $wrong) {
            $provider->verify(42, $wrong);
        }
        self::assertFalse($provider->isLocked(42), 'four wrong codes of five allowed');
        self::assertTrue($provider->verify(42, '123456')['success']);
    }

    #[Test]
    public function withLockDurationZeroOnlyAnAdministratorUnlocks(): void
    {
        $provider = $this->providerWith(['lockDurationMinutes' => '0']);
        $this->repository->configs[42] = ['email' => ['active' => true, 'locked' => true, 'lockedAt' => time() - 86400, 'attempts' => 3,
            'codeHash' => EmailProvider::hashCode('123456'), 'expiresAt' => time() + 600]];
        self::assertTrue($provider->isLocked(42), 'still locked after a day');
        $result = $provider->verify(42, '123456');
        self::assertTrue($result['locked'] ?? false);
        self::assertStringContainsString('administrator', $result['message']);
    }

    #[Test]
    public function aTimedLockIsLiftedAfterItsDuration(): void
    {
        $provider = $this->providerWith(['lockDurationMinutes' => '15']);
        $this->repository->configs[42] = ['email' => ['active' => true, 'locked' => true, 'lockedAt' => time() - 16 * 60, 'attempts' => 3]];
        self::assertFalse($provider->isLocked(42));
        $this->repository->configs[42]['email']['lockedAt'] = time() - 60;
        self::assertTrue($provider->isLocked(42));
    }
    private function recordLog(EmailProvider $provider): RecordingLogger
    {
        $logger = new RecordingLogger();
        (new \ReflectionProperty(EmailProvider::class, 'logger'))->setValue($provider, $logger);
        return $logger;
    }

    #[Test]
    public function securityEventsCarryTheClientIp(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        $logger = $this->recordLog($this->subject);
        $this->pendingCode('123456');
        $this->subject->verify(42, '654321');
        $this->subject->disable(42);
        self::assertSame(['Incorrect verification code', 'Email MFA disabled'], $logger->messages('info'));
        foreach ($logger->records as [, , $context]) {
            self::assertSame(42, $context['userId']);
            self::assertSame('203.0.113.7', $context['ip']);
        }
        unset($_SERVER['REMOTE_ADDR']);
    }

    #[Test]
    public function aMailFailureLogsTheMessageOnlyAtDebugLevel(): void
    {
        $logger = $this->recordLog($this->subject);
        $exception = new \RuntimeException('550 <user@example.invalid>: Recipient address rejected', 550);
        (new \ReflectionMethod(EmailProvider::class, 'logSendFailure'))->invoke($this->subject, 'Failed to send verification code', 42, $exception);
        self::assertSame([['error', 'Failed to send verification code', ['userId' => 42, 'exception' => \RuntimeException::class, 'code' => 550]]], array_values(array_filter($logger->records, static fn (array $r): bool => $r[0] === 'error')));
        self::assertStringContainsString('user@example.invalid', $logger->records[1][2]['error']);
        self::assertSame('debug', $logger->records[1][0]);
    }
    #[Test]
    public function theMessageAfterAWrongCodeTellsWhatIsLeft(): void
    {
        $this->pendingCode('123456');
        self::assertSame('Incorrect code. 2 attempts remaining.', $this->subject->verify(42, '000001')['message']);
        self::assertSame('Incorrect code. 1 attempt remaining.', $this->subject->verify(42, '000002')['message']);
        $third = $this->subject->verify(42, '000003');
        self::assertTrue($third['locked'] ?? false, 'the third wrong code locks the account at once');
        self::assertTrue($this->subject->isLocked(42));
    }
}
