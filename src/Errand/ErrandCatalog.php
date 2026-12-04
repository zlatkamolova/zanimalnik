<?php

namespace App\Errand;

/**
 * The errands ("заръки"): small things a person does with eyes, ears, hands and feet, in a few minutes, anywhere.
 * One per day for the whole site, in the order below; the texts are in translations/zaraka.bg.yaml (task.<key>).
 * A key is stored with every answer, so keys are never renamed or removed; new ones go at the end.
 */
final class ErrandCatalog
{
    public const TIMEZONE = 'Europe/Sofia';

    public const KEYS = [
        'prozorets', 'tishina', 'dzhob', 'studeno', 'nebe', 'miris', 'krachki',
        'obuvki', 'svetlina', 'lyava-raka', 'rastenie', 'chas', 'tavan', 'voda',
    ];

    /** For route requirements. */
    public const KEY_PATTERN = '[a-z]+(?:-[a-z]+)*';

    public static function has(string $key): bool
    {
        return \in_array($key, self::KEYS, true);
    }

    /** The errand of the day $moment falls on in Sofia. */
    public static function forDate(\DateTimeInterface $moment): string
    {
        $day = \DateTimeImmutable::createFromInterface($moment)->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');
        $days = intdiv((new \DateTimeImmutable($day, new \DateTimeZone('UTC')))->getTimestamp(), 86400);

        return self::KEYS[$days % \count(self::KEYS)];
    }

    public static function textKey(string $key): string
    {
        return 'task.'.$key;
    }
}
