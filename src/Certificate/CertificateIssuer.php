<?php

namespace App\Certificate;

use App\Entity\Certificate;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The one place where a certificate is created. The texts are taken on trust (nobody reads them
 * before the documents are handed out), so the rules here are only about what can be printed:
 * real text within the length limits. The name is a single line; the action keeps its line breaks.
 */
final class CertificateIssuer
{
    private const LIMITS = ['name' => Certificate::NAME_MAX, 'action' => Certificate::ACTION_MAX];

    /** The field whose line breaks are kept (as "\n"); they count towards its length. */
    private const MULTILINE = 'action';

    /** Control characters, and the marks that turn the direction of the text around. */
    private const FORBIDDEN = '/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param mixed $design a value of CertificateDesign; anything else is the default look
     * @param mixed $orientation a value of CertificateOrientation; anything else is the default one
     * @param mixed $legal  a value of CertificateLegal; anything else (CertificateLegal::NONE too) is a certificate without the solemn text
     *
     * @throws InvalidCertificate
     */
    public function issue(mixed $name, mixed $action, mixed $design = null, mixed $legal = null, mixed $orientation = null, ?User $owner = null): Certificate
    {
        ['name' => $name, 'action' => $action] = $this->clean(['name' => $name, 'action' => $action]);

        // a choice out of a fixed list: a value that is not on it is never an error worth showing
        $design = (\is_string($design) ? CertificateDesign::tryFrom($design) : null) ?? CertificateDesign::DEFAULT;
        $legal = \is_string($legal) ? CertificateLegal::tryFrom($legal) : null;
        $orientation = (\is_string($orientation) ? CertificateOrientation::tryFrom($orientation) : null) ?? CertificateOrientation::DEFAULT;

        $certificate = new Certificate($name, $action, $this->clock->now(), $design, $legal, $orientation);
        // a logged-in visitor finds it later among their own certificates
        $certificate->setUser($owner);
        $this->em->persist($certificate);
        $this->em->flush();

        return $certificate;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, string> the texts as they will be stored
     *
     * @throws InvalidCertificate
     */
    public function clean(array $input): array
    {
        $values = [];
        $errors = [];

        foreach (self::LIMITS as $field => $max) {
            $value = $input[$field] ?? null;
            if (!\is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                $errors[$field] = [\is_string($value) ? 'error.characters' : 'error.required', []];
                continue;
            }

            if (self::MULTILINE === $field) {
                // the visitor's own lines are kept; inside each, tabs and runs of spaces become one space, and empty lines go
                $lines = array_map(static fn (string $line) => trim((string) preg_replace('/\s+/u', ' ', $line)), preg_split('/\R/u', $value) ?: []);
                $value = implode("\n", array_filter($lines, static fn (string $line) => '' !== $line));
            } else {
                // line breaks, tabs and runs of spaces become one space
                $value = trim((string) preg_replace('/\s+/u', ' ', $value));
            }

            if ('' === $value) {
                $errors[$field] = ['error.required', []];
            } elseif (preg_match(self::FORBIDDEN, str_replace("\n", '', $value))) {
                $errors[$field] = ['error.characters', []];
            } elseif (mb_strlen($value) > $max) {
                $errors[$field] = ['error.too_long', ['%limit%' => $max]];
            }

            $values[$field] = $value;
        }

        if ($errors) {
            throw new InvalidCertificate($errors);
        }

        return $values;
    }
}
