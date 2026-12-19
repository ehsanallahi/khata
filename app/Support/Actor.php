<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The authenticated user's id, or null for console and queued work.
 */
final class Actor
{
    public static function id(): ?int
    {
        $id = auth()->guard()->id();

        return is_int($id) ? $id : null;
    }
}
