<?php

namespace App\Controller;

use App\Entity\User;
use App\Kernel;
use App\Tarot\DailyCard;
use App\Tarot\Readings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class TarotController extends AbstractController
{
    #[Route('/karta-na-denya', name: 'app_tarot', methods: ['GET'])]
    public function show(Request $request, DailyCard $daily, Readings $readings, CacheInterface $cache): Response
    {
        $day = DailyCard::today();
        $id = $this->getUser()?->getId();
        $draw = $daily->draw($day, $id);
        if (null === $id) {
            $key = 'tarot.'.$day.'.'.hash('sha256', $request->getUriForPath('').json_encode($draw));
            $html = $cache->get($key, function (ItemInterface $item) use ($day, $readings, $draw) {
                $item->expiresAt((new \DateTimeImmutable($day, new \DateTimeZone(Kernel::TIMEZONE)))->modify('+1 day'));

                return $this->renderView('tarot/show.html.twig', ['day' => $day, 'card' => $readings->card($draw), 'guest' => true]);
            });

            return new Response($html, headers: ['Cache-Control' => 'private, no-store']);
        }

        $readings->remember($id, $day, $draw);
        $reading = $readings->find($id, $day);

        return $this->render('tarot/show.html.twig', [
            'day' => $day,
            'guest' => false,
            'card' => $readings->card($draw),
            'reading' => $reading,
            'second' => $reading ? $readings->card($reading) : null,
            'available' => $readings->available($day),
            'maxAttempts' => Readings::MAX_ATTEMPTS,
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/karta-na-denya/vapros', name: 'app_tarot_ask', methods: ['POST'])]
    public function ask(
        Request $request,
        Readings $readings,
        #[Target('tarot_user.limiter')] RateLimiterFactoryInterface $userLimit,
        #[Target('tarot_ip.limiter')] RateLimiterFactoryInterface $ipLimit,
    ): Response {
        $user = $this->getUser();
        $day = DailyCard::today();
        if (!$user instanceof User || !$this->isCsrfTokenValid('tarot-'.$day, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $id = $user->getId();
        if (!$ipLimit->create($request->getClientIp())->consume()->isAccepted()
            || !$userLimit->create((string) $id)->consume()->isAccepted()) {
            return new Response('Изчакай минутка и опитай отново.', 429);
        }
        $question = $request->request->getBoolean('retry') ? null : trim($request->request->getString('question'));
        if (null !== $question && (!preg_match('/\S/u', $question) || mb_strlen($question) > 200)) {
            return new Response('Напиши въпрос от 1 до 200 знака.', 422);
        }
        $readings->submit($id, $day, $question);

        return $this->redirectToRoute('app_tarot', ['_fragment' => 'vrachka'], 303);
    }
}
