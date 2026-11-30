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

namespace EcomDev\DatabaseStreaming;

use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\Exception\UnconfiguredBuilderException;
use EcomDev\DatabaseStreaming\TableRangeGenerator\DefaultTableRangeGenerator;
use Magento\Framework\ObjectManagerInterface;

/**
 * Immutable fluent builder for constructing TableRangeGenerator instances via ObjectManager
 */
class TableRangeGeneratorBuilder
{
    private const int DEFAULT_BATCH_SIZE = 1000;

    private string $tableName = '';

    private string $primaryKey = '';

    private int $batchSize = self::DEFAULT_BATCH_SIZE;

    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function forTable(string $tableName, string $primaryKey = 'entity_id'): self
    {
        if ($tableName === '') {
            throw EmptyIdentifierException::emptyTableName();
        }

        if ($primaryKey === '') {
            throw EmptyIdentifierException::emptyPrimaryKey();
        }

        $builder = clone $this;
        $builder->tableName = $tableName;
        $builder->primaryKey = $primaryKey;

        return $builder;
    }

    public function withBatchSize(int $batchSize): self
    {
        if ($batchSize < 1) {
            throw InvalidBatchSizeException::mustBePositive($batchSize);
        }

        $builder = clone $this;
        $builder->batchSize = $batchSize;

        return $builder;
    }

    public function build(ConnectionPool $connectionPool): TableRangeGenerator
    {
        if ($this->tableName === '' || $this->primaryKey === '') {
            throw UnconfiguredBuilderException::missingRangeTarget();
        }

        return $this->objectManager->create(
            DefaultTableRangeGenerator::class,
            [
                'tableName' => $this->tableName,
                'primaryKey' => $this->primaryKey,
                'batchSize' => $this->batchSize,
                'connectionPool' => $connectionPool,
            ]
        );
    }
}
