<?php

declare(strict_types=1);

namespace TourerTravel\Partner;

class ApiException extends \RuntimeException
{
    public function __construct(
        private readonly int $status,
        private readonly string $error,
        private readonly array $errors = [],
        private readonly string $rawBody = '',
        private readonly ?int $retryAfter = null,
    ) {
        parent::__construct($error !== '' ? $error : 'HTTP ' . $status, $status);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getError(): string
    {
        return $this->error;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getRawBody(): string
    {
        return $this->rawBody;
    }

    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
