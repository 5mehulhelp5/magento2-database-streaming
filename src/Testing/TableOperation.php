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

/**
 * Immutable value object representing a single temporary-table operation recorded on a FakeTableMaintainer
 */
final readonly class TableOperation
{
    private function __construct(
        public TableOperationType $type,
        public string $table,
        public string $newTable,
        public string $connection = 'default'
    ) {
    }

    public static function create(string $table, string $newTable): self
    {
        return new self(TableOperationType::Create, $table, $newTable);
    }

    public static function switch(string $table, string $newTable): self
    {
        return new self(TableOperationType::Switch, $table, $newTable);
    }

    public function withConnection(string $connection): self
    {
        return new self($this->type, $this->table, $this->newTable, $connection);
    }
}
