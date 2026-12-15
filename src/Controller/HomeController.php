<?php

namespace App\Controller;

use App\Catalog\QuestCatalog;
use App\Daily\DailyJokeService;
use App\Daily\DailyPickService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        QuestCatalog $catalog,
        DailyPickService $daily,
        DailyJokeService $jokes,
        #[Autowire('%env(bool:TAROT_GUEST_ENABLED)%')] bool $guestOracle,
    ): Response
    {
        return $this->render('home/index.html.twig', [
            'guestOracle' => $guestOracle,
            'paths' => $catalog->paths(),
            // creates today's challenges if the nightly cron hasn't run
            'daily' => $daily->ensureForDate(),
            // chosen on the first visit of the day; null when the admin hasn't added any
            'joke' => $jokes->forDate(),
        ]);
    }
}
