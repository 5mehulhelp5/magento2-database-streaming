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

use EcomDev\DatabaseStreaming\ConnectionPool;
use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Exception\InvalidPoolCapacityException;
use Magento\Framework\ObjectManagerInterface;

/**
 * Immutable fluent builder for creating locally-scoped MagentoConnectionPool instances via ObjectManager
 */
class MagentoConnectionPoolBuilder implements ConnectionPoolBuilder
{
    private const int DEFAULT_MAX_IDLE_CONNECTIONS = 10;

    private string $resourceName = 'default';

    private int $maxIdleConnections = self::DEFAULT_MAX_IDLE_CONNECTIONS;

    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function withResourceName(string $resourceName): self
    {
        $builder = clone $this;
        $builder->resourceName = $resourceName;

        return $builder;
    }

    public function withMaxIdleConnections(int $maxIdleConnections): self
    {
        if ($maxIdleConnections < 0) {
            throw InvalidPoolCapacityException::negativeMaxIdleConnections($maxIdleConnections);
        }

        $builder = clone $this;
        $builder->maxIdleConnections = $maxIdleConnections;

        return $builder;
    }

    public function build(): ConnectionPool
    {
        return $this->objectManager->create(
            MagentoConnectionPool::class,
            [
                'resourceName' => $this->resourceName,
                'maxIdleConnections' => $this->maxIdleConnections,
            ]
        );
    }
}
