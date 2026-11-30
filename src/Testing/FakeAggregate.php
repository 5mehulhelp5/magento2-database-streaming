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

use EcomDev\DatabaseStreaming\Aggregate;

/**
 * Mutable fake Aggregate storing keyed data for testing streaming queries and cursors
 */
final class FakeAggregate implements Aggregate
{
    /**
     * Initializes mutable fake aggregate
     *
     * @param array<string, mixed> $data
     */
    private function __construct(
        public readonly int $primaryKey,
        public array $data = []
    ) {
    }

    public static function new(int $primaryKey): self
    {
        return new self($primaryKey);
    }

    public function primaryKey(): int
    {
        return $this->primaryKey;
    }

    public function withData(string $key, mixed $value): self
    {
        $aggregate = clone $this;
        $aggregate->setData($key, $value);

        return $aggregate;
    }

    public function setData(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function appendData(string $key, mixed $value): void
    {
        $existing = $this->data[$key] ?? [];
        $list = is_array($existing) ? $existing : [$existing];
        $list[] = $value;
        $this->data[$key] = $list;
    }
}
