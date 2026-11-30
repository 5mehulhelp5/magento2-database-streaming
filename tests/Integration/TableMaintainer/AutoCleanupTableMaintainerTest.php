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
use EcomDev\DatabaseStreaming\TableMaintainer\AutoCleanupTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainerBuilder;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class AutoCleanupTableMaintainerTest extends TestCase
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
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig($container))
        );
        $this->database = DatabaseUtility::create($this->objectManager);
    }

    #[Test]
    public function builderEnablesAutoCleanupByDefault(): void
    {
        $maintainer = $this->objectManager->create(TableMaintainerBuilder::class)->build();

        $this->assertInstanceOf(AutoCleanupTableMaintainer::class, $maintainer);
    }

    #[Test]
    public function dropsUnswappedTablesOnExplicitCleanup(): void
    {
        $maintainer = $this->objectManager->create(TableMaintainerBuilder::class)
            ->withoutAutoCleanup()
            ->withAutoCleanup()
            ->build();
        $abandoned = $maintainer->createTableLike('ecomdev_data_streaming_price_index');

        $maintainer->cleanup();
        $maintainer->cleanup();

        $this->assertInstanceOf(AutoCleanupTableMaintainer::class, $maintainer);
        $this->assertFalse($this->database->isTableExists($abandoned));
    }

    #[Test]
    public function dropsOnlyUnswappedTablesOnDestruct(): void
    {
        $maintainer = $this->objectManager->create(TableMaintainerBuilder::class)->build();
        $swapped = $maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $abandoned = $maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $maintainer->switchTable('ecomdev_data_streaming_price_index', $swapped);

        unset($maintainer);

        $this->assertFalse($this->database->isTableExists($abandoned));
        $this->assertTrue($this->database->isTableExists('ecomdev_data_streaming_price_index'));
    }

    #[Test]
    public function doesNotDropUnswappedTablesWhenAutoCleanupDisabled(): void
    {
        $maintainer = $this->objectManager->create(TableMaintainerBuilder::class)
            ->withoutAutoCleanup()
            ->build();
        $abandoned = $maintainer->createTableLike('ecomdev_data_streaming_price_index');

        unset($maintainer);

        $this->assertTrue($this->database->isTableExists($abandoned));
    }
}
