<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Service;

use Doctrine\DBAL\Exception;
use SASolutions\SaMfaFrontend\Configuration\LoginMfaSettings;
use SASolutions\SaMfaFrontend\Repository\FeUserRepository;

/**
 * Pending second-factor challenge of a login whose password was verified.
 * Token "<uid>.<64 hex>"; only the SHA-256 of the secret part is stored (fe_users.tx_samfafrontend_config['challenge']),
 * with a server-side expiry (extension setting challengeValidityMinutes). The token is the only proof that the password
 * step happened.
 */
final class MfaChallengeService
{
    public const TOKEN_PARAMETER = 'mfa_token';
    private const CONFIG_KEY = 'challenge';

    private readonly LoginMfaSettings $settings;

    public function __construct(
        private readonly FeUserRepository $repository = new FeUserRepository(),
        ?LoginMfaSettings $settings = null,
    ) {
        $this->settings = $settings ?? new LoginMfaSettings();
    }

    /**
     * @throws Exception
     */
    public function issue(int $userId, string $notice = ''): string
    {
        $secret = bin2hex(random_bytes(32));
        $config = $this->repository->getUserConfig($userId);
        $config[self::CONFIG_KEY] = [
            'hash' => hash('sha256', $secret),
            'expiresAt' => time() + $this->settings->challengeValiditySeconds(),
            'notice' => $notice,
        ];
        $this->repository->saveUserConfig($userId, $config);
        return $userId . '.' . $secret;
    }

    /**
     * uid of the user of a valid, unexpired challenge token, else null
     * @throws Exception
     */
    public function resolve(string $token): ?int
    {
        if (!preg_match('/^([1-9]\d{0,9})\.([0-9a-f]{64})$/', $token, $parts)) {
            return null;
        }
        $userId = (int)$parts[1];
        $challenge = $this->repository->getUserConfig($userId)[self::CONFIG_KEY] ?? null;
        if (!is_array($challenge) || !is_string($challenge['hash'] ?? null) || time() > (int)($challenge['expiresAt'] ?? 0)) {
            return null;
        }
        return hash_equals($challenge['hash'], hash('sha256', $parts[2])) ? $userId : null;
    }

    /**
     * Message stored with the challenge (e.g. why no code was sent), returned once
     * @throws Exception
     */
    public function takeNotice(int $userId): string
    {
        $config = $this->repository->getUserConfig($userId);
        $notice = (string)($config[self::CONFIG_KEY]['notice'] ?? '');
        if ($notice !== '') {
            $config[self::CONFIG_KEY]['notice'] = '';
            $this->repository->saveUserConfig($userId, $config);
        }
        return $notice;
    }

    /**
     * @throws Exception
     */
    public function clear(int $userId): void
    {
        $config = $this->repository->getUserConfig($userId);
        if (isset($config[self::CONFIG_KEY])) {
            unset($config[self::CONFIG_KEY]);
            $this->repository->saveUserConfig($userId, $config);
        }
    }
}
