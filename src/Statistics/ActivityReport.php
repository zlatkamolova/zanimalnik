<?php

namespace App\Statistics;

use App\Kernel;
use App\Tarot\Challenge;
use App\Tarot\Readings;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Read-only aggregates. No usernames, questions, notes or client identifiers leave the database. */
final readonly class ActivityReport
{
    // Use actual installation times, not release dates. A missing day before installation isn't a zero.
    private const INSTALLED = [
        'registrations' => '20261112085837',
        'quests' => '20261120145307',
        'certificates' => '20261202180000',
        'errands' => '20261204150000',
        'requests' => '20261215120000',
        'questions' => '20261217190000',
    ];

    public const METRICS = [
        'questions' => 'Въпроси',
        'quests' => 'Куестове',
        'errands' => 'Заръки',
        'certificates' => 'Удостоверения',
        'registrations' => 'Регистрации',
        'requests' => 'Заявки към OpenAI',
    ];

    public function __construct(private Connection $db, private ClockInterface $clock)
    {
    }

    public function build(int $days): array
    {
        if (!in_array($days, [7, 30, 90], true)) {
            $days = 7;
        }
        $today = $this->clock->now()->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->setTime(0, 0);
        $start = $today->modify('-'.($days - 1).' days');
        $range = [$start->format('Y-m-d'), $today->modify('+1 day')->format('Y-m-d')];
        $versions = $this->db->fetchAllKeyValue('SELECT version, executed_at FROM doctrine_migration_versions');
        $since = [];
        foreach (self::INSTALLED as $key => $version) {
            $since[$key] = $versions['DoctrineMigrations\\Version'.$version] ?? null;
        }

        $series = [];
        for ($date = $start; $date <= $today; $date = $date->modify('+1 day')) {
            $day = $date->format('Y-m-d');
            foreach ($since as $key => $timestamp) {
                $series[$day][$key] = $timestamp && $day >= substr($timestamp, 0, 10) ? 0 : null;
            }
        }

        // The site's initial notes have a reserved signature. Handing one out is still a real exchange.
        $queries = [
            'registrations' => ['users', "AND JSON_CONTAINS(roles, '\"ROLE_ADMIN\"') = 0"],
            'quests' => ['journal_entries', ''],
            'errands' => ['errand_answers', "AND (name IS NULL OR name <> 'Занималник')"],
            'certificates' => ['certificates', ''],
        ];
        foreach ($queries as $key => [$table, $filter]) {
            $counts = $this->db->fetchAllKeyValue("SELECT DATE(created_at), COUNT(*) FROM $table
                WHERE created_at >= ? AND created_at < ? $filter GROUP BY DATE(created_at)", $range);
            foreach ($counts as $day => $count) {
                $series[$day][$key] = (int) $count;
            }
        }

        $usage = array_fill_keys(['guest_questions', 'member_questions', 'tokens', 'input_tokens', 'output_tokens'], 0);
        foreach ($this->db->fetchAllAssociative('SELECT * FROM tarot_usage WHERE draw_date >= ? AND draw_date < ?', $range) as $row) {
            $day = $row['draw_date'];
            $series[$day]['requests'] = (int) $row['requests'];
            if (isset($series[$day]['questions'])) {
                $series[$day]['questions'] = (int) $row['guest_questions'] + (int) $row['member_questions'];
            }
            foreach ($usage as $key => $sum) {
                $usage[$key] += (int) ($row[$key] ?? 0);
            }
        }

        $totals = [];
        foreach (self::METRICS as $key => $label) {
            $values = array_column($series, $key);
            $totals[$key] = array_filter($values, 'is_int') ? array_sum($values) : null;
        }

        $ratings = array_map('intval', $this->db->fetchAllKeyValue("SELECT COALESCE(rating, 'unrated'), COUNT(*) FROM tarot_reading
            WHERE draw_date >= ? AND draw_date < ? AND question <> '' GROUP BY rating", $range));
        $ordinary = array_intersect_key($ratings, Readings::RATINGS);
        $games = array_intersect_key($ratings, Challenge::RESULTS);
        $played = (int) $this->db->fetchOne('SELECT COUNT(*) FROM tarot_followup
            WHERE draw_date >= ? AND draw_date < ?', $range);
        $given = (int) $this->db->fetchOne('SELECT COUNT(*) FROM errand_answers WHERE given_at >= ? AND given_at < ?', $range);

        return [
            'days' => $days, 'start' => $start, 'today' => $today, 'since' => $since,
            'series' => $series, 'totals' => $totals, 'usage' => $usage,
            'people' => $this->people($range), 'given' => $given,
            'saved' => array_sum($ratings), 'ordinary' => $ordinary, 'rated' => array_sum($ordinary),
            'games' => $games, 'played' => $played, 'finished' => array_sum($games),
            'top' => $this->db->fetchAllAssociative('SELECT q.title, COUNT(*) AS n FROM journal_entries j
                JOIN quests q ON j.quest_id = q.id WHERE j.created_at >= ? AND j.created_at < ?
                GROUP BY q.id, q.title ORDER BY n DESC, q.title, q.id LIMIT 5', $range),
            // Count a quest once even if it is also listed on a secondary path.
            'paths' => $this->db->fetchAllAssociative('SELECT p.name, COUNT(*) AS n FROM journal_entries j
                JOIN quests q ON j.quest_id = q.id JOIN paths p ON q.path_id = p.id
                WHERE j.created_at >= ? AND j.created_at < ? GROUP BY p.id, p.name ORDER BY n DESC, p.name', $range),
        ];
    }

    private function people(array $range): array
    {
        return $this->db->fetchAssociative("SELECT COUNT(*) AS active, COUNT(CASE WHEN days_active >= 2 THEN 1 END) AS returning_users
            FROM (
                SELECT user_id, COUNT(DISTINCT activity_day) AS days_active FROM (
                    SELECT user_id, DATE(created_at) AS activity_day FROM journal_entries WHERE created_at >= ? AND created_at < ?
                    UNION ALL SELECT user_id, DATE(created_at) FROM certificates WHERE created_at >= ? AND created_at < ?
                    UNION ALL SELECT user_id, DATE(created_at) FROM errand_answers WHERE created_at >= ? AND created_at < ?
                    UNION ALL SELECT user_id, draw_date FROM tarot_reading WHERE draw_date >= ? AND draw_date < ? AND question <> ''
                ) activity WHERE user_id IS NOT NULL GROUP BY user_id
            ) users_by_activity", [...$range, ...$range, ...$range, ...$range]);
    }
}
