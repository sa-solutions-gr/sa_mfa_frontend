<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Controller;

use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Driver\Exception;
use Psr\Http\Message\ResponseInterface;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use SASolutions\SaMfaFrontend\Provider\EmailProvider;
use SASolutions\SaMfaFrontend\Repository\FeUserRepository;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Controller for MFA setup and management
 * Allows users to enable/disable MFA providers
 */
class SetupController extends ActionController
{
    private EmailProvider $emailProvider;
    private ?int $userId;

    /**
     * @param EmailProvider $emailProvider
     * @throws AspectNotFoundException
     */
    public function __construct(
        EmailProvider $emailProvider,
        private readonly LoginMfaSettings $mfaSettings,
    ) {
        $this->emailProvider = $emailProvider;
        $context = GeneralUtility::makeInstance(Context::class);
        $this->userId = (int)$context->getPropertyFromAspect('frontend.user', 'id')?? null;
    }

    /**
     * Show MFA setup page
     * @return ResponseInterface
     * @throws DBALException
     * @throws Exception
     */
    public function indexAction(): ResponseInterface
    {
    
        if (!$this->userId) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.notLoggedIn.manageMfa', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.notLoggedIn.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->htmlResponse();
        }

        $mfaStatus = [
            'email' => [
                'active' => $this->emailProvider->isActive($this->userId),
                'configured' => $this->emailProvider->isActive($this->userId),
                'email' => $this->getConfiguredEmail($this->userId),
            ],
        ];

        $this->view->assign('mfaStatus', $mfaStatus);
        $this->view->assign('userId', $this->userId);

        return $this->htmlResponse();
    }

    /**
     * Show email MFA setup form
     * @return ResponseInterface
     * @throws DBALException
     * @throws Exception
     *
     */
    public function setupEmailAction(): ResponseInterface
    {
       
        if (!$this->userId) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.notLoggedIn.configureMfa', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.notLoggedIn.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->redirect('index');
        }

        $currentEmail = $this->getConfiguredEmail($this->userId);
        $frontendUser = $this->request->getAttribute('frontend.user');
        $userEmail = $frontendUser instanceof FrontendUserAuthentication ? (string)($frontendUser->user['email'] ?? '') : '';

        $this->view->assign('currentEmail', $currentEmail);
        $this->view->assign('userEmail', $userEmail);
        $this->view->assign('isActive', $this->emailProvider->isActive($this->userId));
        $this->view->assign('mfaSettings', $this->mfaSettings->toViewArray());

        return $this->htmlResponse();
    }

    /**
     * Send verification code to email (first step of enabling MFA)
     * @param string $email
     * @return ResponseInterface
     * @throws DBALException
     * @throws Exception
     * @throws \Exception
     */
    public function enableEmailAction(string $email = ''): ResponseInterface
    {
        
        if (!$this->userId) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.notLoggedIn.enableMfa', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.notLoggedIn.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->redirect('index');
        }

        // Validate email
        if (empty($email) || !GeneralUtility::validEmail($email)) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.invalidEmail.message', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.invalidEmail.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->redirect('setupEmail');
        }

        // Send verification code to verify the email works, is for enable mfa
        $result = $this->emailProvider->sendVerificationCode($this->userId, $email,true);

        if ($result['success']) {
            // Store email in session temporarily
            /** @var FrontendUserAuthentication $frontendUser */
            $frontendUser =$this->request->getAttribute('frontend.user');
            $frontendUser->setSessionData('mfa_setup_email', $email);

            $this->addFlashMessage(
                sprintf(LocalizationUtility::translate('controller.verificationRequired.message', 'SaMfaFrontend'), htmlspecialchars($email)),
                LocalizationUtility::translate('controller.verificationRequired.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::INFO
            );

            return $this->redirect('verifyEmail');
        } else {
            $this->addFlashMessage(
                $result['message'],
                LocalizationUtility::translate('controller.error.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->redirect('setupEmail');
        }
    }

    /**
     * Show verification code entry form
     * @return ResponseInterface
     * @throws StopActionException
     */
    public function verifyEmailAction(): ResponseInterface
    {
    

        if (!$this->userId) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.notLoggedIn.verifyEmail', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.notLoggedIn.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->redirect('index');
        }

           $frontendUser =$this->request->getAttribute('frontend.user');
           $email= $frontendUser->getSessionData('mfa_setup_email');
        if (empty($email)) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.noVerificationPending.message', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.noVerificationPending.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::WARNING
            );
            return $this->redirect('setupEmail');
        }

        $this->view->assign('email', $email);
        $this->view->assign('mfaSettings', $this->mfaSettings->toViewArray());
        return $this->htmlResponse();
    }

    /**
     * Verify code and enable MFA (second step of enabling MFA)
     * @param string $code
     * @return ResponseInterface
     * @throws Exception
     * @throws \Doctrine\DBAL\Exception
     */
    public function confirmEmailAction(string $code = ''): ResponseInterface
    {
       

        if (!$this->userId) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.notLoggedIn.confirmMfa', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.notLoggedIn.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->redirect('index');
        }
        
        $frontendUser =$this->request->getAttribute('frontend.user');
        $email= $frontendUser->getSessionData('mfa_setup_email');
    

        if (empty($email)) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.noVerificationPending.message', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.noVerificationPending.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::WARNING
            );
            return $this->redirect('setupEmail');
        }

        // Clean the code - remove spaces, dashes, and other non-numeric characters
        $code = preg_replace('/[^0-9]/', '', trim($code));

        // Verify the code
        $verifyResult = $this->emailProvider->verifySetupCode($this->userId, $code);

        if (!$verifyResult['success']) {
            $this->addFlashMessage(
                $verifyResult['message'],
                LocalizationUtility::translate('controller.verificationFailed.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->redirect('verifyEmail');
        }

        // Code is valid - now enable MFA
        $result = $this->emailProvider->enable($this->userId, $email);

        // Clear session data
        $frontendUser =$this->request->getAttribute('frontend.user');
        $frontendUser->setSessionData('mfa_setup_email', null);

        if ($result['success']) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.mfaEnabled.message', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.mfaEnabled.title', 'SaMfaFrontend')
            );
        } else {
            $this->addFlashMessage(
                $result['message'],
                LocalizationUtility::translate('controller.mfaError.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
        }

        return $this->redirect('index');
    }

    /**
     * Resend verification code during setup
     * @return ResponseInterface
     * @throws Exception
     * @throws \Doctrine\DBAL\Exception
     */
    public function resendSetupCodeAction(): ResponseInterface
    {
        if (!$this->userId) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.notLoggedIn.generic', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.notLoggedIn.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->redirect('index');
        }

           $frontendUser =$this->request->getAttribute('frontend.user');
           $email= $frontendUser->getSessionData('mfa_setup_email');

        if (empty($email)) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.noVerificationPending.message', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.error.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::WARNING
            );
            return $this->redirect('setupEmail');
        }

        $result = $this->emailProvider->sendVerificationCode($this->userId, $email);

        if ($result['success']) {
            $this->addFlashMessage(
                sprintf(LocalizationUtility::translate('controller.codeResent.message', 'SaMfaFrontend'), htmlspecialchars($email)),
                LocalizationUtility::translate('controller.codeResent.title', 'SaMfaFrontend')
            );
        } else {
            $this->addFlashMessage(
                $result['message'],
                LocalizationUtility::translate('controller.error.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
        }

        return $this->redirect('verifyEmail');
    }

    /**
     * Disable email MFA
     * @return ResponseInterface
     * @throws Exception
     * @throws \Doctrine\DBAL\Exception
     */
    public function disableEmailAction(): ResponseInterface
    {
      
        if (!$this->userId) {
            $this->addFlashMessage(
                LocalizationUtility::translate('controller.notLoggedIn.disableMfa', 'SaMfaFrontend'),
                LocalizationUtility::translate('controller.notLoggedIn.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
            return $this->redirect('index');
        }
        if ($this->request->getMethod() !== 'POST') {
            // state change only by the form of the setup page, never by a link
            return $this->redirect('setupEmail');
        }

        $result = $this->emailProvider->disable($this->userId);

        if ($result['success']) {
            $this->addFlashMessage(
                $result['message'],
                LocalizationUtility::translate('controller.mfaDisabled.title', 'SaMfaFrontend')
            );
        } else {
            $this->addFlashMessage(
                $result['message'],
                LocalizationUtility::translate('controller.mfaError.title', 'SaMfaFrontend'),
                ContextualFeedbackSeverity::ERROR
            );
        }

        return $this->redirect('index');
    }


    /**
     * Get configured email for MFA
     * @param int $userId
     * @return string
     * @throws Exception
     * @throws \Doctrine\DBAL\Exception
     */
    protected function getConfiguredEmail(int $userId): string
    {
        $config = GeneralUtility::makeInstance(FeUserRepository::class)->getUserConfig($userId);
        return $config['email']['email'] ?? '';
    }

}
