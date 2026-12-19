<?php

namespace App\Certificate;

use App\Entity\Certificate;
use App\Kernel;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The certificate as a picture, drawn with GD on every request (nothing is kept on disk):
 *  - png():   an A4 sheet at 150 dpi (1754×1240, or 1240×1754 when it is turned upright), for downloading and
 *             printing; it follows the same millimetre layout as the PDF (CertificateLayout);
 *  - share(): that sheet on a 1200×630 card, the size link previews expect (og:image).
 */
final class CertificateImage
{
    public const DPI = 150;
    /** The long and the short side of A4 at DPI. */
    public const LONG = 1754;
    public const SHORT = 1240;

    public const SHARE_WIDTH = 1200;
    public const SHARE_HEIGHT = 630;

    /** "2 декември 2026 г."; the same pattern is used by the page and PDF templates. */
    public const DATE_PATTERN = "d MMMM y 'г.'";

    private const WHITE = 'ffffff';
    private const SERIF = 'CormorantGaramond-Regular';
    private const SERIF_BOLD = 'CormorantGaramond-SemiBold';
    private const SANS_BOLD = 'Manrope-SemiBold';
    private const OM_FONT = 'NotoSerifDevanagari-Om';
    private const OM = "\u{0950}";

    private \GdImage $image;
    /** @var array{paper: string, ink: string, soft: string, rule: string, accent: string, backdrop: string} */
    private array $colors;
    /** @var array<string, mixed> the layout of the sheet being drawn (CertificateLayout::of) */
    private array $layout;
    /** The sheet being drawn, in pixels. */
    private int $width;
    private int $height;

    public function __construct(
        private readonly QrCodeFactory $qr,
        private readonly CertificateLayout $layout_,
        private readonly TextFitter $fitter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function formatDate(\DateTimeImmutable $date, string $locale = 'bg'): string
    {
        return (string) (new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, Kernel::TIMEZONE, null, 'en' === $locale ? 'd MMMM y' : self::DATE_PATTERN))->format($date);
    }

    /** @return string the A4 sheet as a PNG, raw bytes */
    public function png(Certificate $certificate): string
    {
        $sheet = $this->draw($certificate);
        // tells printers and viewers that these pixels are an A4 sheet
        imageresolution($sheet, self::DPI, self::DPI);

        return $this->encode($sheet);
    }

    /** @return string the card for link previews as a PNG, raw bytes */
    public function share(Certificate $certificate): string
    {
        $sheet = $this->draw($certificate);
        $card = imagecreatetruecolor(self::SHARE_WIDTH, self::SHARE_HEIGHT);
        imagefill($card, 0, 0, $this->allocate($card, $this->colors['backdrop']));

        // the whole sheet, a little smaller than the card, in the middle
        $height = self::SHARE_HEIGHT - 40;
        $width = (int) round($height * imagesx($sheet) / imagesy($sheet));
        imagecopyresampled($card, $sheet, intdiv(self::SHARE_WIDTH - $width, 2), 20, 0, 0, $width, $height, imagesx($sheet), imagesy($sheet));

        return $this->encode($card);
    }

    private function encode(\GdImage $image): string
    {
        ob_start();
        imagepng($image, null, 6);

        return (string) ob_get_clean();
    }

    private function draw(Certificate $certificate): \GdImage
    {
        $this->colors = $certificate->getDesign()->colors();
        $this->layout = $this->layout_->of($certificate);
        $this->width = $this->px($this->layout['width']);
        $this->height = $this->px($this->layout['height']);
        $this->image = imagecreatetruecolor($this->width, $this->height);
        imagefill($this->image, 0, 0, $this->color('paper'));

        $this->ornament($certificate);
        $this->header($certificate);
        $this->fields($certificate);
        $this->qrCode($certificate);
        $this->seal($this->layout['seal']['x'], $this->layout['seal']['y']);

        $image = $this->image;
        unset($this->image);

        return $image;
    }

    /**
     * The frame and the ornaments of the design (CertificateOrnament). They all lie near the edges, so only
     * four strips are drawn: each twice as large and then scaled down, which makes the lines smooth.
     * Nothing else is on the sheet yet, so a strip starts as plain paper.
     */
    private function ornament(Certificate $certificate): void
    {
        $shapes = CertificateOrnament::shapes($certificate->getDesign(), $certificate->getOrientation());
        $band = $this->px(CertificateOrnament::BAND);

        foreach ([
            [0, 0, $this->width, $band],
            [0, $this->height - $band, $this->width, $band],
            [0, $band, $band, $this->height - 2 * $band],
            [$this->width - $band, $band, $band, $this->height - 2 * $band],
        ] as [$left, $top, $width, $height]) {
            $scale = 2;
            $strip = imagecreatetruecolor($width * $scale, $height * $scale);
            imagefill($strip, 0, 0, $this->allocate($strip, $this->colors['paper']));

            // millimetres on the sheet to pixels of the strip
            $unit = self::DPI / 25.4 * $scale;
            $at = static fn (array $p): array => [$p[0] * $unit - $left * $scale, $p[1] * $unit - $top * $scale];

            foreach ($shapes as $shape) {
                if ('dot' === $shape[0]) {
                    [$x, $y] = $at([$shape[1], $shape[2]]);
                    $d = max(2, (int) round(2 * $shape[3] * $unit));
                    if ($x > -$d && $y > -$d && $x < $width * $scale + $d && $y < $height * $scale + $d) {
                        imagefilledellipse($strip, (int) round($x), (int) round($y), $d, $d, $this->allocate($strip, $this->colors[$shape[4]]));
                    }
                    continue;
                }

                $points = array_map($at, $shape[1]);
                $xs = array_column($points, 0);
                $ys = array_column($points, 1);
                if (max($xs) < -30 || max($ys) < -30 || min($xs) > $width * $scale + 30 || min($ys) > $height * $scale + 30) {
                    continue;
                }

                if ('fill' === $shape[0]) {
                    imagefilledpolygon($strip, $this->flat($points), $this->allocate($strip, $this->colors[$shape[2]]));
                    continue;
                }

                // a line: every piece is a thin four-cornered shape; round joints, or square ends for sharp corners
                $color = $this->allocate($strip, $this->colors[$shape[3]]);
                $half = max(.75, $shape[2] * $unit / 2);
                for ($i = 1, $n = \count($points); $i < $n; ++$i) {
                    [$x1, $y1] = $points[$i - 1];
                    [$x2, $y2] = $points[$i];
                    $length = hypot($x2 - $x1, $y2 - $y1);
                    if ($length < .01) {
                        continue;
                    }
                    $dx = ($x2 - $x1) / $length * $half;
                    $dy = ($y2 - $y1) / $length * $half;
                    if ($shape[4]) {
                        [$x1, $y1, $x2, $y2] = [$x1 - $dx, $y1 - $dy, $x2 + $dx, $y2 + $dy];
                    }
                    imagefilledpolygon($strip, $this->flat([[$x1 - $dy, $y1 + $dx], [$x2 - $dy, $y2 + $dx], [$x2 + $dy, $y2 - $dx], [$x1 + $dy, $y1 - $dx]]), $color);
                }
                if (!$shape[4] && $half >= 1.5) {
                    foreach ($points as [$x, $y]) {
                        imagefilledellipse($strip, (int) round($x), (int) round($y), (int) round(2 * $half), (int) round(2 * $half), $color);
                    }
                }
            }

            imagecopyresampled($this->image, $strip, $left, $top, 0, 0, $width, $height, $width * $scale, $height * $scale);
        }
    }

    /**
     * @param list<array{float, float}> $points
     *
     * @return list<int>
     */
    private function flat(array $points): array
    {
        $flat = [];
        foreach ($points as [$x, $y]) {
            $flat[] = (int) round($x);
            $flat[] = (int) round($y);
        }

        return $flat;
    }

    private function header(Certificate $certificate): void
    {
        $left = CertificateLayout::MARGIN;
        $right = $this->layout['width'] - CertificateLayout::MARGIN;

        $this->text(mb_strtoupper($this->t('title')), self::SANS_BOLD, 10, $left, 28.6, 'soft');
        $this->text($this->t('sheet.heading'), self::SERIF_BOLD, $this->layout['heading'], $left - .5, 44.5, 'ink');

        // the one modern element: a solid block with the number
        $number = $this->t('sheet.number', ['%number%' => $certificate->getNumber()]);
        $width = $this->width($number, self::SANS_BOLD, 19) + 16;
        imagefilledrectangle($this->image, $this->px($right - $width), $this->px(26), $this->px($right) - 1, $this->px(42.5), $this->color('accent'));
        $this->text($number, self::SANS_BOLD, 19, $right - $width + 8, 36.7, 'paper');

        imagefilledrectangle($this->image, $this->px($left), $this->px(58), $this->px($right) - 1, $this->px(58) + max(1, $this->px(.3)) - 1, $this->color('rule'));
    }

    private function fields(Certificate $certificate): void
    {
        $layout = $this->layout;

        $y = $this->label($this->t('sheet.name'), $layout['fields']);
        $y = $this->lines($layout['name_lines'], self::SERIF_BOLD, $y, CertificateLayout::LEADING, 'ink');

        $y = $this->label($this->t('sheet.action'), $y + CertificateLayout::FIELD_GAP);
        $this->lines($layout['action_lines'], self::SERIF, $y, CertificateLayout::LEADING, 'ink');

        if ($legal = $layout['legal_lines']) {
            // the solemn words of the institution, in small type at the bottom, right above the date and the seal
            $height = \count($legal['lines']) * $legal['size'] * CertificateLayout::LEGAL_LEADING * CertificateLayout::PT;
            $this->lines($legal, self::SERIF, $layout['legal']['bottom'] - $height, CertificateLayout::LEGAL_LEADING, 'soft');
        }

        $y = $this->label($this->t('sheet.date'), $layout['date']);
        $this->text(self::formatDate($certificate->getCreatedAt(), $this->translator->getLocale()), self::SERIF_BOLD, 17, CertificateLayout::MARGIN, $y + 5.6, 'ink');
    }

    /** @return float where the value under the label starts, in mm */
    private function label(string $label, float $top): float
    {
        $this->text(mb_strtoupper($label), self::SANS_BOLD, 8, CertificateLayout::MARGIN, $top + 2.8, 'soft');

        return $top + CertificateLayout::LABEL;
    }

    /**
     * Lines already fitted by CertificateLayout.
     *
     * @param array{size: float, lines: list<string>} $fitted
     *
     * @return float the bottom of the block, in mm
     */
    private function lines(array $fitted, string $font, float $top, float $leading, string $color): float
    {
        $lineHeight = $fitted['size'] * $leading * CertificateLayout::PT;
        foreach ($fitted['lines'] as $line) {
            $top += $lineHeight;
            $this->text($line, $font, $fitted['size'], CertificateLayout::MARGIN, $top - $lineHeight * .24, $color);
        }

        return $top;
    }

    private function qrCode(Certificate $certificate): void
    {
        ['x' => $left, 'y' => $top, 'size' => $side] = $this->layout['qr'];
        $size = $this->px($side);
        $x = $this->px($left);
        $y = $this->px($top);

        $code = imagecreatefromstring($this->qr->png($certificate, 8));
        imagefilledrectangle($this->image, $x - 1, $y - 1, $x + $size, $y + $size, $this->color('rule'));
        imagefilledrectangle($this->image, $x, $y, $x + $size - 1, $y + $size - 1, $this->allocate($this->image, self::WHITE));
        // whole multiples of a module keep the code sharp
        $modules = (int) (imagesx($code) / 8);
        $inner = $modules * max(1, intdiv($size, $modules));
        $offset = intdiv($size - $inner, 2);
        imagecopyresized($this->image, $code, $x + $offset, $y + $offset, 0, 0, $inner, $inner, imagesx($code), imagesy($code));

        $site = $this->t('sheet.site');
        $this->text($site, self::SANS_BOLD, 9, $left + ($side - $this->width($site, self::SANS_BOLD, 9)) / 2, $top + $side + 5.2, 'ink');
    }

    /**
     * The seal of the Bureau: two rings with the Om sign inside. The rings are drawn four times larger
     * and scaled down, so that they are smooth.
     */
    private function seal(float $centerX, float $centerY): void
    {
        $radius = $this->px(13);
        $big = imagecreatetruecolor($radius * 8, $radius * 8);
        $paper = $this->allocate($big, $this->colors['paper']);
        $accent = $this->allocate($big, $this->colors['accent']);
        imagefill($big, 0, 0, $paper);
        foreach ([[100, $accent], [92, $paper], [84, $accent], [82.5, $paper]] as [$percent, $color]) {
            imagefilledellipse($big, $radius * 4, $radius * 4, (int) ($radius * 8 * $percent / 100), (int) ($radius * 8 * $percent / 100), $color);
        }
        imagecopyresampled($this->image, $big, $this->px($centerX) - $radius, $this->px($centerY) - $radius, 0, 0, $radius * 2, $radius * 2, $radius * 8, $radius * 8);

        $this->text(self::OM, self::OM_FONT, 26, $centerX - $this->width(self::OM, self::OM_FONT, 26) / 2 - .4, $centerY + 2.4, 'accent');
        $word = mb_strtoupper($this->t('sheet.seal'));
        $this->text($word, self::SANS_BOLD, 6, $centerX - $this->width($word, self::SANS_BOLD, 6) / 2, $centerY + 7.6, 'accent');
    }

    /** @param float $size in points; $x and $baseline in mm */
    private function text(string $text, string $font, float $size, float $x, float $baseline, string $color): void
    {
        imagettftext($this->image, $this->gdSize($size), 0, $this->px($x), $this->px($baseline), $this->color($color), $this->fitter->fontFile($font), $text);
    }

    /** @return float the width of the text in mm */
    private function width(string $text, string $font, float $size): float
    {
        $box = imagettfbbox($this->gdSize($size), 0, $this->fitter->fontFile($font), $text);

        return $box ? abs($box[2] - $box[0]) * 25.4 / self::DPI : 0;
    }

    /** GD draws a point size at 96 dpi; the sheet is at DPI. */
    private function gdSize(float $points): float
    {
        return $points * self::DPI / 96;
    }

    private function px(float $mm): int
    {
        return (int) round($mm * self::DPI / 25.4);
    }

    private function color(string $name): int
    {
        return $this->allocate($this->image, $this->colors[$name]);
    }

    private function allocate(\GdImage $image, string $hex): int
    {
        return (int) imagecolorallocate($image, ...array_map(hexdec(...), str_split($hex, 2)));
    }

    /** @param array<string, string> $parameters */
    private function t(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'buro');
    }
}
