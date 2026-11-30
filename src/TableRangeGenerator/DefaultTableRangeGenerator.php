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

namespace EcomDev\DatabaseStreaming\TableRangeGenerator;

use EcomDev\DatabaseStreaming\ConnectionPool;
use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\TableRangeGenerator;

/**
 * Default TableRangeGenerator partitioning a table via SQL CEIL(pk / batchSize) grouping
 */
class DefaultTableRangeGenerator implements TableRangeGenerator
{
    public function __construct(
        private readonly string $tableName,
        private readonly string $primaryKey,
        private readonly int $batchSize,
        private readonly ConnectionPool $connectionPool
    ) {
        if ($this->tableName === '') {
            throw EmptyIdentifierException::emptyTableName();
        }

        if ($this->primaryKey === '') {
            throw EmptyIdentifierException::emptyPrimaryKey();
        }

        if ($this->batchSize < 1) {
            throw InvalidBatchSizeException::mustBePositive($this->batchSize);
        }
    }

    /**
     * Yields inclusive min => max primary key ranges ordered ascending
     *
     * @return iterable<int, int>
     */
    public function ranges(): iterable
    {
        $connection = $this->connectionPool->acquire();
        $quotedKey = $connection->quoteIdentifier($this->primaryKey);
        $select = $connection->select()
            ->from(
                $connection->tableName($this->tableName),
                [
                    'min_id' => sprintf('MIN(%s)', $quotedKey),
                    'max_id' => sprintf('MAX(%s)', $quotedKey),
                ]
            )
            ->group(sprintf('CEIL(%s / ?)', $quotedKey))
            ->order('min_id ASC');

        $result = $connection->prepareSelect($select)->executeQuery([$this->batchSize]);

        try {
            while (($row = $result->fetchAssoc()) !== false) {
                if ($row['min_id'] !== null && $row['max_id'] !== null) {
                    yield (int)$row['min_id'] => (int)$row['max_id'];
                }
            }
        } finally {
            $result->close();
        }
    }
}
