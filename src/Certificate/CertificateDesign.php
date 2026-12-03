<?php

namespace App\Certificate;

/**
 * The looks a visitor can choose from. All of them share one layout (see CertificateLayout); a design is
 * a set of colours and a set of ornaments around the edges (see CertificateOrnament), the same on the page
 * (CSS class "cert-design-<value>"), in the PDF and on the picture.
 * Names are in translations/buro.bg.yaml under "design.<value>".
 */
enum CertificateDesign: string
{
    /** Cream paper, brown ink, rust: the colours of the site. Mystic ornaments: suns, moons, an eye, stars. */
    case Parchment = 'pergament';
    /** White paper, navy ink, blue lines: the office form. Geometric ornaments. */
    case Office = 'kantselaria';
    /** Ivory paper, dark green and gold: the diploma. Floral ornaments. */
    case Diploma = 'gramota';

    public const DEFAULT = self::Parchment;

    public function nameKey(): string
    {
        return 'design.'.$this->value;
    }

    /**
     * Colours as "rrggbb".
     *
     * @return array{paper: string, ink: string, soft: string, rule: string, accent: string, backdrop: string}
     */
    public function colors(): array
    {
        return match ($this) {
            self::Parchment => ['paper' => 'f8f1e0', 'ink' => '2b2118', 'soft' => '5a4a3a', 'rule' => 'b89f74', 'accent' => '8a3b12', 'backdrop' => 'e7d8b6'],
            self::Office => ['paper' => 'fcfcfa', 'ink' => '14213d', 'soft' => '4a5670', 'rule' => '9aa7bf', 'accent' => '1f3a8a', 'backdrop' => 'dde3ee'],
            self::Diploma => ['paper' => 'f5f2e4', 'ink' => '1e2a22', 'soft' => '4e5b50', 'rule' => 'b59a45', 'accent' => '1f5a3a', 'backdrop' => 'dce3d2'],
        };
    }
}
