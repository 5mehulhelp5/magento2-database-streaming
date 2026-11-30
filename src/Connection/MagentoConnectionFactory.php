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

namespace EcomDev\DatabaseStreaming\Connection;

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\ConnectionPool;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\ObjectManagerInterface;

/**
 * Concrete factory for creating MagentoConnection leases via ObjectManager
 */
class MagentoConnectionFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function create(
        ConnectionPool $connectionPool,
        string $resourceName,
        Mysql $adapter
    ): Connection {
        return $this->objectManager->create(
            MagentoConnection::class,
            [
                'connectionPool' => $connectionPool,
                'resourceName' => $resourceName,
                'adapter' => $adapter,
            ]
        );
    }
}
