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
use EcomDev\DatabaseStreaming\Statement;
use Throwable;

/**
 * Decorator that disables unique_checks inside a transaction on start() and guarantees restoration on finish or abort
 */
class FastInsertBatchUpdater implements BatchUpdater
{
    private ?Statement $uniqueCheckStmt = null;

    private bool $started = false;

    private bool $uniqueChecksDisabled = false;

    private bool $completed = false;

    public function __construct(
        private readonly BatchUpdater $inner,
        private readonly Connection $connection
    ) {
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
        $this->setUniqueChecks(0);
        $this->uniqueChecksDisabled = true;

        try {
            $this->connection->beginTransaction();
            $this->inner->start();
        } catch (Throwable $exception) {
            $this->abort();
            throw $exception;
        }
    }

    /**
     * Streams rows through the wrapped batch updater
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

        try {
            $this->inner->flush();
            $this->connection->commit();
            $this->completed = true;
        } finally {
            $this->restoreUniqueChecks();
        }

        $this->uniqueCheckStmt = null;
        $this->inner->finish();
    }

    public function abort(): void
    {
        if ($this->completed) {
            return;
        }

        $this->completed = true;

        try {
            if ($this->started && $this->connection->isInTransaction()) {
                $this->connection->rollback();
            }
        } finally {
            $this->restoreUniqueChecks();
        }

        $this->uniqueCheckStmt = null;
        $this->inner->abort();
    }

    private function setUniqueChecks(int $enabled): void
    {
        $statement = $this->uniqueCheckStmt ??= $this->connection->prepare('SET unique_checks = ?');
        $statement->executeCommand([$enabled]);
    }

    private function restoreUniqueChecks(): void
    {
        if (!$this->uniqueChecksDisabled) {
            return;
        }

        $this->uniqueChecksDisabled = false;
        $this->setUniqueChecks(1);
    }
}
