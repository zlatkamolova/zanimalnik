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
