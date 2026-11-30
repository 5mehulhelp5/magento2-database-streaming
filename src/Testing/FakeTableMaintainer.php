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

use EcomDev\DatabaseStreaming\TableMaintainer;

/**
 * In-memory fake TableMaintainer recording create and switch operations for unit tests
 */
final class FakeTableMaintainer implements TableMaintainer
{
    private int $counter = 0;

    /**
     * Recorded operations performed on this fake maintainer
     *
     * @var list<TableOperation>
     */
    private array $operations = [];

    private function __construct(
        private string $prefix = ''
    ) {
    }

    public static function new(): self
    {
        return new self();
    }

    public function withTablePrefix(string $prefix): self
    {
        $maintainer = clone $this;
        $maintainer->prefix = $prefix;

        return $maintainer;
    }

    /**
     * Returns recorded temporary-table operations in chronological order
     *
     * @return list<TableOperation>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    public function createTableLike(string $originalTable, string $connectionName = 'default'): string
    {
        $this->counter++;
        $newTable = sprintf('%s%s_tmp_%d', $this->prefix, $originalTable, $this->counter);
        $this->operations[] = TableOperation::create($originalTable, $newTable)->withConnection($connectionName);

        return $newTable;
    }

    public function switchTable(string $originalTable, string $newTable, string $connectionName = 'default'): void
    {
        $this->operations[] = TableOperation::switch($originalTable, $newTable)->withConnection($connectionName);
    }
}
