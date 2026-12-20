<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\MiddleWare;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use SASolutions\SaMfaFrontend\Provider\EmailProvider;
use SASolutions\SaMfaFrontend\Repository\FeUserRepository;
use SASolutions\SaMfaFrontend\Repository\PageRepository;
use SASolutions\SaMfaFrontend\Service\MfaChallengeService;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\SecurityAspect;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Security\RequestToken;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Second factor of the frontend login. Runs after the request token middleware and before the core authentication:
 *
 * 1. felogin POST with the valid password of a user with active email MFA: code by mail, challenge token,
 *    303 to the MFA page. The core never receives these credentials, so no session is created.
 * 2. POST of the MFA form (challenge token + code): on a correct code the request becomes a login of that user,
 *    marked with the request attribute VERIFIED_USER, which only MfaAuthenticationService accepts. Every other
 *    login of a user with active MFA is refused by MfaAuthenticationService.
 * Extension setting "enabled" = 0 switches both steps off (MfaAuthenticationService then logs every such login).
 * Audit: channel SASolutions.SaMfaFrontend (typo3_mfa_frontend_*.log), user uid and client IP, never codes or tokens.
 */
final class LoginRequirementsMiddleware implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const VERIFIED_USER = 'sa_mfa.verifiedUser';
    public const RESULT = 'sa_mfa.result';
    public const FIELD_TOKEN = 'sa_mfa_token';
    public const FIELD_CODE = 'sa_mfa_code';
    public const PLUGIN_SIGNATURE = 'samfafrontend_mfa';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $body = $request->getMethod() === 'POST' ? $request->getParsedBody() : null;
        if (!is_array($body) || !GeneralUtility::makeInstance(LoginMfaSettings::class)->isEnabled()) {
            return $handler->handle($request);
        }
        if (isset($body[self::FIELD_TOKEN], $body[self::FIELD_CODE])) {
            return $handler->handle($this->verifyCode($request, $body));
        }
        if (($body['logintype'] ?? '') === 'login' && (string)($body['user'] ?? '') !== '' && (string)($body['pass'] ?? '') !== '') {
            return $this->challenge($request, $body) ?? $handler->handle($request);
        }
        return $handler->handle($request);
    }

    /**
     * Response that starts the second factor, or null to leave the login to the core
     */
    private function challenge(ServerRequestInterface $request, array $body): ?ResponseInterface
    {
        $securityAspect = SecurityAspect::provideIn(GeneralUtility::makeInstance(Context::class));
        $requestToken = $securityAspect->getReceivedRequestToken();
        if (!$requestToken instanceof RequestToken || $requestToken->scope !== 'core/user-auth/fe') {
            // the core ignores a login without a valid request token as well
            return null;
        }
        $storagePids = ($GLOBALS['TYPO3_CONF_VARS']['FE']['checkFeUserPid'] ?? true)
            ? GeneralUtility::intExplode(',', (string)($requestToken->params['pid'] ?? ''), true)
            : [];
        $userId = null;
        try {
            $user = GeneralUtility::makeInstance(FeUserRepository::class)->getFeUsersByName((string)$body['user'], $storagePids);
            if (!is_array($user) || !FeUserRepository::isMfaActive($user) || !$this->isPasswordValid((string)$body['pass'], (string)$user['password'])) {
                return null;
            }
            $userId = (int)$user['uid'];
            $verificationUri = $this->verificationUri($request);
            if ($verificationUri === null) {
                $this->logger?->error('MFA verification page not found, login refused', ['userId' => $userId, 'ip' => $this->clientIp($request)]);
                return null;
            }
            $result = GeneralUtility::makeInstance(EmailProvider::class)->initiate($userId);
            $token = GeneralUtility::makeInstance(MfaChallengeService::class)
                ->issue($userId, ($result['success'] ?? false) ? '' : (string)($result['message'] ?? ''));
        } catch (\Throwable $e) {
            $this->logFailure('MFA challenge failed, login refused', $userId, $e, $request);
            return null;
        }
        if ($requestToken->getSigningSecretIdentifier() !== null) {
            $securityAspect->getSigningSecretResolver()->revokeIdentifier($requestToken->getSigningSecretIdentifier());
        }
        $this->logger?->info('Password accepted, MFA challenge issued', ['userId' => $userId, 'codeSent' => (bool)($result['success'] ?? false), 'ip' => $this->clientIp($request)]);
        $separator = str_contains($verificationUri, '?') ? '&' : '?';
        return new RedirectResponse($verificationUri . $separator . MfaChallengeService::TOKEN_PARAMETER . '=' . rawurlencode($token), 303);
    }

    /**
     * MFA form POST: request marked as login of the verified user, or carrying the failure for the plugin
     */
    private function verifyCode(ServerRequestInterface $request, array $body): ServerRequestInterface
    {
        $userId = null;
        try {
            $challenges = GeneralUtility::makeInstance(MfaChallengeService::class);
            $userId = $challenges->resolve((string)$body[self::FIELD_TOKEN]);
            if ($userId === null) {
                $this->logger?->notice('MFA code posted with an invalid or expired challenge', ['ip' => $this->clientIp($request)]);
                return $request->withAttribute(self::RESULT, ['success' => false, 'error' => 'expired']);
            }
            $code = (string)preg_replace('/\D/', '', (string)$body[self::FIELD_CODE]);
            $result = GeneralUtility::makeInstance(EmailProvider::class)->verify($userId, $code);
            if (!($result['success'] ?? false)) {
                $this->logger?->notice('MFA code refused', ['userId' => $userId, 'locked' => (bool)($result['locked'] ?? false), 'ip' => $this->clientIp($request)]);
                return $request->withAttribute(self::RESULT, $result);
            }
            $user = GeneralUtility::makeInstance(FeUserRepository::class)->getFeUser($userId);
            $challenges->clear($userId);
        } catch (\Throwable $e) {
            $this->logFailure('MFA code verification failed', $userId, $e, $request);
            return $request->withAttribute(self::RESULT, ['success' => false, 'error' => 'expired']);
        }
        if (!is_array($user)) {
            return $request->withAttribute(self::RESULT, ['success' => false, 'error' => 'expired']);
        }
        $this->logger?->info('MFA code accepted, login handed to the core', ['userId' => $userId, 'ip' => $this->clientIp($request)]);
        return $request
            ->withParsedBody([
                'logintype' => 'login',
                'user' => (string)$user['username'],
                'pass' => bin2hex(random_bytes(16)),
            ])
            ->withAttribute(self::VERIFIED_USER, $userId)
            ->withAttribute(self::RESULT, ['success' => true]);
    }

    private function isPasswordValid(string $password, string $hash): bool
    {
        try {
            return GeneralUtility::makeInstance(PasswordHashFactory::class)->get($hash, 'FE')->checkPassword($password, $hash);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Unexpected failure: exception class and code at error level; the message (it may hold personal data, e.g. a mail
     * address or SQL parameters) only at debug level
     */
    private function logFailure(string $message, ?int $userId, \Throwable $e, ServerRequestInterface $request): void
    {
        $context = ['exception' => $e::class, 'code' => $e->getCode(), 'ip' => $this->clientIp($request)];
        if ($userId !== null) {
            $context = ['userId' => $userId] + $context;
        }
        $this->logger?->error($message, $context);
        $this->logger?->debug($message . ': details', ['userId' => $userId, 'error' => $e->getMessage()]);
    }

    private function clientIp(ServerRequestInterface $request): string
    {
        $normalizedParams = $request->getAttribute('normalizedParams');
        return $normalizedParams instanceof NormalizedParams
            ? $normalizedParams->getRemoteAddress()
            : (string)($request->getServerParams()['REMOTE_ADDR'] ?? '');
    }

    /**
     * URL of the MFA page: extension setting verificationPageId, else the page with the MFA plugin, preferably in the
     * site of the request
     */
    private function verificationUri(ServerRequestInterface $request): ?string
    {
        $currentSite = $request->getAttribute('site');
        $siteFinder = GeneralUtility::makeInstance(SiteFinder::class);
        $fallback = null;
        $configuredPageId = GeneralUtility::makeInstance(LoginMfaSettings::class)->verificationPageId();
        $candidates = $configuredPageId > 0
            ? [$configuredPageId]
            : GeneralUtility::makeInstance(PageRepository::class)->findPluginPageUids(self::PLUGIN_SIGNATURE);
        foreach ($candidates as $pageId) {
            try {
                $site = $siteFinder->getSiteByPageId($pageId);
            } catch (\Throwable) {
                continue;
            }
            $uri = (string)$site->getRouter()->generateUri($pageId);
            if ($currentSite instanceof Site && $site->getIdentifier() === $currentSite->getIdentifier()) {
                return $uri;
            }
            $fallback ??= $uri;
        }
        return $fallback;
    }
}
