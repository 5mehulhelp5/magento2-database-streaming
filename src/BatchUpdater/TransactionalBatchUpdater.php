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

/**
 * Decorator that wraps a BatchUpdater inside a database transaction started on start() or first operation
 */
class TransactionalBatchUpdater implements BatchUpdater
{
    private bool $started = false;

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

        $this->connection->beginTransaction();
        $this->started = true;
        $this->inner->start();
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
        $this->inner->flush();
        $this->connection->commit();
        $this->completed = true;
        $this->inner->finish();
    }

    public function abort(): void
    {
        if ($this->completed) {
            return;
        }

        $this->completed = true;
        if ($this->started && $this->connection->isInTransaction()) {
            $this->connection->rollback();
        }

        $this->inner->abort();
    }
}
