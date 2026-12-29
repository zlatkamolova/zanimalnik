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
        $bg = $this->enabled
            ? 'Коментарите в блога са публични. Всички виждат името и текста на коментара, както и операционната система, ако е посочена.'
            : 'Пазим предишните коментари с въведените име, текст и операционна система. Те вече не са публични.';
        $en = $this->enabled
            ? 'Blog comments are public. Everyone can see the name and comment, as well as the operating system if one was provided.'
            : 'We retain earlier comments with the name, text and operating system entered. They are no longer public.';

        return strtr($html, [
            'Коментарите в блога са публични: името, текстът и операционната система, които напишеш, се виждат от всички.' => $bg,
            'Comments are public. Anyone can see the name, comment and operating system you enter.' => $en,
            'Comments are public, including the name, text and operating system you enter.' => $en,
        ] + ($this->enabled ? [] : [
            '<h2>Коментари в блога</h2>' => '<h2>Архивирани коментари</h2>',
            '<h2>Blog comments</h2>' => '<h2>Archived comments</h2>',
        ]));
    }
}
