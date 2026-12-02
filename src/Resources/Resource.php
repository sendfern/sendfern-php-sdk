<?php

declare(strict_types=1);

namespace Sendfern\Resources;

use Sendfern\Sendfern;

abstract class Resource
{
    public function __construct(protected readonly Sendfern $client)
    {
    }

    /** One path segment: ids are encoded, so "dom_1/../x" stays one segment. */
    protected static function q(string $value): string
    {
        return rawurlencode($value);
    }

    /** Drops null and "" values; booleans become true/false. */
    public static function withQuery(string $path, array $params): string
    {
        $clean = [];
        foreach ($params as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $clean[$key] = is_bool($value) ? ($value ? 'true' : 'false') : $value;
        }
        return $clean ? $path . '?' . http_build_query($clean, '', '&', PHP_QUERY_RFC3986) : $path;
    }

    /** A DateTimeInterface in scheduled_at is sent as ISO 8601. */
    protected static function email(array $email): array
    {
        if (($email['scheduled_at'] ?? null) instanceof \DateTimeInterface) {
            $email['scheduled_at'] = $email['scheduled_at']->format(DATE_ATOM);
        }
        return $email;
    }
}
