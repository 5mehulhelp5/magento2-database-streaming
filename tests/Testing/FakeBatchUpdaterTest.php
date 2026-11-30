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

class FakeBatchUpdaterTest extends TestCase
{
    private ObjectManager $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = ObjectManager::new()->withConfiguration(StreamingConfiguration::new());
    }

    #[Test]
    public function exposesConfiguredTableNameAndReaderConnection(): void
    {
        $readerConnection = FakeConnection::new($this->objectManager);
        $updater = FakeBatchUpdater::new($this->objectManager)
            ->withTableName('catalog_product_index_price')
            ->withReaderConnection($readerConnection);

        $tableName = $updater->tableName();
        $actualReader = $updater->readerConnection();

        $this->assertSame('catalog_product_index_price', $tableName);
        $this->assertSame($readerConnection, $actualReader);
    }

    #[Test]
    public function recordsRowsWithoutFlushingWhenDeferred(): void
    {
        $updater = FakeBatchUpdater::new($this->objectManager)->withTableName('catalog_product_index_price');

        $updater->write([[1, 10], [2, 20]], flush: false);

        $this->assertSame([[1, 10], [2, 20]], $updater->rows);
        $this->assertSame(0, $updater->flushCount);
    }

    #[Test]
    public function flushesByDefaultOnWrite(): void
    {
        $updater = FakeBatchUpdater::new($this->objectManager)->withTableName('catalog_product_index_price');

        $updater->write([[3, 30]]);

        $this->assertSame([[3, 30]], $updater->rows);
        $this->assertSame(1, $updater->flushCount);
    }

    #[Test]
    public function recordsStartFinishAndAbortLifecycleTransitions(): void
    {
        $updater = FakeBatchUpdater::new($this->objectManager)->withTableName('catalog_product_index_price');

        $updater->start();
        $updater->finish();
        $updater->abort();

        $this->assertTrue($updater->started);
        $this->assertTrue($updater->finished);
        $this->assertTrue($updater->aborted);
    }
}
