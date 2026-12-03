<?php

namespace App\Certificate;

use App\Entity\Certificate;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Where things stand on the sheet of a certificate: A4, turned either way, measured in millimetres.
 * The page (templates/certificate/_sheet.html.twig), the PDF (pdf.html.twig) and the picture (CertificateImage)
 * all follow it, so they look and print the same. The free texts are fitted here once for all of them: broken
 * into lines and made smaller until they fit their boxes (Dompdf cannot do that by itself).
 */
final class CertificateLayout
{
    /** From the edge of the sheet to the text. */
    public const MARGIN = 25;
    /** Line height of the name and the action, as a multiple of the type size. */
    public const LEADING = 1.2;
    /** Millimetres in a point. */
    public const PT = 25.4 / 72;
    /** The side of the QR code, in mm. */
    public const QR = 36;

    /** Line height of the solemn text. */
    public const LEGAL_LEADING = 1.15;
    /** From the bottom of a field to the label of the next one, in mm. */
    public const FIELD_GAP = 7;
    /** The height a label takes above its value, in mm. */
    public const LABEL = 4.5;

    /** Largest and smallest type size in points, and the line height, of each fitted text. */
    private const LEGAL = ['max' => 11, 'min' => 8, 'leading' => self::LEGAL_LEADING];
    private const NAME = ['max' => 24, 'min' => 13, 'leading' => self::LEADING];
    private const ACTION = ['max' => 18, 'min' => 10, 'leading' => self::LEADING];

    public function __construct(
        private readonly TextFitter $fitter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * The places on a sheet turned this way, in mm (the heading in points). The header is the same on both:
     * the title on the left, the number on the right, a rule under them. Under it come the fields: the name
     * and the action. The bottom row has the date, the seal and the QR code, and the solemn text of the
     * institution, if one was chosen, stands at the bottom of the sheet right above that row.
     *
     * "with" and "without" say how tall the boxes of the name and the action may be, with the solemn text
     * and without it (then they get its room). "legal" is the box of the solemn text: where it ends and how tall
     * it may be; its lines grow upwards from there.
     *
     * @return array{
     *     width: int, height: int, heading: int, text: int, fields: int,
     *     legal: array{bottom: int, height: int},
     *     with: array{name: int, action: int},
     *     without: array{name: int, action: int},
     *     date: int, seal: array{x: int, y: int}, qr: array{x: int, y: int, size: int},
     * }
     */
    public static function geometry(CertificateOrientation $orientation): array
    {
        [$width, $height] = $orientation->page();

        return match ($orientation) {
            // the texts keep clear of the QR code in the bottom right corner
            CertificateOrientation::Horizontal => [
                'width' => $width, 'height' => $height, 'heading' => 50, 'text' => 196, 'fields' => 66,
                'legal' => ['bottom' => 160, 'height' => 18],
                'with' => ['name' => 21, 'action' => 36],
                'without' => ['name' => 26, 'action' => 50],
                'date' => 166, 'seal' => ['x' => 179, 'y' => 171], 'qr' => ['x' => 236, 'y' => 141, 'size' => self::QR],
            ],
            // the texts take the whole width and end above the bottom row
            CertificateOrientation::Vertical => [
                'width' => $width, 'height' => $height, 'heading' => 46, 'text' => $width - 2 * self::MARGIN, 'fields' => 66,
                'legal' => ['bottom' => 224, 'height' => 24],
                'with' => ['name' => 26, 'action' => 80],
                'without' => ['name' => 30, 'action' => 100],
                'date' => 253, 'seal' => ['x' => 105, 'y' => 258], 'qr' => ['x' => 149, 'y' => 229, 'size' => self::QR],
            ],
        };
    }

    /**
     * The geometry of the sheet of this certificate, with its texts fitted.
     *
     * @return array<string, mixed> geometry() plus "name_lines", "action_lines" and "legal_lines":
     *                              array{size: float, lines: list<string>} with the size in points
     *                              ("legal_lines" is null without the solemn text)
     */
    public function of(Certificate $certificate): array
    {
        $geometry = self::geometry($certificate->getOrientation());
        $legal = $certificate->getLegal();
        $boxes = $legal ? $geometry['with'] : $geometry['without'];
        $fit = fn (string $text, string $font, array $rule, float $height): array => $this->fitter->fit($text, $font, $rule['max'], $rule['min'], $geometry['text'] / self::PT, $height / self::PT, $rule['leading']);

        return $geometry + [
            'name_lines' => $fit($certificate->getName(), 'CormorantGaramond-SemiBold', self::NAME, $boxes['name']),
            'action_lines' => $fit($certificate->getAction(), 'CormorantGaramond-Regular', self::ACTION, $boxes['action']),
            'legal_lines' => $legal ? $fit($this->translator->trans($legal->textKey(), [], 'buro'), 'CormorantGaramond-Regular', self::LEGAL, $geometry['legal']['height']) : null,
        ];
    }

    /**
     * The same rules for the preview in the form, which fits its texts in the browser
     * (assets/controllers/certificate_preview_controller.js).
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $sheets = [];
        foreach (CertificateOrientation::cases() as $orientation) {
            $sheets[$orientation->value] = self::geometry($orientation);
        }

        return ['legal' => self::LEGAL, 'name' => self::NAME, 'action' => self::ACTION, 'sheets' => $sheets];
    }
}
