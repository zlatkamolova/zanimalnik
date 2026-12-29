<?php

namespace App\Search;

use App\Catalog\QuestSheets;
use App\Repository\JokeRepository;
use App\Repository\QuestRepository;
use App\Repository\WallRepository;
use App\Wall\BlogVisibility;
use Doctrine\DBAL\Connection;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatorBagInterface;

/** A small, explicit subset of the sitemap. No visits, private routes or user submissions. */
final readonly class IndexNowPages
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private QuestRepository $quests,
        private QuestSheets $sheets,
        private JokeRepository $jokes,
        private BlogVisibility $blog,
        private WallRepository $walls,
        private TranslatorBagInterface $translations,
        private Connection $db,
    ) {
    }

    /** @return array<string,string> Public paths and their content fingerprints, stable across deploys. */
    public function snapshot(): array
    {
        $quests = $this->quests->publishedQueryBuilder()
            ->addSelect('p', 'a', 't')->join('q.path', 'p')
            ->leftJoin('q.additionalPaths', 'a')->leftJoin('q.tags', 't')
            ->orderBy('q.id', 'ASC')->getQuery()->getResult();
        $published = array_map(fn ($quest) => $quest->getSlug(), $quests);
        $jokes = $this->jokes->findActive();
        $posts = $this->blog->enabled ? $this->walls->findVisibleNewestFirst() : [];
        // The web translation listener does not run in cron.
        $overrides = [];
        foreach ($this->db->iterateAssociative("SELECT domain, source, translation FROM english_translations WHERE domain IN ('content', 'quest_titles', 'buro', 'messages', 'ideas')") as $row) {
            $overrides[$row['domain']][$row['source']] = $row['translation'];
        }

        $pages = [];
        foreach (['bg', 'en'] as $locale) {
            $catalogue = $this->translations->getCatalogue($locale);
            $edits = 'en' === $locale ? $overrides : [];
            $translate = static fn (?string $value): string => $edits['content'][$value] ?? $catalogue->get($value ?? '', 'content');
            $path = fn (string $route, array $params = []): string => $this->urls->generate($route, ['_locale' => $locale] + $params);
            $list = [];
            foreach ($quests as $quest) {
                $url = $path('app_quest', ['slug' => $quest->getSlug()]);
                $title = $quest->getTitle();
                $seo = $edits['quest_titles'][$title] ?? ($catalogue->defines($title, 'quest_titles') ? $catalogue->get($title, 'quest_titles') : $translate($title));
                $card = [
                    $translate($title), $translate($quest->getSummary()), $translate($quest->getDuration()),
                    $quest->getDifficulty(), $quest->getCoverImagePath(),
                    array_map(fn ($p) => [$p->getSlug(), $translate($p->getName())], $quest->getAllPaths()),
                    array_map(fn ($t) => $translate($t->getName()), $quest->getTags()->toArray()),
                ];
                $list[$url] = $card;
                $pages[$url] = self::digest([$card, $seo, $translate($quest->getBody()), $translate($quest->getMaterials()), $this->sheets->find($quest, $locale)['pdf'] ?? null]);
            }
            $pages[$path('app_quests')] = self::digest($list);
            $edition = $this->sheets->edition($locale, $published);
            $pages[$path('app_printables')] = self::digest($this->sheets->catalogue($locale, $edition, $quests, $translate));
            $pairs = [];
            foreach (QuestSheets::FOR_TWO as $slug => $game) {
                $pairs[$slug] = [$edition[$slug], array_map(
                    static fn (string $text) => $edits['messages'][$text] ?? $catalogue->get($text, 'messages'),
                    $game,
                )];
            }
            $pages[$path('app_games_for_two')] = self::digest($pairs);

            $pages[$path('app_ideas')] = self::digest(array_replace($catalogue->all('ideas'), $edits['ideas'] ?? []));

            // Track editorial changes to the Bureau only. Never submit individual certificates.
            foreach (['app_certificates' => '', 'app_certificate_register' => 'register.'] as $route => $prefix) {
                $pages[$path($route)] = self::digest(array_map(
                    static fn (string $key) => $edits['buro'][$prefix.$key] ?? $catalogue->get($prefix.$key, 'buro'),
                    ['search_title', 'description', 'title', 'lead'],
                ));
            }

            // Jokes share an archive URL. Rotating the daily pick is not an editorial change.
            $pages[$path('app_jokes')] = self::digest(array_map(fn ($j) => [
                $j->getType(), $translate($j->getText()), $j->getImagePath(), $translate($j->getImageAlt()),
            ], $jokes));

            if (!$this->blog->enabled) {
                continue;
            }

            $list = [];
            foreach ($posts as $post) {
                $url = $path('app_wall', $post->getRouteParams());
                $list[$url] = $pages[$url] = self::digest([
                    $translate($post->getTitle()), $translate($post->getBody()), $post->isOpen(), $this->walls->offersApi($post),
                ]);
            }
            ksort($list);
            $pages[$path('app_blog')] = self::digest($list);
        }

        return $pages;
    }

    private static function digest(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }
}
