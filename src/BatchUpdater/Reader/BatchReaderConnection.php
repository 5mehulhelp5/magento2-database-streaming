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

namespace EcomDev\DatabaseStreaming\BatchUpdater\Reader;

use Closure;
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Statement;
use Magento\Framework\DB\Select;

/**
 * Non-owning connection view over a BatchUpdater connection that pauses writes during active reads
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @internal
 */
class BatchReaderConnection implements Connection
{
    /**
     * Initializes reader connection decorator
     *
     * @param Closure(): void $beforeRead
     * @param Closure(): void $afterRead
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly BatchReaderFactory $readerFactory,
        private readonly Closure $beforeRead,
        private readonly Closure $afterRead
    ) {
    }

    public function select(): Select
    {
        return $this->connection->select();
    }

    public function selectIn(string $field, int $count): Select
    {
        return $this->connection->selectIn($field, $count);
    }

    public function selectRange(string $field): Select
    {
        return $this->connection->selectRange($field);
    }

    public function prepareSelect(Select $query): Statement
    {
        return $this->wrapStatement($this->connection->prepareSelect($query));
    }

    public function prepare(string $sql): Statement
    {
        return $this->wrapStatement($this->connection->prepare($sql));
    }

    public function beginTransaction(): void
    {
        $this->connection->beginTransaction();
    }

    public function commit(): void
    {
        $this->connection->commit();
    }

    public function rollback(): void
    {
        $this->connection->rollback();
    }

    public function isInTransaction(): bool
    {
        return $this->connection->isInTransaction();
    }

    public function quoteIdentifier(string $identifier): string
    {
        return $this->connection->quoteIdentifier($identifier);
    }

    public function tableName(string $tableName): string
    {
        return $this->connection->tableName($tableName);
    }

    private function wrapStatement(Statement $statement): Statement
    {
        return $this->readerFactory->createStatement($statement, $this->beforeRead, $this->afterRead);
    }
}
