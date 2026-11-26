<?php

declare(strict_types=1);

namespace App\Domain\Account;

/**
 * The public name of an account in a URL: lowercase letters, digits, underscore and dot, 3 to 30 characters.
 * Names that the app or the server already uses as a path are reserved.
 */
final class Handle
{
    public const PATTERN = '/^[a-z0-9_.]{3,30}$/';

    public const RESERVED = ['inbox', 'fans', 'dashboard', 'settings', 'api', 'sanctum', 'up', 'ready'];

    public static function isValid(string $handle): bool
    {
        return preg_match(self::PATTERN, $handle) === 1;
    }

    public static function isReserved(string $handle): bool
    {
        return in_array($handle, self::RESERVED, true);
    }
}
