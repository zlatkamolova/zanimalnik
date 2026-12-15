<?php

namespace App\Tarot;

use App\Kernel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DailyCard
{
    public function __construct(#[Autowire('%env(TAROT_SECRET)%')] private string $secret)
    {
    }

    public static function today(?\DateTimeImmutable $now = null): string
    {
        return ($now ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->format('Y-m-d');
    }

    /** @return array{card_id:int,reversed:int} */
    public function draw(string $day, int|string $user): array
    {
        $seed = (is_int($user) ? $user : 'guest:'.$user).'|'.$day;
        $bytes = hash_hmac('sha256', $seed, $this->secret, true);
        // Unsigned big endian, reducing as we go to avoid signed integer overflow.
        $id = 0;
        for ($i = 0; $i < 8; ++$i) {
            $id = ($id * 256 + ord($bytes[$i])) % 78;
        }

        return ['card_id' => $id, 'reversed' => ord($bytes[8]) % 2];
    }
}
