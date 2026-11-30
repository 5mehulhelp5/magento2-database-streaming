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
use EcomDev\DatabaseStreaming\BatchUpdaterBuilder;
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPool;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\Testing\ConnectionEvent;
use EcomDev\DatabaseStreaming\Testing\FakeConnection;
use EcomDev\DatabaseStreaming\Testing\FakeConnectionPool;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[Group('slow')]
class FastInsertBatchUpdaterTest extends TestCase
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
    public function disablesUniqueChecksDuringWriteAndRestoresOnFinish(): void
    {
        $pool = $this->createPool();
        $updater = $this->createFastInsertBuilder()->build($pool);

        $updater->write([[1, 1, '10.0000', '9.5000']], flush: false);
        $uniqueChecksDuringWrite = $this->readUniqueChecks($updater->readerConnection());
        $updater->finish();
        $uniqueChecksAfterFinish = $this->readUniqueChecksFromPool($pool);

        $this->assertSame('ecomdev_data_streaming_price_index', $updater->tableName());
        $this->assertSame(0, $uniqueChecksDuringWrite);
        $this->assertSame(1, $uniqueChecksAfterFinish);
        $this->assertSame(1, $pool->idleCount());
        $this->assertEquals([[1, 1, '10.0000', '9.5000']], $this->priceIndexRows());
    }

    #[Test]
    public function rollsBackWritesAndRestoresUniqueChecksOnAbort(): void
    {
        $pool = $this->createPool();
        $updater = $this->createFastInsertBuilder()->build($pool);

        $updater->write([[1, 1, '10.0000', '9.5000']]);
        $updater->write([[2, 1, '20.0000', '19.5000']], flush: false);
        $updater->abort();
        $uniqueChecksAfterAbort = $this->readUniqueChecksFromPool($pool);

        $this->assertSame(1, $uniqueChecksAfterAbort);
        $this->assertSame(1, $pool->idleCount());
        $this->assertSame([], $this->priceIndexRows());
    }

    #[Test]
    public function abortBeforeStartPerformsNoDatabaseWorkAndReleasesConnection(): void
    {
        $pool = $this->createPool();
        $updater = $this->createFastInsertBuilder()->build($pool);

        $updater->abort();
        $uniqueChecksAfterAbort = $this->readUniqueChecksFromPool($pool);

        $this->assertSame(1, $uniqueChecksAfterAbort);
        $this->assertSame(1, $pool->idleCount());
        $this->assertSame([], $this->priceIndexRows());
    }

    #[Test]
    public function delegatesFlushAndMakesFinishAndAbortIdempotent(): void
    {
        $pool = $this->createPool();
        $updater = $this->createFastInsertBuilder()->build($pool);

        $updater->flush();
        $updater->finish();
        $updater->finish();
        $updater->abort();
        $uniqueChecksAfterFinish = $this->readUniqueChecksFromPool($pool);

        $this->assertSame(1, $uniqueChecksAfterFinish);
        $this->assertSame(1, $pool->idleCount());
    }

    #[Test]
    public function restoresUniqueChecksWhenBeginTransactionThrows(): void
    {
        $connection = FakeConnection::new($this->objectManager)->onBeginTransaction(
            static function (): void {
                throw new RuntimeException('begin failed');
            }
        );
        $pool = FakeConnectionPool::new($this->objectManager)->withConnections($connection);
        $updater = $this->objectManager->create(BatchUpdaterBuilder::class)
            ->forTable('ecomdev_data_streaming_price_index', ['entity_id', 'website_id', 'price', 'final_price'])
            ->withBatchSize(2)
            ->withFastInsert()
            ->build($pool);

        $this->afterSuccess = function () use ($connection, $pool): void {
            $this->assertEquals(
                [
                    ConnectionEvent::command('SET unique_checks = ?')->withParameters([0]),
                    ConnectionEvent::command('SET unique_checks = ?')->withParameters([1]),
                ],
                $connection->events()
            );
            $this->assertSame(1, $pool->releasedCount);
        };
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('begin failed');

        $updater->start();
    }

    private function createFastInsertBuilder(): BatchUpdaterBuilder
    {
        return $this->objectManager->create(BatchUpdaterBuilder::class)
            ->forTable('ecomdev_data_streaming_price_index', ['entity_id', 'website_id', 'price', 'final_price'])
            ->withBatchSize(2)
            ->withFastInsert();
    }

    private function createPool(): MagentoConnectionPool
    {
        return $this->objectManager->create(MagentoConnectionPool::class);
    }

    private function readUniqueChecksFromPool(MagentoConnectionPool $pool): int
    {
        $connection = $pool->acquire();
        $value = $this->readUniqueChecks($connection);
        $pool->release($connection);

        return $value;
    }

    private function readUniqueChecks(Connection $connection): int
    {
        $result = $connection->prepare('SELECT @@unique_checks')->executeQuery();
        return $result->fetch();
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
