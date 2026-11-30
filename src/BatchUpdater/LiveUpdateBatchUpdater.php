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
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\SqlGenerator\DeleteIn;
use Throwable;

/**
 * Decorator that deletes target entity IDs in padded chunks on start() within the wrapped updater's transaction
 */
class LiveUpdateBatchUpdater implements BatchUpdater
{
    private bool $started = false;

    private bool $completed = false;

    /**
     * Initializes live update decorator without performing database work
     *
     * @param list<int> $entityIds
     */
    public function __construct(
        private readonly BatchUpdater $inner,
        private readonly Connection $connection,
        private readonly DeleteIn $deleteGenerator,
        private readonly string $deleteColumn,
        private readonly int $batchSize,
        private readonly array $entityIds
    ) {
        if ($this->batchSize < 1) {
            throw InvalidBatchSizeException::mustBePositive($this->batchSize);
        }
    }

    public function tableName(): string
    {
        return $this->inner->tableName();
    }

    public function start(): void
    {
        if ($this->started || $this->completed) {
            return;
        }

        $this->started = true;
        $this->inner->start();

        try {
            $this->deleteEntityIds($this->entityIds);
        } catch (Throwable $exception) {
            $this->abort();
            throw $exception;
        }
    }

    /**
     * Streams replacement rows through the wrapped batch updater
     *
     * @param iterable<list<scalar|null>> $rows
     */
    public function write(iterable $rows, bool $flush = true): void
    {
        $this->start();
        $this->inner->write($rows, $flush);
    }

    public function flush(): void
    {
        $this->start();
        $this->inner->flush();
    }

    public function readerConnection(): Connection
    {
        $this->start();

        return $this->inner->readerConnection();
    }

    public function finish(): void
    {
        if ($this->completed) {
            return;
        }

        $this->start();
        $this->completed = true;
        $this->inner->finish();
    }

    public function abort(): void
    {
        if ($this->completed) {
            return;
        }

        $this->completed = true;
        $this->inner->abort();
    }

    /**
     * Deletes existing rows in chunks using a single DELETE IN statement with tail padding
     *
     * @param list<int> $entityIds
     */
    private function deleteEntityIds(array $entityIds): void
    {
        if ($entityIds === []) {
            return;
        }

        $statement = $this->connection->prepare(
            $this->deleteGenerator->generate(
                $this->inner->tableName(),
                $this->deleteColumn,
                $this->batchSize
            )
        )->withPadding($this->batchSize);

        foreach (array_chunk($entityIds, $this->batchSize) as $chunk) {
            $statement->executeCommand($chunk);
        }
    }
}
