<?php

namespace App\Certificate;

/**
 * The frame and the ornaments around the edges of a certificate, one set for each design:
 *  - "pergament":   mystic (suns and moons in the corners, an eye, the phases of the moon, stars);
 *  - "kantselaria": geometric (a band of diamonds, corner brackets);
 *  - "gramota":     floral (a vine with leaves, flowers in the corners).
 *
 * They are worked out once for each way the A4 sheet can be turned, as plain shapes in millimetres, and drawn from the same
 * list everywhere: as SVG on the page and in the PDF (svg()), and with GD on the picture (CertificateImage).
 * There are only three kinds of shape, so that every renderer draws them alike:
 *   ['line', points, width, colour, square]  a stroked line through the points ("square": sharp corners and ends)
 *   ['fill', points, colour]                 a filled polygon
 *   ['dot', x, y, radius, colour]            a filled circle
 * Colours are the names used by CertificateDesign::colors(). Curves are short straight pieces.
 *
 * Everything stays within BAND mm of an edge of the sheet, clear of the texts (CertificateLayout::MARGIN).
 */
final class CertificateOrnament
{
    public const BAND = 23;

    /** The sheet being drawn, in mm (set while its shapes are worked out). */
    private static float $w = 297;
    private static float $h = 210;

    /** @var array<string, list<array<int, mixed>>> */
    private static array $cache = [];

    /** @return list<array<int, mixed>> */
    public static function shapes(CertificateDesign $design, CertificateOrientation $orientation): array
    {
        [self::$w, self::$h] = $orientation->page();

        return self::$cache[$design->value.'/'.$orientation->value] ??= match ($design) {
            CertificateDesign::Parchment => self::mystic(),
            CertificateDesign::Office => self::geometric(),
            CertificateDesign::Diploma => self::floral(),
        };
    }

    /** How far from its middle the ornaments of a side may run: up to $clear mm before the corners. */
    private static function half(string $side, float $clear): float
    {
        return (\in_array($side, ['top', 'bottom'], true) ? self::$w : self::$h) / 2 - $clear;
    }

    /** The ornaments as an SVG picture of the whole sheet (no texts in it). */
    public static function svg(CertificateDesign $design, CertificateOrientation $orientation): string
    {
        $colors = $design->colors();
        $points = static fn (array $list): string => implode(' ', array_map(static fn (array $p): string => self::n($p[0]).','.self::n($p[1]), $list));

        $shapes = self::shapes($design, $orientation);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::$w.' '.self::$h.'" width="'.self::$w.'" height="'.self::$h.'" preserveAspectRatio="none">';
        foreach ($shapes as $shape) {
            $svg .= match ($shape[0]) {
                'line' => sprintf(
                    '<polyline points="%s" fill="none" stroke="#%s" stroke-width="%s" stroke-linecap="%s" stroke-linejoin="%s"/>',
                    $points($shape[1]), $colors[$shape[3]], self::n($shape[2]), $shape[4] ? 'square' : 'round', $shape[4] ? 'miter' : 'round',
                ),
                'fill' => sprintf('<polygon points="%s" fill="#%s"/>', $points($shape[1]), $colors[$shape[2]]),
                default => sprintf('<circle cx="%s" cy="%s" r="%s" fill="#%s"/>', self::n($shape[1]), self::n($shape[2]), self::n($shape[3]), $colors[$shape[4]]),
            };
        }

        return $svg.'</svg>';
    }

    private static function n(float $number): string
    {
        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }

    // ---------------------------------------------------------------- the three sets

    /** @return list<array<int, mixed>> */
    private static function mystic(): array
    {
        $shapes = [self::rect(9, .8, 'ink'), self::rect(12, .2, 'rule')];

        // stars and dots along the sides, leaving room for the sign in the middle of each side
        foreach (['top', 'bottom', 'left', 'right'] as $side) {
            $half = self::half($side, 24.5);
            $local = [];
            for ($k = 1; 12 + 9 * $k <= $half; ++$k) {
                foreach ([-1, 1] as $sign) {
                    $u = $sign * (12 + 9 * $k);
                    $local[] = 0 === $k % 2 ? self::star($u, 15.6, 1.25, .36, 4, 'rule') : ['dot', $u, 15.6, .32, 'accent'];
                }
            }
            array_push($shapes, ...self::onSide($side, $local));
        }

        // top: the eye that sees what was done
        $eye = self::almond(-6.2, 16.4, 6.2, 16.4, 2.7);
        array_push($shapes, ...self::onSide('top', [
            ['line', [...$eye, $eye[0]], .35, 'ink', false],
            self::ring(0, 16.4, 1.75, .3, 'accent'),
            ['dot', 0, 16.4, .8, 'ink'],
            ['line', [[0, 20], [0, 21.6]], .3, 'rule', false],
            ['line', [[-3, 19.5], [-3.9, 20.8]], .3, 'rule', false],
            ['line', [[3, 19.5], [3.9, 20.8]], .3, 'rule', false],
        ]));

        // bottom: the phases of the moon
        $phases = [];
        foreach ([-8, -4, 0, 4, 8] as $u) {
            if (0 === $u) {
                $phases[] = ['dot', $u, 15.8, 1.5, 'accent'];
            } elseif (4 === abs($u)) {
                // the lit half faces the full moon in the middle
                $from = $u < 0 ? -M_PI / 2 : M_PI / 2;
                $phases[] = ['fill', self::arc($u, 15.8, 1.5, $from, $from + M_PI, 16), 'accent'];
            }
            $phases[] = self::ring($u, 15.8, 1.5, .25, 'ink');
        }
        array_push($shapes, ...self::onSide('bottom', $phases));

        // left and right: a triangle with a point in it
        foreach (['left', 'right'] as $side) {
            array_push($shapes, ...self::onSide($side, [
                ['line', [[-2.6, 14.2], [2.6, 14.2], [0, 18.4], [-2.6, 14.2]], .3, 'ink', false],
                ['dot', 0, 15.7, .5, 'accent'],
            ]));
        }

        // corners: a sun and a moon, facing each other across the sheet
        foreach ([[false, false], [true, false], [false, true], [true, true]] as [$right, $bottom]) {
            $medal = [['dot', 13, 13, 7.3, 'paper'], self::ring(13, 13, 6.5, .35, 'ink'), self::ring(13, 13, 5.7, .15, 'rule')];
            if ($right === $bottom) {
                $medal[] = ['dot', 13, 13, 2.1, 'accent'];
                for ($i = 0; $i < 16; ++$i) {
                    $a = $i * M_PI / 8;
                    $long = 0 === $i % 2;
                    $medal[] = ['line', [self::polar(13, 13, 2.9, $a), self::polar(13, 13, $long ? 4.9 : 3.9, $a)], $long ? .35 : .25, 'accent', false];
                }
            } else {
                $medal[] = ['dot', 12.4, 13, 3.4, 'accent'];
                $medal[] = ['dot', 13.9, 12.6, 2.9, 'paper'];
                $medal[] = self::star(14.6, 13.4, 1.1, .32, 4, 'accent');
                $medal[] = ['dot', 16.3, 10.9, .28, 'accent'];
                $medal[] = ['dot', 15.9, 15.6, .22, 'accent'];
            }
            array_push($shapes, ...self::inCorner($medal, $right, $bottom));
        }

        return $shapes;
    }

    /** @return list<array<int, mixed>> */
    private static function geometric(): array
    {
        $shapes = [self::rect(8, .6, 'accent'), self::rect(9.7, .25, 'accent'), self::rect(15.3, .25, 'accent')];

        // a band of diamonds and dots between the two inner lines
        foreach (['top', 'bottom', 'left', 'right'] as $side) {
            $half = (int) self::half($side, 24);
            $local = [];
            for ($k = -intdiv($half, 6); $k <= intdiv($half, 6); ++$k) {
                $local[] = 0 === $k % 2 ? self::diamond(6 * $k, 12.5, 1.3, 'rule') : ['dot', 6 * $k, 12.5, .45, 'accent'];
            }
            array_push($shapes, ...self::onSide($side, $local));
        }

        // corners: a diamond where the lines cross, and brackets pointing along the sides
        $corner = [
            self::diamond(12.5, 12.5, 2, 'accent'),
            ['line', [[40, 18], [18, 18], [18, 40]], .5, 'accent', true],
            self::diamond(40, 18, 1.1, 'accent'),
            self::diamond(18, 40, 1.1, 'accent'),
            ['line', [[30, 20.2], [20.2, 20.2], [20.2, 30]], .25, 'rule', true],
        ];
        foreach ([[false, false], [true, false], [false, true], [true, true]] as [$right, $bottom]) {
            array_push($shapes, ...self::inCorner($corner, $right, $bottom));
        }

        return $shapes;
    }

    /** @return list<array<int, mixed>> */
    private static function floral(): array
    {
        $shapes = [self::rect(8.5, 1, 'accent'), self::rect(10.8, .25, 'rule')];
        $wave = static fn (float $u): float => 15 + 1.3 * sin(2 * M_PI * $u / 14);

        // a vine along every side, a leaf at each bend, a small flower in the middle
        foreach (['top', 'bottom', 'left', 'right'] as $side) {
            // whole bends of the vine, so that it ends level where the stems of the corners take over
            $half = 7 * floor(self::half($side, 35) / 7);
            $local = [];
            foreach ([-1, 1] as $sign) {
                $vine = [];
                for ($u = 3.5; $u <= $half; $u += .5) {
                    $vine[] = [$sign * $u, $wave($u)];
                }
                $local[] = ['line', $vine, .35, 'rule', false];

                for ($u = 3.5; $u <= $half - 3; $u += 7) {
                    $out = $wave($u) < 15 ? -1 : 1;
                    $local[] = ['fill', self::almond($sign * $u, $wave($u), $sign * ($u + 2.4), $wave($u) + $out * 2.5, .75), 'accent'];
                }
            }
            for ($i = 0; $i < 6; ++$i) {
                $local[] = ['dot', ...self::polar(0, 15, 1.75, $i * M_PI / 3), .95, 'rule'];
            }
            $local[] = ['dot', 0, 15, .8, 'accent'];
            array_push($shapes, ...self::onSide($side, $local));
        }

        // corners: a flower with stems reaching the vines of both sides, and a sprig pointing into the sheet
        $corner = [];
        foreach ([['top', true], ['left', false]] as [$side, $alongX]) {
            $reach = self::half($side, 0) - 7 * floor(self::half($side, 35) / 7);
            $stem = self::curve([19, 15], [($reach + 19) / 2, 10.5], [($reach + 19) / 2, 19.5], [$reach, 15], 24);
            $leaves = [
                self::almond($stem[7][0], $stem[7][1], $stem[7][0] + 2.6, $stem[7][1] - 2.6, .8),
                self::almond($stem[16][0], $stem[16][1], $stem[16][0] + 2.6, $stem[16][1] + 2.6, .8),
            ];
            $flip = static fn (array $list): array => $alongX ? $list : array_map(static fn (array $p): array => [$p[1], $p[0]], $list);
            $corner[] = ['line', $flip($stem), .35, 'rule', false];
            foreach ($leaves as $leaf) {
                $corner[] = ['fill', $flip($leaf), 'accent'];
            }
        }
        $corner[] = ['line', [[17.5, 17.5], [21, 21]], .35, 'rule', false];
        $corner[] = ['fill', self::almond(19.6, 19.6, 22.6, 20.4, .7), 'accent'];
        $corner[] = ['fill', self::almond(19.6, 19.6, 20.4, 22.6, .7), 'accent'];
        $corner[] = ['dot', 21.5, 21.5, .55, 'rule'];
        for ($i = 0; $i < 8; ++$i) {
            $a = $i * M_PI / 4;
            [$x1, $y1] = self::polar(15, 15, 1.2, $a);
            [$x2, $y2] = self::polar(15, 15, 4.5, $a);
            $corner[] = ['fill', self::almond($x1, $y1, $x2, $y2, .95), 0 === $i % 2 ? 'accent' : 'rule'];
        }
        $corner[] = ['dot', 15, 15, 1.35, 'rule'];
        $corner[] = ['dot', 15, 15, .55, 'paper'];
        foreach ([[false, false], [true, false], [false, true], [true, true]] as [$right, $bottom]) {
            array_push($shapes, ...self::inCorner($corner, $right, $bottom));
        }

        return $shapes;
    }

    // ---------------------------------------------------------------- shapes

    /** A rectangle of lines $inset mm from the edges of the sheet. */
    private static function rect(float $inset, float $width, string $color): array
    {
        $r = self::$w - $inset;
        $b = self::$h - $inset;

        return ['line', [[$inset, $inset], [$r, $inset], [$r, $b], [$inset, $b], [$inset, $inset]], $width, $color, true];
    }

    private static function ring(float $x, float $y, float $radius, float $width, string $color): array
    {
        return ['line', self::arc($x, $y, $radius, 0, 2 * M_PI, max(24, (int) ($radius * 10))), $width, $color, false];
    }

    private static function diamond(float $x, float $y, float $half, string $color): array
    {
        return ['fill', [[$x - $half, $y], [$x, $y - $half], [$x + $half, $y], [$x, $y + $half]], $color];
    }

    /** A star with $rays sharp rays. */
    private static function star(float $x, float $y, float $outer, float $inner, int $rays, string $color): array
    {
        $points = [];
        for ($i = 0; $i < 2 * $rays; ++$i) {
            $points[] = self::polar($x, $y, 0 === $i % 2 ? $outer : $inner, $i * M_PI / $rays - M_PI / 2);
        }

        return ['fill', $points, $color];
    }

    /**
     * The outline of a leaf (or an eye) between two points, $bulge mm wide on each side.
     *
     * @return list<array{float, float}>
     */
    private static function almond(float $x1, float $y1, float $x2, float $y2, float $bulge): array
    {
        $length = hypot($x2 - $x1, $y2 - $y1) ?: 1;
        $nx = -($y2 - $y1) / $length;
        $ny = ($x2 - $x1) / $length;

        $points = [];
        foreach ([1, -1] as $side) {
            for ($i = 0; $i < 12; ++$i) {
                $t = 1 === $side ? $i / 12 : 1 - $i / 12;
                $off = $side * $bulge * sin(M_PI * $t);
                $points[] = [$x1 + ($x2 - $x1) * $t + $nx * $off, $y1 + ($y2 - $y1) * $t + $ny * $off];
            }
        }

        return $points;
    }

    /** @return list<array{float, float}> */
    private static function arc(float $x, float $y, float $radius, float $from, float $to, int $steps): array
    {
        $points = [];
        for ($i = 0; $i <= $steps; ++$i) {
            $points[] = self::polar($x, $y, $radius, $from + ($to - $from) * $i / $steps);
        }

        return $points;
    }

    /**
     * A smooth curve from $a to $d, pulled towards $b and $c.
     *
     * @param array{float, float} $a
     * @param array{float, float} $b
     * @param array{float, float} $c
     * @param array{float, float} $d
     *
     * @return list<array{float, float}>
     */
    private static function curve(array $a, array $b, array $c, array $d, int $steps): array
    {
        $points = [];
        for ($i = 0; $i <= $steps; ++$i) {
            $t = $i / $steps;
            $s = 1 - $t;
            $points[] = [
                $s ** 3 * $a[0] + 3 * $s ** 2 * $t * $b[0] + 3 * $s * $t ** 2 * $c[0] + $t ** 3 * $d[0],
                $s ** 3 * $a[1] + 3 * $s ** 2 * $t * $b[1] + 3 * $s * $t ** 2 * $c[1] + $t ** 3 * $d[1],
            ];
        }

        return $points;
    }

    /** @return array{float, float} */
    private static function polar(float $x, float $y, float $radius, float $angle): array
    {
        return [$x + $radius * cos($angle), $y + $radius * sin($angle)];
    }

    // ---------------------------------------------------------------- placing

    /**
     * Shapes drawn for the top left corner, moved to one of the four corners.
     *
     * @param list<array<int, mixed>> $shapes
     *
     * @return list<array<int, mixed>>
     */
    private static function inCorner(array $shapes, bool $right, bool $bottom): array
    {
        return self::map($shapes, static fn (float $x, float $y): array => [$right ? self::$w - $x : $x, $bottom ? self::$h - $y : $y]);
    }

    /**
     * Shapes drawn along a side: the first number runs along the side from its middle, the second
     * is the distance from the edge of the sheet.
     *
     * @param list<array<int, mixed>> $shapes
     *
     * @return list<array<int, mixed>>
     */
    private static function onSide(string $side, array $shapes): array
    {
        return self::map($shapes, static fn (float $u, float $v): array => match ($side) {
            'top' => [self::$w / 2 + $u, $v],
            'bottom' => [self::$w / 2 + $u, self::$h - $v],
            'left' => [$v, self::$h / 2 + $u],
            default => [self::$w - $v, self::$h / 2 + $u],
        });
    }

    /**
     * @param list<array<int, mixed>>                     $shapes
     * @param callable(float, float): array{float, float} $move
     *
     * @return list<array<int, mixed>>
     */
    private static function map(array $shapes, callable $move): array
    {
        foreach ($shapes as &$shape) {
            if ('dot' === $shape[0]) {
                [$shape[1], $shape[2]] = $move($shape[1], $shape[2]);
            } else {
                $shape[1] = array_map(static fn (array $p): array => $move($p[0], $p[1]), $shape[1]);
            }
        }

        return $shapes;
    }
}
