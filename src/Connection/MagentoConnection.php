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
use EcomDev\DatabaseStreaming\Exception\ConnectionReleasedException;
use EcomDev\DatabaseStreaming\Exception\InvalidPlaceholderCountException;
use EcomDev\DatabaseStreaming\Statement;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use PDO;

/**
 * Magento PDO connection lease implementing streaming and transaction semantics
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
class MagentoConnection implements Connection
{
    private int $transactionLevel = 0;

    private readonly ActiveResultTracker $activeResults;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly ResourceConnection $resourceConnection,
        private readonly PdoFactory $pdoFactory,
        private readonly string $resourceName,
        private ?Mysql $adapter
    ) {
        $this->activeResults = new ActiveResultTracker();
    }

    public function select(): Select
    {
        return $this->requireAdapter()->select();
    }

    public function selectIn(string $field, int $count): Select
    {
        if ($count < 1) {
            throw InvalidPlaceholderCountException::forIn($count);
        }

        $select = $this->select();
        $select->where(
            sprintf('%s IN(%s)', $field, rtrim(str_repeat('?,', $count), ',')),
            type: Select::TYPE_CONDITION
        );

        return $select;
    }

    public function selectRange(string $field): Select
    {
        $select = $this->select();
        $select->where(
            sprintf('%s BETWEEN ? AND ?', $field),
            type: Select::TYPE_CONDITION
        );

        return $select;
    }

    public function prepareSelect(Select $query): Statement
    {
        return $this->prepare((string)$query->assemble());
    }

    public function prepare(string $sql): Statement
    {
        $this->activeResults->assertIdle();
        $pdo = $this->requirePdo();

        return $this->pdoFactory->createStatement(
            $pdo->prepare($sql),
            $pdo,
            $this,
            $this->activeResults
        );
    }

    public function beginTransaction(): void
    {
        $this->activeResults->assertIdle();
        $adapter = $this->requireAdapter();
        if ($this->transactionLevel === 0) {
            $adapter->beginTransaction();
        }

        $this->transactionLevel++;
    }

    public function commit(): void
    {
        $this->activeResults->assertIdle();
        $adapter = $this->requireAdapter();
        if ($this->transactionLevel === 1) {
            $adapter->commit();
        }

        if ($this->transactionLevel > 0) {
            $this->transactionLevel--;
        }
    }

    public function rollback(): void
    {
        $this->activeResults->assertIdle();
        $adapter = $this->requireAdapter();
        if ($this->transactionLevel === 1) {
            $adapter->rollBack();
        }

        if ($this->transactionLevel > 0) {
            $this->transactionLevel--;
        }
    }

    public function isInTransaction(): bool
    {
        return $this->transactionLevel > 0;
    }

    public function quoteIdentifier(string $identifier): string
    {
        return $this->requireAdapter()->quoteIdentifier($identifier);
    }

    public function tableName(string $tableName): string
    {
        return $this->resourceConnection->getTableName($tableName, $this->resourceName);
    }

    /**
     * Detaches the underlying adapter when returning the connection to the pool
     *
     * @internal
     */
    public function detachAdapter(): ?Mysql
    {
        $this->activeResults->assertIdle();
        $adapter = $this->adapter;
        $this->adapter = null;

        return $adapter;
    }

    /**
     * Detaches the underlying adapter and resets transaction state for aborted pool releases
     *
     * @internal
     */
    public function forceDetachAdapter(): ?Mysql
    {
        $adapter = $this->adapter;
        $this->adapter = null;
        $this->transactionLevel = 0;

        return $adapter;
    }

    private function requireAdapter(): Mysql
    {
        if ($this->adapter === null) {
            throw ConnectionReleasedException::alreadyReleased();
        }

        return $this->adapter;
    }

    private function requirePdo(): PDO
    {
        /**
         * Native PDO handle exposed by Magento's MySQL PDO adapter
         *
         * @var PDO $pdo
         */
        $pdo = $this->requireAdapter()->getConnection();

        return $pdo;
    }

    public function __destruct()
    {
        if ($this->adapter !== null) {
            $this->activeResults->closeActive();
            $this->connectionPool->release($this);
        }
    }
}
