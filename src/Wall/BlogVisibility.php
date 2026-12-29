<?php

namespace App\Wall;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** One switch for the public site. Admin tools and stored posts stay available. */
final readonly class BlogVisibility
{
    public function __construct(#[Autowire('%env(bool:BLOG_ENABLED)%')] public bool $enabled)
    {
    }

    // After locale resolution, before language redirects, login checks and comment handling.
    #[AsEventListener(priority: 14)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$this->enabled && $event->getRequest()->attributes->get('_blog')) {
            throw new NotFoundHttpException();
        }
    }

    /**
     * Keep the disclosure about stored comments without claiming they are public.
     * Apply after translation so that the original text still matches the editor's catalogue.
     */
    public function privacyText(string $html): string
    {
        if ($this->enabled) {
            return $html;
        }

        return strtr($html, [
            '<h2>Коментари в блога</h2>' => '<h2>Архивирани коментари</h2>',
            'Коментарите в блога са публични: името, текстът и операционната система, които напишеш, се виждат от всички.' => 'Пазим предишните коментари с въведените име, текст и операционна система. Те вече не са публични.',
            '<h2>Blog comments</h2>' => '<h2>Archived comments</h2>',
            'Comments are public. Anyone can see the name, comment and operating system you enter.' => 'We retain earlier comments with the name, text and operating system entered. They are no longer public.',
            'Comments are public, including the name, text and operating system you enter.' => 'We retain earlier comments with the name, text and operating system entered. They are no longer public.',
        ]);
    }
}
