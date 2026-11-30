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

namespace EcomDev\DatabaseStreaming\Integration\TableRangeGenerator;

use EcomDev\DatabaseStreaming\ConnectionPool;
use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\Exception\UnconfiguredBuilderException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\TableRangeGenerator\DefaultTableRangeGenerator;
use EcomDev\DatabaseStreaming\TableRangeGeneratorBuilder;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class DefaultTableRangeGeneratorTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ObjectManager $objectManager;

    private DatabaseUtility $database;

    private ConnectionPool $connectionPool;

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
        $this->connectionPool = $this->objectManager->create(ConnectionPoolBuilder::class)->build();
        $this->objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_entity');
    }

    #[Test]
    public function partitionsTableIntoAccurateIdRanges(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [1, 'a', 'simple'],
                [2, 'b', 'simple'],
                [5, 'c', 'simple'],
                [11, 'd', 'simple'],
                [15, 'e', 'simple'],
            ]
        );
        $generator = $this->objectManager->create(TableRangeGeneratorBuilder::class)
            ->forTable('ecomdev_data_streaming_entity', 'entity_id')
            ->withBatchSize(5)
            ->build($this->connectionPool);

        $ranges = iterator_to_array($generator->ranges());

        $this->assertSame([1 => 5, 11 => 15], $ranges);
    }

    #[Test]
    public function partitionsEmptyTableIntoZeroIdRanges(): void
    {
        $generator = $this->objectManager->create(TableRangeGeneratorBuilder::class)
            ->forTable('ecomdev_data_streaming_entity')
            ->withBatchSize(5)
            ->build($this->connectionPool);

        $ranges = iterator_to_array($generator->ranges());

        $this->assertSame([], $ranges);
    }

    #[Test]
    public function builderRejectsBuildingWithoutTableConfigured(): void
    {
        $builder = $this->objectManager->create(TableRangeGeneratorBuilder::class);

        $this->expectExceptionObject(UnconfiguredBuilderException::missingRangeTarget());

        $builder->build($this->connectionPool);
    }

    #[Test]
    public function builderRejectsEmptyTableName(): void
    {
        $builder = $this->objectManager->create(TableRangeGeneratorBuilder::class);

        $this->expectExceptionObject(EmptyIdentifierException::emptyTableName());

        $builder->forTable('');
    }

    #[Test]
    public function builderRejectsEmptyPrimaryKeyColumn(): void
    {
        $builder = $this->objectManager->create(TableRangeGeneratorBuilder::class);

        $this->expectExceptionObject(EmptyIdentifierException::emptyPrimaryKey());

        $builder->forTable('ecomdev_data_streaming_entity', '');
    }

    #[Test]
    public function builderRejectsNonPositiveRangeBatchSize(): void
    {
        $builder = $this->objectManager->create(TableRangeGeneratorBuilder::class)
            ->forTable('ecomdev_data_streaming_entity', 'entity_id');

        $this->expectExceptionObject(InvalidBatchSizeException::mustBePositive(0));

        $builder->withBatchSize(0);
    }

    #[Test]
    public function defaultGeneratorRejectsEmptyTableNameDirectly(): void
    {
        $this->expectExceptionObject(EmptyIdentifierException::emptyTableName());

        new DefaultTableRangeGenerator('', 'entity_id', 5, $this->connectionPool);
    }

    #[Test]
    public function defaultGeneratorRejectsEmptyPrimaryKeyDirectly(): void
    {
        $this->expectExceptionObject(EmptyIdentifierException::emptyPrimaryKey());

        new DefaultTableRangeGenerator('ecomdev_data_streaming_entity', '', 5, $this->connectionPool);
    }

    #[Test]
    public function defaultGeneratorRejectsNonPositiveBatchSizeDirectly(): void
    {
        $this->expectExceptionObject(InvalidBatchSizeException::mustBePositive(0));

        new DefaultTableRangeGenerator('ecomdev_data_streaming_entity', 'entity_id', 0, $this->connectionPool);
    }
}
