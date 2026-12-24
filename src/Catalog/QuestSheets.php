<?php

namespace App\Catalog;

use App\Entity\Quest;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

final readonly class QuestSheets
{
    public const FOR_TWO = [
        'mitnitsa-za-predmeti' => [
            'mood' => 'Да се надхитрим',
            'how' => 'Опънете връв през масата за граница. Единият е митничар. Намисля си тайно правило и пропуска една вещ за пример. Другият предлага предмети един по един и чува само „Минава“ или „Остава“. Щом се досети за правилото, нека предвиди съдбата на две нови вещи.',
            'tip' => 'За първата си смяна опитай с „Минава само онова, което се търкаля“. Пази правилото в тайна!',
        ],
        'kadar-pod-prikritie' => [
            'mood' => 'Да се огледаме',
            'how' => 'Снимай отблизо детайл от стаята, докато другият не гледа. Остави малка следа в ъгъла на кадъра. Покажи снимката и засечи три минути. Другият трябва да открие мястото и да повтори снимката от същия ъгъл. После си сменете ролите.',
            'tip' => 'Имаш право на една подсказка. „По-ниско“ се брои. „Дай аз да ти покажа“ е капитулация.',
        ],
        'razkaz-v-chuzhdi-asotsiatsii' => [
            'mood' => 'Да си измислим история',
            'how' => 'Кажи дума и запиши първата асоциация на другия. После си сменете ролите. След четири рунда всеки има по четири чужди думи. Включете ги в разказ от 150 до 200 думи за пет минути. Прочетете си разказите на глас.',
            'tip' => 'Ако получиш „асансьор“, „морков“, „графиня“ и „вторник“, вече имаш заподозрян и ден на престъплението.',
        ],
        'razgovor-bez-chernova' => [
            'mood' => 'Да се чуем',
            'how' => 'За пет минути единият разказва, а другият само пита. Вземай по една дума от последното изречение на събеседника за следващия си въпрос. Избягвай „защо“ и въпросите с отговор „да“ или „не“. Накрая кажи с едно изречение какво си чул и попитай дали си разбрал правилно.',
            'tip' => '„Вчера изпуснах автобуса.“ — „Кого срещна, докато чакаше следващия автобус?“',
        ],
        'chuzhd-izbor' => [
            'mood' => 'Да си разменим решенията',
            'how' => 'Днес остави дребните решения на човека до теб. Попитай накъде да завиете, коя песен да пуснеш или какво да закусиш. Опитай разумните предложения, с които си съгласен. Вечерта сравнете какво би избрал всеки от вас.',
            'tip' => 'Ако и двамата отговорите „Все ми е едно“, започнете с избора кой да избира.',
        ],
    ];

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

    /**
     * Keep page numbers and blurbs of the printed edition even where online rules are unavailable.
     * New, published sheets go before the book. An upload for an existing page replaces its link.
     *
     * @param list<Quest> $quests
     */
    public function catalogue(string $locale, array $edition, array $quests, callable $translate): array
    {
        $number = 0;
        foreach ($edition as $slug => &$game) {
            $base = '/worksheets/'.$locale.'/'.$slug;
            $game['number'] = ++$number;
            $game['sheet'] = ['pdf' => $base.'.pdf', 'preview' => $base.'.png', 'locale' => $locale];
        }
        unset($game);

        usort($quests, static fn (Quest $a, Quest $b) => [$b->getPublishedAt(), $b->getId()] <=> [$a->getPublishedAt(), $a->getId()]);
        $extras = [];
        foreach ($quests as $quest) {
            $sheet = $this->find($quest, $locale);
            if (!$sheet) {
                continue;
            }
            $slug = $quest->getSlug();
            $intro = $quest->getPrintDescription();
            if (isset($edition[$slug])) {
                $edition[$slug]['sheet'] = $sheet;
                if (null !== $intro) {
                    $edition[$slug]['intro'] = $translate($intro);
                }
                continue;
            }
            $extras[$slug] = [
                'number' => null, 'sheet' => $sheet, 'rules' => true,
                'path' => $quest->getPath()->getSlug(),
                'title' => $translate($quest->getTitle()),
                'duration' => $translate($quest->getDuration()),
                'intro' => $translate($intro ?? $quest->getSummary()),
            ];
        }

        return $extras + $edition;
    }

    /** @return array{pdf: string, preview: ?string, pages?: list<string>, locale: string}|null */
    #[AsTwigFunction('quest_sheet')]
    public function find(Quest $quest, string $locale): ?array
    {
        $uploads = ['bg' => $quest->getPdfPath(), 'en' => $quest->getPdfEnPath()];
        foreach ('en' === $locale ? ['en', 'bg'] : ['bg', 'en'] as $lang) {
            $upload = $uploads[$lang];
            // Two early samples in uploads were superseded by the printed edition.
            $sample = 'bg' === $lang && in_array($upload, ['kartata-po-pamet.pdf', 'mnogolikata-duma.pdf'], true);
            $base = '/worksheets/'.$lang.'/'.rawurlencode((string) $quest->getSlug());
            if ((!$upload || $sample) && is_file($this->publicDir.$base.'.pdf')) {
                $pages = [];
                if (is_file($this->publicDir.$base.'.png')) {
                    $pages[] = $base.'.png';
                    for ($n = 2; is_file($this->publicDir.$base.'-'.$n.'.png'); ++$n) {
                        $pages[] = $base.'-'.$n.'.png';
                    }
                }

                return ['pdf' => $base.'.pdf', 'preview' => $pages[0] ?? null, 'pages' => $pages, 'locale' => $lang];
            }
            if ($upload) {
                return ['pdf' => '/uploads/quests/pdf/'.rawurlencode($upload), 'preview' => null, 'locale' => $lang];
            }
        }

        return null;
    }
}
