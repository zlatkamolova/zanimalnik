<?php

namespace App\Certificate;

/**
 * Which way the A4 sheet of a certificate is turned; the visitor chooses. Both have the same parts in the same
 * order, placed by CertificateLayout::geometry(). Names are in translations/buro.bg.yaml under "orientation.<value>".
 */
enum CertificateOrientation: string
{
    /** Landscape: 297 × 210 mm. */
    case Horizontal = 'horizontalno';
    /** Portrait: 210 × 297 mm. */
    case Vertical = 'vertikalno';

    public const DEFAULT = self::Horizontal;

    public function nameKey(): string
    {
        return 'orientation.'.$this->value;
    }

    /** @return array{int, int} width and height of the sheet in mm */
    public function page(): array
    {
        return self::Horizontal === $this ? [297, 210] : [210, 297];
    }
}
