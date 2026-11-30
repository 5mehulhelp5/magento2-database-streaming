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
use EcomDev\DatabaseStreaming\Statement;
use Magento\Framework\ObjectManagerInterface;
use PDO;
use PDOStatement as NativePdoStatement;

/**
 * Concrete factory for creating PDO statement, query result, and command result wrappers via ObjectManager
 */
class PdoFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function createStatement(
        NativePdoStatement $statement,
        PDO $pdo,
        Connection $connection,
        ActiveResultTracker $activeResults
    ): Statement {
        return $this->objectManager->create(
            PdoStatement::class,
            [
                'statement' => $statement,
                'pdo' => $pdo,
                'connection' => $connection,
                'pdoFactory' => $this,
                'activeResults' => $activeResults,
            ]
        );
    }

    public function createQueryResult(
        NativePdoStatement $statement,
        Connection $connection,
        ActiveResultTracker $activeResults
    ): PdoQueryResult {
        return $this->objectManager->create(
            PdoQueryResult::class,
            [
                'statement' => $statement,
                'connection' => $connection,
                'activeResults' => $activeResults,
            ]
        );
    }

    public function createCommandResult(int $affectedRows, ?int $lastInsertId): CommandResult
    {
        return $this->objectManager->create(
            PdoCommandResult::class,
            [
                'affectedRows' => $affectedRows,
                'lastInsertId' => $lastInsertId,
            ]
        );
    }
}
