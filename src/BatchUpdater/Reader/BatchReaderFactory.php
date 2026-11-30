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

namespace EcomDev\DatabaseStreaming\BatchUpdater\Reader;

use Closure;
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\Statement;
use Magento\Framework\ObjectManagerInterface;

/**
 * Concrete factory for creating reader-aware connection, statement, and result decorators via ObjectManager
 */
class BatchReaderFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /**
     * Creates a reader connection decorator with write pause/resume callbacks
     *
     * @param Closure(): void $beforeRead
     * @param Closure(): void $afterRead
     */
    public function createConnection(
        Connection $connection,
        Closure $beforeRead,
        Closure $afterRead
    ): Connection {
        return $this->objectManager->create(
            BatchReaderConnection::class,
            [
                'connection' => $connection,
                'readerFactory' => $this,
                'beforeRead' => $beforeRead,
                'afterRead' => $afterRead,
            ]
        );
    }

    /**
     * Creates a reader statement decorator with write pause/resume callbacks
     *
     * @param Closure(): void $beforeRead
     * @param Closure(): void $afterRead
     */
    public function createStatement(
        Statement $statement,
        Closure $beforeRead,
        Closure $afterRead
    ): Statement {
        return $this->objectManager->create(
            BatchReaderStatement::class,
            [
                'statement' => $statement,
                'readerFactory' => $this,
                'beforeRead' => $beforeRead,
                'afterRead' => $afterRead,
            ]
        );
    }

    /**
     * Creates a reader query result decorator with close notification callback
     *
     * @param Closure(): void $onClose
     */
    public function createQueryResult(
        QueryResult $result,
        Closure $onClose
    ): BatchReaderQueryResult {
        return $this->objectManager->create(
            BatchReaderQueryResult::class,
            [
                'result' => $result,
                'onClose' => $onClose,
            ]
        );
    }
}
