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
use EcomDev\DatabaseStreaming\Exception\ConnectionConfigurationNotFoundException;
use EcomDev\DatabaseStreaming\Exception\InvalidPoolCapacityException;
use EcomDev\DatabaseStreaming\Exception\OpenTransactionException;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection\ConfigInterface as ResourceConfigInterface;
use Magento\Framework\Config\ConfigOptionsListConstants;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\Model\ResourceModel\Type\Db\ConnectionFactoryInterface;
use PDO;

class MagentoConnectionPool implements ConnectionPool
{
    /**
     * Idle Magento adapters waiting for reuse within this pool's scope
     *
     * @var list<Mysql>
     */
    private array $idleConnections = [];

    public function __construct(
        private readonly ResourceConfigInterface $resourceConfig,
        private readonly ConnectionFactoryInterface $connectionFactory,
        private readonly DeploymentConfig $deploymentConfig,
        private readonly MagentoConnectionFactory $leaseFactory,
        private readonly string $resourceName = 'default',
        private readonly int $maxIdleConnections = 10
    ) {
        if ($this->maxIdleConnections < 0) {
            throw InvalidPoolCapacityException::negativeMaxIdleConnections($this->maxIdleConnections);
        }
    }

    public function acquire(): Connection
    {
        $mappedName = $this->resourceConfig->getConnectionName($this->resourceName);
        $adapter = $this->acquireAdapter($mappedName);

        return $this->leaseFactory->create($this, $this->resourceName, $adapter);
    }

    public function release(Connection $connection): void
    {
        if (!$connection instanceof MagentoConnection) {
            return;
        }

        if ($connection->isInTransaction()) {
            $adapter = $connection->forceDetachAdapter();
            $adapter?->rollBack();
            $adapter?->closeConnection();

            throw OpenTransactionException::onRelease();
        }

        $adapter = $connection->detachAdapter();
        if ($adapter === null) {
            return;
        }

        if (count($this->idleConnections) >= $this->maxIdleConnections) {
            $adapter->closeConnection();
            return;
        }

        $this->idleConnections[] = $adapter;
    }

    public function idleCount(): int
    {
        return count($this->idleConnections);
    }

    public function __destruct()
    {
        foreach ($this->idleConnections as $adapter) {
            $adapter->closeConnection();
        }

        $this->idleConnections = [];
    }

    private function acquireAdapter(string $mappedName): Mysql
    {
        if ($this->idleConnections !== []) {
            return array_pop($this->idleConnections);
        }

        /**
         * Connection configuration array from deployment config
         *
         * @var array<string, mixed>|null $connectionConfig
         */
        $connectionConfig = $this->deploymentConfig->get(
            ConfigOptionsListConstants::CONFIG_PATH_DB_CONNECTIONS . '/' . $mappedName
        );

        if (!is_array($connectionConfig)) {
            throw ConnectionConfigurationNotFoundException::forConnection($mappedName);
        }

        /**
         * Magento MySQL PDO adapter created by connection factory
         *
         * @var Mysql $adapter
         */
        $adapter = $this->connectionFactory->create($connectionConfig);

        /**
         * Native PDO handle exposed by Magento's MySQL PDO adapter
         *
         * @var PDO $pdo
         */
        $pdo = $adapter->getConnection();

        $pdo->setAttribute(PDO\Mysql::ATTR_USE_BUFFERED_QUERY, false);
        $pdo->setAttribute(PDO\Mysql::ATTR_STRINGIFY_FETCHES, false);
        $pdo->setAttribute(PDO\Mysql::ATTR_EMULATE_PREPARES, false);

        return $adapter;
    }
}
