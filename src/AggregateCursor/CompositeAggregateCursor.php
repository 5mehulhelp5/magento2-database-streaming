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

namespace EcomDev\DatabaseStreaming\AggregateCursor;

use EcomDev\DatabaseStreaming\Aggregate;
use EcomDev\DatabaseStreaming\AggregateCursor;

/**
 * Composes multiple cursors so each hydrates the same Aggregate object in order
 *
 * @template   TAggregate of Aggregate
 * @implements AggregateCursor<TAggregate>
 */
class CompositeAggregateCursor implements AggregateCursor
{
    /**
     * Initializes composite cursor from an ordered list of child cursors
     *
     * @param list<AggregateCursor<TAggregate>> $cursors
     */
    public function __construct(
        private readonly array $cursors = []
    ) {
    }

    /**
     * Hydrates the aggregate through each composed cursor in order
     *
     * @param TAggregate $aggregate
     */
    public function aggregate(Aggregate $aggregate): void
    {
        foreach ($this->cursors as $cursor) {
            $cursor->aggregate($aggregate);
        }
    }

    public function close(): void
    {
        foreach ($this->cursors as $cursor) {
            $cursor->close();
        }
    }
}
