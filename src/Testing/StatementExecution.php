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
 * Immutable value object representing a single execution recorded on a FakeStatement
 */
final readonly class StatementExecution
{
    /**
     * Initializes statement execution value object
     *
     * @param list<scalar|null> $parameters
     */
    private function __construct(
        public StatementExecutionType $type,
        public array $parameters = [],
        public ?int $padToCount = null
    ) {
    }

    public static function command(): self
    {
        return new self(StatementExecutionType::Command);
    }

    public static function query(): self
    {
        return new self(StatementExecutionType::Query);
    }

    /**
     * Returns a copy with the given bound parameters
     *
     * @param list<scalar|null> $parameters
     */
    public function withParameters(array $parameters): self
    {
        return new self($this->type, $parameters, $this->padToCount);
    }

    public function withPadding(int $padToCount): self
    {
        return new self($this->type, $this->parameters, $padToCount);
    }
}
