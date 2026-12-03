<?php

namespace App\Certificate;

/** The texts sent for a certificate were not accepted. */
final class InvalidCertificate extends \DomainException
{
    /** @param array<string, array{string, array<string, int>}> $fields field => [message key in the "buro" texts, its parameters] */
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Invalid certificate texts.');
    }
}
