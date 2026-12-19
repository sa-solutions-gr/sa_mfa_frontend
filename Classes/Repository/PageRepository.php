<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Repository;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class PageRepository
{
    /**
     * Pages holding a visible plugin, registered either as content element (CType) or as list_type plugin
     * @return int[]
     * @throws Exception
     */
    public function findPluginPageUids(string $pluginSignature): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $signature = $queryBuilder->createNamedParameter($pluginSignature, ParameterType::STRING);
        $pids = $queryBuilder
            ->select('pid')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('CType', $signature),
                    $queryBuilder->expr()->and(
                        $queryBuilder->expr()->eq('CType', $queryBuilder->createNamedParameter('list', ParameterType::STRING)),
                        $queryBuilder->expr()->eq('list_type', $signature)
                    )
                )
            )
            ->orderBy('pid')
            ->addOrderBy('sorting')
            ->executeQuery()
            ->fetchFirstColumn();
        return array_values(array_unique(array_map('intval', $pids)));
    }
}
