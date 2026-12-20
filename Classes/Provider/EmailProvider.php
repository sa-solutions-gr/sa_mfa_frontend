<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Provider;

use Doctrine\DBAL\Exception as DBALException;
use Exception;
use Psr\Log\LoggerInterface;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use SASolutions\SaMfaFrontend\Repository\FeUserRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Mail\MailMessage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use Doctrine\DBAL\ParameterType;
/**
 * Email-based MFA provider
 * Sends 6-digit codes via email
 */
class EmailProvider
{
    private const CODE_LENGTH = 6;

    private LoggerInterface $logger;
   
    private FeUserRepository $feuserRepository;

    private readonly LoginMfaSettings $settings;

    public function __construct(?LoginMfaSettings $settings = null)
    {
        $this->settings = $settings ?? GeneralUtility::makeInstance(LoginMfaSettings::class);
        $this->logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(__CLASS__);
        $this->feuserRepository = GeneralUtility::makeInstance(FeUserRepository::class);
    }

    /**
     * Check if MFA is active for user
     * @param int $userId
     * @return bool
     * @throws DBALException
     * @throws \Doctrine\DBAL\Driver\Exception
     *
     */
    public function isActive(int $userId): bool
    {
        $config = $this->feuserRepository->getUserConfig($userId);
        return isset($config['email']['active']) && $config['email']['active'] === true;
    }

    /**
     * Initiate MFA process - send code to user's email
     *
     * @param int $userId
     * @return array ['success' => bool, 'message' => string]
     * @throws DBALException
     * @throws Exception
     * @throws \Doctrine\DBAL\Driver\Exception
     */
    public function initiate(int $userId): array
    {
        $config = $this->feuserRepository->getUserConfig($userId);

        if (!$this->isActive($userId)) {
            return ['success' => false, 'message' => 'Email MFA is not enabled for this user'];
        }

        // Check rate limiting
        if ($this->isRateLimited($userId)) {
            $this->logger->warning('Verification code not sent: rate limit reached', ['userId' => $userId, 'ip' => $this->clientIp()]);
            return [
                'success' => false,
                'message' => 'Too many verification codes requested. Please try again later.'
            ];
        }

        // Check if account is locked (with auto-unlock)
        if (isset($config['email']['locked']) && $config['email']['locked'] === true) {
            if ($this->isAutoUnlockDue($config)) {
                $config['email']['locked'] = false;
                $config['email']['attempts'] = 0;
                unset($config['email']['lockedAt']);
                $this->saveUserConfig($userId, $config);
                $this->logger->info('Account auto-unlocked', ['userId' => $userId]);
            } else {
                $remainingMinutes = $this->getLockRemainingMinutes($config);
                $this->logger->info('Verification code not sent: account locked', ['userId' => $userId, 'ip' => $this->clientIp()]);
                return [
                    'success' => false,
                    'message' => $this->lockedMessage($remainingMinutes),
                    'locked' => true,
                    'remainingMinutes' => $remainingMinutes,
                ];
            }
        }

        // Generate new code
        $code = $this->generateCode();
        $expiresAt = time() + ($this->settings->codeValidityMinutes() * 60);

        // Get user's email
        $userEmail = $this->getUserEmail($userId);
        if (empty($userEmail)) {
            return ['success' => false, 'message' => 'No email address configured for MFA'];
        }

        // Update config with new code (only its HMAC is stored)
        unset($config['email']['code']);
        $config['email']['codeHash'] = self::hashCode($code);
        $config['email']['expiresAt'] = $expiresAt;
        $config['email']['attempts'] = 0;
        $config['email']['sentAt'] = time();

        // Track send timestamps for rate limiting
        $cutoffTime = time() - ($this->settings->rateLimitMinutes() * 60);
        $sentHistory = array_filter($config['email']['sentHistory'] ?? [], fn(int $ts) => $ts >= $cutoffTime);
        $sentHistory[] = time();
        $config['email']['sentHistory'] = array_values($sentHistory);

        $this->saveUserConfig($userId, $config);

        // Send email
        try {
            $this->sendCodeEmail($userEmail, $code);
            $this->logger->info('Verification code sent', ['userId' => $userId, 'ip' => $this->clientIp()]);

            return [
                'success' => true,
                'message' => 'Verification code sent to your email'
            ];
        } catch (Exception $e) {
            $this->logSendFailure('Failed to send verification code', $userId, $e);

            return [
                'success' => false,
                'message' => 'Failed to send verification code. Please try again.'
            ];
        }
    }

    /**
     * Verify MFA code
     *
     * @param int $userId
     * @param string $code
     * @return array ['success' => bool, 'message' => string]
     * @throws DBALException
     * @throws \Doctrine\DBAL\Driver\Exception
     */
    public function verify(int $userId, string $code): array
    {
        $config = $this->feuserRepository->getUserConfig($userId);

        if (!is_string($config['email']['codeHash'] ?? null)) {
            return ['success' => false, 'message' => 'No verification code found. Please request a new one.'];
        }

        // Check if locked (with auto-unlock)
        if (isset($config['email']['locked']) && $config['email']['locked'] === true) {
            if ($this->isAutoUnlockDue($config)) {
                $config['email']['locked'] = false;
                $config['email']['attempts'] = 0;
                unset($config['email']['lockedAt']);
                $this->saveUserConfig($userId, $config);
                $this->logger->info('Account auto-unlocked', ['userId' => $userId]);
            } else {
                $remainingMinutes = $this->getLockRemainingMinutes($config);
                $this->logger->info('Code refused: account locked', ['userId' => $userId, 'ip' => $this->clientIp()]);
                return [
                    'success' => false,
                    'message' => $this->lockedMessage($remainingMinutes),
                    'locked' => true,
                ];
            }
        }

        // Check expiration
        if (time() > ($config['email']['expiresAt'] ?? 0)) {
            $this->logger->info('Verification code expired', ['userId' => $userId]);
            return ['success' => false, 'message' => 'Verification code has expired. Please request a new one.'];
        }

        // Attempts used up before (e.g. maxAttempts lowered): lock
        $attempts = $config['email']['attempts'] ?? 0;
        if ($attempts >= $this->settings->maxAttempts()) {
            return $this->lockAccount($userId, $config, $attempts);
        }

        // Verify code
        if (hash_equals($config['email']['codeHash'], self::hashCode($code))) {
            // Success! Clear the code
            unset($config['email']['code'], $config['email']['codeHash']);
            unset($config['email']['expiresAt']);
            $config['email']['attempts'] = 0;
            $config['email']['lastUsed'] = time();
            $this->saveUserConfig($userId, $config);

            $this->logger->info('MFA verification successful', ['userId' => $userId]);

            return ['success' => true, 'message' => 'Verification successful'];
        }

        // Incorrect code: the last allowed wrong code locks the account at once
        $config['email']['attempts'] = $attempts + 1;
        $this->logger->info('Incorrect verification code', ['userId' => $userId, 'attempts' => $config['email']['attempts'], 'ip' => $this->clientIp()]);
        if ($config['email']['attempts'] >= $this->settings->maxAttempts()) {
            return $this->lockAccount($userId, $config, $config['email']['attempts']);
        }
        $this->saveUserConfig($userId, $config);

        $remainingAttempts = $this->settings->maxAttempts() - $config['email']['attempts'];

        return [
            'success' => false,
            'message' => $this->incorrectCodeMessage($remainingAttempts, 'Please request a new code.')
        ];
    }

    /**
     * Locks the account after too many wrong codes
     */
    private function lockAccount(int $userId, array $config, int $attempts): array
    {
        $config['email']['locked'] = true;
        $config['email']['lockedAt'] = time();
        $this->saveUserConfig($userId, $config);
        $lockMinutes = $this->settings->lockDurationMinutes();
        $this->logger->warning('Account locked after too many failed attempts', ['userId' => $userId, 'attempts' => $attempts, 'lockMinutes' => $lockMinutes, 'ip' => $this->clientIp()]);

        return [
            'success' => false,
            'message' => $lockMinutes === 0
                ? 'Too many failed attempts. The account is locked, please contact the administrator.'
                : "Too many failed attempts. Account locked for $lockMinutes minutes.",
            'locked' => true,
            'remainingMinutes' => $lockMinutes,
        ];
    }

    /**
     * Enable email MFA for user
     * @param int $userId
     * @param string $email
     * @return array
     * @throws DBALException
     * @throws \Doctrine\DBAL\Driver\Exception
     */
    public function enable(int $userId, string $email): array
    {
        if (!GeneralUtility::validEmail($email)) {
            return ['success' => false, 'message' => 'Invalid email address'];
        }

        $config = $this->feuserRepository->getUserConfig($userId);
        $config['email'] = [
            'active' => true,
            'email' => $email,
            'enabledAt' => time(),
            'attempts' => 0,
            'locked' => false
        ];

        $this->saveUserConfig($userId, $config);
        $this->logger->info('Email MFA enabled', ['userId' => $userId, 'ip' => $this->clientIp()]);

        return ['success' => true, 'message' => 'Email MFA enabled successfully'];
    }

    /**
     * Disable email MFA for user
     * @param int $userId
     * @return array
     * @throws DBALException
     * @throws \Doctrine\DBAL\Driver\Exception
     */
    public function disable(int $userId): array
    {
        $config = $this->feuserRepository->getUserConfig($userId);
        $config['email']['active'] = false;
        $this->saveUserConfig($userId, $config);
        $this->logger->info('Email MFA disabled', ['userId' => $userId, 'ip' => $this->clientIp()]);

        return ['success' => true, 'message' => 'Email MFA disabled'];
    }

    /**
     * Send verification code during setup (before MFA is enabled)
     * This is separate from login verification
     * @param int $userId
     * @param string $email
     * @return array
     * @throws DBALException
     * @throws Exception
     * @throws \Doctrine\DBAL\Driver\Exception
     */
    public function sendVerificationCode(int $userId, string $email, bool $enableMFA=false): array
    {
        if (!GeneralUtility::validEmail($email)) {
            return ['success' => false, 'message' => 'Invalid email address'];
        }

        // Check rate limiting
        if (!$enableMFA && $this->isRateLimited($userId)) {
            return [
                'success' => false,
                'message' => 'Too many verification codes requested. Please try again later.'
            ];
        }

        // Generate new code
        $code = $this->generateCode();
        $expiresAt = time() + ($this->settings->codeValidityMinutes() * 60);

        // Store in separate setup_verification config
        $config = $this->feuserRepository->getUserConfig($userId);
        $config['setup_verification'] = [
            'codeHash' => self::hashCode($code),
            'expiresAt' => $expiresAt,
            'attempts' => 0,
            'sentAt' => time()
        ];

        $this->saveUserConfig($userId, $config);

        // Send email
        try {
            $this->sendCodeEmail($email, $code);
            $this->logger->info('Setup verification code sent', ['userId' => $userId, 'ip' => $this->clientIp()]);

            return [
                'success' => true,
                'message' => 'Verification code sent to your email'
            ];
        } catch (Exception $e) {
            $this->logSendFailure('Failed to send setup verification code', $userId, $e);

            return [
                'success' => false,
                'message' => 'Failed to send verification code. Please try again.'
            ];
        }
    }

    /**
     * Verify setup code entered by user
     * @param int $userId
     * @param string $code
     * @return array
     * @throws DBALException
     * @throws \Doctrine\DBAL\Driver\Exception
     */
    public function verifySetupCode(int $userId, string $code): array
    {
        $config = $this->feuserRepository->getUserConfig($userId);

        // Check if setup verification is in progress
        if (!isset($config['setup_verification'])) {
            return ['success' => false, 'message' => 'No verification code found. Please request a new code.'];
        }

        $setupConfig = $config['setup_verification'];

        // Check if code expired
        if (time() > $setupConfig['expiresAt']) {
            // Clean up expired code
            unset($config['setup_verification']);
            $this->saveUserConfig($userId, $config);

            return ['success' => false, 'message' => 'Verification code has expired. Please request a new code.'];
        }

        // Check attempts
        if ($setupConfig['attempts'] >= $this->settings->maxAttempts()) {
            return ['success' => false, 'message' => 'Too many failed attempts. Please request a new code.'];
        }

        // Verify code
        if (hash_equals((string)($setupConfig['codeHash'] ?? ''), self::hashCode($code))) {
            // Success - clean up setup verification data
            unset($config['setup_verification']);
            $this->saveUserConfig($userId, $config);
            $this->logger->info('Setup verification successful', ['userId' => $userId, 'ip' => $this->clientIp()]);

            return ['success' => true, 'message' => 'Email verified successfully'];
        }

        // Incorrect code - increment attempts
        $config['setup_verification']['attempts']++;
        $this->saveUserConfig($userId, $config);
        $this->logger->info('Setup verification failed', ['userId' => $userId, 'attempts' => $config['setup_verification']['attempts'], 'ip' => $this->clientIp()]);

        $remainingAttempts = $this->settings->maxAttempts() - $config['setup_verification']['attempts'];

        return [
            'success' => false,
            'message' => $this->incorrectCodeMessage($remainingAttempts, 'Please request a new code.')
        ];
    }

    /**
     * Text after a wrong code: attempts left, or what to do when none is left
     */
    private function incorrectCodeMessage(int $remainingAttempts, string $whenNoneLeft): string
    {
        return match (true) {
            $remainingAttempts > 1 => "Incorrect code. $remainingAttempts attempts remaining.",
            $remainingAttempts === 1 => 'Incorrect code. 1 attempt remaining.',
            default => 'Incorrect code. No attempts left. ' . $whenNoneLeft,
        };
    }

    /**
     * Client IP of the current request for the audit log (honours [SYS][reverseProxyIP]); empty on the CLI
     */
    private function clientIp(): string
    {
        return (string)GeneralUtility::getIndpEnv('REMOTE_ADDR');
    }

    /**
     * Mail transport failure: the exception message may quote the recipient address, so it is logged only at debug level
     */
    private function logSendFailure(string $message, int $userId, \Throwable $e): void
    {
        $this->logger->error($message, ['userId' => $userId, 'exception' => $e::class, 'code' => $e->getCode()]);
        $this->logger->debug($message . ': details', ['userId' => $userId, 'error' => $e->getMessage()]);
    }

    /**
     * Generate cryptographically secure random code
     * @return string
     * @throws Exception
     */
    private function generateCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= random_int(0, 9);
        }
        return $code;
    }

    /**
     * Check if user is rate limited based on config sentAt timestamps
     * @param int $userId
     * @return bool
     * @throws DBALException
     * @throws \Doctrine\DBAL\Driver\Exception
     */
    private function isRateLimited(int $userId): bool
    {
        $config = $this->feuserRepository->getUserConfig($userId);
        $sentHistory = $config['email']['sentHistory'] ?? [];
        $cutoffTime = time() - ($this->settings->rateLimitMinutes() * 60);

        // Clean old entries
        $recentSends = array_filter($sentHistory, fn(int $ts) => $ts >= $cutoffTime);

        return count($recentSends) >= $this->settings->rateLimitMaxCodes();
    }

    /**
     * Send code via email
     */
    private function sendCodeEmail(string $email, string $code): void
    {
        $mail = GeneralUtility::makeInstance(MailMessage::class);

        $subject = 'Your Verification Code';
        $body = $this->renderEmailTemplate($code);

        $mail->to($email)
            ->subject($subject)
            ->html($body)
            ->send();
    }

    /**
     * Render the email template
     */
    private function renderEmailTemplate(string $code): string
    {
        $view = GeneralUtility::makeInstance(ViewFactoryInterface::class)->create(new ViewFactoryData(
            templatePathAndFilename: GeneralUtility::getFileAbsFileName('EXT:sa_mfa_frontend/Resources/Private/Templates/Email/AuthCode.html'),
        ));
        $view->assignMultiple([
            'code' => $code,
            'validityMinutes' => $this->settings->codeValidityMinutes(),
        ]);

        return $view->render();
    }


    /**
     * Get user's email address
     * @param int $userId
     * @return string
     * @throws DBALException
     * @throws \Doctrine\DBAL\Driver\Exception
     */
    private function getUserEmail(int $userId): string
    {
        $config = $this->feuserRepository->getUserConfig($userId);

        // First try MFA-specific email
        if (!empty($config['email']['email'])) {
            return $config['email']['email'];
        }

        // Fallback to user's main email
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('fe_users');

        $result = $queryBuilder
            ->select('email')
            ->from('fe_users')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($userId, ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();

        return $result['email'] ?? '';
    }

    /**
     * Check if auto-unlock duration has passed
     */
    private function isAutoUnlockDue(array $config): bool
    {
        $lockMinutes = $this->settings->lockDurationMinutes();
        if ($lockMinutes === 0) {
            // unlocked by an administrator only
            return false;
        }
        $lockedAt = $config['email']['lockedAt'] ?? 0;
        if ($lockedAt === 0) {
            // Legacy lock without timestamp — unlock immediately
            return true;
        }
        return time() >= ($lockedAt + $lockMinutes * 60);
    }

    /**
     * Get remaining lock minutes
     */
    private function getLockRemainingMinutes(array $config): int
    {
        $lockedAt = $config['email']['lockedAt'] ?? 0;
        if ($lockedAt === 0 || $this->settings->lockDurationMinutes() === 0) {
            return 0;
        }
        $unlockAt = $lockedAt + $this->settings->lockDurationMinutes() * 60;
        return max(1, (int)ceil(($unlockAt - time()) / 60));
    }

    /**
     * Check if account is currently locked
     * @throws DBALException
     * @throws \Doctrine\DBAL\Driver\Exception
     */
    public function isLocked(int $userId): bool
    {
        $config = $this->feuserRepository->getUserConfig($userId);
        if (!isset($config['email']['locked']) || $config['email']['locked'] !== true) {
            return false;
        }
        return !$this->isAutoUnlockDue($config);
    }

    private function lockedMessage(int $remainingMinutes): string
    {
        return $this->settings->lockDurationMinutes() === 0
            ? 'Account is locked. Please contact the administrator.'
            : "Account is locked. Please try again in $remainingMinutes minutes.";
    }

    /**
     * HMAC of a verification code (the code itself is never stored)
     */
    public static function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? ''));
    }

    /**
     * Save user configuration
     * @throws DBALException
     */
    private function saveUserConfig(int $userId, array $config): void
    {
        $this->feuserRepository->saveUserConfig($userId, $config);
    }


}
