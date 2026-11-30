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
use EcomDev\DatabaseStreaming\Testing\FakeAggregate;
use EcomDev\Magento2TestEssentials\ObjectManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CompositeAggregateCursorTest extends TestCase
{
    #[Test]
    public function appliesComposedCursorsInOrder(): void
    {
        $closed = [];
        $composite = ObjectManager::new()->create(AggregateCursorFactory::class)->createComposite(
            [
                $this->createTagCursor('first', $closed),
                $this->createTagCursor('second', $closed),
            ]
        );

        $aggregate = FakeAggregate::new(42);

        $composite->aggregate($aggregate);

        $this->assertEquals(
            FakeAggregate::new(42)->withData('tags', ['first:42', 'second:42']),
            $aggregate
        );
    }

    #[Test]
    public function closesAllComposedCursorsInOrder(): void
    {
        $closed = [];
        $composite = ObjectManager::new()->create(AggregateCursorFactory::class)->createComposite(
            [
                $this->createTagCursor('first', $closed),
                $this->createTagCursor('second', $closed),
            ]
        );

        $composite->close();

        $this->assertSame(['first', 'second'], $closed);
    }

    /**
     * Creates a lightweight custom Cursor implementation for testing extensibility
     *
     * @param list<string> $closedLog
     *
     * @return AggregateCursor<FakeAggregate>
     */
    private function createTagCursor(string $name, array &$closedLog): AggregateCursor
    {
        /**
         * Custom tag cursor for testing composition order
         *
         * @implements AggregateCursor<FakeAggregate>
         */
        return new class ($name, $closedLog) implements AggregateCursor {
            /**
             * Initializes custom tag cursor
             *
             * @param list<string> $closedLog
             */
            public function __construct(
                private readonly string $name,
                private array &$closedLog
            ) {
            }

            public function aggregate(Aggregate $aggregate): void
            {
                $aggregate->appendData(
                    'tags',
                    sprintf('%s:%d', $this->name, $aggregate->primaryKey())
                );
            }

            public function close(): void
            {
                $this->closedLog[] = $this->name;
            }
        };
    }
}
