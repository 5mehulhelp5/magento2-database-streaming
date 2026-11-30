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

use EcomDev\DatabaseStreaming\TableMaintainer\AutoCleanupTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainer\DeclarativeSchemaTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainer\LikeTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainer\TableOperations;
use Magento\Framework\ObjectManagerInterface;

/**
 * Immutable fluent builder for creating TableMaintainer implementations via ObjectManager
 */
class TableMaintainerBuilder
{
    private bool $declarativeSchema = false;

    private bool $autoCleanup = true;

    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function withDeclarativeSchema(): self
    {
        $builder = clone $this;
        $builder->declarativeSchema = true;

        return $builder;
    }

    public function withoutDeclarativeSchema(): self
    {
        $builder = clone $this;
        $builder->declarativeSchema = false;

        return $builder;
    }

    public function withAutoCleanup(): self
    {
        $builder = clone $this;
        $builder->autoCleanup = true;

        return $builder;
    }

    public function withoutAutoCleanup(): self
    {
        $builder = clone $this;
        $builder->autoCleanup = false;

        return $builder;
    }

    public function build(): TableMaintainer
    {
        $tableOperations = $this->createTableOperations();
        $maintainer = $this->declarativeSchema
            ? $this->createDeclarativeMaintainer($tableOperations)
            : $this->createLikeMaintainer($tableOperations);

        if (!$this->autoCleanup) {
            return $maintainer;
        }

        return $this->wrapAutoCleanup($maintainer, $tableOperations);
    }

    private function createLikeMaintainer(TableOperations $tableOperations): LikeTableMaintainer
    {
        return $this->objectManager->create(
            LikeTableMaintainer::class,
            ['tableOperations' => $tableOperations]
        );
    }

    private function createDeclarativeMaintainer(TableOperations $tableOperations): DeclarativeSchemaTableMaintainer
    {
        return $this->objectManager->create(
            DeclarativeSchemaTableMaintainer::class,
            ['tableOperations' => $tableOperations]
        );
    }

    private function createTableOperations(): TableOperations
    {
        return $this->objectManager->create(TableOperations::class);
    }

    private function wrapAutoCleanup(
        TableMaintainer $inner,
        TableOperations $tableOperations
    ): AutoCleanupTableMaintainer {
        return $this->objectManager->create(
            AutoCleanupTableMaintainer::class,
            [
                'inner' => $inner,
                'tableOperations' => $tableOperations,
            ]
        );
    }
}
