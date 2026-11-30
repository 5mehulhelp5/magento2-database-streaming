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

use InvalidArgumentException;

class EmptyIdentifierException extends InvalidArgumentException implements DatabaseStreamingException
{
    public static function emptyTableName(): self
    {
        return new self('Table name cannot be empty');
    }

    public static function emptyColumnList(): self
    {
        return new self('Column list cannot be empty');
    }

    public static function emptyPrimaryKey(): self
    {
        return new self('Primary key column cannot be empty');
    }
}
