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

namespace EcomDev\DatabaseStreaming\Integration\Connection;

use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use EcomDev\DatabaseStreaming\Exception\StatementPaddingException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class PdoStatementTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ObjectManager $objectManager;

    private DatabaseUtility $database;

    public static function setUpBeforeClass(): void
    {
        self::$container = DatabaseContainerFactory::createWithSchema();
    }

    public static function tearDownAfterClass(): void
    {
        self::$container = null;
    }

    protected function setUp(): void
    {
        $container = self::$container;
        $this->assertNotNull($container);

        $this->objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig($container)),
            StreamingConfiguration::new()
        );
        $this->database = DatabaseUtility::create($this->objectManager);
        $this->objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_entity');
    }

    #[Test]
    public function executesPreparedCommandAndReturnsAffectedRowsAndLastInsertId(): void
    {
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $insert = $connection->prepare('INSERT INTO `ecomdev_data_streaming_entity` (`sku`, `type_id`) VALUES (?, ?)');

        $result = $insert->executeCommand(['sku-alpha', 'simple']);

        $this->assertSame(1, $result->affectedRows());
        $this->assertNotNull($result->lastInsertId());
    }

    #[Test]
    public function executesPreparedSelectRepeatedlyWithSameAndDifferentParameters(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [10, 'sku-alpha', 'simple'],
                [20, 'sku-beta', 'configurable'],
            ]
        );
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $select = $connection->prepareSelect(
            $connection->select()
                ->from($connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
                ->where('entity_id = ?', type: Select::TYPE_CONDITION)
        );

        $firstRun = $select->executeQuery([10])->fetchAssoc();
        $secondRunSameParam = $select->executeQuery([10])->fetchAssoc();
        $thirdRunOtherParam = $select->executeQuery([20])->fetchAssoc();

        $this->assertSame(['entity_id' => 10, 'sku' => 'sku-alpha'], $firstRun);
        $this->assertSame($firstRun, $secondRunSameParam);
        $this->assertSame(['entity_id' => 20, 'sku' => 'sku-beta'], $thirdRunOtherParam);
    }

    #[Test]
    public function executesPaddedInQueryWithStrictIntParameters(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [10, 'sku-10', 'simple'],
                [20, 'sku-20', 'simple'],
                [30, 'sku-30', 'simple'],
            ]
        );
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $statement = $connection->prepareSelect(
            $connection->selectIn('entity_id', 4)
                ->from($connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
                ->order('entity_id ASC')
        )->withPadding(4);

        $result = $statement->executeQuery([20, 30]);
        $rows = [];
        while (($row = $result->fetchAssoc()) !== false) {
            $rows[] = $row;
        }

        $this->assertSame(
            [
                ['entity_id' => 20, 'sku' => 'sku-20'],
                ['entity_id' => 30, 'sku' => 'sku-30'],
            ],
            $rows
        );
    }

    #[Test]
    public function executesSelectRangeQueryWithInclusiveBounds(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [10, 'sku-10', 'simple'],
                [20, 'sku-20', 'simple'],
                [30, 'sku-30', 'simple'],
                [40, 'sku-40', 'simple'],
            ]
        );
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $statement = $connection->prepareSelect(
            $connection->selectRange('entity_id')
                ->from($connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
                ->order('entity_id ASC')
        );

        $result = $statement->executeQuery([20, 30]);
        $rows = [];
        while (($row = $result->fetchAssoc()) !== false) {
            $rows[] = $row;
        }

        $this->assertSame(
            [
                ['entity_id' => 20, 'sku' => 'sku-20'],
                ['entity_id' => 30, 'sku' => 'sku-30'],
            ],
            $rows
        );
    }

    #[Test]
    public function throwsWhenReExecutingStatementWhileResultIsOpen(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [10, 'sku-10', 'simple'],
                [20, 'sku-20', 'simple'],
            ]
        );
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $statement = $connection->prepareSelect(
            $connection->selectIn('entity_id', 2)
                ->from($connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
                ->order('entity_id ASC')
        );
        $openResult = $statement->executeQuery([10, 20]);
        $openResult->fetchAssoc();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->executeQuery([10, 20]);
    }

    #[Test]
    public function throwsWhenExecutingAnotherStatementOnSameConnectionWhileResultIsOpen(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [10, 'sku-10', 'simple'],
                [20, 'sku-20', 'simple'],
            ]
        );
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $firstStatement = $connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity ORDER BY entity_id ASC'
        );
        $secondStatement = $connection->prepare('SELECT sku FROM ecomdev_data_streaming_entity ORDER BY entity_id ASC');
        $openResult = $firstStatement->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $secondStatement->executeQuery();
    }

    #[Test]
    public function throwsWhenExecutingCommandWhileResultIsOpen(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [[10, 'sku-10', 'simple']]
        );
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $selectStatement = $connection->prepare('SELECT entity_id FROM ecomdev_data_streaming_entity');
        $deleteStatement = $connection->prepare('DELETE FROM ecomdev_data_streaming_entity WHERE entity_id = ?');
        $openResult = $selectStatement->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $deleteStatement->executeCommand([10]);
    }

    #[Test]
    public function throwsWhenPreparingStatementWhileResultIsOpen(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [[10, 'sku-10', 'simple']]
        );
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $openResult = $connection->prepare('SELECT entity_id FROM ecomdev_data_streaming_entity')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $connection->prepare('SELECT 1');
    }

    #[Test]
    public function allowsReExecutionAfterPreviousResultIsClosed(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [10, 'sku-10', 'simple'],
                [20, 'sku-20', 'simple'],
                [30, 'sku-30', 'simple'],
            ]
        );
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $statement = $connection->prepareSelect(
            $connection->selectIn('entity_id', 2)
                ->from($connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
                ->order('entity_id ASC')
        );
        $partialResult = $statement->executeQuery([10, 20]);
        $partialResult->fetchAssoc();
        $partialResult->close();

        $secondResult = $statement->executeQuery([20, 30]);
        $rows = [];
        while (($row = $secondResult->fetchAssoc()) !== false) {
            $rows[] = $row;
        }

        $this->assertSame(
            [
                ['entity_id' => 20, 'sku' => 'sku-20'],
                ['entity_id' => 30, 'sku' => 'sku-30'],
            ],
            $rows
        );
    }

    #[Test]
    public function fetchesRowWithTypedParameterBindings(): void
    {
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();

        $row = $connection->prepare('SELECT ?, ?, ?, ?')->executeQuery([42, true, null, 'hello'])->fetchRow();

        $this->assertSame([42, 1, null, 'hello'], $row);
    }

    #[Test]
    public function returnsFalseOnAllFetchMethodsAfterResultIsExhausted(): void
    {
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $result = $connection->prepare('SELECT 1')->executeQuery();
        $result->fetchRow();
        $result->fetchRow();

        $afterRow = $result->fetchRow();
        $afterAssoc = $result->fetchAssoc();
        $afterColumn = $result->fetch(0);

        $this->assertFalse($afterRow);
        $this->assertFalse($afterAssoc);
        $this->assertFalse($afterColumn);
    }

    #[Test]
    public function fetchesSingleColumnValuesUntilExhausted(): void
    {
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $result = $connection->prepare('SELECT 7 AS num')->executeQuery();

        $first = $result->fetch(0);
        $second = $result->fetch(0);

        $this->assertSame(7, $first);
        $this->assertFalse($second);
    }

    #[Test]
    public function rejectsNonPositivePaddingCount(): void
    {
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $statement = $connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        );

        $this->expectExceptionObject(StatementPaddingException::nonPositiveCount(0));

        $statement->withPadding(0);
    }

    #[Test]
    public function rejectsEmptyParameterListOnPaddedStatement(): void
    {
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $statement = $connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        )->withPadding(2);

        $this->expectExceptionObject(StatementPaddingException::emptyParameters());

        $statement->executeQuery([]);
    }

    #[Test]
    public function rejectsExcessParametersOnPaddedStatement(): void
    {
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $statement = $connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        )->withPadding(2);

        $this->expectExceptionObject(StatementPaddingException::tooManyParameters(2, 3));

        $statement->executeQuery([1, 2, 3]);
    }

    #[Test]
    public function rejectsChangingPaddingWhileUnbufferedQueryResultIsActive(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [1, 'sku-1', 'simple'],
                [2, 'sku-2', 'simple'],
            ]
        );
        $connection = $this->objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
        $statement = $connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        );
        $result = $statement->executeQuery([1, 2]);

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->withPadding(2);
    }
}
