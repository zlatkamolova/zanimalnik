<?php

namespace App\Controller;

use App\Kernel;
use App\Tarot\Challenge;
use App\Tarot\DailyCard;
use App\Tarot\GuestPass;
use App\Tarot\Readings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class TarotController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        #[Autowire('%env(bool:TAROT_GUEST_ENABLED)%')] private readonly bool $guestEnabled,
        #[Autowire('%env(TAROT_SECRET)%')] private readonly string $secret,
    ) {
    }

    private function midnight(string $day): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($day, new \DateTimeZone(Kernel::TIMEZONE)))->modify('+1 day');
    }

    private function response(Request $request, string $day, ?string $browser): Response
    {
        $response = new Response(headers: ['Cache-Control' => 'private, no-store']);
        if (null !== $browser && null === GuestPass::cookie($request)) {
            foreach (['bg', 'en'] as $locale) {
                $response->headers->setCookie(Cookie::create(GuestPass::COOKIE, $browser, $this->midnight($day),
                    $this->generateUrl('app_tarot', ['_locale' => $locale]), secure: $request->isSecure(),
                    httpOnly: true, sameSite: Cookie::SAMESITE_LAX));
            }
        }

        return $response;
    }

    #[Route(['bg' => '/karta-na-denya', 'en' => '/en/card-of-the-day'], name: 'app_tarot', methods: ['GET'])]
    public function show(Request $request, DailyCard $daily, Readings $readings, CacheInterface $cache): Response
    {
        $day = DailyCard::today();
        $id = $this->getUser()?->getId();
        $browser = null === $id ? (GuestPass::cookie($request) ?? bin2hex(random_bytes(16))) : null;
        $draw = $daily->draw($day, $id ?? $browser);
        $response = $this->response($request, $day, $browser);
        if (null === $id) {
            // cache.app survives deploys. Never cache the menu or versioned CSS/JS URLs.
            $key = sprintf('tarot.card.%s.%d.%d', $day, $draw['card_id'], $draw['reversed']);
            $card = $cache->get($key, function (ItemInterface $item) use ($day, $readings, $draw): array {
                $item->expiresAt($this->midnight($day));

                return $readings->card($draw);
            });
        } else {
            $card = $readings->card($draw);
        }

        return $this->render('tarot/show.html.twig', ['day' => $day, 'card' => $card], $response);
    }

    /** The public introduction never looks up a reading or draws a card. */
    #[Route(['bg' => '/virtualna-vrachka', 'en' => '/en/fortune-teller'], name: 'app_tarot_guide', methods: ['GET'])]
    public function guide(): Response
    {
        return $this->render('tarot/guide.html.twig', ['guestEnabled' => $this->guestEnabled]);
    }

    #[Route(['bg' => '/karta-na-denya/vapros', 'en' => '/en/card-of-the-day/question'], name: 'app_tarot_question', methods: ['GET'])]
    public function question(Request $request, Readings $readings, Challenge $challenge): Response
    {
        $day = DailyCard::today();
        $id = $this->getUser()?->getId();
        $guest = null === $id;
        $browser = $guest && $this->guestEnabled ? (GuestPass::cookie($request) ?? bin2hex(random_bytes(16))) : null;
        $owner = $id;
        if ($browser && $readings->guestsReady()) {
            $owner = new GuestPass($browser, $day, $this->secret);
        }
        $reading = null !== $owner ? $readings->find($owner, $day) : false;

        $games = !$guest && $readings->gamesReady();
        $game = $games && $reading ? ($challenge->forDays($id, [$day])[$day] ?? null) : null;

        $available = null !== $owner && $readings->available($day);
        $spent = !$reading && null !== $owner && $readings->spent($owner, $day);
        $draft = '';
        $guess = '';
        if ($request->isMethod('POST')) {
            // Recover an expired form without reserving a draw or sending anything.
            $draft = mb_substr($request->request->getString('question'), 0, 200);
            $guess = mb_substr($request->request->getString('guess'), 0, 200);
        } elseif (!$guest && $request->hasPreviousSession()) {
            $saved = $request->getSession()->remove('tarot.login_draft');
            if ($saved && $saved['expires'] >= time()) {
                $draft = $saved['question'];
            }
        }

        return $this->render('tarot/question.html.twig', [
            'draft' => $draft,
            'draftGuess' => $guess,
            'expired' => $request->isMethod('POST'),
            'oracleLogin' => $guest && $available && !$reading && !$spent,
            'games' => $games,
            'game' => $game,
            'pending' => $games && !$reading ? $challenge->pending($id, $day) : null,
            'day' => $day,
            'guest' => $guest,
            'loginRequired' => $guest && !$this->guestEnabled,
            'spent' => $spent,
            'reading' => $reading,
            'second' => $reading ? $readings->card($reading) : null,
            'available' => $available,
            'maxAttempts' => Readings::MAX_ATTEMPTS,
        ], $this->response($request, $day, $browser));
    }

    #[Route(['bg' => '/karta-na-denya/vapros', 'en' => '/en/card-of-the-day/question'], name: 'app_tarot_ask', methods: ['POST'])]
    public function ask(
        Request $request,
        Readings $readings,
        Challenge $challenge,
        #[Target('tarot_user.limiter')] RateLimiterFactoryInterface $userLimit,
        #[Target('tarot_ip.limiter')] RateLimiterFactoryInterface $ipLimit,
    ): Response {
        $day = DailyCard::today();
        $owner = $this->getUser()?->getId();
        $guest = null === $owner;
        $token = ($guest ? 'tarot-guest-' : 'tarot-').$day;
        $browser = GuestPass::cookie($request);
        if (!$this->isCsrfTokenValid($token, $request->request->getString('_token'))
            || ($guest && (!$this->guestEnabled || !$browser || !$readings->guestsReady()))) {
            if ('same-origin' !== $request->headers->get('Sec-Fetch-Site', 'same-origin')
                || $request->headers->get('Origin', $request->getSchemeAndHttpHost()) !== $request->getSchemeAndHttpHost()) {
                return new Response('', 403);
            }

            return $this->question($request, $readings, $challenge)->setStatusCode(403);
        }
        if ($guest && $request->request->getBoolean('login')) {
            $request->getSession()->set('tarot.login_draft', [
                'question' => mb_substr($request->request->getString('question'), 0, 200),
                'expires' => time() + 900,
            ]);

            return $this->redirectToRoute('app_user_login', ['kam' => $this->generateUrl('app_tarot_question')], 303);
        }
        if ($guest) {
            $owner = new GuestPass($browser, $day, $this->secret);
        }
        $limitKey = $guest ? 'guest-'.bin2hex($owner->browser) : (string) $owner;
        if (!$ipLimit->create($request->getClientIp())->consume()->isAccepted()
            || !$userLimit->create($limitKey)->consume()->isAccepted()) {
            return new Response($this->translator->trans('Изчакай минутка и опитай отново.'), 429, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $question = $request->request->getBoolean('retry') ? null : trim($request->request->getString('question'));
        if (null !== $question && (!preg_match('/\S/u', $question) || mb_strlen($question) > 200)) {
            return new Response($this->translator->trans('Напиши въпрос от 1 до 200 знака.'), 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $guess = trim($request->request->getString('guess'));
        if ('' !== $guess) {
            if ($guest || !$readings->gamesReady()) {
                return new Response('', 403);
            }
            if (null === $question || !preg_match('/\S/u', $guess) || mb_strlen($guess) > 200) {
                return new Response($this->translator->trans('Предчувствието може да е до 200 знака и се записва само при теглене.'), 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
            }
        }
        $readings->submit($owner, $day, $question, '' === $guess ? null : $guess);

        return $this->redirectToRoute('app_tarot_question', [], 303);
    }
}
