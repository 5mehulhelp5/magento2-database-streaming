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

namespace EcomDev\DatabaseStreaming\Integration\BatchUpdater;

use EcomDev\DatabaseStreaming\BatchUpdaterBuilder;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPool;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class TransactionalBatchUpdaterTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ObjectManager $objectManager;

    private DatabaseUtility $database;

    public static function setUpBeforeClass(): void
    {
        self::$container = DatabaseContainerFactory::createWithSchema();
    }

    public static function tearDownAfterClass(): void
    {
        self::$container = null;
    }

    protected function setUp(): void
    {
        $container = self::$container;
        $this->assertNotNull($container);

        $this->objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig($container)),
            StreamingConfiguration::new()
        );
        $this->database = DatabaseUtility::create($this->objectManager);
        $this->objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_price_index');
    }

    #[Test]
    public function commitsWrittenRowsOnFinishAndReleasesConnectionIdempotently(): void
    {
        $pool = $this->createPool();
        $updater = $this->createTransactionalBuilder()->build($pool);

        $updater->write([[1, 1, '10.0000', '9.5000']], flush: false);
        $updater->finish();
        $updater->finish();

        $this->assertSame('ecomdev_data_streaming_price_index', $updater->tableName());
        $this->assertSame(1, $pool->idleCount());
        $this->assertEquals([[1, 1, '10.0000', '9.5000']], $this->priceIndexRows());
    }

    #[Test]
    public function hidesUncommittedFlushedRowsFromOtherSessionsUntilFinish(): void
    {
        $updater = $this->createTransactionalBuilder()->build($this->createPool());

        $updater->write([[1, 1, '10.0000', '9.5000']]);
        $visibleBeforeFinish = $this->priceIndexRows();
        $updater->finish();

        $this->assertSame([], $visibleBeforeFinish);
        $this->assertEquals([[1, 1, '10.0000', '9.5000']], $this->priceIndexRows());
    }

    #[Test]
    public function rollsBackFlushedAndBufferedRowsOnAbortIdempotently(): void
    {
        $pool = $this->createPool();
        $updater = $this->createTransactionalBuilder()->build($pool);

        $updater->write([[1, 1, '10.0000', '9.5000']]);
        $updater->write([[2, 1, '20.0000', '19.5000']], flush: false);
        $updater->abort();
        $updater->abort();

        $this->assertSame(1, $pool->idleCount());
        $this->assertSame([], $this->priceIndexRows());
    }

    #[Test]
    public function abortBeforeStartPerformsNoDatabaseWorkAndReleasesConnection(): void
    {
        $pool = $this->createPool();
        $updater = $this->createTransactionalBuilder()->build($pool);

        $updater->abort();

        $this->assertSame(1, $pool->idleCount());
        $this->assertSame([], $this->priceIndexRows());
    }

    #[Test]
    public function delegatesFlushAndReadsUncommittedRowsThroughReaderConnection(): void
    {
        $updater = $this->createTransactionalBuilder()->build($this->createPool());

        $updater->write([[1, 1, '10.0000', '9.5000']], flush: false);
        $updater->flush();
        $result = $updater->readerConnection()
            ->prepare('SELECT entity_id, final_price FROM ecomdev_data_streaming_price_index')
            ->executeQuery();
        $uncommittedRow = $result->fetchAssoc();
        $result->close();
        $updater->finish();

        $this->assertSame(['entity_id' => 1, 'final_price' => '9.5000'], $uncommittedRow);
        $this->assertEquals([[1, 1, '10.0000', '9.5000']], $this->priceIndexRows());
    }

    private function createTransactionalBuilder(): BatchUpdaterBuilder
    {
        return $this->objectManager->create(BatchUpdaterBuilder::class)
            ->forTable('ecomdev_data_streaming_price_index', ['entity_id', 'website_id', 'price', 'final_price'])
            ->withBatchSize(2)
            ->withOnDuplicateUpdate(['price', 'final_price'])
            ->withTransaction();
    }

    private function createPool(): MagentoConnectionPool
    {
        return $this->objectManager->create(MagentoConnectionPool::class);
    }

    /**
     * Fetches ordered rows from ecomdev_data_streaming_price_index
     *
     * @return list<list<mixed>>
     */
    private function priceIndexRows(): array
    {
        return $this->database->tableData(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            order: ['entity_id ASC', 'website_id ASC']
        );
    }
}
