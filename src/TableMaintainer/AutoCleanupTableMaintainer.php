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
 * Decorator that tracks created temporary tables and drops unswapped ones on cleanup or destruction
 */
class AutoCleanupTableMaintainer implements TableMaintainer
{
    /**
     * Created temporary tables tracked per connection name
     *
     * @var array<string, array<string, true>>
     */
    private array $createdTables = [];

    public function __construct(
        private readonly TableMaintainer $inner,
        private readonly TableOperations $tableOperations
    ) {
    }

    public function createTableLike(string $originalTable, string $connectionName = 'default'): string
    {
        $newTable = $this->inner->createTableLike($originalTable, $connectionName);
        $this->createdTables[$connectionName][$newTable] = true;

        return $newTable;
    }

    public function switchTable(string $originalTable, string $newTable, string $connectionName = 'default'): void
    {
        unset($this->createdTables[$connectionName][$newTable]);
        $this->inner->switchTable($originalTable, $newTable, $connectionName);
    }

    public function cleanup(): void
    {
        foreach ($this->createdTables as $connectionName => $tables) {
            foreach (array_keys($tables) as $table) {
                $this->tableOperations->dropTable($table, $connectionName);
            }
        }

        $this->createdTables = [];
    }

    public function __destruct()
    {
        $this->cleanup();
    }
}
