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
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Testing\FakeAggregate;
use EcomDev\DatabaseStreaming\Testing\FakeQueryResult;
use EcomDev\Magento2TestEssentials\ObjectManager;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class QueryAggregateCursorTest extends TestCase
{
    private FakeQueryResult $result;

    /**
     * Cursor under test
     *
     * @var AggregateCursor<FakeAggregate>
     */
    private AggregateCursor $cursor;

    protected function setUp(): void
    {
        $this->result = FakeQueryResult::new()->withRows(
            [
                ['entity_id' => 1, 'value' => 11],
                ['entity_id' => 2, 'value' => 21],
                ['entity_id' => 2, 'value' => 22],
                ['entity_id' => 3, 'value' => 31],
                ['entity_id' => 3, 'value' => 32],
                ['entity_id' => 3, 'value' => 33],
                ['entity_id' => 6, 'value' => 61],
                ['entity_id' => 6, 'value' => 62],
                ['entity_id' => 9, 'value' => 91],
            ]
        );

        /**
         * Simple value query for testing cursor advancement
         *
         * @implements AggregateQuery<FakeAggregate>
         */
        $query = new class () implements AggregateQuery {
            public function filterField(): string
            {
                return 'entity_id';
            }

            public function primaryKeyColumn(): string
            {
                return 'entity_id';
            }

            public function configureSelect(Select $select, Connection $connection): Select
            {
                return $select;
            }

            public function aggregate(Aggregate $aggregate, array $row): void
            {
                $aggregate->appendData('values', (int)$row['value']);
            }
        };

        $this->cursor = ObjectManager::new()->create(AggregateCursorFactory::class)->createQuery($this->result, $query);
    }

    #[Test]
    public function hydratesFirstMatchingAggregate(): void
    {
        $aggregate = FakeAggregate::new(1);

        $this->cursor->aggregate($aggregate);

        $this->assertEquals(FakeAggregate::new(1)->withData('values', [11]), $aggregate);
    }

    #[Test]
    public function skipsLowerIdsAndHydratesAllRowsForRequestedId(): void
    {
        $aggregate = FakeAggregate::new(2);

        $this->cursor->aggregate($aggregate);

        $this->assertEquals(FakeAggregate::new(2)->withData('values', [21, 22]), $aggregate);
    }

    #[Test]
    public function resumesFromBufferedLookaheadRowAcrossConsecutiveAggregates(): void
    {
        $this->cursor->aggregate(FakeAggregate::new(1));
        $this->cursor->aggregate(FakeAggregate::new(2));
        $third = FakeAggregate::new(3);

        $this->cursor->aggregate($third);

        $this->assertEquals(FakeAggregate::new(3)->withData('values', [31, 32, 33]), $third);
    }

    #[Test]
    public function leavesMissingAggregateIdsUnchanged(): void
    {
        $missing = FakeAggregate::new(4);

        $this->cursor->aggregate($missing);

        $this->assertEquals(FakeAggregate::new(4), $missing);
    }

    #[Test]
    public function hydratesNextMatchingAggregateAfterGap(): void
    {
        $this->cursor->aggregate(FakeAggregate::new(4));
        $matching = FakeAggregate::new(6);

        $this->cursor->aggregate($matching);

        $this->assertEquals(FakeAggregate::new(6)->withData('values', [61, 62]), $matching);
    }

    #[Test]
    public function closesUnderlyingQueryResult(): void
    {
        $this->cursor->close();

        $this->assertTrue($this->result->closed);
    }

    #[Test]
    public function closesUnderlyingQueryResultOnDestruct(): void
    {
        $result = FakeQueryResult::new()->withRows([['entity_id' => 1, 'value' => 11]]);
        /**
         * Minimal query for destructor test
         *
         * @implements AggregateQuery<FakeAggregate>
         */
        $query = new class () implements AggregateQuery {
            public function filterField(): string
            {
                return 'entity_id';
            }

            public function primaryKeyColumn(): string
            {
                return 'entity_id';
            }

            public function configureSelect(Select $select, Connection $connection): Select
            {
                return $select;
            }

            public function aggregate(Aggregate $aggregate, array $row): void
            {
                $aggregate->appendData('values', (int)$row['value']);
            }
        };
        $cursor = ObjectManager::new()->create(AggregateCursorFactory::class)->createQuery($result, $query);

        unset($cursor);

        $this->assertTrue($result->closed);
    }

    #[Test]
    public function ignoresAggregateCallsAfterClose(): void
    {
        $this->cursor->close();
        $aggregate = FakeAggregate::new(9);

        $this->cursor->aggregate($aggregate);

        $this->assertEquals(FakeAggregate::new(9), $aggregate);
    }
}
