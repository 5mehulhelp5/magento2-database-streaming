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

use Closure;
use EcomDev\DatabaseStreaming\BatchUpdater\DefaultBatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdater\LiveUpdateBatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdater\Reader\BatchReaderFactory;
use EcomDev\DatabaseStreaming\BatchUpdaterBuilder;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPool;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\SqlGenerator\DeleteIn;
use EcomDev\DatabaseStreaming\SqlGenerator\InsertOnDuplicate;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class LiveUpdateBatchUpdaterTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ObjectManager $objectManager;

    private DatabaseUtility $database;

    private ?Closure $afterSuccess = null;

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

    protected function tearDown(): void
    {
        $callback = $this->afterSuccess;
        $this->afterSuccess = null;
        if ($callback !== null && $this->status()->isSuccess()) {
            $callback();
        }
    }

    #[Test]
    public function replacesExistingRowsViaLiveUpdateWithPaddedDeleteChunks(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            [
                [1, 1, '10.0000', '10.0000'],
                [2, 1, '20.0000', '20.0000'],
                [3, 1, '30.0000', '30.0000'],
                [4, 1, '40.0000', '40.0000'],
            ]
        );
        $pool = $this->createPool();
        $updater = $this->createBaseBuilder()->withLiveUpdate([1, 2, 3])->build($pool);

        $updater->start();
        $updater->write([[1, 1, '15.0000', '14.0000']]);
        $updater->finish();

        $this->assertSame('ecomdev_data_streaming_price_index', $updater->tableName());
        $this->assertSame(1, $pool->idleCount());
        $this->assertEquals(
            [
                [1, 1, '15.0000', '14.0000'],
                [4, 1, '40.0000', '40.0000'],
            ],
            $this->priceIndexRows()
        );
    }

    #[Test]
    public function deletesAndCommitsEvenWhenZeroRowsAreWritten(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            [
                [1, 1, '10.0000', '10.0000'],
                [2, 1, '20.0000', '20.0000'],
                [3, 1, '30.0000', '30.0000'],
            ]
        );
        $pool = $this->createPool();
        $updater = $this->createBaseBuilder()->withLiveUpdate([1, 2])->build($pool);

        $updater->finish();

        $this->assertSame(1, $pool->idleCount());
        $this->assertEquals([[3, 1, '30.0000', '30.0000']], $this->priceIndexRows());
    }

    #[Test]
    public function skipsDeletesForEmptyIdListAndDelegatesReaderAndFlush(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            [[1, 1, '10.0000', '10.0000']]
        );
        $pool = $this->createPool();
        $updater = $this->createBaseBuilder()->withLiveUpdate([])->build($pool);

        $updater->flush();
        $result = $updater->readerConnection()
            ->prepare('SELECT entity_id FROM ecomdev_data_streaming_price_index')
            ->executeQuery();
        $row = $result->fetchAssoc();
        $result->close();
        $updater->finish();

        $this->assertSame(['entity_id' => 1], $row);
        $this->assertSame(1, $pool->idleCount());
        $this->assertEquals([[1, 1, '10.0000', '10.0000']], $this->priceIndexRows());
    }

    #[Test]
    public function rollsBackDeletesAndInsertsOnAbort(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            [
                [1, 1, '10.0000', '10.0000'],
                [2, 1, '20.0000', '20.0000'],
            ]
        );
        $pool = $this->createPool();
        $updater = $this->createBaseBuilder()->withLiveUpdate([1, 2])->build($pool);

        $updater->start();
        $updater->write([[1, 1, '99.0000', '99.0000']], flush: false);
        $updater->abort();

        $this->assertSame(1, $pool->idleCount());
        $this->assertEquals(
            [
                [1, 1, '10.0000', '10.0000'],
                [2, 1, '20.0000', '20.0000'],
            ],
            $this->priceIndexRows()
        );
    }

    #[Test]
    public function makesFinishAndAbortIdempotent(): void
    {
        $pool = $this->createPool();
        $updater = $this->createBaseBuilder()->withLiveUpdate([])->build($pool);

        $updater->finish();
        $updater->finish();
        $updater->abort();

        $this->assertSame(1, $pool->idleCount());
    }

    #[Test]
    public function rejectsNonPositiveBatchSizeDirectly(): void
    {
        $pool = $this->createPool();
        $connection = $pool->acquire();
        $defaultUpdater = new DefaultBatchUpdater(
            'ecomdev_data_streaming_price_index',
            ['entity_id'],
            [],
            2,
            new InsertOnDuplicate(),
            $connection,
            $pool,
            new BatchReaderFactory($this->objectManager)
        );

        $this->expectExceptionObject(InvalidBatchSizeException::mustBePositive(0));

        new LiveUpdateBatchUpdater($defaultUpdater, $connection, new DeleteIn(), 'entity_id', 0, [1]);
    }

    #[Test]
    public function abortsTransactionAndReleasesConnectionWhenDeleteFails(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            [[1, 1, '10.0000', '10.0000']]
        );
        $pool = $this->createPool();
        $updater = $this->createBaseBuilder()->withLiveUpdate([1, 2], 'non_existent_column')->build($pool);

        $this->afterSuccess = function () use ($pool): void {
            $this->assertSame(1, $pool->idleCount());
            $this->assertEquals([[1, 1, '10.0000', '10.0000']], $this->priceIndexRows());
        };
        $this->expectException(PDOException::class);

        $updater->start();
    }

    private function createBaseBuilder(): BatchUpdaterBuilder
    {
        return $this->objectManager->create(BatchUpdaterBuilder::class)
            ->forTable('ecomdev_data_streaming_price_index', ['entity_id', 'website_id', 'price', 'final_price'])
            ->withBatchSize(2)
            ->withOnDuplicateUpdate(['price', 'final_price']);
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
