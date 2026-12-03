<?php

namespace App\Certificate;

/**
 * What the check (a language model in another repository) thinks of a certificate. It is advice for the
 * administrator and nothing more: a certificate is public from the moment it is issued, and only
 * the administrator can hide it (Certificate::isHidden).
 */
enum CertificateStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Unsure = 'unsure';

    /** The answers the check may give. */
    public const VERDICTS = [self::Approved, self::Rejected, self::Unsure];

    /** For the admin page. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'още не е проверено',
            self::Approved => 'няма забележки',
            self::Rejected => 'препоръка: да се скрие',
            self::Unsure => 'съмнително',
        };
    }
}
