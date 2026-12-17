<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class DomainConflictException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly array $meta = [],
    ) {
        parent::__construct($message);
    }
}
