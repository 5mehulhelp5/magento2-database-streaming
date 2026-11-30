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

class FakeAggregateTest extends TestCase
{
    #[Test]
    public function exposesPrimaryKeyAndEmptyDefaultData(): void
    {
        $aggregate = FakeAggregate::new(42);

        $this->assertSame(42, $aggregate->primaryKey());
        $this->assertSame(42, $aggregate->primaryKey);
        $this->assertSame([], $aggregate->data);
    }

    #[Test]
    public function returnsNewInstanceWithAddedDataWithoutMutatingOriginal(): void
    {
        $original = FakeAggregate::new(1)->withData('sku', 'sku-1');

        $updated = $original->withData('price', '10.0000');

        $this->assertSame(['sku' => 'sku-1'], $original->data);
        $this->assertSame(['sku' => 'sku-1', 'price' => '10.0000'], $updated->data);
    }

    #[Test]
    public function setsDataInPlace(): void
    {
        $aggregate = FakeAggregate::new(1);

        $aggregate->setData('sku', 'sku-1');
        $aggregate->setData('price', '10.0000');

        $this->assertSame(['sku' => 'sku-1', 'price' => '10.0000'], $aggregate->data);
    }

    #[Test]
    public function appendsValuesIntoListEntryInPlace(): void
    {
        $aggregate = FakeAggregate::new(1);

        $aggregate->appendData('values', 10);
        $aggregate->appendData('values', 20);

        $this->assertSame(['values' => [10, 20]], $aggregate->data);
    }

    #[Test]
    public function promotesExistingScalarEntryToListWhenAppending(): void
    {
        $aggregate = FakeAggregate::new(1)->withData('values', 10);

        $aggregate->appendData('values', 20);

        $this->assertSame(['values' => [10, 20]], $aggregate->data);
    }
}
