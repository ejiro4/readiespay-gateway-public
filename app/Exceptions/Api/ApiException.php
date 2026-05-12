<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

use RuntimeException;
use Throwable;

abstract class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|list<mixed>  $details
     */
    public function __construct(
        string $message = '',
        protected array $details = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    abstract public function errorCode(): string;

    public function httpStatus(): int
    {
        return 500;
    }

    /**
     * @return array<string, mixed>|list<mixed>
     */
    public function details(): array
    {
        return $this->details;
    }
}
