<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Remember deliberate switches only. A shared link keeps its own language. */
final class LanguagePreference
{
    public const COOKIE = 'zanimalnik_language';
    public const FILTERS = ['page', 'tag', 'pateka', 'trudnost', 'stranitsa', 'izprateno', 'otvori', 'igra', 'belezhka'];

    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    // After routing and locale resolution, before loading the page or its translations.
    #[AsEventListener(priority: 12)]
    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethod('GET')) {
            return;
        }

        $route = $request->attributes->get('_route');
        $locale = $request->attributes->get('_locale');
        if (!str_starts_with($route ?? '', 'app_') || !in_array($locale, ['bg', 'en'], true)) {
            return;
        }

        if ($locale === ($request->query->all()['choose_language'] ?? null)) {
            $filters = array_intersect_key($request->query->all(), array_flip(self::FILTERS));
            $target = $this->urls->generate($route, $request->attributes->get('_route_params', []) + $filters);
            $response = new RedirectResponse($target, 303);
            $purpose = $request->headers->get('Sec-Purpose').' '.$request->headers->get('Purpose');
            if (!str_contains($purpose, 'prefetch') && 'cross-site' !== $request->headers->get('Sec-Fetch-Site')) {
                $response->headers->setCookie(Cookie::create(self::COOKIE, $locale, new \DateTimeImmutable('+1 year'),
                    secure: $request->isSecure(), httpOnly: true, sameSite: Cookie::SAMESITE_LAX));
            }
        } elseif ('app_home' === $route && 'bg' === $locale && 'en' === $request->cookies->get(self::COOKIE)) {
            $response = new RedirectResponse($this->urls->generate('app_home', ['_locale' => 'en']));
        } else {
            return;
        }

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $event->setResponse($response);
    }
}
