<?php

namespace App\Tests\Unit;

use App\Errand\ErrandCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class ErrandCatalogTest extends TestCase
{
    public function testOneErrandForTheWholeDayInSofiaAndTheNextOneTheDayAfter(): void
    {
        // 22:30 UTC on 3 December is already 4 December in Sofia
        $lateUtc = new \DateTimeImmutable('2026-12-03 22:30', new \DateTimeZone('UTC'));
        $morning = new \DateTimeImmutable('2026-12-04 08:00', new \DateTimeZone('Europe/Sofia'));
        $night = new \DateTimeImmutable('2026-12-04 23:59', new \DateTimeZone('Europe/Sofia'));

        self::assertSame(ErrandCatalog::forDate($morning), ErrandCatalog::forDate($night));
        self::assertSame(ErrandCatalog::forDate($morning), ErrandCatalog::forDate($lateUtc));

        $today = array_search(ErrandCatalog::forDate($morning), ErrandCatalog::KEYS, true);
        $tomorrow = array_search(ErrandCatalog::forDate($morning->modify('+1 day')), ErrandCatalog::KEYS, true);
        self::assertSame(($today + 1) % \count(ErrandCatalog::KEYS), $tomorrow);
    }

    public function testEveryErrandComesRoundBeforeAnyRepeats(): void
    {
        $day = new \DateTimeImmutable('2026-03-20 12:00', new \DateTimeZone('Europe/Sofia'));
        $seen = [];
        // across the change to summer time, when a day in Sofia has 23 hours
        for ($i = 0; $i < \count(ErrandCatalog::KEYS); ++$i) {
            $seen[] = ErrandCatalog::forDate($day->modify('+'.$i.' days'));
        }

        self::assertEqualsCanonicalizing(ErrandCatalog::KEYS, $seen);
    }

    public function testEveryErrandHasATextAndAKeyThatFitsAnAddress(): void
    {
        $texts = Yaml::parseFile(\dirname(__DIR__, 2).'/translations/zaraka.bg.yaml')['task'];

        self::assertSame(ErrandCatalog::KEYS, array_keys($texts), 'The texts follow the order of the days.');
        self::assertSame(ErrandCatalog::KEYS, array_values(array_unique(ErrandCatalog::KEYS)));
        foreach (ErrandCatalog::KEYS as $key) {
            self::assertMatchesRegularExpression('~^'.ErrandCatalog::KEY_PATTERN.'$~', $key);
            self::assertLessThanOrEqual(30, \strlen($key));
            self::assertNotSame('belezhka', $key, 'That address belongs to the notes.');
            self::assertTrue(ErrandCatalog::has($key));
            self::assertGreaterThan(30, mb_strlen($texts[$key]));
        }
        self::assertFalse(ErrandCatalog::has('today'));
    }
}
