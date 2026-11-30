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
 * Immutable value object pairing a prepared SQL statement with all of its recorded executions
 */
final readonly class TrackedStatement
{
    /**
     * Initializes tracked prepared SQL statement
     *
     * @param list<StatementExecution> $executions
     */
    private function __construct(
        public string $sql,
        public array $executions = []
    ) {
    }

    public static function new(string $sql): self
    {
        return new self($sql);
    }

    public function withExecutions(StatementExecution ...$executions): self
    {
        return new self(
            $this->sql,
            [...$this->executions, ...array_values($executions)]
        );
    }
}
