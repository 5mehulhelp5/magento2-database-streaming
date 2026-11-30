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
use EcomDev\DatabaseStreaming\CommandResult;
use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\Statement;
use Throwable;
use WeakReference;

/**
 * Statement decorator that coordinates pause/resume hooks with BatchUpdater
 *
 * @internal
 */
class BatchReaderStatement implements Statement
{
    /**
     * Active wrapped query result created by this statement
     *
     * @var WeakReference<BatchReaderQueryResult>|null
     */
    private ?WeakReference $activeResult = null;

    /**
     * Initializes reader statement decorator
     *
     * @param Closure(): void $beforeRead
     * @param Closure(): void $afterRead
     */
    public function __construct(
        private readonly Statement $statement,
        private readonly BatchReaderFactory $readerFactory,
        private readonly Closure $beforeRead,
        private readonly Closure $afterRead
    ) {
    }

    public function withPadding(int $parameterCount): self
    {
        $this->assertNoActiveResult();
        $this->statement->withPadding($parameterCount);

        return $this;
    }

    /**
     * Executes command statement when no unbuffered read result is active
     *
     * @param list<scalar|null> $parameters
     */
    public function executeCommand(array $parameters = []): CommandResult
    {
        $this->assertNoActiveResult();

        return $this->statement->executeCommand($parameters);
    }

    /**
     * Executes query statement and pauses writer until result closes
     *
     * @param list<scalar|null> $parameters
     */
    public function executeQuery(array $parameters = []): QueryResult
    {
        $this->assertNoActiveResult();
        ($this->beforeRead)();

        try {
            $result = $this->statement->executeQuery($parameters);
        } catch (Throwable $exception) {
            ($this->afterRead)();
            throw $exception;
        }

        $wrappedResult = $this->readerFactory->createQueryResult($result, $this->afterRead);
        $this->activeResult = WeakReference::create($wrappedResult);

        return $wrappedResult;
    }

    private function assertNoActiveResult(): void
    {
        $result = $this->activeResult?->get();

        if ($result !== null && !$result->isClosed()) {
            throw ActiveReaderException::activeQueryResult();
        }
    }
}
