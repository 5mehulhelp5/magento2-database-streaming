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

use EcomDev\DatabaseStreaming\QueryResult;

final class FakeQueryResult implements QueryResult
{
    private int $index = 0;

    public bool $closed = false;

    /**
     * Initializes fake query result with associative rows
     *
     * @param list<array<string, scalar|null>> $rows
     */
    private function __construct(
        private readonly array $rows
    ) {
    }

    public static function new(): self
    {
        return new self([]);
    }

    /**
     * Returns a new fake query result populated with the given associative rows
     *
     * @param list<array<string, scalar|null>> $rows
     */
    public function withRows(array $rows): self
    {
        return new self([...$this->rows, ...$rows]);
    }

    /**
     * Fetches next row as a positional list
     *
     * @return list<scalar|null>|false
     */
    public function fetchRow(): array|false
    {
        $row = $this->fetchAssoc();

        return $row === false ? false : array_values($row);
    }

    /**
     * Fetches next row as an associative array
     *
     * @return array<string, scalar|null>|false
     */
    public function fetchAssoc(): array|false
    {
        if ($this->closed || !isset($this->rows[$this->index])) {
            $this->close();

            return false;
        }

        return $this->rows[$this->index++];
    }

    public function fetch(int $column = 0): mixed
    {
        $row = $this->fetchRow();
        if ($row === false) {
            return false;
        }

        return $row[$column] ?? null;
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
