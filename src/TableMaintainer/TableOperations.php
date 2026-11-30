<?php

/**
 * Copyright (c) 2026 EcomDev B.V.
 *
 * This file is dual-licensed under:
 * 1. GNU General Public License v3.0 (GPL-3.0-or-later) - see LICENSE
 * 2. Commercial License - see COMMERCIAL-LICENSE.md
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Commercial
 */

declare(strict_types=1);

namespace EcomDev\DatabaseStreaming\TableMaintainer;

use Magento\Framework\App\ResourceConnection;

/**
 * Low-level MySQL DDL and table naming operations backed by Magento ResourceConnection
 */
class TableOperations
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    public function copyTableStructure(
        string $sourceTable,
        string $targetTable,
        string $connectionName = 'default'
    ): void {
        $connection = $this->resourceConnection->getConnection($connectionName);

        $connection->query(
            sprintf(
                'CREATE TABLE %s LIKE %s',
                $connection->quoteIdentifier($targetTable),
                $connection->quoteIdentifier($sourceTable)
            )
        );
    }

    public function switchTable(string $originalTable, string $newTable, string $connectionName = 'default'): void
    {
        $resolvedOriginal = $this->resolveTable($originalTable, $connectionName);
        $connection = $this->resourceConnection->getConnection($connectionName);

        if (!$connection->isTableExists($resolvedOriginal)) {
            $connection->renameTablesBatch(
                [
                    ['oldName' => $newTable, 'newName' => $resolvedOriginal],
                ]
            );

            return;
        }

        $oldName = $this->temporaryTableName($resolvedOriginal, 'old', $connectionName);

        $connection->renameTablesBatch(
            [
                ['oldName' => $resolvedOriginal, 'newName' => $oldName],
                ['oldName' => $newTable, 'newName' => $resolvedOriginal],
            ]
        );

        $this->dropTable($oldName, $connectionName);
    }

    public function dropTable(string $tableName, string $connectionName = 'default'): void
    {
        $connection = $this->resourceConnection->getConnection($connectionName);
        $connection->query(
            sprintf('DROP TABLE IF EXISTS %s', $connection->quoteIdentifier($tableName))
        );
        $connection->resetDdlCache($tableName);
    }

    public function resolveTable(string $tableName, string $connectionName = 'default'): string
    {
        return $this->resourceConnection->getTableName($tableName, $connectionName);
    }

    /**
     * Generates a temporary table name shortened via the Magento DB adapter when exceeding identifier limits
     */
    public function temporaryTableName(string $baseTable, string $suffix, string $connectionName = 'default'): string
    {
        return $this->resourceConnection
            ->getConnection($connectionName)
            ->getTableName(uniqid(sprintf('%s_%s_', $baseTable, $suffix)));
    }
}
