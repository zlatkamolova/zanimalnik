<?php

namespace App\Journal;

use App\Entity\Certificate;
use App\Entity\ErrandAnswer;
use App\Entity\JournalEntry;
use App\Entity\User;
use App\Kernel;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\ORM\EntityManagerInterface;

/** A private index over the four existing histories. Only hydrate the records on the requested page. */
final readonly class Timeline
{
    private const LOCAL = <<<'SQL'
        SELECT 'quest' AS kind, id, completed_on AS event_day, created_at FROM journal_entries WHERE user_id = ?
        UNION ALL
        SELECT 'errand', id, DATE(created_at), created_at FROM errand_answers WHERE user_id = ?
        UNION ALL
        SELECT 'certificate', id, DATE(created_at), created_at FROM certificates WHERE user_id = ?
        SQL;

    private const READINGS = "SELECT 'tarot' AS kind, 0 AS id, draw_date AS event_day, created_at
        FROM tarot_reading WHERE user_id = ? AND question <> ''";

    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function page(User $user, int $requested, int $size): array
    {
        $db = $this->em->getConnection();
        $id = $user->getId();
        $total = (int) $db->fetchOne('SELECT COUNT(*) FROM ('.self::LOCAL.' UNION ALL '.self::READINGS.') events', [$id, $id, $id, $id]);
        $pages = max(1, (int) ceil($total / $size));
        $page = min($pages, max(1, $requested));

        // Tarot timestamps are UTC. Merge two ordered sets of keys in Sofia time before slicing,
        // without relying on the host's MySQL timezone tables. A draw date has at most one question.
        $limit = $page * $size;
        $keys = $db->fetchAllAssociative(self::LOCAL.' ORDER BY event_day DESC, created_at DESC, kind, id DESC LIMIT '.$limit, [$id, $id, $id]);
        $utc = new \DateTimeZone('UTC');
        $sofia = new \DateTimeZone(Kernel::TIMEZONE);
        foreach ($db->fetchAllAssociative(self::READINGS.' ORDER BY draw_date DESC LIMIT '.$limit, [$id]) as $key) {
            $key['created_at'] = (new \DateTimeImmutable($key['created_at'], $utc))->setTimezone($sofia)->format('Y-m-d H:i:s');
            $keys[] = $key;
        }
        usort($keys, static fn ($a, $b) => $b['event_day'] <=> $a['event_day']
            ?: $b['created_at'] <=> $a['created_at']
            ?: $a['kind'] <=> $b['kind']
            ?: $b['id'] <=> $a['id']);
        $keys = array_slice($keys, $limit - $size, $size);
        $ids = $records = $days = [];
        foreach ($keys as $key) {
            $ids[$key['kind']][] = 'tarot' === $key['kind'] ? $key['event_day'] : $key['id'];
        }
        foreach (['quest' => JournalEntry::class, 'errand' => ErrandAnswer::class, 'certificate' => Certificate::class] as $kind => $class) {
            if (!isset($ids[$kind])) {
                continue;
            }
            $query = $this->em->createQueryBuilder()->select('e')->from($class, 'e')
                ->where('e.user = :user AND e.id IN (:ids)')
                ->setParameter('user', $user)->setParameter('ids', $ids[$kind]);
            if ('quest' === $kind) {
                $query->leftJoin('e.quest', 'q')->addSelect('q');
            }
            foreach ($query->getQuery()->getResult() as $item) {
                $records[$kind][$item->getId()] = $item;
            }
        }
        if (isset($ids['tarot'])) {
            $sql = "SELECT r.draw_date, r.question, r.rating, m.name
                FROM tarot_reading r LEFT JOIN tarot_meaning m ON m.card_id = r.card_id AND m.reversed = r.reversed
                WHERE r.user_id = ? AND r.question <> '' AND r.draw_date IN (?)";
            $params = [$id, $ids['tarot']];
            $types = [1 => ArrayParameterType::STRING];
            try {
                $questions = $db->fetchAllAssociative($sql, $params, $types);
            } catch (InvalidFieldNameException) {
                // Older installations can still be waiting for the rating column at deployment.
                $questions = $db->fetchAllAssociative(str_replace('r.rating', 'NULL AS rating', $sql), $params, $types);
            }
            foreach ($questions as $question) {
                $records['tarot'][$question['draw_date']] = $question;
            }
        }
        foreach ($keys as $key) {
            $kind = $key['kind'];
            $day = $key['event_day'];
            $item = $records[$kind]['tarot' === $kind ? $day : $key['id']] ?? null;
            if (null !== $item) {
                $days[$day][] = compact('kind', 'item');
            }
        }

        return compact('days', 'total', 'page', 'pages');
    }
}
