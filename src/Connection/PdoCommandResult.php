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

namespace EcomDev\DatabaseStreaming\Connection;

use EcomDev\DatabaseStreaming\CommandResult;

class PdoCommandResult implements CommandResult
{
    public function __construct(
        private readonly int $affectedRows,
        private readonly ?int $lastInsertId
    ) {
    }

    public function affectedRows(): int
    {
        return $this->affectedRows;
    }

    public function lastInsertId(): ?int
    {
        return $this->lastInsertId;
    }
}
