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
use EcomDev\DatabaseStreaming\AggregateQuery;
use EcomDev\DatabaseStreaming\QueryResult;
use Magento\Framework\ObjectManagerInterface;

/**
 * Concrete factory for creating QueryAggregateCursor and CompositeAggregateCursor instances via ObjectManager
 */
class AggregateCursorFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /**
     * Creates a QueryAggregateCursor over a QueryResult and AggregateQuery
     *
     * @param QueryResult $result
     * @param AggregateQuery<TAggregate> $query
     *
     * @template TAggregate of Aggregate
     *
     * @return AggregateCursor<TAggregate>
     */
    public function createQuery(QueryResult $result, AggregateQuery $query): AggregateCursor
    {
        return $this->objectManager->create(
            QueryAggregateCursor::class,
            [
                'result' => $result,
                'query' => $query,
            ]
        );
    }

    /**
     * Creates a CompositeAggregateCursor combining multiple child cursors
     *
     * @param list<AggregateCursor<TAggregate>> $cursors
     *
     * @template TAggregate of Aggregate
     *
     * @return AggregateCursor<TAggregate>
     */
    public function createComposite(array $cursors): AggregateCursor
    {
        return $this->objectManager->create(
            CompositeAggregateCursor::class,
            [
                'cursors' => $cursors,
            ]
        );
    }
}
