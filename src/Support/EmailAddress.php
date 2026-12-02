<?php

declare(strict_types=1);

namespace Grazulex\OneClickLogin\Support;

/**
 * Compares the email address of a user with the address a magic link was issued for.
 */
final class EmailAddress
{
    /**
     * Whether a stored email address is the address the magic link was issued for.
     *
     * Database lookups follow the column collation: with an accent-insensitive
     * collation (MySQL / MariaDB defaults), "user@exämple.com" finds the user
     * "user@example.com" although the two addresses reach different mailboxes.
     * Only a difference of letter case is accepted here.
     */
    public static function matches(mixed $stored, string $email): bool
    {
        if (! is_string($stored) || $stored === '' || $email === '') {
            return false;
        }

        return mb_strtolower($stored) === mb_strtolower($email);
    }
}
