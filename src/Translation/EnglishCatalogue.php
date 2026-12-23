<?php

namespace App\Translation;

use App\Entity\EnglishTranslation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Translation\TranslatorBagInterface;

/** Only editorial fields belong here. Never scan user submissions, comments or private records. */
final class EnglishCatalogue
{
    public const GROUPS = [
        'messages' => 'Интерфейс', 'validators' => 'Съобщения за грешки', 'security' => 'Вход',
        'quests' => 'Куестове и пътеки', 'quest_titles' => 'Заглавия на куестове за търсачки',
        'jokes' => 'Шеги', 'tarot' => 'Карти таро',
        'ideas' => 'Идеи срещу скука', 'zaraka' => 'Заръки', 'buro' => 'Бюро', 'walls' => 'Блог', 'settings' => 'За сайта и поверителност',
    ];

    private const SOURCES = [
        'quests' => ['SELECT name, description FROM paths', 'SELECT name FROM tags', 'SELECT name FROM sign_roles',
            'SELECT title, summary, print_description, duration, materials, body FROM quests'],
        'jokes' => ['SELECT text, image_alt FROM jokes'],
        'tarot' => ['SELECT name, keywords, meaning, task FROM tarot_meaning ORDER BY card_id, reversed'],
        'walls' => ['SELECT title, body FROM walls'],
        'settings' => ["SELECT value FROM settings WHERE setting_key IN ('about.title', 'about.body', 'privacy.title', 'privacy.body')"],
    ];

    public function __construct(private TranslatorBagInterface $translator, private EntityManagerInterface $em)
    {
    }

    /** @return array<string,array{group:string,domain:string,key:string,original:string,value:string,custom:bool}> */
    public function entries(): array
    {
        $db = $this->em->getConnection();
        $custom = $db->fetchAllKeyValue('SELECT id, translation FROM english_translations');
        $bg = $this->translator->getCatalogue('bg');
        $en = $this->translator->getCatalogue('en');
        $entries = [];
        foreach (self::GROUPS as $group => $label) {
            $domain = isset(self::SOURCES[$group]) ? 'content' : $group;
            $sources = [];
            if ('content' === $domain) {
                foreach (self::SOURCES[$group] as $sql) {
                    foreach ($db->iterateNumeric($sql) as $row) {
                        foreach ($row as $source) {
                            if (null !== $source && '' !== trim($source)) {
                                $sources[$source] = $source;
                            }
                        }
                    }
                }
            } elseif ('quest_titles' === $group) {
                $sources = $bg->all($group);
            } elseif ('security' === $group) {
                foreach (array_keys($en->all('security')) as $key) {
                    if ($bg->defines($key, 'security') && (str_contains($key, 'login attempts') || 'Invalid credentials.' === $key)) {
                        $sources[$key] = $bg->get($key, 'security');
                    }
                }
            } elseif (in_array($group, ['zaraka', 'buro', 'ideas'], true)) {
                $sources = $bg->all($group);
                unset($sources['download.file_name'], $sources['objections_address'], $sources['sheet.site']);
            } else {
                foreach (array_keys($en->all($group)) as $key) {
                    if (preg_match('/\p{Cyrillic}/u', $key)) {
                        $sources[$key] = $key;
                    }
                }
            }
            foreach ($sources as $key => $original) {
                $key = (string) $key;
                $id = hash('sha256', $domain."\0".$key);
                $value = $custom[$id] ?? ($en->defines($key, $domain) ? $en->get($key, $domain) : '');
                $entries[$id] = compact('group', 'domain', 'key', 'original', 'value') + ['custom' => isset($custom[$id])];
            }
        }

        return $entries;
    }

    public function save(string $id, array $entry, string $value): void
    {
        $record = $this->em->find(EnglishTranslation::class, $id);
        if ('' === $value) {
            if ($record) {
                $this->em->remove($record);
            }
        } else {
            $record ??= new EnglishTranslation($id, $entry['domain'], $entry['key'], $value);
            $record->translation = $value;
            $this->em->persist($record);
        }
        $this->em->flush();
    }

    public static function placeholders(string $text): array
    {
        preg_match_all('/%[a-z_]+%|\{\{\s*\w+\s*\}\}/i', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    }
}
