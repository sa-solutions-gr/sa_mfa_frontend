<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Tests\Unit\Authentication;

use PHPUnit\Framework\Attributes\Test;
use SASolutions\SaMfaFrontend\Authentication\MfaAuthenticationService;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use SASolutions\SaMfaFrontend\MiddleWare\LoginRequirementsMiddleware;
use SASolutions\SaMfaFrontend\Tests\Unit\RecordingLogger;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * A user with active MFA is authenticated only by a request marked after the second factor; the core decides
 * (password) for everybody else.
 */
final class MfaAuthenticationServiceTest extends UnitTestCase
{
    private const MFA_ACTIVE = '{"email":{"active":true,"email":"user@example.invalid"}}';

    protected bool $resetSingletonInstances = true;
    private RecordingLogger $logger;

    private function service(?int $verifiedUserId): MfaAuthenticationService
    {
        $request = new ServerRequest('https://example.invalid/', 'POST');
        if ($verifiedUserId !== null) {
            $request = $request->withAttribute(LoginRequirementsMiddleware::VERIFIED_USER, $verifiedUserId);
        }
        $service = new MfaAuthenticationService();
        $this->logger = new RecordingLogger();
        $service->setLogger($this->logger);
        $service->authInfo = ['request' => $request, 'REMOTE_ADDR' => '203.0.113.7'];
        return $service;
    }

    #[Test]
    public function theVerifiedUserIsAuthenticated(): void
    {
        self::assertSame(200, $this->service(7)->authUser(['uid' => 7, 'tx_samfafrontend_config' => self::MFA_ACTIVE]));
    }

    #[Test]
    public function anotherUserThanTheVerifiedOneIsRefused(): void
    {
        self::assertSame(0, $this->service(7)->authUser(['uid' => 8, 'tx_samfafrontend_config' => '']));
    }

    #[Test]
    public function aUserWithActiveMfaIsRefusedWithoutTheSecondFactor(): void
    {
        self::assertSame(0, $this->service(null)->authUser(['uid' => 7, 'tx_samfafrontend_config' => self::MFA_ACTIVE]));
    }

    #[Test]
    public function aUserWithoutMfaIsLeftToThePasswordCheckOfTheCore(): void
    {
        self::assertSame(100, $this->service(null)->authUser(['uid' => 7, 'tx_samfafrontend_config' => '']));
        self::assertSame(100, $this->service(null)->authUser(['uid' => 7, 'tx_samfafrontend_config' => '{"email":{"active":false}}']));
        self::assertSame(100, $this->service(null)->authUser(['uid' => 7]));
    }

    #[Test]
    public function aVerifiedUserIdSentAsTextIsNotTrusted(): void
    {
        $service = $this->service(null);
        $service->authInfo['request'] = $service->authInfo['request']->withAttribute(LoginRequirementsMiddleware::VERIFIED_USER, '7');
        self::assertSame(0, $service->authUser(['uid' => 7, 'tx_samfafrontend_config' => self::MFA_ACTIVE]));
    }

    #[Test]
    public function withoutARequestNoUserIsFoundByThisService(): void
    {
        $service = new MfaAuthenticationService();
        $service->login = ['uname' => 'someone'];
        self::assertFalse($service->getUser());
    }

    #[Test]
    public function theRefusedLoginIsLogged(): void
    {
        $this->service(null)->authUser(['uid' => 7, 'tx_samfafrontend_config' => self::MFA_ACTIVE]);
        self::assertSame(['Login without the second factor refused'], $this->logger->messages('warning'));
    }

    #[Test]
    public function theLoginWithTheSecondFactorIsLogged(): void
    {
        $this->service(7)->authUser(['uid' => 7, 'tx_samfafrontend_config' => self::MFA_ACTIVE]);
        self::assertSame(['Frontend user authenticated with the second factor'], $this->logger->messages('info'));
    }

    #[Test]
    public function withMfaSwitchedOffThePasswordIsEnoughAndEachSuchLoginIsLogged(): void
    {
        GeneralUtility::addInstance(LoginMfaSettings::class, LoginMfaSettings::fromArray(['enabled' => '0']));
        self::assertSame(100, $this->service(null)->authUser(['uid' => 7, 'tx_samfafrontend_config' => self::MFA_ACTIVE]));
        self::assertCount(1, $this->logger->messages('warning'));
        self::assertStringContainsString('not enforced', $this->logger->messages('warning')[0]);
    }
    #[Test]
    public function theSecondFactorOfAnotherUserIsLoggedWithTheClientIp(): void
    {
        $this->service(7)->authUser(['uid' => 8, 'tx_samfafrontend_config' => self::MFA_ACTIVE]);
        self::assertSame([['error', 'Second factor of another user, login refused', ['userId' => 8, 'verifiedUserId' => 7, 'ip' => '203.0.113.7']]], $this->logger->records);
    }
}
