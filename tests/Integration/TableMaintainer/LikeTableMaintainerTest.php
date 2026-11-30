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

namespace EcomDev\DatabaseStreaming\Integration\TableMaintainer;

use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\TableMaintainer\LikeTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainerBuilder;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\SchemaUtility;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class LikeTableMaintainerTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ObjectManager $objectManager;

    private DatabaseUtility $database;

    private SchemaUtility $schemaUtility;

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
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig($container))
        );
        $this->database = DatabaseUtility::create($this->objectManager);
        $this->schemaUtility = SchemaUtility::create($this->objectManager);
        $this->objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_price_index');
    }

    #[Test]
    public function builderCreatesStatelessLikeTableMaintainerWithoutAutoCleanup(): void
    {
        $builder = $this->objectManager->create(TableMaintainerBuilder::class);

        $maintainer = $builder->withDeclarativeSchema()->withoutDeclarativeSchema()->withoutAutoCleanup()->build();

        $this->assertInstanceOf(LikeTableMaintainer::class, $maintainer);
    }

    #[Test]
    public function createsMySqlSafeTemporaryTableMatchingSourceStructure(): void
    {
        $maintainer = $this->objectManager->create(TableMaintainerBuilder::class)
            ->withoutAutoCleanup()
            ->build();

        $temporaryTable = $maintainer->createTableLike('ecomdev_data_streaming_price_index');

        $this->assertTrue($this->database->isTableExists($temporaryTable));
        $this->assertLessThanOrEqual(64, strlen($temporaryTable));
        $this->assertArrayHasKey('final_price', $this->schemaUtility->tableColumns($temporaryTable));
    }

    #[Test]
    public function swapsTemporaryTableAtomically(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            [[1, 1, '10.0000', '10.0000']]
        );
        $maintainer = $this->objectManager->create(TableMaintainerBuilder::class)
            ->withoutAutoCleanup()
            ->build();
        $temporaryTable = $maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $this->database->populateTable(
            $temporaryTable,
            ['entity_id', 'website_id', 'price', 'final_price'],
            [[2, 1, '50.0000', '45.0000']]
        );

        $maintainer->switchTable('ecomdev_data_streaming_price_index', $temporaryTable);

        $this->assertFalse($this->database->isTableExists($temporaryTable));
        $this->assertEquals(
            [[2, 1, '50.0000', '45.0000']],
            $this->database->tableData(
                'ecomdev_data_streaming_price_index',
                ['entity_id', 'website_id', 'price', 'final_price'],
                order: ['entity_id ASC']
            )
        );
    }

    #[Test]
    public function renamesTemporaryTableDirectlyWhenTargetTableDoesNotExist(): void
    {
        $maintainer = $this->objectManager->create(TableMaintainerBuilder::class)->build();
        $targetTable = 'ecomdev_data_streaming_price_index_new_target';
        $temporaryTable = $maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $this->database->populateTable(
            $temporaryTable,
            ['entity_id', 'website_id', 'price', 'final_price'],
            [[9, 1, '19.0000', '17.0000']]
        );

        $maintainer->switchTable($targetTable, $temporaryTable);

        $this->assertFalse($this->database->isTableExists($temporaryTable));
        $this->assertTrue($this->database->isTableExists($targetTable));
        $this->assertEquals(
            [[9, 1, '19.0000', '17.0000']],
            $this->database->tableData(
                $targetTable,
                ['entity_id', 'website_id', 'price', 'final_price'],
                order: ['entity_id ASC']
            )
        );
    }
}
