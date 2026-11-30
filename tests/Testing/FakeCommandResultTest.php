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

class FakeCommandResultTest extends TestCase
{
    #[Test]
    public function defaultsToZeroAffectedRowsAndNullLastInsertId(): void
    {
        $result = FakeCommandResult::new();

        $this->assertSame(0, $result->affectedRows());
        $this->assertNull($result->lastInsertId());
    }

    #[Test]
    public function exposesConfiguredAffectedRowsAndLastInsertId(): void
    {
        $result = FakeCommandResult::new()
            ->withAffectedRows(3)
            ->withLastInsertId(42);

        $this->assertSame(3, $result->affectedRows());
        $this->assertSame(42, $result->lastInsertId());
    }
}
