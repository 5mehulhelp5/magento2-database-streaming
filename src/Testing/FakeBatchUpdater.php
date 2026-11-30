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

namespace EcomDev\DatabaseStreaming\Testing;

use EcomDev\DatabaseStreaming\BatchUpdater;
use EcomDev\DatabaseStreaming\Connection;
use Magento\Framework\ObjectManagerInterface;

/**
 * In-memory fake BatchUpdater recording written rows and lifecycle calls for downstream unit tests
 */
final class FakeBatchUpdater implements BatchUpdater
{
    public bool $started = false;

    public bool $finished = false;

    public bool $aborted = false;

    public int $flushCount = 0;

    /**
     * All rows passed to write()
     *
     * @var list<list<scalar|null>>
     */
    public array $rows = [];

    private function __construct(
        private string $tableName,
        private Connection $readerConnection
    ) {
    }

    public static function new(ObjectManagerInterface $objectManager): self
    {
        return new self(
            'fake_table',
            FakeConnection::new($objectManager)
        );
    }

    public function withTableName(string $tableName): self
    {
        $updater = clone $this;
        $updater->tableName = $tableName;

        return $updater;
    }

    public function withReaderConnection(Connection $readerConnection): self
    {
        $updater = clone $this;
        $updater->readerConnection = $readerConnection;

        return $updater;
    }

    public function tableName(): string
    {
        return $this->tableName;
    }

    public function start(): void
    {
        $this->started = true;
    }

    /**
     * Records all rows from the given iterable
     *
     * @param iterable<list<scalar|null>> $rows
     */
    public function write(iterable $rows, bool $flush = true): void
    {
        $this->started = true;
        foreach ($rows as $row) {
            $this->rows[] = $row;
        }

        if ($flush) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        $this->started = true;
        $this->flushCount++;
    }

    public function readerConnection(): Connection
    {
        $this->started = true;

        return $this->readerConnection;
    }

    public function finish(): void
    {
        $this->started = true;
        $this->finished = true;
    }

    public function abort(): void
    {
        $this->aborted = true;
    }
}
