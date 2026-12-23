<?php

namespace App\Twig;

use App\Entity\Wall;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

final class SearchExtension
{
    // Only public destinations. In particular, never infer a breadcrumb from a private URL or a query string.
    private const PAGES = [
        'app_home' => ['WebPage', 'Занималник'],
        'app_quests' => ['CollectionPage', 'Куестове'],
        'app_printables' => ['CollectionPage', 'Игри за разпечатване', 'app_quests'],
        'app_games_for_two' => ['CollectionPage', 'Игри за двама', 'app_quests'],
        'app_ideas' => ['CollectionPage', null, 'app_quests'],
        'app_path' => ['CollectionPage', null, 'app_quests'],
        'app_quest' => ['WebPage', null, 'app_quests'],
        'app_tarot' => ['WebPage', 'Таро карта на деня'],
        'app_tarot_guide' => ['WebPage', 'Виртуална врачка', 'app_tarot'],
        'app_errand' => ['WebPage', 'Заръка на деня'],
        'app_certificates' => ['WebPage', 'Бюро за удостоверения'],
        'app_certificate_register' => ['CollectionPage', 'Регистър', 'app_certificates'],
        'app_certificate_public' => ['WebPage', null, 'app_certificates', 'app_certificate_register'],
        'app_jokes' => ['CollectionPage', 'Шеги, вицове и мемета'],
        'app_joke' => ['WebPage', null, 'app_jokes'],
        'app_about' => ['AboutPage', 'За сайта'],
        'app_blog' => ['CollectionPage', 'Блог'],
        'app_wall' => ['WebPage', null, 'app_blog'],
    ];

    public function __construct(private readonly UrlGeneratorInterface $urls, private readonly TranslatorInterface $translator)
    {
    }

    /** Twig blocks have already been escaped once. Both HTML and JSON need the original plain text. */
    #[AsTwigFilter('metadata_text')]
    public function text(string $block): string
    {
        $text = html_entity_decode(strip_tags($block), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** @return array<string, mixed>|null */
    #[AsTwigFunction('search_graph')]
    public function graph(?string $route, string $canonical, string $title, string $description, ?Wall $post = null): ?array
    {
        if (!isset(self::PAGES[$route])) {
            return null;
        }

        $home = $this->url('app_home');
        $site = ['@id' => $home.'#website'];
        $page = [
            '@type' => self::PAGES[$route][0],
            '@id' => $canonical.'#webpage',
            'url' => $canonical,
            'name' => $title,
            'description' => $description,
            'inLanguage' => $this->translator->getLocale(),
            'isPartOf' => $site,
        ];
        $nodes = [];
        if ('app_home' === $route) {
            $nodes[] = $site + [
                '@type' => 'WebSite',
                'name' => $this->translator->trans('Занималник'),
                'alternateName' => ['Zanimalnik', 'zanimalnik.com'],
                'url' => $home,
                'inLanguage' => $this->translator->getLocale(),
            ];
        } else {
            $items = [];
            foreach (['app_home', ...array_slice(self::PAGES[$route], 2)] as $parent) {
                $items[] = [
                    '@type' => 'ListItem', 'position' => count($items) + 1,
                    'name' => $this->translator->trans(self::PAGES[$parent][1]), 'item' => $this->url($parent),
                ];
            }
            $current = match (true) {
                isset(self::PAGES[$route][1]) => $this->translator->trans(self::PAGES[$route][1]),
                null !== $post => $this->translator->trans($post->getTitle(), [], 'content'),
                default => preg_replace('/ · (Занималник|Zanimalnik)$/u', '', $title),
            };
            $items[] = [
                '@type' => 'ListItem', 'position' => count($items) + 1,
                'name' => $current,
                'item' => $canonical,
            ];
            $page['breadcrumb'] = ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
        }
        if ('app_wall' === $route && $post) {
            $page['mainEntity'] = [
                '@type' => 'BlogPosting',
                'headline' => $this->translator->trans($post->getTitle(), [], 'content'),
                'datePublished' => $post->getPublishedAt()->format(\DATE_ATOM),
                'inLanguage' => $this->translator->getLocale(),
                'mainEntityOfPage' => ['@id' => $page['@id']],
                'url' => $canonical,
            ];
        }
        $nodes[] = $page;

        return ['@context' => 'https://schema.org', '@graph' => $nodes];
    }

    private function url(string $route): string
    {
        return $this->urls->generate($route, [], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
