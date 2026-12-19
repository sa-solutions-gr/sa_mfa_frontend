<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Repository;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class FeUserRepository
{
    /**
     * Enabled frontend user by uid (deleted / disabled / start / end time excluded)
     * @throws Exception
     */
    public function getFeUser(int $userId): array|false
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('fe_users');
        return $queryBuilder
            ->select('*')
            ->from('fe_users')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($userId, ParameterType::INTEGER))
            )
            ->executeQuery()
            ->fetchAssociative();
    }

    /**
     * Enabled frontend user by username, optionally limited to storage folders (as the core login does)
     * @param int[] $storagePids
     * @throws Exception
     */
    public function getFeUsersByName(string $userName, array $storagePids = []): array|false
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('fe_users');
        $queryBuilder
            ->select('*')
            ->from('fe_users')
            ->where(
                $queryBuilder->expr()->eq('username', $queryBuilder->createNamedParameter($userName, ParameterType::STRING))
            );
        if ($storagePids !== []) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($storagePids, Connection::PARAM_INT_ARRAY))
            );
        }
        return $queryBuilder->executeQuery()->fetchAssociative();
    }

    /**
     * MFA configuration of a user (JSON in fe_users.tx_samfafrontend_config)
     * @throws Exception
     */
    public function getUserConfig(int $userId): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('fe_users');
        $queryBuilder->getRestrictions()->removeAll();
        $config = $queryBuilder
            ->select('tx_samfafrontend_config')
            ->from('fe_users')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($userId, ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchOne();
        return self::decodeConfig(is_string($config) ? $config : null);
    }

    /**
     * @throws Exception
     */
    public function saveUserConfig(int $userId, array $config): void
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('fe_users');
        $queryBuilder
            ->update('fe_users')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($userId, ParameterType::INTEGER)))
            ->set('tx_samfafrontend_config', json_encode($config))
            ->executeStatement();
    }

    public static function decodeConfig(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $config = json_decode($json, true);
        return is_array($config) ? $config : [];
    }

    /**
     * Email MFA active for a fe_users row
     */
    public static function isMfaActive(array $user): bool
    {
        return (self::decodeConfig($user['tx_samfafrontend_config'] ?? null)['email']['active'] ?? false) === true;
    }
}
