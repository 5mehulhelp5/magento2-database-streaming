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

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPool;
use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use EcomDev\DatabaseStreaming\Exception\ConnectionConfigurationNotFoundException;
use EcomDev\DatabaseStreaming\Exception\ConnectionReleasedException;
use EcomDev\DatabaseStreaming\Exception\InvalidPlaceholderCountException;
use EcomDev\DatabaseStreaming\Exception\InvalidPoolCapacityException;
use EcomDev\DatabaseStreaming\Exception\OpenTransactionException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\Testing\FakeConnection;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class MagentoConnectionPoolTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ObjectManager $objectManager;

    private ?Connection $activeConnection = null;

    private ?QueryResult $openResult = null;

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

        $settings = $container->getConnectionSettings();
        $deploymentConfig = DatabaseContainerFactory::deploymentConfig($container)
            ->withDatabaseConnection(
                $settings->host,
                $settings->user,
                $settings->password,
                $settings->database,
                'sales'
            )
            ->withResourceConnection('sales', 'sales')
            ->withResourceConnection('missing', 'missing');

        $this->objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new($deploymentConfig)->withSharding('sales'),
            StreamingConfiguration::new()
        );
    }

    protected function tearDown(): void
    {
        $result = $this->openResult;
        $this->openResult = null;
        $result?->close();

        $connection = $this->activeConnection;
        $this->activeConnection = null;

        if ($connection !== null && $connection->isInTransaction()) {
            $connection->rollback();
        }
    }

    #[Test]
    public function acquiresDistinctConnectionsWhenHeldConcurrently(): void
    {
        $pool = $this->createPool(maxIdleConnections: 2);

        $first = $pool->acquire();
        $second = $pool->acquire();
        $firstId = (int)$first->prepare('SELECT CONNECTION_ID()')->executeQuery()->fetch();
        $secondId = (int)$second->prepare('SELECT CONNECTION_ID()')->executeQuery()->fetch();

        $this->assertNotSame($firstId, $secondId);
    }

    #[Test]
    public function reusesAutoReleasedConnectionFromIdlePool(): void
    {
        $pool = $this->createPool(maxIdleConnections: 1);
        $first = $pool->acquire();
        $firstId = (int)$first->prepare('SELECT CONNECTION_ID()')->executeQuery()->fetch();
        unset($first);

        $reused = $pool->acquire();
        $reusedId = (int)$reused->prepare('SELECT CONNECTION_ID()')->executeQuery()->fetch();

        $this->assertSame($firstId, $reusedId);
        $this->assertSame(0, $pool->idleCount());
    }

    #[Test]
    public function capsIdlePoolAtMaxIdleConnections(): void
    {
        $pool = $this->createPool(maxIdleConnections: 1);
        $first = $pool->acquire();
        $second = $pool->acquire();

        unset($first, $second);

        $this->assertSame(1, $pool->idleCount());
    }

    #[Test]
    public function createsSeparatePoolsForShardedResourceNames(): void
    {
        $defaultPool = $this->createPool(resourceName: 'default', maxIdleConnections: 2);
        $salesPool = $this->createPool(resourceName: 'sales', maxIdleConnections: 2);
        $defaultConnection = $defaultPool->acquire();
        $salesConnection = $salesPool->acquire();
        $defaultId = (int)$defaultConnection->prepare('SELECT CONNECTION_ID()')->executeQuery()->fetch();
        $salesId = (int)$salesConnection->prepare('SELECT CONNECTION_ID()')->executeQuery()->fetch();

        unset($defaultConnection, $salesConnection);

        $this->assertSame(1, $defaultPool->idleCount());
        $this->assertSame(1, $salesPool->idleCount());
        $this->assertNotSame($defaultId, $salesId);
    }

    #[Test]
    public function throwsOpenTransactionExceptionWhenReleasingConnectionWithActiveTransaction(): void
    {
        $connection = $this->createPool()->acquire();
        $connection->beginTransaction();

        $this->expectExceptionObject(OpenTransactionException::onRelease());

        unset($connection);
    }

    #[Test]
    public function ignoresDuplicateAndForeignConnectionReleases(): void
    {
        $pool = $this->createPool();
        $connection = $pool->acquire();

        $pool->release($connection);
        $pool->release($connection);
        $pool->release(FakeConnection::new($this->objectManager));

        $this->assertSame(1, $pool->idleCount());
    }

    #[Test]
    public function throwsWhenUsingReleasedConnection(): void
    {
        $pool = $this->createPool();
        $connection = $pool->acquire();
        $pool->release($connection);

        $this->expectExceptionObject(ConnectionReleasedException::alreadyReleased());

        $connection->select();
    }

    #[Test]
    public function rejectsNonPositiveSelectInCount(): void
    {
        $connection = $this->createPool()->acquire();

        $this->expectExceptionObject(InvalidPlaceholderCountException::forIn(0));

        $connection->selectIn('entity_id', 0);
    }

    #[Test]
    public function builderRejectsNegativeMaxIdleConnections(): void
    {
        $builder = $this->objectManager->create(ConnectionPoolBuilder::class);

        $this->expectExceptionObject(InvalidPoolCapacityException::negativeMaxIdleConnections(-1));

        $builder->withMaxIdleConnections(-1);
    }

    #[Test]
    public function poolRejectsNegativeMaxIdleConnectionsDirectly(): void
    {
        $this->expectExceptionObject(InvalidPoolCapacityException::negativeMaxIdleConnections(-1));

        $this->objectManager->create(MagentoConnectionPool::class, ['maxIdleConnections' => -1]);
    }

    #[Test]
    public function throwsWhenConnectionConfigurationIsMissing(): void
    {
        $pool = $this->createPool(resourceName: 'missing');

        $this->expectExceptionObject(ConnectionConfigurationNotFoundException::forConnection('missing'));

        $pool->acquire();
    }

    #[Test]
    public function throwsWhenBeginningTransactionWhileResultIsOpen(): void
    {
        $connection = $this->createPool()->acquire();
        $this->openResult = $connection->prepare('SELECT 1')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $connection->beginTransaction();
    }

    #[Test]
    public function throwsWhenCommittingTransactionWhileResultIsOpen(): void
    {
        $connection = $this->createPool()->acquire();
        $this->activeConnection = $connection;
        $connection->beginTransaction();
        $this->openResult = $connection->prepare('SELECT 1')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $connection->commit();
    }

    #[Test]
    public function throwsWhenRollingBackTransactionWhileResultIsOpen(): void
    {
        $connection = $this->createPool()->acquire();
        $this->activeConnection = $connection;
        $connection->beginTransaction();
        $this->openResult = $connection->prepare('SELECT 1')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $connection->rollback();
    }

    #[Test]
    public function throwsWhenReleasingConnectionWhileResultIsOpen(): void
    {
        $pool = $this->createPool();
        $connection = $pool->acquire();
        $this->openResult = $connection->prepare('SELECT 1')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $pool->release($connection);
    }

    #[Test]
    public function builderCreatesIsolatedPoolConfiguredWithResourceNameAndMaxIdleConnections(): void
    {
        $pool = $this->objectManager->create(ConnectionPoolBuilder::class)
            ->withResourceName('sales')
            ->withMaxIdleConnections(1)
            ->build();
        $first = $pool->acquire();
        $firstId = (int)$first->prepare('SELECT CONNECTION_ID()')->executeQuery()->fetch();
        unset($first);

        $reused = $pool->acquire();
        $reusedId = (int)$reused->prepare('SELECT CONNECTION_ID()')->executeQuery()->fetch();

        $this->assertSame($firstId, $reusedId);
    }

    private function createPool(string $resourceName = 'default', int $maxIdleConnections = 10): MagentoConnectionPool
    {
        return $this->objectManager->create(
            MagentoConnectionPool::class,
            [
                'resourceName' => $resourceName,
                'maxIdleConnections' => $maxIdleConnections,
            ]
        );
    }
}
