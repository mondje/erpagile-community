<?php

namespace App\Routing;

/**
 * Centralizes regex for Symfony route parameters.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class RouteRequirements
{
    /**
     * Strict regex to validate a UUID in standard format (v1 to v5).
     * Example : 123e4567-e89b-12d3-a456-426614174000.
     */
    public const UUID = '^[0-9a-fA-F]{8}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{12}$';

    /**
     * URL-friendly slug: letters, numbers, hyphens.
     * Example : mon-article-2025.
     */
    public const SLUG = '^[a-z0-9]+(?:-[a-z0-9]+)*$';

    /**
     * Alphanumeric username + underscore and hyphen allowed.
     * Example : user_01, john-doe.
     */
    public const USERNAME = '^[a-zA-Z0-9_-]{3,30}$';

    /**
     * Strict alphanumeric string (no hyphens or underscores).
     * Example : abc123.
     */
    public const ALPHANUM = '^[a-zA-Z0-9]+$';

    /**
     * Simple numeric ID (positive integer).
     * Example: 42.
     */
    public const NUMERIC_ID = '^\d+$';
}
