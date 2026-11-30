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

use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\Magento2TestEssentials\ObjectManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class FakeConnectionTest extends TestCase
{
    private ObjectManager $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = ObjectManager::new()->withConfiguration(StreamingConfiguration::new());
    }

    #[Test]
    public function prefixesTableNamesAndQuotesIdentifiers(): void
    {
        $connection = FakeConnection::new($this->objectManager)->withTablePrefix('pref_');

        $tableName = $connection->tableName('products');
        $quoted = $connection->quoteIdentifier('entity`id');

        $this->assertSame('pref_products', $tableName);
        $this->assertSame('`entity``id`', $quoted);
    }

    #[Test]
    public function buildsSelectInAndSelectRangeQueries(): void
    {
        $connection = FakeConnection::new($this->objectManager);

        $selectInSql = (string)$connection->selectIn('entity_id', 3)->from('products')->assemble();
        $selectRangeSql = (string)$connection->selectRange('entity_id')->from('products')->assemble();

        $this->assertStringContainsString('entity_id IN(?,?,?)', $selectInSql);
        $this->assertStringContainsString('entity_id BETWEEN ? AND ?', $selectRangeSql);
    }

    #[Test]
    public function recordsPreparedCommandAndQueryEvents(): void
    {
        $connection = FakeConnection::new($this->objectManager)
            ->onCommand(static fn (): FakeCommandResult => FakeCommandResult::new()->withAffectedRows(3))
            ->onQuery(static fn (): FakeQueryResult => FakeQueryResult::new()->withRows([['entity_id' => 1]]));
        $select = $connection->select()->from('products');

        $commandResult = $connection->prepare('DELETE FROM products')->executeCommand();
        $queryResult = $connection->prepareSelect($select)->executeQuery([1]);

        $this->assertSame(3, $commandResult->affectedRows());
        $this->assertSame(['entity_id' => 1], $queryResult->fetchAssoc());
        $this->assertEquals(
            [
                TrackedStatement::new('DELETE FROM products')->withExecutions(StatementExecution::command()),
                TrackedStatement::new((string)$select->assemble())->withExecutions(
                    StatementExecution::query()->withParameters([1])
                ),
            ],
            $connection->preparedStatements()
        );
        $this->assertEquals(
            [
                ConnectionEvent::command('DELETE FROM products'),
                ConnectionEvent::query((string)$select->assemble())->withParameters([1]),
            ],
            $connection->events()
        );
    }

    #[Test]
    public function tracksNestedTransactionCommitEvents(): void
    {
        $connection = FakeConnection::new($this->objectManager);

        $connection->beginTransaction();
        $connection->beginTransaction();
        $connection->commit();
        $stillInTransaction = $connection->isInTransaction();
        $connection->commit();

        $this->assertTrue($stillInTransaction);
        $this->assertFalse($connection->isInTransaction());
        $this->assertEquals(
            [ConnectionEvent::begin(), ConnectionEvent::commit()],
            $connection->events()
        );
    }

    #[Test]
    public function tracksTransactionRollbackEvents(): void
    {
        $connection = FakeConnection::new($this->objectManager);

        $connection->beginTransaction();
        $connection->rollback();

        $this->assertFalse($connection->isInTransaction());
        $this->assertEquals(
            [ConnectionEvent::begin(), ConnectionEvent::rollback()],
            $connection->events()
        );
    }

    #[Test]
    public function invokesBeginTransactionHandlerOnRootTransaction(): void
    {
        $connection = FakeConnection::new($this->objectManager)->onBeginTransaction(
            static function (): void {
                throw new RuntimeException('begin failed');
            }
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('begin failed');

        $connection->beginTransaction();
    }
}
