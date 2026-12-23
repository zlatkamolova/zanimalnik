<?php

namespace App\Catalog;

use App\Entity\Quest;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

final readonly class QuestSheets
{
    public function __construct(
        #[Autowire('%app.public_dir%')] private string $publicDir,
    ) {
    }

    /**
     * The print edition is ordered like the book, independent of the live catalogue.
     * Only link to online rules for quests that are currently published.
     *
     * @param list<string> $published
     *
     * @return array<string,array{title:string, duration:string, path:string, intro:string, rules:bool}>
     */
    public function edition(string $locale, array $published): array
    {
        $lang = 'en' === $locale ? 'en' : 'bg';
        $json = file_get_contents(\dirname(__DIR__, 2).'/resources/worksheets.'.$lang.'.json');
        $games = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $online = array_flip($published);
        foreach ($games as $slug => $game) {
            $games[$slug]['rules'] = isset($online[$slug]);
        }

        return $games;
    }

    /** @return array{pdf: string, preview: ?string, locale: string}|null */
    #[AsTwigFunction('quest_sheet')]
    public function find(Quest $quest, string $locale): ?array
    {
        $slug = $quest->getSlug();
        $upload = $quest->getPdfPath();
        // The original sample PDFs were copied into uploads by the seeder.
        // Keep real admin uploads as overrides for the Bulgarian edition.
        $sample = in_array($upload, ['kartata-po-pamet.pdf', 'mnogolikata-duma.pdf'], true);
        $custom = $upload ? ['pdf' => '/uploads/quests/pdf/'.rawurlencode($upload), 'preview' => null, 'locale' => 'bg'] : null;
        foreach ('en' === $locale ? ['en', 'bg'] : ['bg'] as $lang) {
            if ('bg' === $lang && $custom && !$sample) {
                return $custom;
            }
            $base = '/worksheets/'.$lang.'/'.rawurlencode((string) $slug);
            if (is_file($this->publicDir.$base.'.pdf')) {
                return [
                    'pdf' => $base.'.pdf',
                    'preview' => is_file($this->publicDir.$base.'.png') ? $base.'.png' : null,
                    'locale' => $lang,
                ];
            }
        }

        return $custom;
    }
}
