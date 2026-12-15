<?php

namespace App\Tests\Unit;

use App\Tarot\DailyCard;
use PHPUnit\Framework\TestCase;

final class DailyCardTest extends TestCase
{
    public function testUnsignedHashAndBothPositions(): void
    {
        $cards = new DailyCard('key');
        $day = '2026-12-15';
        self::assertSame(['card_id' => 75, 'reversed' => 0], $cards->draw($day, str_repeat('ab', 16)));
        self::assertSame(['card_id' => 43, 'reversed' => 1], $cards->draw($day, 2));
        $seen = [];
        for ($i = 1; $i <= 10000; ++$i) {
            $draw = $cards->draw($day, $i);
            $seen[$draw['card_id'] * 2 + $draw['reversed']] = true;
        }
        ksort($seen);
        self::assertSame(range(0, 155), array_keys($seen));
    }

    public function testEditedDeckAndSourceIndex(): void
    {
        $base = dirname(__DIR__, 2).'/resources/tarot/';
        $cards = json_decode(file_get_contents($base.'cards.json'), true, flags: JSON_THROW_ON_ERROR);
        $sources = json_decode(file_get_contents($base.'sources.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(range(0, 77), array_keys($cards));
        self::assertSame(range(0, 77), array_column($sources, 'id'));
        self::assertCount(78, array_unique(array_column($cards, 'name')));
        foreach ($cards as $id => $card) {
            self::assertCount(2, $sources[$id]['english']);
            self::assertNotSame($card['upright'], $card['reversed']);
            foreach (['upright', 'reversed'] as $side) {
                $copy = $card[$side];
                self::assertContains(count(explode(',', $copy['keywords'])), [3, 4, 5]);
                self::assertNotEmpty(trim($copy['meaning']));
                self::assertNotEmpty(trim($copy['task']));
            }
        }
    }

    public function testLocalIllustrations(): void
    {
        $hashes = [];
        for ($id = 0; $id < 78; ++$id) {
            $file = dirname(__DIR__, 2).'/public_html/images/tarot/'.$id.'.webp';
            self::assertFileExists($file);
            $size = getimagesize($file);
            self::assertSame(IMAGETYPE_WEBP, $size[2], $file);
            self::assertSame(600, $size[1], $file);
            self::assertLessThan($size[1], $size[0], $file);
            $hashes[] = hash_file('sha256', $file);
        }
        self::assertCount(78, array_unique($hashes));
    }

    public function testSofiaMidnight(): void
    {
        self::assertSame('2026-12-14', DailyCard::today(new \DateTimeImmutable('2026-12-14T21:59:59Z')));
        self::assertSame('2026-12-15', DailyCard::today(new \DateTimeImmutable('2026-12-14T22:00:00Z')));
        self::assertSame('2026-06-15', DailyCard::today(new \DateTimeImmutable('2026-06-14T21:00:00Z')));
    }
}
