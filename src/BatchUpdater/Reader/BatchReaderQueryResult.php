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
use EcomDev\DatabaseStreaming\QueryResult;

/**
 * QueryResult decorator that notifies BatchUpdater when an unbuffered read finishes
 *
 * @internal
 */
class BatchReaderQueryResult implements QueryResult
{
    private bool $closed = false;

    /**
     * Initializes reader query result decorator
     *
     * @param Closure(): void $onClose
     */
    public function __construct(
        private readonly QueryResult $result,
        private readonly Closure $onClose
    ) {
    }

    /**
     * Fetches next row as a positional list
     *
     * @return list<scalar|null>|false
     */
    public function fetchRow(): array|false
    {
        if ($this->closed) {
            return false;
        }

        $row = $this->result->fetchRow();
        if ($row === false) {
            $this->close();
        }

        return $row;
    }

    /**
     * Fetches next row as an associative array
     *
     * @return array<string, scalar|null>|false
     */
    public function fetchAssoc(): array|false
    {
        if ($this->closed) {
            return false;
        }

        $row = $this->result->fetchAssoc();
        if ($row === false) {
            $this->close();
        }

        return $row;
    }

    public function fetch(int $column = 0): mixed
    {
        if ($this->closed) {
            return false;
        }

        $value = $this->result->fetch($column);
        if ($value === false) {
            $this->close();
        }

        return $value;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        try {
            $this->result->close();
        } finally {
            ($this->onClose)();
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
