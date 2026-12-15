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
        self::assertSame(['card_id' => 61, 'reversed' => 0], $cards->draw($day));
        self::assertSame(['card_id' => 43, 'reversed' => 1], $cards->draw($day, 2));
        $seen = [];
        for ($i = 1; $i <= 10000; ++$i) {
            $draw = $cards->draw($day, $i);
            $seen[$draw['card_id'] * 2 + $draw['reversed']] = true;
        }
        ksort($seen);
        self::assertSame(range(0, 155), array_keys($seen));
    }

    public function testSofiaMidnight(): void
    {
        self::assertSame('2026-12-14', DailyCard::today(new \DateTimeImmutable('2026-12-14T21:59:59Z')));
        self::assertSame('2026-12-15', DailyCard::today(new \DateTimeImmutable('2026-12-14T22:00:00Z')));
        self::assertSame('2026-06-15', DailyCard::today(new \DateTimeImmutable('2026-06-14T21:00:00Z')));
    }
}
