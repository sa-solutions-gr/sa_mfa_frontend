<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SASolutions\SaMfaFrontend\Authentication\MfaAuthenticationService;
use SASolutions\SaMfaFrontend\EventListener\ProvideRequestTokenForMfaLogin;
use SASolutions\SaMfaFrontend\MiddleWare\LoginRequirementsMiddleware;
use SASolutions\SaMfaFrontend\Provider\EmailProvider;
use SASolutions\SaMfaFrontend\Repository\FeUserRepository;
use SASolutions\SaMfaFrontend\Service\MfaChallengeService;
use TYPO3\CMS\Core\Authentication\Event\BeforeRequestTokenProcessedEvent;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\SecurityAspect;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\CMS\Core\Security\RequestToken;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The frontend login with email MFA on a real TYPO3 instance (database, site, core authentication, felogin listener).
 * Users in storage folder 3: mfa_user (uid 10, MFA active) and plain_user (uid 11, no MFA), password PASSWORD.
 * Runs unchanged on TYPO3 12.4 (testing-framework 8) and 13.4 (testing-framework 9).
 */
final class LoginFlowTest extends FunctionalTestCase
{
    private const PASSWORD = 'Secret-123!';

    protected array $coreExtensionsToLoad = ['felogin'];
    protected array $testExtensionsToLoad = ['sasolutions/sa-mfa-frontend'];
    protected array $configurationToUseInTestInstance = [
        'MAIL' => ['transport' => 'null'],
    ];

    /** request the stub handler received, null = handler not called */
    private ?ServerRequestInterface $handled = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/LoginFlow.csv');
        $hash = GeneralUtility::makeInstance(PasswordHashFactory::class)->getDefaultHashInstance('FE')->getHashedPassword(self::PASSWORD);
        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('fe_users')
            ->update('fe_users', ['password' => $hash], ['pid' => 3]);
        $siteDirectory = $this->instancePath . '/typo3conf/sites/main';
        GeneralUtility::mkdir_deep($siteDirectory);
        file_put_contents($siteDirectory . '/config.yaml', implode("\n", [
            'rootPageId: 1',
            "base: 'https://example.invalid/'",
            'languages:',
            '  -',
            '    title: English',
            '    enabled: true',
            '    languageId: 0',
            "    base: /",
            '    locale: en_US.UTF-8',
            '    navigationTitle: English',
            '    flag: us',
            '',
        ]));
        GeneralUtility::makeInstance(CacheManager::class)->getCache('core')->flush();
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['sa_mfa_frontend']);
    }

    private function post(array $body): ServerRequestInterface
    {
        $request = (new ServerRequest('https://example.invalid/', 'POST'))
            ->withParsedBody($body)
            ->withAttribute('site', GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId(1));
        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }

    /** the request token of the felogin form, as the request-token middleware resolves it */
    private function receivedFeloginToken(string $pid = '3'): void
    {
        SecurityAspect::provideIn(GeneralUtility::makeInstance(Context::class))
            ->setReceivedRequestToken(RequestToken::create('core/user-auth/fe')->withParams(['pid' => $pid]));
    }

    private function process(ServerRequestInterface $request): ResponseInterface
    {
        $spy = new class () implements RequestHandlerInterface {
            public ?ServerRequestInterface $request = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->request = $request;
                return new Response();
            }
        };
        $response = GeneralUtility::makeInstance(LoginRequirementsMiddleware::class)->process($request, $spy);
        $this->handled = $spy->request;
        return $response;
    }

    private function config(int $userId): array
    {
        return GeneralUtility::makeInstance(FeUserRepository::class)->getUserConfig($userId);
    }

    private function feLogin(ServerRequestInterface $request): ?array
    {
        $frontendUser = GeneralUtility::makeInstance(FrontendUserAuthentication::class);
        $frontendUser->start($request);
        return is_array($frontendUser->user) ? $frontendUser->user : null;
    }

    // --- password step -------------------------------------------------------------------------------------------

    #[Test]
    public function theCorrectPasswordOfAnMfaUserStartsTheSecondFactorInsteadOfTheLogin(): void
    {
        $this->receivedFeloginToken();
        $response = $this->process($this->post(['logintype' => 'login', 'user' => 'mfa_user', 'pass' => self::PASSWORD]));
        self::assertSame(303, $response->getStatusCode());
        self::assertMatchesRegularExpression('#/login-verification\?mfa_token=10\.[0-9a-f]{64}$#', $response->getHeaderLine('Location'));
        self::assertNull($this->handled, 'the core authentication never sees the credentials');
        $config = $this->config(10);
        self::assertArrayHasKey('challenge', $config);
        self::assertArrayHasKey('codeHash', $config['email'], 'a code was sent');
    }

    #[Test]
    public function aWrongPasswordIsLeftToTheCore(): void
    {
        $this->receivedFeloginToken();
        $this->process($this->post(['logintype' => 'login', 'user' => 'mfa_user', 'pass' => 'wrong']));
        self::assertNotNull($this->handled);
        self::assertArrayNotHasKey('challenge', $this->config(10));
    }

    #[Test]
    public function anUnknownUserNameIsLeftToTheCoreWithoutError(): void
    {
        $this->receivedFeloginToken();
        $response = $this->process($this->post(['logintype' => 'login', 'user' => 'nobody', 'pass' => 'x']));
        self::assertSame(200, $response->getStatusCode());
        self::assertNotNull($this->handled);
    }

    #[Test]
    public function withoutTheRequestTokenOfTheLoginFormNothingIsStarted(): void
    {
        $this->process($this->post(['logintype' => 'login', 'user' => 'mfa_user', 'pass' => self::PASSWORD]));
        self::assertNotNull($this->handled);
        self::assertArrayNotHasKey('challenge', $this->config(10));
    }

    #[Test]
    public function aUserOfAnotherStorageFolderIsNotFound(): void
    {
        $this->receivedFeloginToken('99');
        $this->process($this->post(['logintype' => 'login', 'user' => 'mfa_user', 'pass' => self::PASSWORD]));
        self::assertNotNull($this->handled);
    }

    #[Test]
    public function aUserWithoutMfaIsLeftToTheCore(): void
    {
        $this->receivedFeloginToken();
        $this->process($this->post(['logintype' => 'login', 'user' => 'plain_user', 'pass' => self::PASSWORD]));
        self::assertNotNull($this->handled);
    }

    #[Test]
    public function theConfiguredVerificationPageIsUsed(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['sa_mfa_frontend'] = ['verificationPageId' => '4'];
        $this->receivedFeloginToken();
        $response = $this->process($this->post(['logintype' => 'login', 'user' => 'mfa_user', 'pass' => self::PASSWORD]));
        self::assertMatchesRegularExpression('#/other\?mfa_token=10\.[0-9a-f]{64}$#', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function withMfaSwitchedOffTheMiddlewareStepsAside(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['sa_mfa_frontend'] = ['enabled' => '0'];
        $this->receivedFeloginToken();
        $this->process($this->post(['logintype' => 'login', 'user' => 'mfa_user', 'pass' => self::PASSWORD]));
        self::assertNotNull($this->handled);
    }

    // --- code step -----------------------------------------------------------------------------------------------

    private function pendingChallenge(string $code): string
    {
        $repository = GeneralUtility::makeInstance(FeUserRepository::class);
        $config = $repository->getUserConfig(10);
        $config['email']['codeHash'] = EmailProvider::hashCode($code);
        $config['email']['expiresAt'] = time() + 600;
        $config['email']['attempts'] = 0;
        $repository->saveUserConfig(10, $config);
        return GeneralUtility::makeInstance(MfaChallengeService::class)->issue(10);
    }

    #[Test]
    public function theCorrectCodeTurnsTheRequestIntoALoginOfThatUserOnly(): void
    {
        $token = $this->pendingChallenge('123456');
        $this->process($this->post(['sa_mfa_token' => $token, 'sa_mfa_code' => '123 456']));
        self::assertSame(10, $this->handled->getAttribute(LoginRequirementsMiddleware::VERIFIED_USER));
        self::assertSame('login', $this->handled->getParsedBody()['logintype']);
        self::assertSame('mfa_user', $this->handled->getParsedBody()['user']);
        self::assertArrayNotHasKey('challenge', $this->config(10), 'the challenge is used once');
    }

    #[Test]
    public function aWrongCodeIsReportedToThePluginAndCounted(): void
    {
        $token = $this->pendingChallenge('123456');
        $this->process($this->post(['sa_mfa_token' => $token, 'sa_mfa_code' => '654321']));
        self::assertNull($this->handled->getAttribute(LoginRequirementsMiddleware::VERIFIED_USER));
        self::assertFalse($this->handled->getAttribute(LoginRequirementsMiddleware::RESULT)['success']);
        self::assertSame(1, $this->config(10)['email']['attempts']);
    }

    #[Test]
    public function aForgedTokenIsRefused(): void
    {
        $this->pendingChallenge('123456');
        $this->process($this->post(['sa_mfa_token' => '10.' . str_repeat('a', 64), 'sa_mfa_code' => '123456']));
        self::assertNull($this->handled->getAttribute(LoginRequirementsMiddleware::VERIFIED_USER));
        self::assertSame('expired', $this->handled->getAttribute(LoginRequirementsMiddleware::RESULT)['error']);
    }

    // --- core authentication -------------------------------------------------------------------------------------

    #[Test]
    public function theCoreLogsInTheUserOfTheCorrectCode(): void
    {
        $token = $this->pendingChallenge('123456');
        $this->process($this->post(['sa_mfa_token' => $token, 'sa_mfa_code' => '123456']));
        self::assertSame(10, (int)($this->feLogin($this->handled)['uid'] ?? 0));
    }

    #[Test]
    public function theCorrectPasswordAloneDoesNotLogInAnMfaUser(): void
    {
        $this->receivedFeloginToken();
        self::assertNull($this->feLogin($this->post(['logintype' => 'login', 'user' => 'mfa_user', 'pass' => self::PASSWORD])));
    }

    #[Test]
    public function aUserWithoutMfaLogsInWithThePassword(): void
    {
        $this->receivedFeloginToken();
        self::assertSame(11, (int)($this->feLogin($this->post(['logintype' => 'login', 'user' => 'plain_user', 'pass' => self::PASSWORD]))['uid'] ?? 0));
    }

    #[Test]
    public function aMarkedRequestLogsInNobodyElse(): void
    {
        $this->receivedFeloginToken();
        $request = $this->post(['logintype' => 'login', 'user' => 'plain_user', 'pass' => 'wrong'])
            ->withAttribute(LoginRequirementsMiddleware::VERIFIED_USER, 10);
        self::assertNull($this->feLogin($request));
    }

    // --- wiring --------------------------------------------------------------------------------------------------

    #[Test]
    public function theMiddlewareRunsAfterTheRequestTokenAndBeforeTheAuthentication(): void
    {
        $stack = array_keys($this->getContainer()->get('frontend.middlewares')->getArrayCopy());
        $position = array_flip($stack);
        $ours = $position['sasolutions/sa-mfa-frontend/login-requirements'];
        $direction = $position['typo3/cms-frontend/authentication'] <=> $position['typo3/cms-frontend/site'];
        self::assertSame($direction, $ours <=> $position['typo3/cms-core/request-token-middleware']);
        self::assertSame($direction, $position['typo3/cms-frontend/authentication'] <=> $ours);
    }

    #[Test]
    public function theAuthenticationServiceRanksAboveTheCorePasswordService(): void
    {
        self::assertInstanceOf(MfaAuthenticationService::class, GeneralUtility::makeInstanceService('auth', 'authUserFE'));
        self::assertInstanceOf(MfaAuthenticationService::class, GeneralUtility::makeInstanceService('auth', 'getUserFE'));
    }

    #[Test]
    public function theRequestTokenListenerRunsBeforeTheOneOfFelogin(): void
    {
        $listeners = array_values(array_map(
            static fn (array $listener): string => $listener['service'],
            $this->get(ListenerProvider::class)->getAllListenerDefinitions()[BeforeRequestTokenProcessedEvent::class] ?? []
        ));
        $ours = array_search(ProvideRequestTokenForMfaLogin::class, $listeners, true);
        $felogin = array_search('TYPO3\\CMS\\FrontendLogin\\Event\\ProcessRequestTokenListener', $listeners, true);
        self::assertIsInt($ours);
        self::assertIsInt($felogin);
        self::assertLessThan($felogin, $ours);
    }

    #[Test]
    public function theChallengeTokenIsNotPartOfTheCacheHash(): void
    {
        self::assertContains('mfa_token', $GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters']);
    }

    #[Test]
    public function theMfaLogIsWrittenToItsOwnFileAtTheConfiguredLevel(): void
    {
        $writers = $GLOBALS['TYPO3_CONF_VARS']['LOG']['SASolutions']['SaMfaFrontend']['writerConfiguration'];
        self::assertSame('mfa_frontend', $writers['info'][FileWriter::class]['logFileInfix']);
    }

    #[Test]
    public function thePluginsAreRegistered(): void
    {
        $values = [];
        foreach (['CType', 'list_type'] as $field) {
            foreach ($GLOBALS['TCA']['tt_content']['columns'][$field]['config']['items'] ?? [] as $item) {
                $values[] = $item['value'] ?? $item[1] ?? null;
            }
        }
        self::assertContains('samfafrontend_mfa', $values);
        self::assertContains('samfafrontend_setup', $values);
    }
}
