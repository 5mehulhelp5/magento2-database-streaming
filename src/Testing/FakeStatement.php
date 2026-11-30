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
use EcomDev\DatabaseStreaming\CommandResult;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\Statement;

final class FakeStatement implements Statement
{
    /**
     * Recorded executions on this statement
     *
     * @var list<StatementExecution>
     */
    private array $executions = [];

    private ?int $padToCount = null;

    /**
     * Initializes fake statement recording all executions
     *
     * @param Closure(string, list<scalar|null>, ?int): CommandResult $commandHandler
     * @param Closure(string, list<scalar|null>, ?int): QueryResult $queryHandler
     */
    private function __construct(
        public readonly string $sql,
        private readonly Closure $commandHandler,
        private readonly Closure $queryHandler
    ) {
    }

    /**
     * Creates fake statement recording all executions
     *
     * @param Closure(string, list<scalar|null>, ?int): CommandResult $commandHandler
     * @param Closure(string, list<scalar|null>, ?int): QueryResult $queryHandler
     */
    public static function new(string $sql, Closure $commandHandler, Closure $queryHandler): self
    {
        return new self($sql, $commandHandler, $queryHandler);
    }

    public function withPadding(int $parameterCount): self
    {
        $this->padToCount = $parameterCount;

        return $this;
    }

    /**
     * Executes command and records parameters
     *
     * @param list<scalar|null> $parameters
     */
    public function executeCommand(array $parameters = []): CommandResult
    {
        $this->executions[] = $this->recordExecution(StatementExecution::command(), $parameters);

        return ($this->commandHandler)($this->sql, $parameters, $this->padToCount);
    }

    /**
     * Executes query and records parameters
     *
     * @param list<scalar|null> $parameters
     */
    public function executeQuery(array $parameters = []): QueryResult
    {
        $this->executions[] = $this->recordExecution(StatementExecution::query(), $parameters);

        return ($this->queryHandler)($this->sql, $parameters, $this->padToCount);
    }

    public function tracked(): TrackedStatement
    {
        return TrackedStatement::new($this->sql)->withExecutions(...$this->executions);
    }

    /**
     * Attaches bound parameters and optional padding to a statement execution record
     *
     * @param list<scalar|null> $parameters
     */
    private function recordExecution(StatementExecution $execution, array $parameters): StatementExecution
    {
        $recorded = $execution->withParameters($parameters);

        if ($this->padToCount !== null) {
            return $recorded->withPadding($this->padToCount);
        }

        return $recorded;
    }
}
