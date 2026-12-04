<?php

namespace App\Errand;

/** An answer to an errand that was not accepted: the HTTP status, the text for the visitor and, for 422, the text per field. */
final class ErrandRefused extends \RuntimeException
{
    /** @param array<string, string> $fields */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $fields = [],
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }
}
