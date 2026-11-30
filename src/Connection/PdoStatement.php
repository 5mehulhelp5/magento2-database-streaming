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

use EcomDev\DatabaseStreaming\CommandResult;
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Exception\StatementPaddingException;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\Statement;
use PDO;
use PDOStatement as NativePdoStatement;

class PdoStatement implements Statement
{
    private ?int $padToCount = null;

    public function __construct(
        private readonly NativePdoStatement $statement,
        private readonly PDO $pdo,
        private readonly Connection $connection,
        private readonly PdoFactory $pdoFactory,
        private readonly ActiveResultTracker $activeResults
    ) {
    }

    public function withPadding(int $parameterCount): self
    {
        $this->activeResults->assertIdle();

        if ($parameterCount < 1) {
            throw StatementPaddingException::nonPositiveCount($parameterCount);
        }

        $this->padToCount = $parameterCount;

        return $this;
    }

    /**
     * Executes command statement with positional parameters
     *
     * @param list<scalar|null> $parameters
     */
    public function executeCommand(array $parameters = []): CommandResult
    {
        $this->activeResults->assertIdle();
        $this->bindParameters($parameters);
        $this->statement->execute();

        $affectedRows = $this->statement->rowCount();
        $rawLastInsertId = $this->pdo->lastInsertId();
        $lastInsertId = ($rawLastInsertId === false || $rawLastInsertId === '' || $rawLastInsertId === '0')
            ? null
            : (int)$rawLastInsertId;

        $this->statement->closeCursor();

        return $this->pdoFactory->createCommandResult($affectedRows, $lastInsertId);
    }

    /**
     * Executes query statement with positional parameters and returns an unbuffered result set
     *
     * @param list<scalar|null> $parameters
     */
    public function executeQuery(array $parameters = []): QueryResult
    {
        $this->activeResults->assertIdle();
        $this->bindParameters($parameters);
        $this->statement->execute();

        $result = $this->pdoFactory->createQueryResult($this->statement, $this->connection, $this->activeResults);
        $this->activeResults->register($result);

        return $result;
    }

    /**
     * Binds positional parameters with explicit PDO types and optional trailing padding
     *
     * @param list<scalar|null> $parameters
     */
    private function bindParameters(array $parameters): void
    {
        $parameterCount = count($parameters);

        if ($this->padToCount !== null) {
            $this->validatePadding($parameterCount, $this->padToCount);
        }

        foreach ($parameters as $index => $value) {
            $this->bindTypedValue($index + 1, $value);
        }

        if ($this->padToCount !== null && $parameterCount < $this->padToCount) {
            $lastValue = $parameters[$parameterCount - 1];
            for ($position = $parameterCount + 1; $position <= $this->padToCount; $position++) {
                $this->bindTypedValue($position, $lastValue);
            }
        }
    }

    private function validatePadding(int $parameterCount, int $padToCount): void
    {
        if ($parameterCount === 0) {
            throw StatementPaddingException::emptyParameters();
        }

        if ($parameterCount > $padToCount) {
            throw StatementPaddingException::tooManyParameters($padToCount, $parameterCount);
        }
    }

    private function bindTypedValue(int $position, int|float|string|bool|null $value): void
    {
        $this->statement->bindValue(
            $position,
            $value,
            match (gettype($value)) {
                'integer' => PDO\Mysql::PARAM_INT,
                'NULL' => PDO\Mysql::PARAM_NULL,
                'boolean' => PDO\Mysql::PARAM_BOOL,
                default => PDO\Mysql::PARAM_STR,
            }
        );
    }
}
