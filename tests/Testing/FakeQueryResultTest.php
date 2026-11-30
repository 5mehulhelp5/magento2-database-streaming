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

class FakeQueryResultTest extends TestCase
{
    #[Test]
    public function fetchesAssociativeRowsInOrderUntilExhausted(): void
    {
        $result = FakeQueryResult::new()->withRows(
            [
                ['entity_id' => 1, 'sku' => 'alpha'],
                ['entity_id' => 2, 'sku' => 'beta'],
            ]
        );

        $first = $result->fetchAssoc();
        $second = $result->fetchAssoc();
        $afterEnd = $result->fetchAssoc();

        $this->assertSame(['entity_id' => 1, 'sku' => 'alpha'], $first);
        $this->assertSame(['entity_id' => 2, 'sku' => 'beta'], $second);
        $this->assertFalse($afterEnd);
        $this->assertTrue($result->closed);
    }

    #[Test]
    public function fetchesPositionalRowsInOrderUntilExhausted(): void
    {
        $result = FakeQueryResult::new()->withRows([['entity_id' => 1, 'sku' => 'alpha']]);

        $first = $result->fetchRow();
        $afterEnd = $result->fetchRow();

        $this->assertSame([1, 'alpha'], $first);
        $this->assertFalse($afterEnd);
    }

    #[Test]
    public function fetchesRequestedColumnValueUntilExhausted(): void
    {
        $result = FakeQueryResult::new()->withRows([['entity_id' => 1, 'sku' => 'alpha']]);

        $value = $result->fetch(1);
        $afterEnd = $result->fetch(1);

        $this->assertSame('alpha', $value);
        $this->assertFalse($afterEnd);
    }

    #[Test]
    public function stopsReturningRowsAfterClose(): void
    {
        $result = FakeQueryResult::new()->withRows([['entity_id' => 1, 'sku' => 'alpha']]);

        $result->close();
        $row = $result->fetchAssoc();

        $this->assertTrue($result->closed);
        $this->assertFalse($row);
    }
}
