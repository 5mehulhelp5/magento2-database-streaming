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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class FakeAggregateFactoryTest extends TestCase
{
    #[Test]
    public function createsFakeAggregateWithGivenPrimaryKey(): void
    {
        $factory = FakeAggregateFactory::new();

        $aggregate = $factory->create(99);

        $this->assertEquals(FakeAggregate::new(99), $aggregate);
    }
}
