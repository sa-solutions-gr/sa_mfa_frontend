<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Authentication;

use Psr\Http\Message\ServerRequestInterface;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use SASolutions\SaMfaFrontend\MiddleWare\LoginRequirementsMiddleware;
use SASolutions\SaMfaFrontend\Repository\FeUserRepository;
use TYPO3\CMS\Core\Authentication\AbstractAuthenticationService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Frontend authentication service (getUserFE, authUserFE), priority above the core password service.
 * A user with active email MFA is authenticated only by a request that LoginRequirementsMiddleware marked after a
 * correct second factor; any other login of that user is refused, whatever the password. With the extension setting
 * "enabled" = 0 the password is enough again and every such login is logged as a warning.
 * Created by the core with GeneralUtility::makeInstanceService(): no constructor arguments.
 */
class MfaAuthenticationService extends AbstractAuthenticationService
{
    public function getUser(): array|false
    {
        $verifiedUserId = $this->verifiedUserId();
        if ($verifiedUserId === null || (string)($this->login['uname'] ?? '') === '') {
            return false;
        }
        $user = $this->fetchUserRecord($this->login['uname']);
        return is_array($user) && (int)$user['uid'] === $verifiedUserId ? $user : false;
    }

    /**
     * 200 = authenticated by the second factor, 0 = refused, 100 = not responsible (password check by the core)
     */
    public function authUser(array $user): int
    {
        $userId = (int)($user['uid'] ?? 0);
        $verifiedUserId = $this->verifiedUserId();
        if ($verifiedUserId !== null) {
            if ($verifiedUserId === $userId) {
                $this->logger?->info('Frontend user authenticated with the second factor', ['userId' => $userId, 'ip' => $this->authInfo['REMOTE_ADDR'] ?? '']);
                return 200;
            }
            $this->logger?->error('Second factor of another user, login refused', ['userId' => $userId, 'verifiedUserId' => $verifiedUserId, 'ip' => $this->authInfo['REMOTE_ADDR'] ?? '']);
            return 0;
        }
        if (!FeUserRepository::isMfaActive($user)) {
            return 100;
        }
        if (!GeneralUtility::makeInstance(LoginMfaSettings::class)->isEnabled()) {
            $this->logger?->warning('MFA not enforced (extension setting "enabled" = 0): password login of a user with MFA', ['userId' => $userId, 'ip' => $this->authInfo['REMOTE_ADDR'] ?? '']);
            return 100;
        }
        $this->logger?->warning('Login without the second factor refused', ['userId' => $userId, 'ip' => $this->authInfo['REMOTE_ADDR'] ?? '']);
        return 0;
    }

    private function verifiedUserId(): ?int
    {
        $request = $this->authInfo['request'] ?? null;
        $userId = $request instanceof ServerRequestInterface ? $request->getAttribute(LoginRequirementsMiddleware::VERIFIED_USER) : null;
        return is_int($userId) && $userId > 0 ? $userId : null;
    }
}
