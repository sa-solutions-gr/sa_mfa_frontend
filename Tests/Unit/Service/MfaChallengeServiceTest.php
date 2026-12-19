<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use SASolutions\SaMfaFrontend\Service\MfaChallengeService;
use SASolutions\SaMfaFrontend\Tests\Unit\InMemoryFeUserRepository;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/** The challenge token is the only proof that the password step of a login happened. */
final class MfaChallengeServiceTest extends UnitTestCase
{
    private InMemoryFeUserRepository $repository;
    private MfaChallengeService $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new InMemoryFeUserRepository();
        $this->subject = new MfaChallengeService($this->repository, LoginMfaSettings::fromArray([]));
    }

    #[Test]
    public function anIssuedTokenResolvesToItsUser(): void
    {
        $token = $this->subject->issue(42);
        self::assertMatchesRegularExpression('/^42\.[0-9a-f]{64}$/', $token);
        self::assertSame(42, $this->subject->resolve($token));
    }

    #[Test]
    public function onlyTheHashOfTheSecretIsStored(): void
    {
        $token = $this->subject->issue(42);
        $stored = json_encode($this->repository->configs[42]);
        self::assertStringNotContainsString(substr($token, 3), (string)$stored);
        self::assertSame(hash('sha256', substr($token, 3)), $this->repository->configs[42]['challenge']['hash']);
    }

    public static function forgedTokens(): array
    {
        return [
            'empty' => [''],
            'user id only (old URL parameter user_id)' => ['42'],
            'other secret' => ['42.' . str_repeat('a', 64)],
            'too short' => ['42.abc'],
            'upper case' => ['42.' . str_repeat('A', 64)],
            'leading zero' => ['042.' . str_repeat('a', 64)],
            'zero user' => ['0.' . str_repeat('a', 64)],
        ];
    }

    #[Test]
    #[DataProvider('forgedTokens')]
    public function aForgedTokenResolvesToNoUser(string $token): void
    {
        $this->subject->issue(42);
        self::assertNull($this->subject->resolve($token));
    }

    #[Test]
    public function theSecretOfOneUserDoesNotOpenTheChallengeOfAnother(): void
    {
        $token = $this->subject->issue(42);
        $this->subject->issue(43);
        self::assertNull($this->subject->resolve('43.' . substr($token, 3)));
    }

    #[Test]
    public function anExpiredChallengeResolvesToNoUser(): void
    {
        $token = $this->subject->issue(42);
        $this->repository->configs[42]['challenge']['expiresAt'] = time() - 1;
        self::assertNull($this->subject->resolve($token));
    }

    #[Test]
    public function aNewChallengeReplacesThePreviousOne(): void
    {
        $first = $this->subject->issue(42);
        $second = $this->subject->issue(42);
        self::assertNull($this->subject->resolve($first));
        self::assertSame(42, $this->subject->resolve($second));
    }

    #[Test]
    public function aClearedChallengeCannotBeReused(): void
    {
        $token = $this->subject->issue(42);
        $this->subject->clear(42);
        self::assertNull($this->subject->resolve($token));
    }

    #[Test]
    public function theNoticeIsReturnedOnce(): void
    {
        $this->subject->issue(42, 'Too many verification codes requested.');
        self::assertSame('Too many verification codes requested.', $this->subject->takeNotice(42));
        self::assertSame('', $this->subject->takeNotice(42));
    }

    #[Test]
    public function issuingKeepsTheRestOfTheMfaConfiguration(): void
    {
        $this->repository->configs[42] = ['email' => ['active' => true, 'email' => 'user@example.invalid']];
        $this->subject->issue(42);
        self::assertTrue($this->repository->configs[42]['email']['active']);
    }

    #[Test]
    public function theValidityComesFromTheSettings(): void
    {
        $subject = new MfaChallengeService($this->repository, LoginMfaSettings::fromArray(['challengeValidityMinutes' => '2']));
        $subject->issue(42);
        $expiresIn = $this->repository->configs[42]['challenge']['expiresAt'] - time();
        self::assertGreaterThanOrEqual(119, $expiresIn);
        self::assertLessThanOrEqual(120, $expiresIn);
    }
}
