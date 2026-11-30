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

namespace EcomDev\DatabaseStreaming\TableMaintainer;

use EcomDev\DatabaseStreaming\Exception\TableSchemaNotFoundException;
use EcomDev\DatabaseStreaming\TableMaintainer;
use Magento\Framework\Setup\Declaration\Schema\Db\DbSchemaWriterInterface;
use Magento\Framework\Setup\Declaration\Schema\Db\DefinitionAggregator;
use Magento\Framework\Setup\Declaration\Schema\Db\StatementAggregatorFactory;
use Magento\Framework\Setup\Declaration\Schema\Dto\Constraints\Reference;
use Magento\Framework\Setup\Declaration\Schema\Dto\Schema;
use Magento\Framework\Setup\Declaration\Schema\Dto\Table;
use Magento\Framework\Setup\Declaration\Schema\SchemaConfigInterface;

/**
 * Stateless TableMaintainer creating temporary tables from Magento's db_schema.xml declarations (without FKs)
 */
class DeclarativeSchemaTableMaintainer implements TableMaintainer
{
    private ?Schema $declarationSchema = null;

    public function __construct(
        private readonly SchemaConfigInterface $schemaConfig,
        private readonly DbSchemaWriterInterface $schemaWriter,
        private readonly StatementAggregatorFactory $aggregatorFactory,
        private readonly DefinitionAggregator $definitionBuilder,
        private readonly TableOperations $tableOperations
    ) {
    }

    public function createTableLike(string $originalTable, string $connectionName = 'default'): string
    {
        $schemaTable = $this->declarationSchema()->getTableByName($originalTable);

        if (!$schemaTable instanceof Table) {
            throw TableSchemaNotFoundException::notDeclared($originalTable);
        }

        $resolvedOriginal = $this->tableOperations->resolveTable($originalTable, $connectionName);
        $newTable = $this->tableOperations->temporaryTableName($resolvedOriginal, 'tmp', $connectionName);

        $constraints = array_filter(
            $schemaTable->getConstraints(),
            static fn (object $constraint): bool => !$constraint instanceof Reference
        );

        $definitions = [];
        foreach ([...$schemaTable->getColumns(), ...$schemaTable->getIndexes(), ...$constraints] as $element) {
            $definitions[$element->getType() . $element->getName()] = $this->definitionBuilder->toDefinition($element);
        }

        $statementAggregator = $this->aggregatorFactory->create();
        $statementAggregator->addStatements(
            [
                $this->schemaWriter->createTable(
                    $newTable,
                    $connectionName,
                    $definitions,
                    $schemaTable->getDiffSensitiveParams()
                ),
            ]
        );

        $this->schemaWriter->compile($statementAggregator, false);

        return $newTable;
    }

    public function switchTable(string $originalTable, string $newTable, string $connectionName = 'default'): void
    {
        $this->tableOperations->switchTable($originalTable, $newTable, $connectionName);
    }

    private function declarationSchema(): Schema
    {
        return $this->declarationSchema ??= $this->schemaConfig->getDeclarationConfig();
    }
}
