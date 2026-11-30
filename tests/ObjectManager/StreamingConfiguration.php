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

namespace EcomDev\DatabaseStreaming\ObjectManager;

use EcomDev\DatabaseStreaming\AggregateCursor\AggregateCursorFactory;
use EcomDev\DatabaseStreaming\BatchUpdater\Reader\BatchReaderFactory;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionFactory;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Connection\PdoFactory;
use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\Configuration;
use EcomDev\Magento2TestEssentials\ObjectManager\SelectConfiguration;

/**
 * Autowires concrete database streaming factories and SelectFactory in tests
 */
final readonly class StreamingConfiguration implements Configuration
{
    private function __construct()
    {
    }

    public static function new(): self
    {
        return new self();
    }

    public function configure(ObjectManager $objectManager): ObjectManager
    {
        return $objectManager
            ->withConfiguration(SelectConfiguration::new())
            ->withAutowire(PdoFactory::class)
            ->withAutowire(MagentoConnectionFactory::class)
            ->withFactory(
                ConnectionPoolBuilder::class,
                static fn (ObjectManager $objectManager): ConnectionPoolBuilder => $objectManager->create(
                    MagentoConnectionPoolBuilder::class
                )
            )
            ->withAutowire(BatchReaderFactory::class)
            ->withAutowire(AggregateCursorFactory::class);
    }
}
