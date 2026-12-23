<?php

namespace App\Tarot;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\HttpFoundation\Request;

#[Exclude]
final readonly class GuestPass
{
    public const COOKIE = 'zanimalnik_tarot';

    public string $browser;

    public static function cookie(Request $request): ?string
    {
        $value = $request->cookies->all()[self::COOKIE] ?? null;

        return is_string($value) && preg_match('/\A[a-f0-9]{32}\z/', $value) ? $value : null;
    }

    public function __construct(string $cookie, string $day, string $secret)
    {
        $this->browser = hash_hmac('sha256', "browser|$day|$cookie", $secret, true);
    }
}
