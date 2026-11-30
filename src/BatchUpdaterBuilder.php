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

use EcomDev\DatabaseStreaming\BatchUpdater\BatchMode;
use EcomDev\DatabaseStreaming\BatchUpdater\DefaultBatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdater\FastInsertBatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdater\LiveUpdateBatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdater\TransactionalBatchUpdater;
use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\Exception\UnconfiguredBuilderException;
use Magento\Framework\ObjectManagerInterface;

/**
 * Immutable fluent builder for constructing BatchUpdater instances and their decorators via ObjectManager
 */
class BatchUpdaterBuilder
{
    private const int DEFAULT_BATCH_SIZE = 1000;

    private string $tableName = '';

    /**
     * Ordered list of target table columns
     *
     * @var list<string>
     */
    private array $columns = [];

    /**
     * Columns updated on duplicate key conflicts
     *
     * @var list<string>
     */
    private array $updateColumns = [];

    private int $batchSize = self::DEFAULT_BATCH_SIZE;

    private BatchMode $mode = BatchMode::Default;

    /**
     * Entity IDs to delete in LiveUpdate mode
     *
     * @var list<int>
     */
    private array $liveUpdateIds = [];

    private ?string $deleteColumn = null;

    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /**
     * Returns a builder configured for a target table and its insert columns
     *
     * @param list<string> $columns
     */
    public function forTable(string $tableName, array $columns): self
    {
        if ($tableName === '') {
            throw EmptyIdentifierException::emptyTableName();
        }

        if ($columns === []) {
            throw EmptyIdentifierException::emptyColumnList();
        }

        $builder = clone $this;
        $builder->tableName = $tableName;
        $builder->columns = $columns;

        return $builder;
    }

    /**
     * Returns a builder targeting a different table while preserving columns and options
     */
    public function withTable(string $tableName): self
    {
        if ($tableName === '') {
            throw EmptyIdentifierException::emptyTableName();
        }

        $builder = clone $this;
        $builder->tableName = $tableName;

        return $builder;
    }

    /**
     * Returns a builder configured with the given row batch size
     */
    public function withBatchSize(int $batchSize): self
    {
        if ($batchSize < 1) {
            throw InvalidBatchSizeException::mustBePositive($batchSize);
        }

        $builder = clone $this;
        $builder->batchSize = $batchSize;

        return $builder;
    }

    /**
     * Returns a builder configured with columns to update on duplicate key conflicts
     *
     * @param list<string> $columns
     */
    public function withOnDuplicateUpdate(array $columns): self
    {
        $builder = clone $this;
        $builder->updateColumns = $columns;

        return $builder;
    }

    /**
     * Returns a builder wrapping the updater in a transactional decorator
     */
    public function withTransaction(): self
    {
        $builder = clone $this;
        $builder->mode = BatchMode::Transactional;
        $builder->liveUpdateIds = [];
        $builder->deleteColumn = null;

        return $builder;
    }

    /**
     * Returns a builder wrapping the updater in a transactional live-update decorator
     *
     * @param list<int> $entityIds
     */
    public function withLiveUpdate(array $entityIds, ?string $deleteColumn = null): self
    {
        $builder = clone $this;
        $builder->mode = BatchMode::LiveUpdate;
        $builder->liveUpdateIds = $entityIds;
        $builder->deleteColumn = $deleteColumn;

        return $builder;
    }

    /**
     * Returns a builder wrapping the updater in a fast-insert decorator (unique_checks=0 + transaction)
     */
    public function withFastInsert(): self
    {
        $builder = clone $this;
        $builder->mode = BatchMode::FastInsert;
        $builder->liveUpdateIds = [];
        $builder->deleteColumn = null;

        return $builder;
    }

    /**
     * Builds the configured BatchUpdater decorator chain without executing database statements
     */
    public function build(ConnectionPool $connectionPool): BatchUpdater
    {
        if ($this->tableName === '' || $this->columns === []) {
            throw UnconfiguredBuilderException::missingBatchUpdaterTarget();
        }

        $connection = $connectionPool->acquire();
        $updater = $this->objectManager->create(
            DefaultBatchUpdater::class,
            [
                'tableName' => $this->tableName,
                'columns' => $this->columns,
                'updateColumns' => $this->updateColumns,
                'batchSize' => $this->batchSize,
                'connection' => $connection,
                'connectionPool' => $connectionPool,
            ]
        );

        return match ($this->mode) {
            BatchMode::Default => $updater,
            BatchMode::Transactional => $this->wrapTransactional($updater, $connection),
            BatchMode::LiveUpdate => $this->wrapLiveUpdate(
                $this->wrapTransactional($updater, $connection),
                $connection
            ),
            BatchMode::FastInsert => $this->wrapFastInsert($updater, $connection),
        };
    }

    private function wrapTransactional(BatchUpdater $inner, Connection $connection): BatchUpdater
    {
        return $this->objectManager->create(
            TransactionalBatchUpdater::class,
            [
                'inner' => $inner,
                'connection' => $connection,
            ]
        );
    }

    private function wrapLiveUpdate(BatchUpdater $inner, Connection $connection): BatchUpdater
    {
        return $this->objectManager->create(
            LiveUpdateBatchUpdater::class,
            [
                'inner' => $inner,
                'connection' => $connection,
                'deleteColumn' => $this->deleteColumn ?? $this->columns[0],
                'batchSize' => $this->batchSize,
                'entityIds' => $this->liveUpdateIds,
            ]
        );
    }

    private function wrapFastInsert(BatchUpdater $inner, Connection $connection): BatchUpdater
    {
        return $this->objectManager->create(
            FastInsertBatchUpdater::class,
            [
                'inner' => $inner,
                'connection' => $connection,
            ]
        );
    }
}
