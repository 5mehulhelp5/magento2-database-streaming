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

namespace EcomDev\DatabaseStreaming;

/**
 * Streaming cursor that hydrates ordered Aggregate instances in ascending ID order
 *
 * @template TAggregate of Aggregate
 */
interface AggregateCursor
{
    /**
     * Advances cursor to the aggregate ID and hydrates matching data onto the aggregate in-place
     *
     * @param TAggregate $aggregate
     */
    public function aggregate(Aggregate $aggregate): void;

    /**
     * Closes and drains any underlying resources held by this cursor
     */
    public function close(): void;
}
