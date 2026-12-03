<?php

namespace App\Certificate;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Fits free text into a box of the certificate: breaks it into lines and makes the type smaller until
 * all of them fit. Used for the picture and for the PDF (Dompdf cannot shrink text by itself),
 * so a name of forty wide letters never runs over the frame.
 *
 * Widths are sums of the letters' own widths, measured once per font; kerning is ignored,
 * which is why a line is filled only up to SAFE of the box.
 */
final class TextFitter
{
    private const SAFE = .97;
    /** The size at which letters are measured; other sizes are proportional. */
    private const REFERENCE = 100;

    /** @var array<string, array<string, float>> font => letter => width at REFERENCE */
    private array $widths = [];

    public function __construct(#[Autowire('%app.certificate_font_dir%')] private readonly string $fontDir)
    {
    }

    public function fontFile(string $font): string
    {
        return $this->fontDir.'/'.$font.'.ttf';
    }

    /**
     * @param float $size    in points: the largest size to use; $minSize is the smallest
     * @param float $width   of the box, in points
     * @param float $height  of the box, in points
     * @param float $leading line height as a multiple of the size
     *
     * @return array{size: float, lines: list<string>}
     */
    public function fit(string $text, string $font, float $size, float $minSize, float $width, float $height, float $leading): array
    {
        for (; ; --$size) {
            $lines = $this->wrap($text, $font, $size, $width * self::SAFE);
            if (\count($lines) * $size * $leading <= $height || $size <= $minSize) {
                break;
            }
        }

        // still too long at the smallest size (only with very wide letters): the last line that fits ends with "…"
        $fits = max(1, (int) floor($height / ($size * $leading)));
        if (\count($lines) > $fits) {
            $lines = \array_slice($lines, 0, $fits);
            $lines[$fits - 1] = rtrim(mb_substr($lines[$fits - 1], 0, -1)).'…';
        }

        return ['size' => $size, 'lines' => $lines];
    }

    /**
     * The line breaks of the text itself are kept, and each of its lines is broken further where it is too long.
     *
     * @return list<string>
     */
    private function wrap(string $text, string $font, float $size, float $width): array
    {
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            array_push($lines, ...$this->wrapLine($paragraph, $font, $size, $width));
        }

        return $lines;
    }

    /**
     * Breaks at spaces; a word wider than the box is broken between letters.
     *
     * @return list<string>
     */
    private function wrapLine(string $text, string $font, float $size, float $width): array
    {
        $lines = [];
        $line = '';
        $lineWidth = 0.0;
        $space = $this->letter(' ', $font, $size);

        foreach (explode(' ', $text) as $word) {
            $wordWidth = 0.0;
            foreach (mb_str_split($word) as $letter) {
                $wordWidth += $this->letter($letter, $font, $size);
            }

            if ('' !== $line && $lineWidth + $space + $wordWidth <= $width) {
                $line .= ' '.$word;
                $lineWidth += $space + $wordWidth;
                continue;
            }
            if ('' !== $line) {
                $lines[] = $line;
            }
            if ($wordWidth <= $width) {
                $line = $word;
                $lineWidth = $wordWidth;
                continue;
            }

            $line = '';
            $lineWidth = 0.0;
            foreach (mb_str_split($word) as $letter) {
                $letterWidth = $this->letter($letter, $font, $size);
                if ('' !== $line && $lineWidth + $letterWidth > $width) {
                    $lines[] = $line;
                    $line = '';
                    $lineWidth = 0.0;
                }
                $line .= $letter;
                $lineWidth += $letterWidth;
            }
        }
        if ('' !== $line) {
            $lines[] = $line;
        }

        return $lines;
    }

    private function letter(string $letter, string $font, float $size): float
    {
        return ($this->widths[$font][$letter] ??= $this->measure($letter, $font)) * $size / self::REFERENCE;
    }

    /** The letter between two others, so that spaces and side bearings count too. */
    private function measure(string $letter, string $font): float
    {
        $file = $this->fontFile($font);
        $with = imagettfbbox(self::REFERENCE, 0, $file, 'н'.$letter.'н');
        $without = imagettfbbox(self::REFERENCE, 0, $file, 'нн');

        // GD draws a point size at 96 dpi: its pixels are 3/4 of a point
        return $with && $without ? max(0, ($with[2] - $with[0]) - ($without[2] - $without[0])) * .75 : self::REFERENCE / 2;
    }
}
