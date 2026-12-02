<?php

declare(strict_types=1);

namespace Sendfern;

/**
 * An API error: the API's `type`, `code` (as $errorCode, since Exception already
 * has an integer code), `message`, `param`, and the HTTP `status` (0 when
 * Sendfern could not be reached).
 */
final class SendfernException extends \RuntimeException
{
    public function __construct(
        public readonly string $type,
        public readonly string $errorCode,
        string $message,
        public readonly ?string $param,
        public readonly int $status,
    ) {
        parent::__construct($message, $status);
    }
}
