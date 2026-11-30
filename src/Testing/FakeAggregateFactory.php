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

use EcomDev\DatabaseStreaming\AggregateFactory;

/**
 * Factory creating FakeAggregate instances for tests
 *
 * @implements AggregateFactory<FakeAggregate>
 */
final class FakeAggregateFactory implements AggregateFactory
{
    private function __construct()
    {
    }

    public static function new(): self
    {
        return new self();
    }

    public function create(int $primaryKey): FakeAggregate
    {
        return FakeAggregate::new($primaryKey);
    }
}
