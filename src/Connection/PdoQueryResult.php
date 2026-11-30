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

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\QueryResult;
use PDO;
use PDOStatement;

class PdoQueryResult implements QueryResult
{
    private bool $closed = false;

    public function __construct(
        private readonly PDOStatement $statement,
        private ?Connection $connection,
        private ?ActiveResultTracker $activeResults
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

        /**
         * Fetched positional row
         *
         * @var list<scalar|null>|false $row
         */
        $row = $this->statement->fetch(PDO::FETCH_NUM);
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

        /**
         * Fetched associative row
         *
         * @var array<string, scalar|null>|false $row
         */
        $row = $this->statement->fetch(PDO::FETCH_ASSOC);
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

        $value = $this->statement->fetchColumn($column);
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
        $this->statement->closeCursor();
        $this->activeResults?->release($this);
        $this->activeResults = null;
        if ($this->connection !== null) {
            $this->connection = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
