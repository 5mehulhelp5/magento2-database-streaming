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
 * Immutable value object representing a single database event recorded on a FakeConnection
 */
final readonly class ConnectionEvent
{
    /**
     * Initializes connection event value object
     *
     * @param list<scalar|null> $parameters
     */
    private function __construct(
        public ConnectionEventType $type,
        public ?string $sql = null,
        public array $parameters = [],
        public ?int $padToCount = null
    ) {
    }

    public static function begin(): self
    {
        return new self(ConnectionEventType::Begin);
    }

    public static function commit(): self
    {
        return new self(ConnectionEventType::Commit);
    }

    public static function rollback(): self
    {
        return new self(ConnectionEventType::Rollback);
    }

    public static function command(string $sql): self
    {
        return new self(ConnectionEventType::Command, $sql);
    }

    public static function query(string $sql): self
    {
        return new self(ConnectionEventType::Query, $sql);
    }

    /**
     * Returns a copy with the given bound parameters
     *
     * @param list<scalar|null> $parameters
     */
    public function withParameters(array $parameters): self
    {
        return new self($this->type, $this->sql, $parameters, $this->padToCount);
    }

    /**
     * Adds padding to the event
     *
     * @param int $padToCount
     *
     * @return self
     */
    public function withPadding(int $padToCount): self
    {
        return new self($this->type, $this->sql, $this->parameters, $padToCount);
    }
}
