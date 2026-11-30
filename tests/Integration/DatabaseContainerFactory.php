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

namespace EcomDev\DatabaseStreaming\Integration;

use EcomDev\Magento2TestEssentials\DeploymentConfig;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\SchemaUtility;
use EcomDev\TestContainers\MagentoData\DbContainer;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;

final readonly class DatabaseContainerFactory
{
    public static function createWithSchema(string $schemaFile = __DIR__ . '/schema/db_schema.xml'): DbContainer
    {
        $container = DbContainerBuilder::mysql()
            ->withMagentoVersion('2.4.9')
            ->build();

        SchemaUtility::create(
            ObjectManager::new()->withConfiguration(
                DatabaseConfiguration::new(self::deploymentConfig($container))
            )
        )->applySchemaFile($schemaFile);

        return $container;
    }

    public static function deploymentConfig(DbContainer $container): DeploymentConfig
    {
        $settings = $container->getConnectionSettings();

        return DeploymentConfig::new()->withDatabaseConnection(
            $settings->host,
            $settings->user,
            $settings->password,
            $settings->database
        );
    }
}
