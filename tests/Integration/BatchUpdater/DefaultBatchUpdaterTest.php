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

use EcomDev\DatabaseStreaming\BatchUpdater\DefaultBatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdater\Reader\BatchReaderFactory;
use EcomDev\DatabaseStreaming\BatchUpdaterBuilder;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPool;
use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\Exception\RowColumnMismatchException;
use EcomDev\DatabaseStreaming\Exception\UnconfiguredBuilderException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\SqlGenerator\InsertOnDuplicate;
use EcomDev\Magento2TestEssentials\Database\TableDiff;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class DefaultBatchUpdaterTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ObjectManager $objectManager;

    private DatabaseUtility $database;

    private ?QueryResult $openResult = null;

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
        $result = $this->openResult;
        $this->openResult = null;
        $result?->close();
    }

    #[Test]
    public function streamsBatchesAndUpsertsOnDuplicateKey(): void
    {
        $updater = $this->createBaseBuilder()->withBatchSize(2)->build($this->createPool());
        $rows = (static function (): iterable {
            yield [1, 1, '10.0000', '9.5000'];
            yield [2, 1, '20.0000', null];
            yield [3, 1, '30.0000', '25.0000'];
        })();

        $diff = $this->database->captureDiff(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            static function () use ($updater, $rows): void {
                $updater->write($rows);
                $updater->write([[2, 1, '22.0000', '18.0000']]);
                $updater->finish();
            },
            order: ['entity_id ASC', 'website_id ASC']
        );

        $this->assertSame('ecomdev_data_streaming_price_index', $updater->tableName());
        $this->assertEquals(
            new TableDiff(
                added: [
                    [1, 1, '10.0000', '9.5000'],
                    [2, 1, '22.0000', '18.0000'],
                    [3, 1, '30.0000', '25.0000'],
                ],
                removed: []
            ),
            $diff
        );
    }

    #[Test]
    public function defersWriteExecutionWhenFlushIsFalseAndBufferBelowBatchSize(): void
    {
        $updater = $this->createBaseBuilder()->withBatchSize(3)->build($this->createPool());

        $updater->write([[1, 1, '10.0000', '10.0000'], [2, 1, '20.0000', '20.0000']], flush: false);

        $this->assertSame([], $this->priceIndexRows());
    }

    #[Test]
    public function flushesFullBatchAutomaticallyWhenDeferredWritesReachBatchSize(): void
    {
        $updater = $this->createBaseBuilder()->withBatchSize(3)->build($this->createPool());

        $updater->write([[1, 1, '10.0000', '10.0000'], [2, 1, '20.0000', '20.0000']], flush: false);
        $updater->write([[3, 1, '30.0000', '30.0000'], [4, 1, '40.0000', '40.0000']], flush: false);

        $this->assertEquals(
            [
                [1, 1, '10.0000', '10.0000'],
                [2, 1, '20.0000', '20.0000'],
                [3, 1, '30.0000', '30.0000'],
            ],
            $this->priceIndexRows()
        );
    }

    #[Test]
    public function flushesRemainingBufferedRowsOnExplicitFlush(): void
    {
        $updater = $this->createBaseBuilder()->withBatchSize(3)->build($this->createPool());
        $updater->write([[1, 1, '10.0000', '10.0000'], [2, 1, '20.0000', '20.0000']], flush: false);
        $updater->write([[3, 1, '30.0000', '30.0000'], [4, 1, '40.0000', '40.0000']], flush: false);

        $updater->flush();

        $this->assertEquals(
            [
                [1, 1, '10.0000', '10.0000'],
                [2, 1, '20.0000', '20.0000'],
                [3, 1, '30.0000', '30.0000'],
                [4, 1, '40.0000', '40.0000'],
            ],
            $this->priceIndexRows()
        );
    }

    #[Test]
    public function makesFinishAndAbortIdempotentAndReleasesConnection(): void
    {
        $pool = $this->createPool();
        $updater = $this->createBaseBuilder()->withBatchSize(2)->build($pool);

        $updater->finish();
        $updater->finish();
        $updater->abort();

        $this->assertSame(1, $pool->idleCount());
    }

    #[Test]
    public function readerConnectionFlushesBufferedRowsBeforeExecutingQuery(): void
    {
        $updater = $this->createBaseBuilder()->withBatchSize(2)->build($this->createPool());
        $updater->write([[1, 1, '15.0000', '12.0000']], flush: false);

        $queryResult = $updater->readerConnection()
            ->prepare('SELECT entity_id, final_price FROM ecomdev_data_streaming_price_index')
            ->executeQuery();
        $row = $queryResult->fetchAssoc();
        $queryResult->close();

        $this->assertSame(['entity_id' => 1, 'final_price' => '12.0000'], $row);
    }

    #[Test]
    public function readerConnectionPausesWritesWhileQueryIsActive(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            [[1, 1, '10.0000', '10.0000']]
        );
        $updater = $this->createBaseBuilder()->withBatchSize(2)->build($this->createPool());
        $this->openResult = $updater->readerConnection()
            ->prepare('SELECT entity_id FROM ecomdev_data_streaming_price_index')
            ->executeQuery();

        $updater->write(
            [
                [10, 1, '10.0000', '10.0000'],
                [11, 1, '11.0000', '11.0000'],
                [12, 1, '12.0000', '12.0000'],
            ]
        );

        $this->assertEquals([[1, 1, '10.0000', '10.0000']], $this->priceIndexRows());
    }

    #[Test]
    public function readerConnectionResumesFullBatchWritesWhenQueryExhausts(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            [[1, 1, '10.0000', '10.0000']]
        );
        $updater = $this->createBaseBuilder()->withBatchSize(2)->build($this->createPool());
        $queryResult = $updater->readerConnection()
            ->prepare('SELECT entity_id FROM ecomdev_data_streaming_price_index')
            ->executeQuery();
        $updater->write(
            [
                [10, 1, '10.0000', '10.0000'],
                [11, 1, '11.0000', '11.0000'],
                [12, 1, '12.0000', '12.0000'],
            ]
        );

        $queryResult->fetchAssoc();
        $queryResult->fetchAssoc();
        $updater->flush();

        $this->assertEquals(
            [
                [1, 1, '10.0000', '10.0000'],
                [10, 1, '10.0000', '10.0000'],
                [11, 1, '11.0000', '11.0000'],
                [12, 1, '12.0000', '12.0000'],
            ],
            $this->priceIndexRows()
        );
    }

    #[Test]
    public function throwsWhenFlushCalledWhileReaderQueryIsActive(): void
    {
        $updater = $this->createBaseBuilder()->withBatchSize(2)->build($this->createPool());
        $this->openResult = $updater->readerConnection()->prepare('SELECT 1')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $updater->flush();
    }

    #[Test]
    public function builderIsImmutableAndReusableAcrossTablesAndModes(): void
    {
        $baseBuilder = $this->createBaseBuilder()->withBatchSize(2);

        $pool = $this->createPool();
        $tempUpdater = $baseBuilder->withTable('ecomdev_data_streaming_price_index_tmp')
            ->withFastInsert()
            ->build($pool);
        $liveUpdater = $baseBuilder->withLiveUpdate([10])->build($pool);

        $this->assertSame('ecomdev_data_streaming_price_index_tmp', $tempUpdater->tableName());
        $this->assertSame('ecomdev_data_streaming_price_index', $liveUpdater->tableName());
    }

    #[Test]
    public function rejectsRowWithMismatchedColumnCount(): void
    {
        $updater = $this->createBaseBuilder()->withBatchSize(2)->build($this->createPool());

        $this->expectExceptionObject(RowColumnMismatchException::mismatch(4, 1));

        $updater->write([[1]]);
    }

    #[Test]
    public function rejectsBuildingWithoutTableAndColumnsConfigured(): void
    {
        $builder = $this->objectManager->create(BatchUpdaterBuilder::class);

        $this->expectExceptionObject(UnconfiguredBuilderException::missingBatchUpdaterTarget());

        $builder->build($this->createPool());
    }

    #[Test]
    public function rejectsEmptyTableNameOnForTable(): void
    {
        $builder = $this->objectManager->create(BatchUpdaterBuilder::class);

        $this->expectExceptionObject(EmptyIdentifierException::emptyTableName());

        $builder->forTable('', ['entity_id']);
    }

    #[Test]
    public function rejectsEmptyTableNameOnWithTable(): void
    {
        $builder = $this->createBaseBuilder();

        $this->expectExceptionObject(EmptyIdentifierException::emptyTableName());

        $builder->withTable('');
    }

    #[Test]
    public function rejectsEmptyColumns(): void
    {
        $builder = $this->objectManager->create(BatchUpdaterBuilder::class);

        $this->expectExceptionObject(EmptyIdentifierException::emptyColumnList());

        $builder->forTable('ecomdev_data_streaming_price_index', []);
    }

    #[Test]
    public function rejectsNonPositiveBatchSize(): void
    {
        $builder = $this->createBaseBuilder();

        $this->expectExceptionObject(InvalidBatchSizeException::mustBePositive(0));

        $builder->withBatchSize(0);
    }

    #[Test]
    public function defaultUpdaterRejectsEmptyColumnsDirectly(): void
    {
        $pool = $this->createPool();

        $this->expectExceptionObject(EmptyIdentifierException::emptyColumnList());

        new DefaultBatchUpdater(
            'ecomdev_data_streaming_price_index',
            [],
            [],
            2,
            new InsertOnDuplicate(),
            $pool->acquire(),
            $pool,
            new BatchReaderFactory($this->objectManager)
        );
    }

    #[Test]
    public function defaultUpdaterRejectsNonPositiveBatchSizeDirectly(): void
    {
        $pool = $this->createPool();

        $this->expectExceptionObject(InvalidBatchSizeException::mustBePositive(0));

        new DefaultBatchUpdater(
            'ecomdev_data_streaming_price_index',
            ['entity_id'],
            [],
            0,
            new InsertOnDuplicate(),
            $pool->acquire(),
            $pool,
            new BatchReaderFactory($this->objectManager)
        );
    }

    private function createBaseBuilder(): BatchUpdaterBuilder
    {
        return $this->objectManager->create(BatchUpdaterBuilder::class)
            ->forTable('ecomdev_data_streaming_price_index', ['entity_id', 'website_id', 'price', 'final_price'])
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
