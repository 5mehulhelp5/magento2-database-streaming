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

use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use WeakReference;

/**
 * Tracks the currently open unbuffered query result on a single database connection
 *
 * @internal
 */
class ActiveResultTracker
{
    /**
     * Currently active unbuffered query result on this connection
     *
     * @var WeakReference<PdoQueryResult>|null
     */
    private ?WeakReference $activeResult = null;

    public function hasActiveResult(): bool
    {
        $result = $this->activeResult?->get();

        return $result !== null && !$result->isClosed();
    }

    public function assertIdle(): void
    {
        if ($this->hasActiveResult()) {
            throw ActiveReaderException::activeQueryResult();
        }
    }

    public function register(PdoQueryResult $result): void
    {
        $this->activeResult = WeakReference::create($result);
    }

    public function release(PdoQueryResult $result): void
    {
        if ($this->activeResult?->get() === $result) {
            $this->activeResult = null;
        }
    }

    public function closeActive(): void
    {
        $this->activeResult?->get()?->close();
    }
}
