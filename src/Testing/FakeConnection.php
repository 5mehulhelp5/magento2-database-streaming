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

namespace EcomDev\DatabaseStreaming\Testing;

use Closure;
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Statement;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\SelectFactory;
use Magento\Framework\ObjectManagerInterface;

/**
 * In-memory fake Connection recording SQL statements, parameters, and transaction events for unit tests
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final class FakeConnection implements Connection
{
    /**
     * Prepared statements in order of preparation
     *
     * @var list<FakeStatement>
     */
    private array $preparedStatements = [];

    /**
     * Chronological log of all operations on this connection
     *
     * @var list<ConnectionEvent>
     */
    private array $events = [];

    private int $transactionLevel = 0;

    /**
     * Custom command handler
     *
     * @var Closure(string, list<scalar|null>, ?int): FakeCommandResult
     */
    private Closure $commandHandler;

    /**
     * Custom query handler
     *
     * @var Closure(string, list<scalar|null>, ?int): FakeQueryResult
     */
    private Closure $queryHandler;

    /**
     * Optional callback invoked when starting a root transaction
     *
     * @var (Closure(): void)|null
     */
    private ?Closure $beginHandler = null;

    private function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private string $tablePrefix = ''
    ) {
        $this->commandHandler = static fn (): FakeCommandResult => FakeCommandResult::new()->withAffectedRows(1);
        $this->queryHandler = static fn (): FakeQueryResult => FakeQueryResult::new();
    }

    public static function new(ObjectManagerInterface $objectManager): self
    {
        return new self($objectManager);
    }

    public function withTablePrefix(string $tablePrefix): self
    {
        $connection = clone $this;
        $connection->tablePrefix = $tablePrefix;

        return $connection;
    }

    /**
     * Registers a callback invoked when starting a root transaction
     *
     * @param Closure(): void $handler
     */
    public function onBeginTransaction(Closure $handler): self
    {
        $this->beginHandler = $handler;

        return $this;
    }

    /**
     * Registers command handler for fake statements
     *
     * @param Closure(string, list<scalar|null>, ?int): FakeCommandResult $handler
     */
    public function onCommand(Closure $handler): self
    {
        $this->commandHandler = $handler;

        return $this;
    }

    /**
     * Registers query handler for fake statements
     *
     * @param Closure(string, list<scalar|null>, ?int): FakeQueryResult $handler
     */
    public function onQuery(Closure $handler): self
    {
        $this->queryHandler = $handler;

        return $this;
    }

    /**
     * Returns tracked prepared SQL statements and their recorded executions
     *
     * @return list<TrackedStatement>
     */
    public function preparedStatements(): array
    {
        return array_map(
            static fn (FakeStatement $statement): TrackedStatement => $statement->tracked(),
            $this->preparedStatements
        );
    }

    /**
     * Returns all connection events in chronological order
     *
     * @return list<ConnectionEvent>
     */
    public function events(): array
    {
        return $this->events;
    }

    public function select(): Select
    {
        /**
         * Magento Select factory resolved from object manager
         *
         * @var SelectFactory $selectFactory
         */
        $selectFactory = $this->objectManager->get(SelectFactory::class);

        /**
         * Magento MySQL adapter stub resolved from object manager for Select quoting
         *
         * @var Mysql $adapter
         */
        $adapter = $this->objectManager->get(Mysql::class);

        return $selectFactory->create($adapter);
    }

    public function selectIn(string $field, int $count): Select
    {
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
        return $this->prepare(trim((string)$query->assemble()));
    }

    public function prepare(string $sql): Statement
    {
        $statement = FakeStatement::new(
            $sql,
            function (string $statementSql, array $parameters, ?int $padToCount): FakeCommandResult {
                $this->events[] = $this->buildStatementEvent(
                    ConnectionEvent::command($statementSql),
                    $parameters,
                    $padToCount
                );

                return ($this->commandHandler)($statementSql, $parameters, $padToCount);
            },
            function (string $statementSql, array $parameters, ?int $padToCount): FakeQueryResult {
                $this->events[] = $this->buildStatementEvent(
                    ConnectionEvent::query($statementSql),
                    $parameters,
                    $padToCount
                );

                return ($this->queryHandler)($statementSql, $parameters, $padToCount);
            }
        );

        $this->preparedStatements[] = $statement;

        return $statement;
    }

    public function beginTransaction(): void
    {
        if ($this->transactionLevel === 0) {
            if ($this->beginHandler !== null) {
                ($this->beginHandler)();
            }

            $this->events[] = ConnectionEvent::begin();
        }

        $this->transactionLevel++;
    }

    public function commit(): void
    {
        if ($this->transactionLevel === 1) {
            $this->events[] = ConnectionEvent::commit();
        }

        if ($this->transactionLevel > 0) {
            $this->transactionLevel--;
        }
    }

    public function rollback(): void
    {
        if ($this->transactionLevel === 1) {
            $this->events[] = ConnectionEvent::rollback();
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
        return sprintf('`%s`', str_replace('`', '``', $identifier));
    }

    public function tableName(string $tableName): string
    {
        return $this->tablePrefix . $tableName;
    }

    /**
     * Attaches bound parameters and optional padding to a connection event
     *
     * @param list<scalar|null> $parameters
     */
    private function buildStatementEvent(
        ConnectionEvent $event,
        array $parameters,
        ?int $padToCount
    ): ConnectionEvent {
        $recorded = $event->withParameters($parameters);

        if ($padToCount !== null) {
            return $recorded->withPadding($padToCount);
        }

        return $recorded;
    }
}
