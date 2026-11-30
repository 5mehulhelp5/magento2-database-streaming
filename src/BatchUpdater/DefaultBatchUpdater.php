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

namespace EcomDev\DatabaseStreaming\BatchUpdater;

use EcomDev\DatabaseStreaming\BatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdater\Reader\BatchReaderFactory;
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\ConnectionPool;
use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\Exception\RowColumnMismatchException;
use EcomDev\DatabaseStreaming\SqlGenerator\InsertOnDuplicate;
use EcomDev\DatabaseStreaming\Statement;

/**
 * Default statement-owning streaming batch writer with reader-aware pause/resume
 */
class DefaultBatchUpdater implements BatchUpdater
{
    /**
     * Flattened row values waiting to be flushed
     *
     * @var list<scalar|null>
     */
    private array $parameters = [];

    private readonly int $columnCount;

    private readonly int $chunkParamCount;

    private ?Statement $insertStatement = null;

    private int $activeReaders = 0;

    private bool $closed = false;

    /**
     * Initializes default streaming batch updater
     *
     * @param list<string> $columns
     * @param list<string> $updateColumns
     */
    public function __construct(
        private readonly string $tableName,
        private readonly array $columns,
        private readonly array $updateColumns,
        private readonly int $batchSize,
        private readonly InsertOnDuplicate $insertGenerator,
        private readonly Connection $connection,
        private readonly ConnectionPool $connectionPool,
        private readonly BatchReaderFactory $readerFactory
    ) {
        if ($this->columns === []) {
            throw EmptyIdentifierException::emptyColumnList();
        }

        if ($this->batchSize < 1) {
            throw InvalidBatchSizeException::mustBePositive($this->batchSize);
        }

        $this->columnCount = count($this->columns);
        $this->chunkParamCount = $this->batchSize * $this->columnCount;
    }

    public function tableName(): string
    {
        return $this->tableName;
    }

    public function start(): void
    {
    }

    /**
     * Streams rows into the target table, flushing full batches automatically
     *
     * @param iterable<list<scalar|null>> $rows
     */
    public function write(iterable $rows, bool $flush = true): void
    {
        foreach ($rows as $row) {
            $rowColumnCount = count($row);
            if ($rowColumnCount !== $this->columnCount) {
                throw RowColumnMismatchException::mismatch($this->columnCount, $rowColumnCount);
            }

            array_push($this->parameters, ...$row);

            if ($this->activeReaders === 0 && count($this->parameters) >= $this->chunkParamCount) {
                $this->flushFullBatches();
            }
        }

        if ($flush && $this->activeReaders === 0) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        if ($this->activeReaders > 0) {
            throw ActiveReaderException::activeQueryResult();
        }

        $this->flushFullBatches();

        if ($this->parameters === []) {
            return;
        }

        $tailParameters = $this->parameters;
        $this->parameters = [];
        $rowCount = (int)(count($tailParameters) / $this->columnCount);

        $tailStatement = $this->connection->prepare(
            $this->insertGenerator->generate(
                $this->tableName,
                $this->columns,
                $rowCount,
                $this->updateColumns
            )
        );
        $tailStatement->executeCommand($tailParameters);
    }

    public function readerConnection(): Connection
    {
        return $this->readerFactory->createConnection(
            $this->connection,
            $this->beginRead(...),
            $this->endRead(...)
        );
    }

    public function finish(): void
    {
        if ($this->closed) {
            return;
        }

        $this->flush();
        $this->releaseConnection();
    }

    public function abort(): void
    {
        if ($this->closed) {
            return;
        }

        $this->parameters = [];
        $this->releaseConnection();
    }

    private function flushFullBatches(): void
    {
        $remaining = count($this->parameters);

        while ($remaining >= $this->chunkParamCount) {
            $batchParameters = array_splice($this->parameters, 0, $this->chunkParamCount);
            $this->insertStatement()->executeCommand($batchParameters);
            $remaining -= $this->chunkParamCount;
        }
    }

    private function insertStatement(): Statement
    {
        return $this->insertStatement ??= $this->connection->prepare(
            $this->insertGenerator->generate(
                $this->tableName,
                $this->columns,
                $this->batchSize,
                $this->updateColumns
            )
        );
    }

    private function beginRead(): void
    {
        if ($this->activeReaders === 0 && $this->parameters !== []) {
            $this->flush();
        }

        $this->activeReaders++;
    }

    private function endRead(): void
    {
        $this->activeReaders = max(0, $this->activeReaders - 1);

        if ($this->activeReaders === 0) {
            $this->flushFullBatches();
        }
    }

    private function releaseConnection(): void
    {
        $this->closed = true;
        $this->insertStatement = null;
        $this->connectionPool->release($this->connection);
    }
}
