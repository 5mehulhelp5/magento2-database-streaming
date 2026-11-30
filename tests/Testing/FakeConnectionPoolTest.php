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

use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\Magento2TestEssentials\ObjectManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class FakeConnectionPoolTest extends TestCase
{
    private ObjectManager $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = ObjectManager::new()->withConfiguration(StreamingConfiguration::new());
    }

    #[Test]
    public function handsOutQueuedConnectionsInFifoOrder(): void
    {
        $first = FakeConnection::new($this->objectManager);
        $second = FakeConnection::new($this->objectManager);
        $pool = FakeConnectionPool::new($this->objectManager)->withConnections($first, $second);

        $acquiredFirst = $pool->acquire();
        $acquiredSecond = $pool->acquire();

        $this->assertSame($first, $acquiredFirst);
        $this->assertSame($second, $acquiredSecond);
        $this->assertSame(2, $pool->acquiredCount);
    }

    #[Test]
    public function createsFallbackConnectionWhenQueueIsEmpty(): void
    {
        $pool = FakeConnectionPool::new($this->objectManager);

        $connection = $pool->acquire();

        $this->assertInstanceOf(FakeConnection::class, $connection);
        $this->assertSame(1, $pool->acquiredCount);
    }

    #[Test]
    public function recordsReleasedConnections(): void
    {
        $pool = FakeConnectionPool::new($this->objectManager);
        $connection = $pool->acquire();

        $pool->release($connection);

        $this->assertSame(1, $pool->releasedCount);
    }
}
