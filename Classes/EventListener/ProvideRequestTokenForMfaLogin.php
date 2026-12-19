<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\EventListener;

use SASolutions\SaMfaFrontend\MiddleWare\LoginRequirementsMiddleware;
use SASolutions\SaMfaFrontend\Repository\FeUserRepository;
use TYPO3\CMS\Core\Authentication\Event\BeforeRequestTokenProcessedEvent;
use TYPO3\CMS\Core\Security\RequestToken;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * The login after a correct second factor has no felogin form, hence no request token: provide one, scoped to the
 * frontend login and to the storage folder of the verified user, only for a request marked by
 * LoginRequirementsMiddleware (a request attribute cannot be sent by a client).
 */
final class ProvideRequestTokenForMfaLogin
{
    public function __invoke(BeforeRequestTokenProcessedEvent $event): void
    {
        $user = $event->getUser();
        $userId = $event->getRequest()->getAttribute(LoginRequirementsMiddleware::VERIFIED_USER);
        if (!$user instanceof FrontendUserAuthentication || !is_int($userId)) {
            return;
        }
        $record = GeneralUtility::makeInstance(FeUserRepository::class)->getFeUser($userId);
        if (!is_array($record)) {
            return;
        }
        $event->setRequestToken(RequestToken::create('core/user-auth/fe')->withParams(['pid' => (string)$record['pid']]));
        if ($user->checkPid) {
            $user->checkPid_value = (string)$record['pid'];
        }
    }
}
