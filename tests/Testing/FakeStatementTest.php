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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class FakeStatementTest extends TestCase
{
    #[Test]
    public function recordsCommandExecutionAndReturnsHandlerResult(): void
    {
        $expectedResult = FakeCommandResult::new()->withAffectedRows(2)->withLastInsertId(10);
        $statement = FakeStatement::new(
            'INSERT INTO test VALUES (?)',
            static fn (): FakeCommandResult => $expectedResult,
            static fn (): FakeQueryResult => FakeQueryResult::new()
        );

        $result = $statement->executeCommand([1]);

        $this->assertSame($expectedResult, $result);
        $this->assertEquals(
            TrackedStatement::new('INSERT INTO test VALUES (?)')->withExecutions(
                StatementExecution::command()->withParameters([1])
            ),
            $statement->tracked()
        );
    }

    #[Test]
    public function recordsQueryExecutionWithConfiguredPadding(): void
    {
        $expectedResult = FakeQueryResult::new()->withRows([['entity_id' => 1]]);
        $statement = FakeStatement::new(
            'SELECT * FROM test WHERE entity_id IN (?, ?)',
            static fn (): FakeCommandResult => FakeCommandResult::new(),
            static fn (): FakeQueryResult => $expectedResult
        );

        $result = $statement->withPadding(2)->executeQuery([1]);

        $this->assertSame($expectedResult, $result);
        $this->assertEquals(
            TrackedStatement::new('SELECT * FROM test WHERE entity_id IN (?, ?)')->withExecutions(
                StatementExecution::query()->withParameters([1])->withPadding(2)
            ),
            $statement->tracked()
        );
    }
}
