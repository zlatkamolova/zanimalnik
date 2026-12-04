<?php

namespace App\Twig;

use App\Errand\ErrandService;
use Twig\Attribute\AsTwigFunction;

final class ErrandExtension
{
    public function __construct(private readonly ErrandService $errands)
    {
    }

    /** Key of today's errand, for the home page. */
    #[AsTwigFunction('errand_of_the_day')]
    public function errandOfTheDay(): string
    {
        return $this->errands->today();
    }
}
