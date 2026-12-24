<?php

namespace App\Services\Scholarships;

class ScholarshipExtractionException extends ScholarshipDiscoveryException
{
    public function __construct(
        public readonly string $reasonCode,
        string $message,
        public readonly ?string $field = null,
        public readonly ?int $itemIndex = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
