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

use Magento\Framework\DB\Select;

/**
 * Unified query contract for configuring a filtered Select and hydrating an Aggregate
 *
 * @template TAggregate of Aggregate
 */
interface AggregateQuery
{
    /**
     * Returns the SQL column expression used to build selectRange() / selectIn() filters
     */
    public function filterField(): string;

    /**
     * Returns the result column name containing the ascending integer entity ID
     */
    public function primaryKeyColumn(): string;

    /**
     * Configures tables, joins, columns, conditions, and ascending ID ordering on the input Select
     */
    public function configureSelect(Select $select, Connection $connection): Select;

    /**
     * Hydrates the aggregate object in-place with a single matching row from this query
     *
     * @param TAggregate $aggregate
     * @param array<string, scalar|null> $row
     */
    public function aggregate(Aggregate $aggregate, array $row): void;
}
