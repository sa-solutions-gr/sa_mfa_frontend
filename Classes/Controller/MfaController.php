<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Controller;

use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\ParameterType;
use Psr\Http\Message\ResponseInterface;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use SASolutions\SaMfaFrontend\MiddleWare\LoginRequirementsMiddleware;
use SASolutions\SaMfaFrontend\Provider\EmailProvider;
use SASolutions\SaMfaFrontend\Service\MfaChallengeService;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Service\FlexFormService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * MFA verification page. The code itself is checked by LoginRequirementsMiddleware before the core authentication;
 * this plugin shows the form, the outcome, and redirects once the user is logged in.
 */
class MfaController extends ActionController
{
    public function __construct(
        private readonly EmailProvider $emailProvider,
        private readonly MfaChallengeService $challenges,
        private readonly LoginMfaSettings $mfaSettings,
    ) {
    }

    /**
     * @throws DBALException
     */
    public function verifyAction(): ResponseInterface
    {
        if ($this->isLoggedIn()) {
            return $this->redirectToUri($this->getFeLoginRedirectUrl());
        }
        $this->view->assign('mfaSettings', $this->mfaSettings->toViewArray());
        $result = $this->request->getAttribute(LoginRequirementsMiddleware::RESULT);
        $body = $this->request->getParsedBody();
        $token = (string)((is_array($body) ? ($body[LoginRequirementsMiddleware::FIELD_TOKEN] ?? null) : null)
            ?? $this->request->getQueryParams()[MfaChallengeService::TOKEN_PARAMETER] ?? '');
        if ($token === '') {
            $this->view->assign('error', 'no_pending');
            return $this->htmlResponse();
        }
        $userId = $this->challenges->resolve($token);
        if ($userId === null) {
            $this->view->assign('error', 'expired');
            return $this->htmlResponse();
        }
        if ($this->emailProvider->isLocked($userId)) {
            $this->challenges->clear($userId);
            $this->view->assign('error', 'locked');
            return $this->htmlResponse();
        }
        $notice = $this->challenges->takeNotice($userId);
        if ($notice !== '') {
            $this->addFlashMessage($notice, '', ContextualFeedbackSeverity::WARNING);
        }
        if (is_array($result) && ($result['success'] ?? false) === true) {
            // correct code, but the core did not log the user in (e.g. account disabled in the meantime)
            $this->addFlashMessage(LocalizationUtility::translate('controller.mfa.loginFailed', 'SaMfaFrontend') ?? 'Login failed.', '', ContextualFeedbackSeverity::ERROR);
        } elseif (is_array($result) && isset($result['message'])) {
            $this->addFlashMessage((string)$result['message'], LocalizationUtility::translate('controller.verificationFailed.title', 'SaMfaFrontend') ?? '', ContextualFeedbackSeverity::ERROR);
        }
        $this->view->assignMultiple([
            'token' => $token,
            'tokenField' => LoginRequirementsMiddleware::FIELD_TOKEN,
            'codeField' => LoginRequirementsMiddleware::FIELD_CODE,
        ]);
        return $this->htmlResponse();
    }

    /**
     * @throws DBALException
     */
    public function resendCodeAction(string $token = ''): ResponseInterface
    {
        $userId = $this->challenges->resolve($token);
        if ($userId === null) {
            return $this->redirect('verify');
        }
        $result = $this->emailProvider->initiate($userId);
        if ($result['success']) {
            $this->addFlashMessage(LocalizationUtility::translate('controller.mfa.newCodeSent', 'SaMfaFrontend') ?? '');
        } else {
            $this->addFlashMessage((string)$result['message'], LocalizationUtility::translate('controller.error.title', 'SaMfaFrontend') ?? '', ContextualFeedbackSeverity::ERROR);
        }
        return $this->redirectToUri(
            $this->uriBuilder->reset()->setArguments([MfaChallengeService::TOKEN_PARAMETER => $token])->build()
        );
    }

    private function isLoggedIn(): bool
    {
        return (bool)GeneralUtility::makeInstance(Context::class)->getPropertyFromAspect('frontend.user', 'isLoggedIn', false);
    }

    /**
     * Target after a successful login: felogin redirect configuration (FlexForm over TypoScript), else the base of the site
     * @throws DBALException
     */
    private function getFeLoginRedirectUrl(): string
    {
        $setup = $this->request->getAttribute('frontend.typoscript')?->getSetupArray() ?? [];
        $settings = array_merge(
            $setup['plugin.']['tx_felogin_login.']['settings.'] ?? [],
            array_filter($this->getFeLoginFlexFormSettings())
        );
        $redirectPageLogin = $settings['redirectPageLogin'] ?? null;
        if (($settings['redirectMode'] ?? '') === 'groupLogin' && $redirectPageLogin) {
            $redirectPageId = $this->getRedirectPageIdForUserGroup((string)$redirectPageLogin);
            if ($redirectPageId) {
                return $this->uriBuilder->reset()->setTargetPageUid($redirectPageId)->setLinkAccessRestrictedPages(true)->setCreateAbsoluteUri(true)->build();
            }
        }
        if ($redirectPageLogin && is_numeric($redirectPageLogin)) {
            return $this->uriBuilder->reset()->setTargetPageUid((int)$redirectPageLogin)->setLinkAccessRestrictedPages(true)->build();
        }
        $site = $this->request->getAttribute('site');
        return $site instanceof Site ? (string)$site->getBase() : '/';
    }

    /**
     * Redirect page of the first user group of the logged-in user; format "groupId_pageId,groupId_pageId"
     */
    private function getRedirectPageIdForUserGroup(string $redirectConfig): ?int
    {
        $frontendUser = $this->request->getAttribute('frontend.user');
        $user = $frontendUser instanceof FrontendUserAuthentication ? $frontendUser->user : null;
        $userGroups = GeneralUtility::intExplode(',', (string)($user['usergroup'] ?? ''), true);
        if ($userGroups === []) {
            return null;
        }
        foreach (GeneralUtility::trimExplode(',', $redirectConfig, true) as $mapping) {
            $parts = GeneralUtility::trimExplode('_', $mapping, true);
            if (count($parts) === 2 && (int)$parts[0] === $userGroups[0]) {
                return (int)$parts[1];
            }
        }
        return null;
    }

    /**
     * Redirect settings of the felogin content element
     * @throws DBALException
     */
    private function getFeLoginFlexFormSettings(): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $flexForm = $queryBuilder
            ->select('pi_flexform')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('CType', $queryBuilder->createNamedParameter('felogin_login', ParameterType::STRING)),
                    $queryBuilder->expr()->eq('list_type', $queryBuilder->createNamedParameter('felogin_login', ParameterType::STRING))
                )
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
        if (!is_string($flexForm) || $flexForm === '') {
            return [];
        }
        $flexSettings = GeneralUtility::makeInstance(FlexFormService::class)->convertFlexFormContentToArray($flexForm)['settings'] ?? [];
        return array_intersect_key(
            is_array($flexSettings) ? $flexSettings : [],
            array_flip(['redirectMode', 'redirectPageLogin', 'redirectPageLogout'])
        );
    }
}
