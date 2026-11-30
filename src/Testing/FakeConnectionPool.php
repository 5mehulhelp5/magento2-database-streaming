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

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\ConnectionPool;
use Magento\Framework\ObjectManagerInterface;

/**
 * In-memory fake ConnectionPool handing out queued or freshly created FakeConnection instances
 */
final class FakeConnectionPool implements ConnectionPool
{
    /**
     * Queue of connections to hand out on acquire()
     *
     * @var list<FakeConnection>
     */
    private array $queue = [];

    public int $acquiredCount = 0;

    public int $releasedCount = 0;

    /**
     * Initializes fake connection pool
     */
    private function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public static function new(ObjectManagerInterface $objectManager): self
    {
        return new self($objectManager);
    }

    public function withConnections(FakeConnection ...$connections): self
    {
        $pool = clone $this;
        $pool->queue = [...$this->queue, ...array_values($connections)];

        return $pool;
    }

    public function acquire(): Connection
    {
        $this->acquiredCount++;

        if ($this->queue !== []) {
            return array_shift($this->queue);
        }

        return FakeConnection::new($this->objectManager);
    }

    public function release(Connection $connection): void
    {
        $this->releasedCount++;
    }
}
