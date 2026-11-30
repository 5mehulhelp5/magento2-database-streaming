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

use LogicException;

class UnconfiguredBuilderException extends LogicException implements DatabaseStreamingException
{
    public static function missingBatchUpdaterTarget(): self
    {
        return new self('Batch updater table name and columns must be configured before building');
    }

    public static function missingRangeTarget(): self
    {
        return new self('Range table name and primary key must be configured before building');
    }
}
