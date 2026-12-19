<?php

namespace App\Controller;

use App\Catalog\QuestCatalog;
use App\Daily\DailyPickService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route(['bg' => '/', 'en' => '/en'], name: 'app_home', methods: ['GET'])]
    public function index(
        QuestCatalog $catalog,
        DailyPickService $daily,
        #[Autowire('%env(bool:TAROT_GUEST_ENABLED)%')] bool $guestOracle,
    ): Response
    {
        $response = $this->render('home/index.html.twig', [
            'guestOracle' => $guestOracle,
            'paths' => $catalog->paths(),
            // creates today's challenges if the nightly cron hasn't run
            'daily' => $daily->ensureForDate(),
        ]);
        $response->setVary('Cookie', false);

        return $response;
    }
}
