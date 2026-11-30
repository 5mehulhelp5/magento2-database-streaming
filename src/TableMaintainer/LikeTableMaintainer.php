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

use EcomDev\DatabaseStreaming\TableMaintainer;

/**
 * Stateless TableMaintainer creating temporary tables via MySQL CREATE TABLE ... LIKE ...
 */
class LikeTableMaintainer implements TableMaintainer
{
    public function __construct(
        private readonly TableOperations $tableOperations
    ) {
    }

    public function createTableLike(string $originalTable, string $connectionName = 'default'): string
    {
        $resolvedOriginal = $this->tableOperations->resolveTable($originalTable, $connectionName);
        $newTable = $this->tableOperations->temporaryTableName($resolvedOriginal, 'tmp', $connectionName);
        $this->tableOperations->copyTableStructure($resolvedOriginal, $newTable, $connectionName);

        return $newTable;
    }

    public function switchTable(string $originalTable, string $newTable, string $connectionName = 'default'): void
    {
        $this->tableOperations->switchTable($originalTable, $newTable, $connectionName);
    }
}
