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

namespace EcomDev\DatabaseStreaming\Exception;

use RuntimeException;

class TableSchemaNotFoundException extends RuntimeException implements DatabaseStreamingException
{
    public static function notDeclared(string $tableName): self
    {
        return new self(sprintf('Table "%s" is not declared in db_schema.xml', $tableName));
    }
}
