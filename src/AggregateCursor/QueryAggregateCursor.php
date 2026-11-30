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

/**
 * Cursor that streams ordered rows from a QueryResult and hydrates matching Aggregate instances
 *
 * @template   TAggregate of Aggregate
 * @implements AggregateCursor<TAggregate>
 */
class QueryAggregateCursor implements AggregateCursor
{
    /**
     * Lookahead row buffered from the underlying result set
     *
     * @var array<string, scalar|null>|false|null
     */
    private array|false|null $nextRow = null;

    private readonly string $idColumn;

    /**
     * Initializes query cursor over an ordered result set
     *
     * @param AggregateQuery<TAggregate> $query
     */
    public function __construct(
        private readonly QueryResult $result,
        private readonly AggregateQuery $query
    ) {
        $this->idColumn = $this->query->primaryKeyColumn();
    }

    /**
     * Advances through ordered rows and hydrates all rows matching the aggregate ID in-place
     *
     * @param TAggregate $aggregate
     */
    public function aggregate(Aggregate $aggregate): void
    {
        if ($this->nextRow === false) {
            return;
        }

        if ($this->nextRow === null) {
            $this->nextRow = $this->result->fetchAssoc();
        }

        $targetId = $aggregate->primaryKey();

        while (is_array($this->nextRow)) {
            $rowId = (int)$this->nextRow[$this->idColumn];

            if ($rowId < $targetId) {
                $this->nextRow = $this->result->fetchAssoc();
                continue;
            }

            if ($rowId > $targetId) {
                break;
            }

            $this->query->aggregate($aggregate, $this->nextRow);
            $this->nextRow = $this->result->fetchAssoc();
        }
    }

    public function close(): void
    {
        $this->nextRow = false;
        $this->result->close();
    }

    public function __destruct()
    {
        $this->close();
    }
}
