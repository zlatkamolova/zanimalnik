<?php

namespace App\Tarot;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\HttpFoundation\IpUtils;

#[Exclude]
final readonly class GuestPass
{
    public string $browser;
    public string $network;

    public function __construct(string $cookie, string $ip, string $day, string $secret)
    {
        $network = str_contains($ip, ':') ? IpUtils::anonymize($ip, 0, 8) : $ip;
        $this->browser = hash_hmac('sha256', "browser|$day|$cookie", $secret, true);
        $this->network = hash_hmac('sha256', "network|$day|$network", $secret, true);
    }
}
