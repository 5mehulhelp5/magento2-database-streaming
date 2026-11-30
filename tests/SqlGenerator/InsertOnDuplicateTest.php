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

use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class InsertOnDuplicateTest extends TestCase
{
    private InsertOnDuplicate $insertOnDuplicate;

    protected function setUp(): void
    {
        $this->insertOnDuplicate = new InsertOnDuplicate();
    }

    #[Test]
    public function generatesSimpleInsert(): void
    {
        $sql = $this->insertOnDuplicate->generate('catalog_product_entity', ['sku'], 2);

        $this->assertSame('INSERT INTO `catalog_product_entity` (`sku`) VALUES (?),(?)', $sql);
    }

    #[Test]
    public function generatesInsertOnDuplicate(): void
    {
        $sql = $this->insertOnDuplicate->generate('catalog_product_entity', ['sku', 'type_id'], 4, ['type_id']);

        $this->assertSame(
            'INSERT INTO `catalog_product_entity` (`sku`,`type_id`)'
            . ' VALUES (?,?),(?,?),(?,?),(?,?) AS `new` ON DUPLICATE KEY UPDATE `type_id` = `new`.`type_id`',
            $sql
        );
    }

    #[Test]
    public function rejectsEmptyColumns(): void
    {
        $this->expectExceptionObject(EmptyIdentifierException::emptyColumnList());

        $this->insertOnDuplicate->generate('catalog_product_entity', [], 1);
    }

    #[Test]
    public function rejectsNonPositiveRowCount(): void
    {
        $this->expectExceptionObject(InvalidBatchSizeException::mustBePositive(0));

        $this->insertOnDuplicate->generate('catalog_product_entity', ['sku'], 0);
    }
}
