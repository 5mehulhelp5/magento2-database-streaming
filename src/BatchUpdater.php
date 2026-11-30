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

/**
 * Streaming batch writer contract supporting explicit lifecycle start, stage flushing, and reader pause/resume
 */
interface BatchUpdater
{
    public function tableName(): string;

    /**
     * Initializes any session state, transaction, or pre-write cleanup for this batch operation
     */
    public function start(): void;

    /**
     * Streams rows into the target table, flushing full batches automatically
     *
     * @param iterable<list<scalar|null>> $rows
     */
    public function write(iterable $rows, bool $flush = true): void;

    /**
     * Flushes all buffered rows in full batches followed by any remaining tail rows
     */
    public function flush(): void;

    /**
     * Returns a connection view that flushes prior writes and pauses auto-flush while reads are open
     */
    public function readerConnection(): Connection;

    /**
     * Finalizes the batch operation (flushing pending rows, committing/restoring state, and releasing resources)
     */
    public function finish(): void;

    /**
     * Aborts the batch operation (discarding buffered rows, rolling back/restoring state, and releasing resources)
     */
    public function abort(): void;
}
