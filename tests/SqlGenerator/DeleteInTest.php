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

namespace EcomDev\DatabaseStreaming\SqlGenerator;

use EcomDev\DatabaseStreaming\Exception\InvalidPlaceholderCountException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class DeleteInTest extends TestCase
{
    private DeleteIn $deleteIn;

    protected function setUp(): void
    {
        $this->deleteIn = new DeleteIn();
    }

    #[Test]
    public function generatesSinglePlaceholderDelete(): void
    {
        $this->assertSame(
            'DELETE FROM `catalog_product_index_price` WHERE `entity_id` IN (?)',
            $this->deleteIn->generate('catalog_product_index_price', 'entity_id', 1)
        );
    }

    #[Test]
    public function generatesMultiPlaceholderDelete(): void
    {
        $this->assertSame(
            'DELETE FROM `catalog_product_index_price` WHERE `entity_id` IN (?,?,?,?)',
            $this->deleteIn->generate('catalog_product_index_price', 'entity_id', 4)
        );
    }

    #[Test]
    public function rejectsNonPositiveCount(): void
    {
        $this->expectExceptionObject(InvalidPlaceholderCountException::forIn(0));

        $this->deleteIn->generate('catalog_product_index_price', 'entity_id', 0);
    }
}
